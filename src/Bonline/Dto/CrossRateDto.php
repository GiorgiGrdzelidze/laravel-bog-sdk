<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\BogSdk\Bonline\Dto;

use GiorgiGrdzelidze\BogSdk\Bonline\Support\Keys;

/**
 * The digital-channel rate of one currency against another, from api/v2/crossrates/{sell}/{buy}.
 */
final readonly class CrossRateDto
{
    /**
     * @param  float|null  $rate  The rate of the sell currency against the buy currency; null when the answer has none.
     * @param  string|null  $baseCcy  The ISO 4217 currency the rate is expressed against; null when the answer names none.
     */
    public function __construct(
        public ?float $rate,
        public ?string $baseCcy,
    ) {}

    /**
     * The bank documents this answer in camelCase; PascalCase is read too.
     *
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $rate = Keys::pick($data, 'Rate');
        $baseCcy = Keys::pick($data, 'BaseCcy');

        return new self(
            rate: $rate !== null ? (float) $rate : null,
            baseCcy: $baseCcy !== null ? (string) $baseCcy : null,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'rate' => $this->rate,
            'baseCcy' => $this->baseCcy,
        ];
    }
}
