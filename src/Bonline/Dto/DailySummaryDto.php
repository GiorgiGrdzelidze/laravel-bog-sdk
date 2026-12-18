<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\BogSdk\Bonline\Dto;

use GiorgiGrdzelidze\BogSdk\Bonline\Support\Keys;

/**
 * One day of a statement summary: an element of the bank's DailySummaries.
 */
final readonly class DailySummaryDto
{
    /**
     * @param  float|null  $balance  The balance of the day.
     * @param  float|null  $balanceBase  The balance in the national currency.
     * @param  float|null  $creditSum  Sum of the credit entries.
     * @param  float|null  $debitSum  Sum of the debit entries.
     * @param  float|null  $rate  Conversion rate.
     * @param  int  $entryCount  Number of entries on the date.
     */
    public function __construct(
        public ?float $balance,
        public ?float $balanceBase,
        public ?float $creditSum,
        public ?float $debitSum,
        public ?float $rate,
        public int $entryCount,
        public ?string $date,
    ) {}

    /**
     * Keys are read in PascalCase or camelCase.
     *
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $number = static fn (string $key): ?float => Keys::pick($data, $key) !== null ? (float) Keys::pick($data, $key) : null;

        return new self(
            balance: $number('Balance'),
            balanceBase: $number('BalanceBase'),
            creditSum: $number('CreditSum'),
            debitSum: $number('DebitSum'),
            rate: $number('Rate'),
            entryCount: (int) Keys::pick($data, 'EntryCount', 0),
            date: Keys::pick($data, 'Date') !== null ? (string) Keys::pick($data, 'Date') : null,
        );
    }

    /**
     * Convert the DTO to an array matching the Bonline API format.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'Balance' => $this->balance,
            'BalanceBase' => $this->balanceBase,
            'CreditSum' => $this->creditSum,
            'DebitSum' => $this->debitSum,
            'Rate' => $this->rate,
            'EntryCount' => $this->entryCount,
            'Date' => $this->date,
        ];
    }
}
