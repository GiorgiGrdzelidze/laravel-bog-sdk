<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\BogSdk\Payments\Dto;

use GiorgiGrdzelidze\BogSdk\Exceptions\BogPaymentValidationException;

/**
 * One part of a split payment (config.split.split_payments[]): an account and either an amount or a percent.
 *
 * The docs mark both amount and percent "required" and then forbid giving both; their sample sends one of them.
 */
final readonly class SplitPaymentDto
{
    /**
     * @param  string  $iban  The receiving account.
     * @param  float|null  $amount  A fixed amount; the parts together may not exceed the order's total.
     * @param  int|float|null  $percent  1 to 100 of the order's total; the parts together may not exceed 100.
     *
     * @throws BogPaymentValidationException
     */
    public function __construct(
        public string $iban,
        public ?float $amount = null,
        public int|float|null $percent = null,
        public ?string $description = null,
    ) {
        if (trim($iban) === '') {
            throw new BogPaymentValidationException('A split payment part needs an iban.');
        }
        if (($amount === null) === ($percent === null)) {
            throw new BogPaymentValidationException("The split payment part for {$iban} takes either an amount or a percent, one of the two.");
        }
        if ($percent !== null && ($percent < 1 || $percent > 100)) {
            throw new BogPaymentValidationException("The percent of the split payment part for {$iban} must be from 1 to 100.");
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return array_filter([
            'iban' => $this->iban,
            'amount' => $this->amount,
            'percent' => $this->percent,
            'description' => $this->description,
        ], static fn (mixed $value): bool => $value !== null);
    }
}
