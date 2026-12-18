<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\BogSdk\Bonline\Endpoints;

use GiorgiGrdzelidze\BogSdk\Bonline\Dto\CrossRateDto;
use GiorgiGrdzelidze\BogSdk\Bonline\Dto\CurrencyRateDto;
use GiorgiGrdzelidze\BogSdk\Bonline\Dto\RateDetailsDto;
use GiorgiGrdzelidze\BogSdk\Http\HttpClient;

/**
 * Bonline endpoint for BOG commercial and NBG currency exchange rates.
 */
final class CurrencyRatesEndpoint
{
    private const DEFAULT_CURRENCIES = ['USD', 'EUR', 'GBP'];

    public function __construct(
        private readonly HttpClient $http,
        private readonly string $baseUrl,
        private readonly string $domain = 'bonline',
    ) {}

    /**
     * Get commercial exchange rates for common currencies.
     *
     * A convenience of the SDK, not an operation of the bank: the bank answers one currency at a time, so this
     * makes one commercial() request for each of USD, EUR, GBP (or a custom list) and returns them all.
     *
     * @param  string[]  $currencies  ISO 4217 codes to fetch (defaults to USD, EUR, GBP).
     * @return CurrencyRateDto[]
     */
    public function list(array $currencies = self::DEFAULT_CURRENCIES): array
    {
        return array_map(
            fn (string $currency): CurrencyRateDto => $this->commercial($currency),
            $currencies,
        );
    }

    /**
     * Get the BOG commercial exchange rate for a currency against GEL.
     *
     * @param  string  $currency  ISO 4217 currency code (e.g. USD, EUR).
     */
    public function commercial(string $currency): CurrencyRateDto
    {
        $data = $this->http->get(
            $this->domain,
            $this->baseUrl.'/rates/commercial/'.urlencode($currency),
        );

        return CurrencyRateDto::fromArray($data, $currency);
    }

    /**
     * Get the commercial cross-rate between two currencies.
     *
     * Returns a plain decimal rate (the API does not return JSON for this endpoint).
     *
     * @param  string  $sellCurrency  ISO 4217 code of the currency being sold.
     * @param  string  $buyCurrency  ISO 4217 code of the currency being bought.
     */
    public function crossRate(string $sellCurrency, string $buyCurrency): float
    {
        $body = $this->http->getRaw(
            $this->domain,
            $this->baseUrl.'/rates/commercial/'.urlencode($sellCurrency).'/'.urlencode($buyCurrency),
        );

        return (float) trim($body, " \t\n\r\0\x0B\"");
    }

    /**
     * Get every rate of a currency against the lari in one request: the National Bank's, the standard buy and sell,
     * and the digital-channel buy and sell. GET api/v2/rates/{currency}.
     *
     * Written from the bank's documentation (https://api.bog.ge/docs/en/bonline/rates/rate-details); the
     * live bank answered it as documented on 2026-12-18.
     *
     * @param  string  $currency  ISO 4217 currency code (e.g. USD, EUR).
     */
    public function details(string $currency): RateDetailsDto
    {
        $data = $this->http->get(
            $this->domain,
            $this->baseUrl.'/v2/rates/'.urlencode($currency),
        );

        return RateDetailsDto::fromArray($data, $currency);
    }

    /**
     * Get the digital-channel rate of the sell currency against the buy currency, with the base currency the rate
     * is expressed against. GET api/v2/crossrates/{sellCurrency}/{buyCurrency}.
     *
     * Written from the bank's documentation (https://api.bog.ge/docs/en/bonline/rates/cross-rates); the
     * live bank answered it as documented on 2026-12-18.
     *
     * @param  string  $sellCurrency  ISO 4217 code of the currency to sell.
     * @param  string  $buyCurrency  ISO 4217 code of the currency to buy.
     */
    public function crossRateV2(string $sellCurrency, string $buyCurrency): CrossRateDto
    {
        $data = $this->http->get(
            $this->domain,
            $this->baseUrl.'/v2/crossrates/'.urlencode($sellCurrency).'/'.urlencode($buyCurrency),
        );

        return CrossRateDto::fromArray($data);
    }

    /**
     * Get the National Bank of Georgia (NBG) official rate for a currency.
     *
     * Returns a plain decimal rate (the API does not return JSON for this endpoint).
     *
     * @param  string  $currency  ISO 4217 currency code (e.g. USD, EUR).
     */
    public function nbg(string $currency): float
    {
        $body = $this->http->getRaw(
            $this->domain,
            $this->baseUrl.'/rates/nbg/'.urlencode($currency),
        );

        return (float) trim($body, " \t\n\r\0\x0B\"");
    }

    /**
     * Get NBG rate history for a currency over a date range.
     *
     * @param  string  $currency  ISO 4217 currency code.
     * @param  string  $startDate  Start date (Y-m-d format).
     * @param  string  $endDate  End date (Y-m-d format).
     * @return array<string, mixed>
     */
    public function nbgHistory(string $currency, string $startDate, string $endDate): array
    {
        return $this->http->get(
            $this->domain,
            $this->baseUrl.'/rates/nbg/'.urlencode($currency).'/'.urlencode($startDate).'/'.urlencode($endDate),
        );
    }
}
