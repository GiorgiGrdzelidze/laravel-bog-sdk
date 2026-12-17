<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\BogSdk\Tests\Unit;

use GiorgiGrdzelidze\BogSdk\BogClient;
use GiorgiGrdzelidze\BogSdk\Bonline\Dto\BalanceDto;
use GiorgiGrdzelidze\BogSdk\Bonline\Dto\CrossRateDto;
use GiorgiGrdzelidze\BogSdk\Bonline\Dto\CurrencyRateDto;
use GiorgiGrdzelidze\BogSdk\Bonline\Dto\RateDetailsDto;
use GiorgiGrdzelidze\BogSdk\Bonline\Dto\StatementPageDto;
use GiorgiGrdzelidze\BogSdk\Bonline\Dto\StatementSummaryDto;
use GiorgiGrdzelidze\BogSdk\Bonline\Dto\TodayActivityDto;
use GiorgiGrdzelidze\BogSdk\Bonline\Dto\TransactionDto;
use GiorgiGrdzelidze\BogSdk\Bonline\Support\Keys;
use GiorgiGrdzelidze\BogSdk\Tests\TestCase;
use Illuminate\Support\Facades\Http;

final class BonlineTest extends TestCase
{
    private function fakeTokenAndEndpoint(string $urlPattern, mixed $response): void
    {
        Http::fake([
            'account-test.bog.ge/*' => Http::response([
                'access_token' => 'bonline-token',
                'expires_in' => 3600,
                'token_type' => 'Bearer',
            ]),
            $urlPattern => $response,
        ]);
    }

    private function makeTxFields(array $overrides = []): array
    {
        return array_merge([
            'EntryDate' => '2025-01-15T00:00:00',
            'EntryDocumentNumber' => '0001',
            'EntryAccountNumber' => 'GE00BG0000000000000001GEL',
            'EntryAmountDebit' => 0.0,
            'EntryAmountDebitBase' => 0.0,
            'EntryAmountCredit' => 10.0,
            'EntryAmountCreditBase' => 10.0,
            'EntryAmountBase' => 10.0,
            'EntryAmount' => 10.0,
            'EntryComment' => '',
            'DocumentProductGroup' => 'TRF',
            'DocumentValueDate' => '2025-01-15T00:00:00',
            'SenderDetails' => ['Name' => 'Sender', 'Inn' => '111', 'AccountNumber' => 'GE01', 'BankCode' => 'BAGAGE22', 'BankName' => 'BOG'],
            'BeneficiaryDetails' => ['Name' => 'Beneficiary', 'Inn' => '222', 'AccountNumber' => 'GE02', 'BankCode' => 'BAGAGE22', 'BankName' => 'BOG'],
            'DocumentTreasuryCode' => null,
            'DocumentNomination' => 'Payment',
            'DocumentInformation' => '',
            'DocumentSourceAmount' => 10.0,
            'DocumentSourceCurrency' => 'GEL',
            'DocumentDestinationAmount' => 10.0,
            'DocumentDestinationCurrency' => 'GEL',
            'DocumentReceiveDate' => '2025-01-15T01:00:00',
            'DocumentRate' => null,
            'DocumentKey' => 123456,
            'EntryId' => 999,
            'DocumentPayerName' => 'Payer',
            'DocumentPayerInn' => '111',
            'DocComment' => 'Test comment',
            'AuthDate' => null,
        ], $overrides);
    }

    public function test_statement_for_period(): void
    {
        $this->fakeTokenAndEndpoint(
            'api-test.businessonline.ge/api/statement/v2/GE00BG0000000000000001/GEL/2025-01-01/2025-01-31',
            Http::response([
                'Id' => 12345,
                'Count' => 1,
                'TotalCount' => 1,
                'Records' => [
                    $this->makeTxFields([
                        'EntryAmountCredit' => 150.25,
                        'EntryComment' => 'Test payment',
                        'EntryId' => 999,
                    ]),
                ],
            ]),
        );

        /** @var BogClient $client */
        $client = $this->app->make(BogClient::class);
        $result = $client->bonline()->statement()->forPeriod(
            new \DateTimeImmutable('2025-01-01'),
            new \DateTimeImmutable('2025-01-31'),
            'GEL',
            'GE00BG0000000000000001',
        );

        $this->assertInstanceOf(StatementPageDto::class, $result);
        $this->assertSame('12345', $result->id);
        $this->assertSame(1, $result->count);
        $this->assertCount(1, $result->records);
        $this->assertInstanceOf(TransactionDto::class, $result->records[0]);
        $this->assertSame(999, $result->records[0]->entryId);
        $this->assertSame(150.25, $result->records[0]->entryAmountCredit);
        $this->assertSame('Test payment', $result->records[0]->entryComment);
    }

    public function test_statement_paging(): void
    {
        $this->fakeTokenAndEndpoint(
            'api-test.businessonline.ge/api/statement/v2/GE00BG0000000000000001/GEL/12345/2',
            Http::response([
                $this->makeTxFields(['EntryId' => 1001]),
            ]),
        );

        /** @var BogClient $client */
        $client = $this->app->make(BogClient::class);
        $result = $client->bonline()->statement()->page('GE00BG0000000000000001', 'GEL', 12345, 2);

        $this->assertIsArray($result);
        $this->assertCount(1, $result);
        $this->assertInstanceOf(TransactionDto::class, $result[0]);
        $this->assertSame(1001, $result[0]->entryId);
    }

    public function test_statement_stream_auto_paginates(): void
    {
        Http::fake([
            'account-test.bog.ge/*' => Http::response([
                'access_token' => 'bonline-token',
                'expires_in' => 3600,
                'token_type' => 'Bearer',
            ]),
            'api-test.businessonline.ge/api/statement/v2/GE00BG0000000000000001/GEL/2025-01-01/2025-01-31' => Http::response([
                'Id' => 100,
                'Count' => 2,
                'TotalCount' => 2,
                'Records' => [$this->makeTxFields(['EntryId' => 1])],
            ]),
            'api-test.businessonline.ge/api/statement/v2/GE00BG0000000000000001/GEL/100/2' => Http::response([
                $this->makeTxFields(['EntryId' => 2]),
            ]),
        ]);

        /** @var BogClient $client */
        $client = $this->app->make(BogClient::class);

        $transactions = [];
        foreach ($client->bonline()->statement()->stream(
            new \DateTimeImmutable('2025-01-01'),
            new \DateTimeImmutable('2025-01-31'),
            'GEL',
            'GE00BG0000000000000001',
        ) as $tx) {
            $transactions[] = $tx;
        }

        $this->assertCount(2, $transactions);
        $this->assertSame(1, $transactions[0]->entryId);
        $this->assertSame(2, $transactions[1]->entryId);
    }

    public function test_today_activities_map_the_feeds_own_fields(): void
    {
        $card = 'გადახდა - თარიღი: 02/02/2026 11:20:00; თანხა:GEL 50.00; საკომისიო: GEL 0.75; ბარათი: VISA, 400000***0000; კოდი: 000001; ტერმინალის ID: POS0TEST; დეპოზ:POS0TESTR02; SHOP;  ID:; მისამართი: სატესტო ქ. 1';
        $this->fakeTokenAndEndpoint(
            'api-test.businessonline.ge/api/documents/v2/todayactivities/GE00BG0000000000000001/GEL',
            Http::response(['Records' => [
                ['Id' => 900000000001, 'DocKey' => 800000000001, 'DocNo' => '700000000001', 'PostDate' => '2026-10-16T00:00:00', 'ValueDate' => '0001-01-01T00:00:00',
                    'EntryType' => 'TRN', 'EntryComment' => $card, 'EntryCommentEn' => $card, 'Nomination' => $card, 'Credit' => 49.25, 'Debit' => 0, 'Amount' => 49.25, 'AmountBase' => 49.25,
                    'PayerName' => 'შპს მაღაზია', 'PayerInn' => '405000000', 'Sender' => ['Name' => null, 'Inn' => null, 'AccountNumber' => null],
                    'Beneficiary' => ['Name' => 'შპს მაღაზია', 'Inn' => '405000000', 'AccountNumber' => 'GE00BG0000000000000001GEL', 'BankCode' => 'BAGAGE22']],
                ['Id' => 2, 'DocKey' => 3, 'DocNo' => '4', 'PostDate' => '2026-10-16T00:00:00', 'ValueDate' => '2026-10-16T00:00:00', 'EntryType' => 'PMD',
                    'Nomination' => 'თანხის გადარიცხვა', 'Credit' => 81, 'Debit' => 0, 'Amount' => 81, 'AmountBase' => 81],
                ['Id' => 5, 'EntryType' => 'TRN', 'Nomination' => $card, 'Credit' => 0, 'Debit' => 12.5, 'Amount' => -12.5],
            ]]),
        );

        /** @var BogClient $client */
        $client = $this->app->make(BogClient::class);
        $activities = $client->bonline()->todayActivities()->get('GE00BG0000000000000001', 'GEL');

        $this->assertCount(3, $activities);
        $this->assertInstanceOf(TodayActivityDto::class, $activities[0]);
        $this->assertSame(900000000001, $activities[0]->id);
        $this->assertSame(49.25, $activities[0]->credit);
        $this->assertSame('2026-10-16T00:00:00', $activities[0]->postDate);
        $this->assertNull($activities[0]->valueDate);
        $this->assertSame('TRN', $activities[0]->entryType);
        $this->assertSame('GE00BG0000000000000001GEL', $activities[0]->beneficiary['AccountNumber']);
        $this->assertTrue($activities[0]->isCredit());
        $payment = $activities[0]->cardPayment();
        $this->assertNotNull($payment);
        $this->assertSame(50.00, $payment->amount);
        $this->assertSame(49.25, $payment->netAmount());
        $this->assertSame('2026-02-02 11:20:00', $payment->purchasedAt->format('Y-m-d H:i:s'));
        $this->assertSame('2026-10-16T00:00:00', $activities[1]->valueDate);
        $this->assertNull($activities[1]->cardPayment());
        $this->assertFalse($activities[2]->isCredit());
        $this->assertNull($activities[2]->cardPayment());
        $this->assertSame(900000000001, $activities[0]->toArray()['Id']);
    }

    public function test_today_activities_accept_a_bare_list(): void
    {
        $this->fakeTokenAndEndpoint(
            'api-test.businessonline.ge/api/documents/v2/todayactivities/GE00BG0000000000000001/GEL',
            Http::response([['Id' => 9, 'Credit' => 5, 'Nomination' => 'x']]),
        );

        /** @var BogClient $client */
        $client = $this->app->make(BogClient::class);

        $this->assertSame(9, $client->bonline()->todayActivities()->get('GE00BG0000000000000001', 'GEL')[0]->id);
    }

    public function test_statement_stream_pages_until_total_count_not_page_count(): void
    {
        $base = 'api-test.businessonline.ge/api/statement/v2/GE00BG0000000000000001/GEL/';
        Http::fake([
            'account-test.bog.ge/*' => Http::response(['access_token' => 'bonline-token', 'expires_in' => 3600, 'token_type' => 'Bearer']),
            $base.'2025-01-01/2025-12-31' => Http::response(['Id' => 1000000000000001, 'Count' => 2, 'TotalCount' => 5, 'Records' => [
                $this->makeTxFields(['EntryId' => 1]), $this->makeTxFields(['EntryId' => 2]),
            ]]),
            $base.'1000000000000001/2' => Http::response(['Id' => 1000000000000002, 'Count' => 2, 'TotalCount' => 5, 'Records' => [
                $this->makeTxFields(['EntryId' => 3]), $this->makeTxFields(['EntryId' => 4]),
            ]]),
            $base.'1000000000000001/3' => Http::response(['Id' => 1000000000000002, 'Count' => 1, 'TotalCount' => 5, 'Records' => [
                $this->makeTxFields(['EntryId' => 5]),
            ]]),
            $base.'*' => Http::response(['Count' => 0, 'TotalCount' => 5, 'Records' => []]),
        ]);

        /** @var BogClient $client */
        $client = $this->app->make(BogClient::class);
        $ids = array_map(fn (TransactionDto $t) => $t->entryId, iterator_to_array($client->bonline()->statement()->stream(
            new \DateTimeImmutable('2025-01-01'), new \DateTimeImmutable('2025-12-31'), 'GEL', 'GE00BG0000000000000001',
        ), false));

        $this->assertSame([1, 2, 3, 4, 5], $ids);
        Http::assertNotSent(fn ($r) => str_contains($r->url(), '/1000000000000001/4'));
    }

    public function test_statement_stream_stops_on_an_empty_page_even_if_total_count_is_higher(): void
    {
        $base = 'api-test.businessonline.ge/api/statement/v2/GE00BG0000000000000001/GEL/';
        Http::fake([
            'account-test.bog.ge/*' => Http::response(['access_token' => 'bonline-token', 'expires_in' => 3600, 'token_type' => 'Bearer']),
            $base.'2025-01-01/2025-01-31' => Http::response(['Id' => 77, 'Count' => 1, 'TotalCount' => 10, 'Records' => [$this->makeTxFields(['EntryId' => 1])]]),
            $base.'77/2' => Http::response(['Id' => 77, 'Count' => 0, 'TotalCount' => 10, 'Records' => []]),
            $base.'*' => Http::response(['Records' => [$this->makeTxFields(['EntryId' => 99])]]),
        ]);

        /** @var BogClient $client */
        $client = $this->app->make(BogClient::class);
        $all = iterator_to_array($client->bonline()->statement()->stream(new \DateTimeImmutable('2025-01-01'), new \DateTimeImmutable('2025-01-31'), 'GEL', 'GE00BG0000000000000001'), false);

        $this->assertCount(1, $all);
        Http::assertNotSent(fn ($r) => str_contains($r->url(), '/77/3'));
    }

    public function test_statement_stream_single_page_makes_no_page_requests(): void
    {
        $base = 'api-test.businessonline.ge/api/statement/v2/GE00BG0000000000000001/GEL/';
        Http::fake([
            'account-test.bog.ge/*' => Http::response(['access_token' => 'bonline-token', 'expires_in' => 3600, 'token_type' => 'Bearer']),
            $base.'2025-01-01/2025-01-31' => Http::response(['Id' => 5, 'Count' => 2, 'TotalCount' => 2, 'Records' => [$this->makeTxFields(['EntryId' => 1]), $this->makeTxFields(['EntryId' => 2])]]),
            $base.'*' => Http::response(['Records' => [$this->makeTxFields(['EntryId' => 99])]]),
        ]);

        /** @var BogClient $client */
        $client = $this->app->make(BogClient::class);
        $all = iterator_to_array($client->bonline()->statement()->stream(new \DateTimeImmutable('2025-01-01'), new \DateTimeImmutable('2025-01-31'), 'GEL', 'GE00BG0000000000000001'), false);

        $this->assertCount(2, $all);
        Http::assertNotSent(fn ($r) => str_contains($r->url(), '/5/2'));
    }

    public function test_statement_stream_falls_back_to_count_without_total_count(): void
    {
        $base = 'api-test.businessonline.ge/api/statement/v2/GE00BG0000000000000001/GEL/';
        Http::fake([
            'account-test.bog.ge/*' => Http::response(['access_token' => 'bonline-token', 'expires_in' => 3600, 'token_type' => 'Bearer']),
            $base.'2025-01-01/2025-01-31' => Http::response(['Id' => 6, 'Count' => 2, 'Records' => [$this->makeTxFields(['EntryId' => 1])]]),
            $base.'6/2' => Http::response([$this->makeTxFields(['EntryId' => 2])]),
        ]);

        /** @var BogClient $client */
        $client = $this->app->make(BogClient::class);
        $all = iterator_to_array($client->bonline()->statement()->stream(new \DateTimeImmutable('2025-01-01'), new \DateTimeImmutable('2025-01-31'), 'GEL', 'GE00BG0000000000000001'), false);

        $this->assertSame([1, 2], array_map(fn (TransactionDto $t) => $t->entryId, $all));
    }

    public function test_statement_page_reads_the_records_envelope(): void
    {
        $this->fakeTokenAndEndpoint(
            'api-test.businessonline.ge/api/statement/v2/GE00BG0000000000000001/GEL/12345/2',
            Http::response(['Id' => 12346, 'Count' => 2, 'TotalCount' => 1002, 'Records' => [
                $this->makeTxFields(['EntryId' => 1001]), $this->makeTxFields(['EntryId' => 1002]),
            ]]),
        );

        /** @var BogClient $client */
        $client = $this->app->make(BogClient::class);
        $page = $client->bonline()->statement()->page('GE00BG0000000000000001', 'GEL', 12345, 2);

        $this->assertSame([1001, 1002], array_map(fn (TransactionDto $t) => $t->entryId, $page));
    }

    /**
     * The sample of the bank's page, https://api.bog.ge/docs/en/bonline/statement/summary, value for value. The
     * sample prints one timestamp for all its dates and the same day twice; here each date is a day after the last
     * and the second day carries on the numbers, so that no two fields hold the same value.
     *
     * @return array<string, mixed>
     */
    private function documentedSummary(): array
    {
        return [
            'GlobalSummary' => [
                'AccountNumber' => 'sample string 1',
                'Currency' => 'sample string 2',
                'StartDate' => '2021-06-21T10:43:17.358503+04:00',
                'EndDate' => '2021-06-22T10:43:17.358503+04:00',
                'PeriodStartDate' => '2021-06-23T10:43:17.358503+04:00',
                'PeriodEndDate' => '2021-06-24T10:43:17.358503+04:00',
                'InAmount' => 7.0,
                'InAmountBase' => 8.0,
                'InRate' => 9.0,
                'OutAmount' => 10.0,
                'OutAmountBase' => 11.0,
                'OutRate' => 12.0,
                'CreditSum' => 13.0,
                'DebitSum' => 14.0,
            ],
            'DailySummaries' => [
                ['Balance' => 1.0, 'BalanceBase' => 2.0, 'CreditSum' => 3.0, 'DebitSum' => 4.0, 'Rate' => 5.0, 'EntryCount' => 6, 'Date' => '2021-06-25T10:43:17.358503+04:00'],
                ['Balance' => 15.0, 'BalanceBase' => 16.0, 'CreditSum' => 17.0, 'DebitSum' => 18.0, 'Rate' => 19.0, 'EntryCount' => 20, 'Date' => '2021-06-26T10:43:17.358503+04:00'],
            ],
        ];
    }

    public function test_the_summary_fixture_holds_a_different_value_in_every_field(): void
    {
        $values = [];
        $summary = $this->documentedSummary();
        array_walk_recursive($summary, function (mixed $value) use (&$values): void {
            $values[] = is_string($value) ? $value : (float) $value;
        });

        $this->assertCount(28, $values);
        $this->assertSame($values, array_values(array_unique($values, SORT_REGULAR)));
    }

    public function test_summary(): void
    {
        $this->fakeTokenAndEndpoint(
            'api-test.businessonline.ge/api/statement/summary/GE00BG0000000000000001/GEL/12345',
            Http::response($this->documentedSummary()),
        );

        /** @var BogClient $client */
        $client = $this->app->make(BogClient::class);
        $summary = $client->bonline()->summary()->get('GE00BG0000000000000001', 'GEL', 12345);

        $this->assertInstanceOf(StatementSummaryDto::class, $summary);
        $this->assertSame('sample string 1', $summary->globalSummary->accountNumber);
        $this->assertSame('sample string 2', $summary->globalSummary->currency);
        $this->assertSame('2021-06-21T10:43:17.358503+04:00', $summary->globalSummary->startDate);
        $this->assertSame('2021-06-22T10:43:17.358503+04:00', $summary->globalSummary->endDate);
        $this->assertSame('2021-06-23T10:43:17.358503+04:00', $summary->globalSummary->periodStartDate);
        $this->assertSame('2021-06-24T10:43:17.358503+04:00', $summary->globalSummary->periodEndDate);
        $this->assertSame(7.0, $summary->globalSummary->inAmount);
        $this->assertSame(8.0, $summary->globalSummary->inAmountBase);
        $this->assertSame(9.0, $summary->globalSummary->inRate);
        $this->assertSame(10.0, $summary->globalSummary->outAmount);
        $this->assertSame(11.0, $summary->globalSummary->outAmountBase);
        $this->assertSame(12.0, $summary->globalSummary->outRate);
        $this->assertSame(13.0, $summary->globalSummary->creditSum);
        $this->assertSame(14.0, $summary->globalSummary->debitSum);
        $this->assertCount(2, $summary->dailySummaries);
        $this->assertSame(1.0, $summary->dailySummaries[0]->balance);
        $this->assertSame(2.0, $summary->dailySummaries[0]->balanceBase);
        $this->assertSame(3.0, $summary->dailySummaries[0]->creditSum);
        $this->assertSame(4.0, $summary->dailySummaries[0]->debitSum);
        $this->assertSame(5.0, $summary->dailySummaries[0]->rate);
        $this->assertSame(6, $summary->dailySummaries[0]->entryCount);
        $this->assertSame('2021-06-25T10:43:17.358503+04:00', $summary->dailySummaries[0]->date);
        $this->assertSame(15.0, $summary->dailySummaries[1]->balance);
        $this->assertSame(16.0, $summary->dailySummaries[1]->balanceBase);
        $this->assertSame(17.0, $summary->dailySummaries[1]->creditSum);
        $this->assertSame(18.0, $summary->dailySummaries[1]->debitSum);
        $this->assertSame(19.0, $summary->dailySummaries[1]->rate);
        $this->assertSame(20, $summary->dailySummaries[1]->entryCount);
        $this->assertSame('2021-06-26T10:43:17.358503+04:00', $summary->dailySummaries[1]->date);
        $this->assertSame($this->documentedSummary(), $summary->toArray());

        Http::assertSent(fn ($r) => $r->method() === 'GET'
            && $r->url() === 'https://api-test.businessonline.ge/api/statement/summary/GE00BG0000000000000001/GEL/12345');
    }

    public function test_summary_for_period_asks_the_documented_address_and_reads_the_camel_case_of_its_sample(): void
    {
        $camel = ['globalSummary' => [], 'dailySummaries' => []];
        foreach ($this->documentedSummary()['GlobalSummary'] as $key => $value) {
            $camel['globalSummary'][lcfirst($key)] = $value;
        }
        foreach ($this->documentedSummary()['DailySummaries'] as $day) {
            $camel['dailySummaries'][] = array_combine(array_map('lcfirst', array_keys($day)), $day);
        }
        $this->fakeTokenAndEndpoint('api-test.businessonline.ge/api/*', Http::response($camel));

        /** @var BogClient $client */
        $client = $this->app->make(BogClient::class);
        $summary = $client->bonline()->summary()->forPeriod('GE00BG0000000000000001', 'GEL', '2025-01-01', '2025-01-31');

        $this->assertEquals(StatementSummaryDto::fromArray($this->documentedSummary()), $summary);
        $this->assertSame($this->documentedSummary(), $summary->toArray());
        // GET api/v2/statement/summary/{accountNumber}/{currency}/{startDate}/{endDate}, as the bank's page prints it
        $asked = Http::recorded(fn ($r) => str_contains($r->url(), 'businessonline'))->map(fn ($pair) => $pair[0]->method().' '.$pair[0]->url())->values()->all();
        $this->assertSame(['GET https://api-test.businessonline.ge/api/v2/statement/summary/GE00BG0000000000000001/GEL/2025-01-01/2025-01-31'], $asked);
    }

    public function test_a_summary_day_that_is_not_an_object_is_skipped(): void
    {
        $days = $this->documentedSummary()['DailySummaries'];
        $summary = StatementSummaryDto::fromArray(['DailySummaries' => [$days[0], 'not a day', null, 5, $days[1]]]);

        $this->assertCount(2, $summary->dailySummaries);
        $this->assertSame([0, 1], array_keys($summary->dailySummaries));
        $this->assertSame(6, $summary->dailySummaries[0]->entryCount);
        $this->assertSame(20, $summary->dailySummaries[1]->entryCount);

        $this->assertSame([], StatementSummaryDto::fromArray(['DailySummaries' => 'none'])->dailySummaries);
    }

    public function test_a_summary_with_nothing_in_it_has_no_invented_numbers(): void
    {
        $summary = StatementSummaryDto::fromArray([]);

        $this->assertSame('', $summary->globalSummary->accountNumber);
        $this->assertNull($summary->globalSummary->inAmount);
        $this->assertNull($summary->globalSummary->startDate);
        $this->assertSame([], $summary->dailySummaries);
    }

    public function test_rate_details_as_the_bank_documents_them(): void
    {
        $this->fakeTokenAndEndpoint(
            'api-test.businessonline.ge/api/v2/rates/USD',
            Http::response(['nbgRate' => 2.7000, 'standardBuyRate' => 2.6500, 'standardSellRate' => 2.7500, 'digitalBuyRate' => 2.6600, 'digitalSellRate' => 2.7400]),
        );

        /** @var BogClient $client */
        $client = $this->app->make(BogClient::class);
        $rates = $client->bonline()->currencyRates()->details('USD');

        $this->assertInstanceOf(RateDetailsDto::class, $rates);
        $this->assertSame('USD', $rates->currency);
        $this->assertSame(2.70, $rates->nbgRate);
        $this->assertSame(2.65, $rates->standardBuyRate);
        $this->assertSame(2.75, $rates->standardSellRate);
        $this->assertSame(2.66, $rates->digitalBuyRate);
        $this->assertSame(2.74, $rates->digitalSellRate);
        $this->assertSame(
            ['currency' => 'USD', 'nbgRate' => 2.70, 'standardBuyRate' => 2.65, 'standardSellRate' => 2.75, 'digitalBuyRate' => 2.66, 'digitalSellRate' => 2.74],
            $rates->toArray(),
        );
        $this->assertEquals($rates, RateDetailsDto::fromArray(['NbgRate' => 2.70, 'StandardBuyRate' => 2.65, 'StandardSellRate' => 2.75, 'DigitalBuyRate' => 2.66, 'DigitalSellRate' => 2.74], 'USD'));
        $this->assertNull(RateDetailsDto::fromArray([], 'USD')->nbgRate);
        // what toArray() gave reads back, the currency with it
        $this->assertEquals($rates, RateDetailsDto::fromArray($rates->toArray()));
        $this->assertSame('USD', RateDetailsDto::fromArray(['Currency' => 'EUR'], 'USD')->currency);
        $this->assertSame('', RateDetailsDto::fromArray([])->currency);

        Http::assertSent(fn ($r) => $r->method() === 'GET' && $r->url() === 'https://api-test.businessonline.ge/api/v2/rates/USD');
    }

    public function test_cross_rate_v2_as_the_bank_documents_it(): void
    {
        $this->fakeTokenAndEndpoint(
            'api-test.businessonline.ge/api/v2/crossrates/USD/EUR',
            Http::response(['rate' => 0.9200, 'baseCcy' => 'USD']),
        );

        /** @var BogClient $client */
        $client = $this->app->make(BogClient::class);
        $rate = $client->bonline()->currencyRates()->crossRateV2('USD', 'EUR');

        $this->assertInstanceOf(CrossRateDto::class, $rate);
        $this->assertSame(0.92, $rate->rate);
        $this->assertSame('USD', $rate->baseCcy);
        $this->assertSame(['rate' => 0.92, 'baseCcy' => 'USD'], $rate->toArray());
        $this->assertEquals($rate, CrossRateDto::fromArray(['Rate' => 0.92, 'BaseCcy' => 'USD']));

        // an answer without a rate has no rate, not a rate of nought
        $empty = CrossRateDto::fromArray([]);
        $this->assertNull($empty->rate);
        $this->assertNull($empty->baseCcy);
        $this->assertSame(['rate' => null, 'baseCcy' => null], $empty->toArray());
        $this->assertSame(0.0, CrossRateDto::fromArray(['rate' => 0])->rate);

        Http::assertSent(fn ($r) => $r->method() === 'GET' && $r->url() === 'https://api-test.businessonline.ge/api/v2/crossrates/USD/EUR');
    }

    public function test_statement_with_revaluation_asks_the_documented_address(): void
    {
        $this->fakeTokenAndEndpoint(
            'api-test.businessonline.ge/api/v2/statement/*',
            Http::response(['id' => 77, 'count' => 1, 'totalCount' => 1, 'records' => [
                ['entryId' => 5, 'entryAmountCredit' => 12.5, 'senderDetails' => ['name' => 'Sender']],
            ]]),
        );

        /** @var BogClient $client */
        $client = $this->app->make(BogClient::class);
        $statement = $client->bonline()->statement();
        $from = new \DateTimeImmutable('2025-01-01');
        $to = new \DateTimeImmutable('2025-01-31');

        $page = $statement->withRevaluation($from, $to, 'GEL', 'GE00BG0000000000000001');
        $statement->withRevaluation($from, $to, 'GEL', 'GE00BG0000000000000001', includeToday: true, orderByDate: true, take: 50, revaluation: false);

        $this->assertSame('77', $page->id);
        $this->assertSame(1, $page->totalCount);
        $this->assertSame(5, $page->records[0]->entryId);
        $this->assertSame('Sender', $page->records[0]->senderName());

        $base = 'https://api-test.businessonline.ge/api/v2/statement/GE00BG0000000000000001/GEL/2025-01-01/2025-01-31';
        $asked = Http::recorded(fn ($r) => str_contains($r->url(), '/v2/statement/'))->map(fn ($pair) => $pair[0]->method().' '.$pair[0]->url())->values()->all();
        $this->assertSame([
            'GET '.$base.'/false/false?revaluation=true',
            'GET '.$base.'/true/true?take=50&revaluation=false',
        ], $asked);
        // the reads production depends on keep the address they always had
        Http::assertNotSent(fn ($r) => str_contains($r->url(), '/statement/v2/'));
    }

    public function test_balance(): void
    {
        $this->fakeTokenAndEndpoint(
            'api-test.businessonline.ge/api/accounts/GE00BG0000000000000001/GEL',
            Http::response(['AccountKey' => 12345678901, 'AvailableBalance' => 1000.00, 'CurrentBalance' => 1000.00, 'StatementBalance' => null]),
        );

        /** @var BogClient $client */
        $client = $this->app->make(BogClient::class);
        $balance = $client->bonline()->balance()->get('GE00BG0000000000000001', 'GEL');

        $this->assertInstanceOf(BalanceDto::class, $balance);
        $this->assertSame('GE00BG0000000000000001', $balance->accountNumber);
        $this->assertSame('GEL', $balance->currency);
        $this->assertSame(1000.00, $balance->availableBalance);
        $this->assertSame(1000.00, $balance->currentBalance);
        $this->assertSame(0.0, $balance->blockedAmount);
        $this->assertSame(12345678901, $balance->accountKey);
        $this->assertNull($balance->statementBalance);

        Http::assertSent(fn ($r) => $r->url() === 'https://api-test.businessonline.ge/api/accounts/GE00BG0000000000000001/GEL');
    }

    public function test_balance_derives_the_blocked_amount_and_passes_the_statement_flag_as_query(): void
    {
        $this->fakeTokenAndEndpoint(
            'api-test.businessonline.ge/api/accounts/GE00BG0000000000000001/USD*',
            Http::response(['AccountKey' => 7, 'AvailableBalance' => 900.0, 'CurrentBalance' => 1000.0, 'StatementBalance' => 950.5]),
        );

        /** @var BogClient $client */
        $client = $this->app->make(BogClient::class);
        $balance = $client->bonline()->balance()->get('GE00BG0000000000000001', 'USD', initStatementBalance: true);

        $this->assertSame(100.0, $balance->blockedAmount);
        $this->assertSame(950.5, $balance->statementBalance);
        $this->assertSame('USD', $balance->currency);
        Http::assertSent(fn ($r) => $r->url() === 'https://api-test.businessonline.ge/api/accounts/GE00BG0000000000000001/USD?initStatementBalance=true');
        Http::assertNotSent(fn ($r) => str_ends_with(parse_url($r->url(), PHP_URL_PATH) ?? '', '/1') || str_ends_with(parse_url($r->url(), PHP_URL_PATH) ?? '', '/0'));
    }

    public function test_check_inn(): void
    {
        $this->fakeTokenAndEndpoint(
            'api-test.businessonline.ge/api/accounts/checkInn',
            Http::response(['Name' => 'Test Company', 'Inn' => '123456789']),
        );

        /** @var BogClient $client */
        $client = $this->app->make(BogClient::class);
        $result = $client->bonline()->accounts()->checkInn('123456789');

        $this->assertIsArray($result);
        $this->assertSame('Test Company', $result['Name']);
    }

    public function test_currency_rates_commercial(): void
    {
        $this->fakeTokenAndEndpoint(
            'api-test.businessonline.ge/api/rates/commercial/USD',
            Http::response(['Buy' => 2.65, 'Sell' => 2.72]),
        );

        /** @var BogClient $client */
        $client = $this->app->make(BogClient::class);
        $rate = $client->bonline()->currencyRates()->commercial('USD');

        $this->assertInstanceOf(CurrencyRateDto::class, $rate);
        $this->assertSame('USD', $rate->currency);
        $this->assertSame(2.65, $rate->buy);
        $this->assertSame(2.72, $rate->sell);
    }

    public function test_currency_rates_list(): void
    {
        Http::fake([
            'account-test.bog.ge/*' => Http::response([
                'access_token' => 'bonline-token',
                'expires_in' => 3600,
                'token_type' => 'Bearer',
            ]),
            'api-test.businessonline.ge/api/rates/commercial/USD' => Http::response(['Buy' => 2.65, 'Sell' => 2.72]),
            'api-test.businessonline.ge/api/rates/commercial/EUR' => Http::response(['Buy' => 2.88, 'Sell' => 2.96]),
            'api-test.businessonline.ge/api/rates/commercial/GBP' => Http::response(['Buy' => 3.30, 'Sell' => 3.40]),
        ]);

        /** @var BogClient $client */
        $client = $this->app->make(BogClient::class);
        $rates = $client->bonline()->currencyRates()->list();

        $this->assertCount(3, $rates);
        $this->assertInstanceOf(CurrencyRateDto::class, $rates[0]);
        $this->assertSame(2.65, $rates[0]->buy);
        $this->assertSame(2.88, $rates[1]->buy);
        $this->assertSame(3.30, $rates[2]->buy);
    }

    public function test_currency_rates_cross_rate(): void
    {
        $this->fakeTokenAndEndpoint(
            'api-test.businessonline.ge/api/rates/commercial/USD/EUR',
            Http::response('1.199474'),
        );

        /** @var BogClient $client */
        $client = $this->app->make(BogClient::class);
        $rate = $client->bonline()->currencyRates()->crossRate('USD', 'EUR');

        $this->assertSame(1.199474, $rate);
    }

    public function test_currency_rates_nbg(): void
    {
        $this->fakeTokenAndEndpoint(
            'api-test.businessonline.ge/api/rates/nbg/USD',
            Http::response('2.6938'),
        );

        /** @var BogClient $client */
        $client = $this->app->make(BogClient::class);
        $rate = $client->bonline()->currencyRates()->nbg('USD');

        $this->assertSame(2.6938, $rate);
    }

    public function test_requisites(): void
    {
        $this->fakeTokenAndEndpoint(
            'api-test.businessonline.ge/api/requisites/GE00BG0000000000000001/GEL',
            Http::response([
                'BankName' => 'Bank of Georgia',
                'SwiftCode' => 'BAGAGE22',
                'BranchCode' => '001',
                'IBAN' => 'GE00BG0000000000000001',
            ]),
        );

        /** @var BogClient $client */
        $client = $this->app->make(BogClient::class);
        $requisites = $client->bonline()->requisites()->get('GE00BG0000000000000001', 'GEL');

        $this->assertIsArray($requisites);
        $this->assertSame('Bank of Georgia', $requisites['BankName']);
        $this->assertSame('BAGAGE22', $requisites['SwiftCode']);
    }

    public function test_where_both_cases_of_a_key_are_present_every_read_takes_the_same_one(): void
    {
        // PascalCase wins when it holds a value
        $this->assertSame('Pascal', Keys::pick(['Name' => 'Pascal', 'name' => 'camel'], 'Name'));
        $this->assertSame(['Name' => 'Pascal'], Keys::pascal(['Name' => 'Pascal', 'name' => 'camel']));
        $this->assertSame(['Name' => 'Pascal'], Keys::pascal(['name' => 'camel', 'Name' => 'Pascal']));
        $this->assertSame(['Name' => ''], Keys::pascal(['Name' => '', 'name' => 'camel']));

        // a null PascalCase value gives way to the camelCase one, in pick() and in pascal() alike
        $this->assertSame('camel', Keys::pick(['Name' => null, 'name' => 'camel'], 'Name'));
        $this->assertSame(['Name' => 'camel', 'Inn' => '1'], Keys::pascal(['Name' => null, 'Inn' => '1', 'name' => 'camel']));
        $this->assertSame(['Name' => 'camel', 'Inn' => '1'], Keys::pascal(['name' => 'camel', 'Inn' => '1', 'Name' => null]));
        $this->assertSame(['Name' => null], Keys::pascal(['Name' => null, 'name' => null]));
        $this->assertSame(['Name' => null], Keys::pascal(['Name' => null]));
        $this->assertSame([0 => 'a', 'Name' => 'x'], Keys::pascal([0 => 'a', 'name' => 'x']));

        // an envelope with both Records and records
        $page = StatementPageDto::fromArray(['Id' => 1, 'Records' => [$this->makeTxFields(['EntryId' => 1])], 'records' => [$this->makeTxFields(['EntryId' => 2])]]);
        $this->assertSame([1], array_map(fn (TransactionDto $t) => $t->entryId, $page->records));
        $page = StatementPageDto::fromArray(['Id' => 1, 'Records' => null, 'records' => [$this->makeTxFields(['EntryId' => 2])]]);
        $this->assertSame([2], array_map(fn (TransactionDto $t) => $t->entryId, $page->records));

        // a nested Name and name: the property, the name read from it and toArray() agree
        $transaction = TransactionDto::fromArray($this->makeTxFields(['SenderDetails' => ['Name' => null, 'name' => 'camel sender', 'Inn' => '111']]));
        $this->assertSame(['Name' => 'camel sender', 'Inn' => '111'], $transaction->senderDetails);
        $this->assertSame('camel sender', $transaction->senderName());

        $activity = TodayActivityDto::fromArray(['Id' => 7, 'Nomination' => null, 'nomination' => 'camel nomination', 'Sender' => ['Name' => null, 'name' => 'camel sender']]);
        $this->assertSame('camel nomination', $activity->nomination);
        $this->assertSame('camel nomination', $activity->toArray()['Nomination']);
        $this->assertSame(['Name' => 'camel sender'], $activity->sender);
        $this->assertSame(['Name' => 'camel sender'], $activity->toArray()['Sender']);
        $this->assertArrayNotHasKey('nomination', $activity->toArray());
    }
}
