<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\BogSdk\Bonline\Dto;

use GiorgiGrdzelidze\BogSdk\Bonline\Support\Keys;

/**
 * The bank's commercial exchange rate of a currency against the Georgian lari.
 */
final readonly class CurrencyRateDto
{
    /**
     * @param  string  $currency  The currency asked for; the bank's answer does not repeat it.
     * @param  float  $buy  The rate from the currency to lari.
     * @param  float  $sell  The rate from lari to the currency.
     */
    public function __construct(
        public string $currency,
        public float $buy,
        public float $sell,
    ) {}

    /**
     * Create a CurrencyRateDto from the bank's {Sell, Buy} answer; keys are read in PascalCase or camelCase.
     *
     * @param  array<string, mixed>  $data
     * @param  string  $currency  The currency asked for. Left empty, a Currency in the data is taken, so what toArray() gave reads back.
     */
    public static function fromArray(array $data, string $currency = ''): self
    {
        return new self(
            currency: $currency !== '' ? $currency : (string) Keys::pick($data, 'Currency', ''),
            buy: (float) Keys::pick($data, 'Buy', 0),
            sell: (float) Keys::pick($data, 'Sell', 0),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'Currency' => $this->currency,
            'Buy' => $this->buy,
            'Sell' => $this->sell,
        ];
    }
}
