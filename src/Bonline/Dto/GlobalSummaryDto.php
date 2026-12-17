<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\BogSdk\Bonline\Dto;

use GiorgiGrdzelidze\BogSdk\Bonline\Support\Keys;

/**
 * The summary of a whole statement period: the GlobalSummary of the bank's statement summary.
 */
final readonly class GlobalSummaryDto
{
    /**
     * @param  string|null  $startDate  Date of the first transaction.
     * @param  string|null  $endDate  Date of the last transaction.
     * @param  float|null  $inAmount  Income amount.
     * @param  float|null  $inAmountBase  Income amount in the national currency.
     * @param  float|null  $inRate  Income amount conversion rate.
     * @param  float|null  $outAmount  Outcome amount.
     * @param  float|null  $outAmountBase  Outcome amount in the national currency.
     * @param  float|null  $outRate  Outcome amount conversion rate.
     * @param  float|null  $creditSum  Sum of the credit entries.
     * @param  float|null  $debitSum  Sum of the debit entries.
     */
    public function __construct(
        public string $accountNumber,
        public string $currency,
        public ?string $startDate,
        public ?string $endDate,
        public ?string $periodStartDate,
        public ?string $periodEndDate,
        public ?float $inAmount,
        public ?float $inAmountBase,
        public ?float $inRate,
        public ?float $outAmount,
        public ?float $outAmountBase,
        public ?float $outRate,
        public ?float $creditSum,
        public ?float $debitSum,
    ) {}

    /**
     * Keys are read in PascalCase or camelCase.
     *
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $date = static fn (string $key): ?string => Keys::pick($data, $key) !== null ? (string) Keys::pick($data, $key) : null;
        $number = static fn (string $key): ?float => Keys::pick($data, $key) !== null ? (float) Keys::pick($data, $key) : null;

        return new self(
            accountNumber: (string) Keys::pick($data, 'AccountNumber', ''),
            currency: (string) Keys::pick($data, 'Currency', ''),
            startDate: $date('StartDate'),
            endDate: $date('EndDate'),
            periodStartDate: $date('PeriodStartDate'),
            periodEndDate: $date('PeriodEndDate'),
            inAmount: $number('InAmount'),
            inAmountBase: $number('InAmountBase'),
            inRate: $number('InRate'),
            outAmount: $number('OutAmount'),
            outAmountBase: $number('OutAmountBase'),
            outRate: $number('OutRate'),
            creditSum: $number('CreditSum'),
            debitSum: $number('DebitSum'),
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
            'AccountNumber' => $this->accountNumber,
            'Currency' => $this->currency,
            'StartDate' => $this->startDate,
            'EndDate' => $this->endDate,
            'PeriodStartDate' => $this->periodStartDate,
            'PeriodEndDate' => $this->periodEndDate,
            'InAmount' => $this->inAmount,
            'InAmountBase' => $this->inAmountBase,
            'InRate' => $this->inRate,
            'OutAmount' => $this->outAmount,
            'OutAmountBase' => $this->outAmountBase,
            'OutRate' => $this->outRate,
            'CreditSum' => $this->creditSum,
            'DebitSum' => $this->debitSum,
        ];
    }
}
