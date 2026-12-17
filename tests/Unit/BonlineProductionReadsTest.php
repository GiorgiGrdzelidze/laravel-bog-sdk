<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\BogSdk\Tests\Unit;

use GiorgiGrdzelidze\BogSdk\BogClient;
use GiorgiGrdzelidze\BogSdk\Bonline\Dto\BalanceDto;
use GiorgiGrdzelidze\BogSdk\Bonline\Dto\StatementPageDto;
use GiorgiGrdzelidze\BogSdk\Bonline\Dto\TodayActivityDto;
use GiorgiGrdzelidze\BogSdk\Bonline\Dto\TransactionDto;
use GiorgiGrdzelidze\BogSdk\Http\HttpClient;
use GiorgiGrdzelidze\BogSdk\Tests\TestCase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The three reads an application in production depends on: the statement, today's activities and the balance.
 *
 * tests/Fixtures/bonline-1.4.0.json holds answers in the bank's current PascalCase and what release 1.4.0 made of
 * each. Every later release must ask the same addresses and give the same properties and the same toArray(), and
 * must give them again for the same answer in the camelCase of the bank's api/v2 samples.
 */
final class BonlineProductionReadsTest extends TestCase
{
    private const ACCOUNT = 'GE00BG0000000000000001';

    private const API = 'https://api-test.businessonline.ge/api';

    /**
     * @return array<string, array<string, array<string, mixed>>>
     */
    private static function pinned(): array
    {
        return json_decode((string) file_get_contents(__DIR__.'/../Fixtures/bonline-1.4.0.json'), true, 512, JSON_THROW_ON_ERROR);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function answers(): array
    {
        $cases = [];
        foreach (self::pinned() as $read => $answers) {
            foreach (array_keys($answers) as $name) {
                $cases[$read.': '.$name] = [$read, $name];
            }
        }

        return $cases;
    }

    #[DataProvider('answers')]
    public function test_a_pascal_case_answer_gives_what_1_4_0_gave(string $read, string $name): void
    {
        $pinned = self::pinned()[$read][$name];
        $dto = $this->read($read, $pinned['answer']);

        $this->assertSame($this->expectedProperties($read, $pinned), self::properties($dto));
        $this->assertSame($this->expectedArray($read, $name, $pinned), $dto->toArray());
        $this->assertSameExtras($pinned, $dto);
    }

    #[DataProvider('answers')]
    public function test_a_camel_case_answer_gives_the_same(string $read, string $name): void
    {
        $pinned = self::pinned()[$read][$name];
        $camel = self::camel($read, $pinned['answer']);
        $dto = $this->read($read, $camel);

        $expected = $this->expectedProperties($read, $pinned);
        if ($read === 'today_activities') {
            // the record as it came is kept as it came
            $expected['rawData'] = $camel;
        }
        $this->assertSame($expected, self::properties($dto));
        $this->assertSame($this->expectedArray($read, $name, $pinned), $dto->toArray());
        $this->assertSameExtras($pinned, $dto);
    }

    public function test_the_camel_case_answers_really_are_camel_case(): void
    {
        $camel = self::camel('statement_pages', self::pinned()['statement_pages']['first_page']['answer']);

        $this->assertSame(['id', 'count', 'totalCount', 'records'], array_keys($camel));
        $this->assertSame('entryDate', array_key_first($camel['records'][0]));
        $this->assertSame(['name', 'inn', 'accountNumber', 'bankCode', 'bankName'], array_keys($camel['records'][0]['senderDetails']));

        $activity = self::camel('today_activities', self::pinned()['today_activities']['incoming_transfer']['answer']);
        $this->assertSame(['id', 'docKey', 'docNo'], array_slice(array_keys($activity), 0, 3));
        $this->assertSame(['name', 'inn', 'accountNumber', 'bankCode', 'bankName'], array_keys($activity['beneficiary']));

        $this->assertSame(['accountKey', 'availableBalance', 'currentBalance', 'statementBalance'], array_keys(self::camel('balances', self::pinned()['balances']['as_the_bank_answers']['answer'])));
    }

    public function test_the_nested_keys_stay_pascal_case_whichever_case_came(): void
    {
        $pinned = self::pinned();
        foreach ([false, true] as $camel) {
            $answer = $pinned['transactions']['full']['answer'];
            $transaction = TransactionDto::fromArray($camel ? self::camel('transactions', $answer) : $answer);
            $this->assertSame('შპს გამგზავნი', $transaction->senderDetails['Name']);
            $this->assertSame('405000001', $transaction->senderDetails['Inn']);
            $this->assertSame('GE00TB0000000000000002', $transaction->senderDetails['AccountNumber']);
            $this->assertSame('TBCBGE22', $transaction->senderDetails['BankCode']);
            $this->assertSame('თიბისი ბანკი', $transaction->senderDetails['BankName']);
            $this->assertSame('405000000', $transaction->beneficiaryDetails['Inn']);
            $this->assertSame('GE00BG0000000000000001GEL', $transaction->beneficiaryDetails['AccountNumber']);
            $this->assertSame('შპს გამგზავნი', $transaction->senderName());
            $this->assertSame('შპს მიმღები', $transaction->beneficiaryName());

            $answer = $pinned['today_activities']['incoming_transfer']['answer'];
            $activity = TodayActivityDto::fromArray($camel ? self::camel('today_activities', $answer) : $answer);
            $this->assertSame(900000000002, $activity->id);
            $this->assertSame('გიორგი მაგალითი', $activity->sender['Name']);
            $this->assertSame('01000000000', $activity->sender['Inn']);
            $this->assertSame('GE00TB0000000000000009', $activity->sender['AccountNumber']);
            $this->assertSame('BAGAGE22', $activity->beneficiary['BankCode']);
            $this->assertSame('საქართველოს ბანკი', $activity->beneficiary['BankName']);
            $this->assertSame('Incoming transfer', $activity->entryCommentEn);
            $this->assertSame('გიორგი მაგალითი', $activity->toArray()['Sender']['Name']);
        }
    }

    public function test_the_statement_is_asked_for_at_the_addresses_it_always_was(): void
    {
        $pinned = self::pinned()['statement_pages']['first_page'];
        $first = $pinned['answer'];
        $first['TotalCount'] = 3;
        $later = self::pinned()['transactions']['card_payment']['answer'];
        Http::fake([
            'account-test.bog.ge/*' => Http::response(['access_token' => 'bonline-token', 'expires_in' => 3600, 'token_type' => 'Bearer']),
            self::API.'/statement/v2/'.self::ACCOUNT.'/GEL/2026-12-01/2026-12-18' => Http::response($first),
            self::API.'/statement/v2/'.self::ACCOUNT.'/GEL/1000000000000001/2' => Http::response(['Id' => 1000000000000002, 'Count' => 1, 'TotalCount' => 3, 'Records' => [$later]]),
        ]);
        $statement = $this->app->make(BogClient::class)->bonline()->statement();
        $from = new \DateTimeImmutable('2026-12-01');
        $to = new \DateTimeImmutable('2026-12-18 23:59:59');

        $page = $statement->forPeriod($from, $to, 'GEL', self::ACCOUNT);
        $this->assertSame(['id' => '1000000000000001', 'count' => 2, 'totalCount' => 3, 'records' => $pinned['properties']['records']], self::properties($page));
        $this->assertSame($pinned['to_array']['Records'], $page->toArray()['Records']);

        $records = $statement->page(self::ACCOUNT, 'GEL', 1000000000000001, 2);
        $this->assertSame([self::pinned()['transactions']['card_payment']['to_array']], array_map(fn (TransactionDto $t): array => $t->toArray(), $records));

        $streamed = iterator_to_array($statement->stream($from, $to, 'GEL', self::ACCOUNT), false);
        $this->assertSame(
            [...$pinned['to_array']['Records'], self::pinned()['transactions']['card_payment']['to_array']],
            array_map(fn (TransactionDto $t): array => $t->toArray(), $streamed),
        );

        $this->assertSame([
            'GET '.self::API.'/statement/v2/'.self::ACCOUNT.'/GEL/2026-12-01/2026-12-18',
            'GET '.self::API.'/statement/v2/'.self::ACCOUNT.'/GEL/1000000000000001/2',
            'GET '.self::API.'/statement/v2/'.self::ACCOUNT.'/GEL/2026-12-01/2026-12-18',
            'GET '.self::API.'/statement/v2/'.self::ACCOUNT.'/GEL/1000000000000001/2',
        ], $this->asked());
    }

    public function test_a_camel_case_statement_is_read_to_its_end(): void
    {
        $first = self::pinned()['statement_pages']['first_page']['answer'];
        $first['TotalCount'] = 4;
        $later = self::pinned()['transactions']['card_payment']['answer'];
        Http::fake([
            'account-test.bog.ge/*' => Http::response(['access_token' => 'bonline-token', 'expires_in' => 3600, 'token_type' => 'Bearer']),
            self::API.'/statement/v2/'.self::ACCOUNT.'/GEL/2026-12-01/2026-12-18' => Http::response(self::camel('statement_pages', $first)),
            // one later page in the envelope, one as the bare list of the bank's paging sample
            self::API.'/statement/v2/'.self::ACCOUNT.'/GEL/1000000000000001/2' => Http::response(self::camel('statement_pages', ['Id' => 2, 'Count' => 1, 'TotalCount' => 4, 'Records' => [$later]])),
            self::API.'/statement/v2/'.self::ACCOUNT.'/GEL/1000000000000001/3' => Http::response([self::camel('transactions', $later)]),
        ]);

        $streamed = iterator_to_array($this->app->make(BogClient::class)->bonline()->statement()->stream(
            new \DateTimeImmutable('2026-12-01'), new \DateTimeImmutable('2026-12-18'), 'GEL', self::ACCOUNT,
        ), false);

        $this->assertSame([80000000001, 80000000002, 80000000003, 80000000003], array_map(fn (TransactionDto $t): int => $t->entryId, $streamed));
        $this->assertSame('405000001', $streamed[0]->senderDetails['Inn']);
        $this->assertCount(3, $this->asked());
    }

    public function test_todays_activities_are_asked_for_at_the_address_they_always_were(): void
    {
        $pinned = self::pinned()['today_activities'];
        $answers = array_values(array_column($pinned, 'answer'));
        $expected = array_values(array_map(fn (string $name): array => $this->expectedArray('today_activities', $name, $pinned[$name]), array_keys($pinned)));
        $url = self::API.'/documents/v2/todayactivities/'.self::ACCOUNT.'/GEL';
        $shapes = [
            'a bare list' => $answers,
            'a Records envelope' => ['Records' => $answers],
            'a bare camelCase list' => array_map(fn (array $answer): array => self::camel('today_activities', $answer), $answers),
            'a records envelope' => ['records' => array_map(fn (array $answer): array => self::camel('today_activities', $answer), $answers)],
        ];

        foreach ($shapes as $shape => $body) {
            Http::swap(new Factory);
            Http::fake([
                'account-test.bog.ge/*' => Http::response(['access_token' => 'bonline-token', 'expires_in' => 3600, 'token_type' => 'Bearer']),
                $url => Http::response($body),
            ]);
            $this->app->forgetInstance(BogClient::class);
            $this->app->forgetInstance(HttpClient::class);

            $activities = $this->app->make(BogClient::class)->bonline()->todayActivities()->get(self::ACCOUNT, 'GEL');

            $this->assertSame($expected, array_map(fn (TodayActivityDto $a): array => $a->toArray(), $activities), $shape);
            $this->assertSame([900000000001, 900000000002, 5, 6, 0], array_map(fn (TodayActivityDto $a): int => $a->id, $activities), $shape);
            $this->assertSame(50.0, $activities[0]->cardPayment()?->amount, $shape);
            $this->assertSame(['GET '.$url], $this->asked(), $shape);
        }
    }

    public function test_the_balance_is_asked_for_at_the_address_it_always_was(): void
    {
        $pinned = self::pinned()['balances'];
        foreach ([false, true] as $camel) {
            Http::swap(new Factory);
            $plain = $pinned['as_the_bank_answers']['answer'];
            $withStatement = $pinned['with_statement_balance']['answer'];
            Http::fake([
                'account-test.bog.ge/*' => Http::response(['access_token' => 'bonline-token', 'expires_in' => 3600, 'token_type' => 'Bearer']),
                self::API.'/accounts/'.self::ACCOUNT.'/GEL?initStatementBalance=true' => Http::response($camel ? self::camel('balances', $withStatement) : $withStatement),
                self::API.'/accounts/'.self::ACCOUNT.'/GEL' => Http::response($camel ? self::camel('balances', $plain) : $plain),
            ]);
            $this->app->forgetInstance(BogClient::class);
            $this->app->forgetInstance(HttpClient::class);
            $balance = $this->app->make(BogClient::class)->bonline()->balance();

            $this->assertSame($pinned['as_the_bank_answers']['to_array'], $balance->get(self::ACCOUNT, 'GEL')->toArray());
            $this->assertSame($pinned['with_statement_balance']['to_array'], $balance->get(self::ACCOUNT, 'GEL', true)->toArray());
            $this->assertSame([
                'GET '.self::API.'/accounts/'.self::ACCOUNT.'/GEL',
                'GET '.self::API.'/accounts/'.self::ACCOUNT.'/GEL?initStatementBalance=true',
            ], $this->asked());
        }
    }

    /**
     * @param  array<array-key, mixed>  $answer
     */
    private function read(string $read, array $answer): TransactionDto|StatementPageDto|TodayActivityDto|BalanceDto
    {
        return match ($read) {
            'transactions' => TransactionDto::fromArray($answer),
            'statement_pages' => StatementPageDto::fromArray($answer),
            'today_activities' => TodayActivityDto::fromArray($answer),
            'balances' => BalanceDto::fromArray($answer, self::ACCOUNT, 'GEL'),
            default => throw new \LogicException($read),
        };
    }

    /**
     * The properties 1.4.0 gave. An activity has one more since 2.0, the documented EntryCommentEn.
     *
     * @param  array<string, mixed>  $pinned
     * @return array<string, mixed>
     */
    private function expectedProperties(string $read, array $pinned): array
    {
        $properties = $pinned['properties'];
        if ($read === 'today_activities') {
            $this->assertArrayNotHasKey('entryCommentEn', $properties);
            $properties['entryCommentEn'] = (string) ($pinned['answer']['EntryCommentEn'] ?? '');
        }

        return $properties;
    }

    /**
     * What 1.4.0's toArray() gave. The one difference: a record with nothing in it at all, which the bank does not
     * send, now lists EntryCommentEn among its empty fields.
     *
     * @param  array<string, mixed>  $pinned
     * @return array<string, mixed>
     */
    private function expectedArray(string $read, string $name, array $pinned): array
    {
        $array = $pinned['to_array'];
        if ($read === 'today_activities' && $name === 'empty') {
            $this->assertSame([], $pinned['answer']);
            $at = array_search('EntryComment', array_keys($array), true) + 1;
            $array = array_slice($array, 0, $at, true) + ['EntryCommentEn' => ''] + array_slice($array, $at, null, true);
        }

        return $array;
    }

    /**
     * @param  array<string, mixed>  $pinned
     */
    private function assertSameExtras(array $pinned, TransactionDto|StatementPageDto|TodayActivityDto|BalanceDto $dto): void
    {
        if ($dto instanceof TransactionDto) {
            $this->assertSame($pinned['sender_name'], $dto->senderName());
            $this->assertSame($pinned['beneficiary_name'], $dto->beneficiaryName());
        }
        if ($dto instanceof TransactionDto || $dto instanceof TodayActivityDto) {
            $this->assertSame($pinned['card_payment'], $dto->cardPayment()?->toArray());
        }
    }

    /**
     * @return array<string, mixed>
     */
    private static function properties(object $dto): array
    {
        $out = [];
        foreach (get_object_vars($dto) as $name => $value) {
            $out[$name] = is_array($value) ? array_map(static fn (mixed $v): mixed => is_object($v) ? self::properties($v) : $v, $value) : $value;
        }

        return $out;
    }

    /**
     * The same answer in the camelCase of the bank's api/v2 samples: the envelope, each record and the nested
     * sender and beneficiary.
     *
     * @param  array<array-key, mixed>  $answer
     * @return array<array-key, mixed>
     */
    private static function camel(string $read, array $answer): array
    {
        $out = [];
        foreach ($answer as $key => $value) {
            if ($key === 'Records' && is_array($value)) {
                $value = array_map(static fn (array $record): array => self::camel('transactions', $record), $value);
            } elseif (in_array($key, ['SenderDetails', 'BeneficiaryDetails', 'Sender', 'Beneficiary'], true) && is_array($value)) {
                $value = array_combine(array_map('lcfirst', array_keys($value)), $value);
            }
            $out[lcfirst((string) $key)] = $value;
        }

        return $out;
    }

    /**
     * @return list<string>
     */
    private function asked(): array
    {
        return Http::recorded(fn (Request $request): bool => str_contains($request->url(), 'businessonline'))
            ->map(fn (array $pair): string => $pair[0]->method().' '.$pair[0]->url())
            ->values()
            ->all();
    }
}
