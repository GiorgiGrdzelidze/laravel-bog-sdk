<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\BogSdk\Bonline\Endpoints;

use GiorgiGrdzelidze\BogSdk\Http\HttpClient;

/**
 * Bonline endpoint for bank requisites (SWIFT/BIC details).
 *
 * requisites/{account}/{currency} is not in the bank's documentation: neither the request nor the answer can be
 * checked against it.
 */
final class RequisitesEndpoint
{
    public function __construct(
        private readonly HttpClient $http,
        private readonly string $baseUrl,
        private readonly string $domain = 'bonline',
    ) {}

    /**
     * Get bank requisites/SWIFT details for an account. Not a documented operation of the bank.
     *
     * @param  string  $accountNumber  IBAN account number.
     * @param  string  $currency  ISO 4217 currency code.
     * @return array<string, mixed>
     */
    public function get(string $accountNumber, string $currency): array
    {
        return $this->http->get(
            $this->domain,
            $this->baseUrl.'/requisites/'.urlencode($accountNumber).'/'.urlencode($currency),
        );
    }
}
