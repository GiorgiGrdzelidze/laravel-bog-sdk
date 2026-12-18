<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\BogSdk\Bonline\Dto;

use GiorgiGrdzelidze\BogSdk\Bonline\Support\Keys;

/**
 * Account balance information DTO.
 *
 * The bank documents AvailableBalance, CurrentBalance and StatementBalance. AccountKey comes in the live answer
 * without being documented, and the blocked amount is the SDK's own: current minus available.
 */
final readonly class BalanceDto
{
    public function __construct(
        public string $accountNumber,
        public string $currency,
        public float $availableBalance,
        public float $currentBalance,
        public float $blockedAmount,
        public ?int $accountKey = null,
        public ?float $statementBalance = null,
    ) {}

    /**
     * Create a BalanceDto from the Bonline API response.
     *
     * Bonline answers with AccountKey, AvailableBalance, CurrentBalance and StatementBalance only,
     * so the account and currency come from the request and the blocked amount is derived. Keys are read in
     * PascalCase or camelCase.
     *
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data, string $accountNumber = '', string $currency = ''): self
    {
        $available = (float) Keys::pick($data, 'AvailableBalance', 0);
        $current = (float) Keys::pick($data, 'CurrentBalance', 0);

        return new self(
            accountNumber: (string) Keys::pick($data, 'AccountNumber', $accountNumber),
            currency: (string) Keys::pick($data, 'Currency', $currency),
            availableBalance: $available,
            currentBalance: $current,
            blockedAmount: Keys::pick($data, 'BlockedAmount') !== null ? (float) Keys::pick($data, 'BlockedAmount') : round(max(0.0, $current - $available), 2),
            accountKey: Keys::pick($data, 'AccountKey') !== null ? (int) Keys::pick($data, 'AccountKey') : null,
            statementBalance: Keys::pick($data, 'StatementBalance') !== null ? (float) Keys::pick($data, 'StatementBalance') : null,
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
            'AccountKey' => $this->accountKey,
            'AvailableBalance' => $this->availableBalance,
            'CurrentBalance' => $this->currentBalance,
            'BlockedAmount' => $this->blockedAmount,
            'StatementBalance' => $this->statementBalance,
        ];
    }
}
