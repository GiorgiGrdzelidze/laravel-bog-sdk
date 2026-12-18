<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\BogSdk\Bonline\Endpoints;

use GiorgiGrdzelidze\BogSdk\Http\HttpClient;

/**
 * Bonline accounts endpoint for INN verification.
 *
 * accounts/checkInn is not in the bank's documentation: neither the request nor the answer can be checked against it.
 */
final class AccountsEndpoint
{
    public function __construct(
        private readonly HttpClient $http,
        private readonly string $baseUrl,
        private readonly string $domain = 'bonline',
    ) {}

    /**
     * Check an INN (identification/tax number) against BOG records. Not a documented operation of the bank.
     *
     * @return array<string, mixed>
     */
    public function checkInn(string $inn): array
    {
        return $this->http->post($this->domain, $this->baseUrl.'/accounts/checkInn', [
            'Inn' => $inn,
        ]);
    }
}
