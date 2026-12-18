<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\BogSdk\Bonline\Endpoints;

use DateTimeInterface;
use Generator;
use GiorgiGrdzelidze\BogSdk\Bonline\Dto\StatementPageDto;
use GiorgiGrdzelidze\BogSdk\Bonline\Dto\TransactionDto;
use GiorgiGrdzelidze\BogSdk\Bonline\Support\Keys;
use GiorgiGrdzelidze\BogSdk\Http\HttpClient;

/**
 * Bonline endpoint for account statements (v2 API).
 *
 * Max 1000 transactions per request. Use page() for additional records.
 * Pages must be fetched sequentially — skipping is not allowed.
 */
final class StatementEndpoint
{
    public function __construct(
        private readonly HttpClient $http,
        private readonly string $baseUrl,
        private readonly string $domain = 'bonline',
    ) {}

    /**
     * Generate a statement for a date range (first page, up to 1000 records).
     *
     * @param  DateTimeInterface  $from  Period start date.
     * @param  DateTimeInterface  $to  Period end date.
     * @param  string  $currency  ISO 4217 currency code.
     * @param  string  $accountNumber  IBAN account number.
     */
    public function forPeriod(
        DateTimeInterface $from,
        DateTimeInterface $to,
        string $currency,
        string $accountNumber,
    ): StatementPageDto {
        $url = $this->baseUrl.'/statement/v2/'
            .urlencode($accountNumber).'/'
            .urlencode($currency).'/'
            .$from->format('Y-m-d').'/'
            .$to->format('Y-m-d');

        $data = $this->http->get($this->domain, $url);

        return StatementPageDto::fromArray($data);
    }

    /**
     * Generate a statement that can include revaluation records and today's operations (first page, up to 1000
     * records): GET api/v2/statement/{accountNumber}/{currency}/{startDate}/{endDate}/{includeToday}/{orderByDate}.
     *
     * Written from the bank's documentation (https://api.bog.ge/docs/en/bonline/statement/statementV2Revaluation)
     * and run once against the live bank on 2026-12-18: it answered with the keys of the documentation's sample,
     * but a take of 2 came back with every record of the period. The bank calls the two path flags optional
     * without saying how to leave them out, so both are always sent. Whether page() reads further pages of a
     * statement generated here is not checked. Limited to one request a minute for an account and currency.
     *
     * @param  DateTimeInterface  $from  Period start date.
     * @param  DateTimeInterface  $to  Period end date.
     * @param  string  $currency  ISO 4217 currency code.
     * @param  string  $accountNumber  IBAN account number.
     * @param  bool  $includeToday  Include today's operations.
     * @param  bool  $orderByDate  Order the records by date.
     * @param  int|null  $take  Documented as a records limit, which the live bank did not apply; not sent when null.
     * @param  bool  $revaluation  Show revaluation records.
     */
    public function withRevaluation(
        DateTimeInterface $from,
        DateTimeInterface $to,
        string $currency,
        string $accountNumber,
        bool $includeToday = false,
        bool $orderByDate = false,
        ?int $take = null,
        bool $revaluation = true,
    ): StatementPageDto {
        $url = $this->baseUrl.'/v2/statement/'
            .urlencode($accountNumber).'/'
            .urlencode($currency).'/'
            .$from->format('Y-m-d').'/'
            .$to->format('Y-m-d').'/'
            .($includeToday ? 'true' : 'false').'/'
            .($orderByDate ? 'true' : 'false');

        $query = ['revaluation' => $revaluation ? 'true' : 'false'];
        if ($take !== null) {
            $query = ['take' => $take] + $query;
        }

        return StatementPageDto::fromArray($this->http->get($this->domain, $url, $query));
    }

    /**
     * Fetch a specific page from an already-generated statement.
     *
     * Pages must be fetched sequentially (no skipping). Bonline answers with the same
     * {Id, Count, TotalCount, Records} envelope as the first page; a bare list is accepted too.
     *
     * @param  string  $accountNumber  IBAN account number.
     * @param  string  $currency  ISO 4217 currency code.
     * @param  int  $statementId  The ID returned from the initial forPeriod() call.
     * @param  int  $pageNumber  Page number to fetch (sequential, starting from 2).
     * @return TransactionDto[]
     */
    public function page(
        string $accountNumber,
        string $currency,
        int $statementId,
        int $pageNumber,
    ): array {
        $url = $this->baseUrl.'/statement/v2/'
            .urlencode($accountNumber).'/'
            .urlencode($currency).'/'
            .$statementId.'/'
            .$pageNumber;

        $data = $this->http->get($this->domain, $url);
        $records = array_is_list($data) ? $data : (array) Keys::pick($data, 'Records', []);

        return array_map(
            static fn (array $record): TransactionDto => TransactionDto::fromArray($record),
            array_values(array_filter($records, 'is_array')),
        );
    }

    /**
     * Auto-paginating generator that yields individual TransactionDto objects.
     *
     * Fetches the first page, then loads subsequent pages sequentially until TotalCount
     * records have been yielded (Count is only the size of the current page, at most 1000).
     *
     * The bank documents one statement-by-period request a minute for an account and currency, and each call of
     * this method makes one. A call too soon is answered 429: the BogHttpException then carries the seconds to wait
     * in $retryAfter. The SDK does not wait or try again by itself.
     *
     * @param  DateTimeInterface  $from  Period start date.
     * @param  DateTimeInterface  $to  Period end date.
     * @param  string  $currency  ISO 4217 currency code.
     * @param  string  $accountNumber  IBAN account number.
     * @return Generator<int, TransactionDto>
     */
    public function stream(
        DateTimeInterface $from,
        DateTimeInterface $to,
        string $currency,
        string $accountNumber,
    ): Generator {
        $firstPage = $this->forPeriod($from, $to, $currency, $accountNumber);
        $total = $firstPage->totalCount > 0 ? $firstPage->totalCount : $firstPage->count;
        $yielded = 0;

        foreach ($firstPage->records as $record) {
            yield $record;
            $yielded++;
        }

        if ($firstPage->id === '') {
            return;
        }

        for ($pageNumber = 2; $yielded < $total; $pageNumber++) {
            $records = $this->page($accountNumber, $currency, (int) $firstPage->id, $pageNumber);

            if ($records === []) {
                break;
            }

            foreach ($records as $record) {
                yield $record;
                $yielded++;
            }
        }
    }
}
