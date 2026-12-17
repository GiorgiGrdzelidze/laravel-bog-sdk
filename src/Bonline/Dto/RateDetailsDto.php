<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\BogSdk\Bonline\Dto;

use GiorgiGrdzelidze\BogSdk\Bonline\Support\Keys;

/**
 * Every rate of a currency against the Georgian lari, from api/v2/rates/{currency}.
 *
 * The digital rates are the client's own when the client has a special rate, the regular digital-channel ones
 * otherwise.
 */
final readonly class RateDetailsDto
{
    /**
     * @param  string  $currency  The currency asked for; the bank's answer does not repeat it.
     * @param  float|null  $nbgRate  The National Bank's rate.
     * @param  float|null  $standardBuyRate  The standard rate at which the bank buys the currency.
     * @param  float|null  $standardSellRate  The standard rate at which the bank sells the currency.
     * @param  float|null  $digitalBuyRate  The digital-channel rate at which the bank buys the currency.
     * @param  float|null  $digitalSellRate  The digital-channel rate at which the bank sells the currency.
     */
    public function __construct(
        public string $currency,
        public ?float $nbgRate,
        public ?float $standardBuyRate,
        public ?float $standardSellRate,
        public ?float $digitalBuyRate,
        public ?float $digitalSellRate,
    ) {}

    /**
     * The bank documents this answer in camelCase; PascalCase is read too.
     *
     * @param  array<string, mixed>  $data
     * @param  string  $currency  The currency asked for. Left empty, a currency in the data is taken, so what toArray() gave reads back.
     */
    public static function fromArray(array $data, string $currency = ''): self
    {
        $rate = static fn (string $key): ?float => Keys::pick($data, $key) !== null ? (float) Keys::pick($data, $key) : null;

        return new self(
            currency: $currency !== '' ? $currency : (string) Keys::pick($data, 'Currency', ''),
            nbgRate: $rate('NbgRate'),
            standardBuyRate: $rate('StandardBuyRate'),
            standardSellRate: $rate('StandardSellRate'),
            digitalBuyRate: $rate('DigitalBuyRate'),
            digitalSellRate: $rate('DigitalSellRate'),
        );
    }

    /**
     * The rates under the bank's own camelCase names, and the currency asked for.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'currency' => $this->currency,
            'nbgRate' => $this->nbgRate,
            'standardBuyRate' => $this->standardBuyRate,
            'standardSellRate' => $this->standardSellRate,
            'digitalBuyRate' => $this->digitalBuyRate,
            'digitalSellRate' => $this->digitalSellRate,
        ];
    }
}
