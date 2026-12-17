<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\BogSdk\Bonline\Dto;

use GiorgiGrdzelidze\BogSdk\Bonline\Support\Keys;

/**
 * A single transaction record from a Bonline statement.
 */
final readonly class TransactionDto
{
    /**
     * @param  array<string, mixed>  $senderDetails  Nested sender info (Name, Inn, AccountNumber, BankCode, BankName).
     * @param  array<string, mixed>  $beneficiaryDetails  Nested beneficiary info.
     */
    public function __construct(
        public string $entryDate,
        public string $entryDocumentNumber,
        public string $entryAccountNumber,
        public float $entryAmountDebit,
        public float $entryAmountDebitBase,
        public float $entryAmountCredit,
        public ?float $entryAmountCreditBase,
        public float $entryAmountBase,
        public float $entryAmount,
        public string $entryComment,
        public string $documentProductGroup,
        public string $documentValueDate,
        public array $senderDetails,
        public array $beneficiaryDetails,
        public ?string $documentTreasuryCode,
        public string $documentNomination,
        public string $documentInformation,
        public float $documentSourceAmount,
        public string $documentSourceCurrency,
        public float $documentDestinationAmount,
        public string $documentDestinationCurrency,
        public string $documentReceiveDate,
        public ?float $documentRate,
        public int $documentKey,
        public int $entryId,
        public string $documentPayerName,
        public string $documentPayerInn,
        public string $docComment,
        public ?string $authDate,
    ) {}

    /**
     * Create a TransactionDto from the Bonline API response. Keys are read in PascalCase or camelCase; the nested
     * sender and beneficiary details always come out with PascalCase keys.
     *
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            entryDate: (string) Keys::pick($data, 'EntryDate', ''),
            entryDocumentNumber: (string) Keys::pick($data, 'EntryDocumentNumber', ''),
            entryAccountNumber: (string) Keys::pick($data, 'EntryAccountNumber', ''),
            entryAmountDebit: (float) Keys::pick($data, 'EntryAmountDebit', 0),
            entryAmountDebitBase: (float) Keys::pick($data, 'EntryAmountDebitBase', 0),
            entryAmountCredit: (float) Keys::pick($data, 'EntryAmountCredit', 0),
            entryAmountCreditBase: Keys::pick($data, 'EntryAmountCreditBase') !== null ? (float) Keys::pick($data, 'EntryAmountCreditBase') : null,
            entryAmountBase: (float) Keys::pick($data, 'EntryAmountBase', 0),
            entryAmount: (float) Keys::pick($data, 'EntryAmount', 0),
            entryComment: (string) Keys::pick($data, 'EntryComment', ''),
            documentProductGroup: (string) Keys::pick($data, 'DocumentProductGroup', ''),
            documentValueDate: (string) Keys::pick($data, 'DocumentValueDate', ''),
            senderDetails: Keys::pascal((array) Keys::pick($data, 'SenderDetails', [])),
            beneficiaryDetails: Keys::pascal((array) Keys::pick($data, 'BeneficiaryDetails', [])),
            documentTreasuryCode: Keys::pick($data, 'DocumentTreasuryCode'),
            documentNomination: (string) Keys::pick($data, 'DocumentNomination', ''),
            documentInformation: (string) Keys::pick($data, 'DocumentInformation', ''),
            documentSourceAmount: (float) Keys::pick($data, 'DocumentSourceAmount', 0),
            documentSourceCurrency: (string) Keys::pick($data, 'DocumentSourceCurrency', ''),
            documentDestinationAmount: (float) Keys::pick($data, 'DocumentDestinationAmount', 0),
            documentDestinationCurrency: (string) Keys::pick($data, 'DocumentDestinationCurrency', ''),
            documentReceiveDate: (string) Keys::pick($data, 'DocumentReceiveDate', ''),
            documentRate: Keys::pick($data, 'DocumentRate') !== null ? (float) Keys::pick($data, 'DocumentRate') : null,
            documentKey: (int) Keys::pick($data, 'DocumentKey', 0),
            entryId: (int) Keys::pick($data, 'EntryId', 0),
            documentPayerName: (string) Keys::pick($data, 'DocumentPayerName', ''),
            documentPayerInn: (string) Keys::pick($data, 'DocumentPayerInn', ''),
            docComment: (string) Keys::pick($data, 'DocComment', ''),
            authDate: Keys::pick($data, 'AuthDate'),
        );
    }

    /**
     * Get the sender name (from nested SenderDetails).
     */
    public function senderName(): string
    {
        return (string) ($this->senderDetails['Name'] ?? '');
    }

    /**
     * The POS card payment behind this credit, if it is one (older statements keep the text in EntryComment).
     */
    public function cardPayment(): ?CardPaymentDto
    {
        if ($this->entryAmountCredit <= 0) {
            return null;
        }

        return CardPaymentDto::fromText($this->documentNomination !== '' ? $this->documentNomination : $this->entryComment);
    }

    /**
     * Get the beneficiary name (from nested BeneficiaryDetails).
     */
    public function beneficiaryName(): string
    {
        return (string) ($this->beneficiaryDetails['Name'] ?? '');
    }

    /**
     * Convert the DTO to an array matching the Bonline API format.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'EntryDate' => $this->entryDate,
            'EntryDocumentNumber' => $this->entryDocumentNumber,
            'EntryAccountNumber' => $this->entryAccountNumber,
            'EntryAmountDebit' => $this->entryAmountDebit,
            'EntryAmountDebitBase' => $this->entryAmountDebitBase,
            'EntryAmountCredit' => $this->entryAmountCredit,
            'EntryAmountCreditBase' => $this->entryAmountCreditBase,
            'EntryAmountBase' => $this->entryAmountBase,
            'EntryAmount' => $this->entryAmount,
            'EntryComment' => $this->entryComment,
            'DocumentProductGroup' => $this->documentProductGroup,
            'DocumentValueDate' => $this->documentValueDate,
            'SenderDetails' => $this->senderDetails,
            'BeneficiaryDetails' => $this->beneficiaryDetails,
            'DocumentTreasuryCode' => $this->documentTreasuryCode,
            'DocumentNomination' => $this->documentNomination,
            'DocumentInformation' => $this->documentInformation,
            'DocumentSourceAmount' => $this->documentSourceAmount,
            'DocumentSourceCurrency' => $this->documentSourceCurrency,
            'DocumentDestinationAmount' => $this->documentDestinationAmount,
            'DocumentDestinationCurrency' => $this->documentDestinationCurrency,
            'DocumentReceiveDate' => $this->documentReceiveDate,
            'DocumentRate' => $this->documentRate,
            'DocumentKey' => $this->documentKey,
            'EntryId' => $this->entryId,
            'DocumentPayerName' => $this->documentPayerName,
            'DocumentPayerInn' => $this->documentPayerInn,
            'DocComment' => $this->docComment,
            'AuthDate' => $this->authDate,
        ];
    }
}
