<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\BogSdk\Bonline\Endpoints;

use GiorgiGrdzelidze\BogSdk\Bonline\Dto\StatementSummaryDto;
use GiorgiGrdzelidze\BogSdk\Http\HttpClient;

/**
 * Bonline endpoint for statement balance summaries.
 */
final class SummaryEndpoint
{
    public function __construct(
        private readonly HttpClient $http,
        private readonly string $baseUrl,
        private readonly string $domain = 'bonline',
    ) {}

    /**
     * Get global and daily balances for a statement (v1 - requires statementId).
     *
     * @param  string  $accountNumber  IBAN account number.
     * @param  string  $currency  ISO 4217 currency code.
     * @param  int  $statementId  The ID returned from the statement endpoint.
     */
    public function get(string $accountNumber, string $currency, int $statementId): StatementSummaryDto
    {
        $url = $this->baseUrl.'/statement/summary/'
            .urlencode($accountNumber).'/'
            .urlencode($currency).'/'
            .$statementId;

        return StatementSummaryDto::fromArray($this->http->get($this->domain, $url));
    }

    /**
     * Get statement summary for a date range (v2 - no statementId needed):
     * GET api/v2/statement/summary/{accountNumber}/{currency}/{startDate}/{endDate}.
     *
     * Written from the bank's documentation (https://api.bog.ge/docs/en/bonline/statement/summaryV2); the
     * live bank answered it with the keys of the documentation's sample on 2026-12-18. The bank documents one such
     * request a minute for an account and currency.
     *
     * @param  string  $accountNumber  IBAN account number.
     * @param  string  $currency  ISO 4217 currency code.
     * @param  string  $startDate  Start date (Y-m-d format).
     * @param  string  $endDate  End date (Y-m-d format).
     */
    public function forPeriod(string $accountNumber, string $currency, string $startDate, string $endDate): StatementSummaryDto
    {
        $url = $this->baseUrl.'/v2/statement/summary/'
            .urlencode($accountNumber).'/'
            .urlencode($currency).'/'
            .urlencode($startDate).'/'
            .urlencode($endDate);

        return StatementSummaryDto::fromArray($this->http->get($this->domain, $url));
    }
}
