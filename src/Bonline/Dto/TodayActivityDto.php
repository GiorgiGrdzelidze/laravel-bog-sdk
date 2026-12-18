<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\BogSdk\Bonline\Dto;

use GiorgiGrdzelidze\BogSdk\Bonline\Support\Keys;

/**
 * A movement on the account today, from documents/v2/todayactivities.
 *
 * This feed is near-live (statements only cover closed days) and uses its own field names —
 * Credit/Debit/Nomination/PostDate — not the statement's EntryAmountCredit/DocumentNomination/EntryDate.
 */
final readonly class TodayActivityDto
{
    /**
     * @param  array<string, mixed>  $sender  Name, Inn, AccountNumber, BankCode, BankName.
     * @param  array<string, mixed>  $beneficiary  Same shape as $sender.
     * @param  array<string, mixed>  $rawData  The untouched record.
     * @param  string  $entryCommentEn  The entry comment in English.
     */
    public function __construct(
        public int $id,
        public int $docKey,
        public string $docNo,
        public string $postDate,
        public ?string $valueDate,
        public string $entryType,
        public string $entryComment,
        public string $nomination,
        public float $credit,
        public float $debit,
        public float $amount,
        public float $amountBase,
        public string $payerName,
        public string $payerInn,
        public array $sender,
        public array $beneficiary,
        public array $rawData = [],
        public string $entryCommentEn = '',
    ) {}

    /**
     * Keys are read in PascalCase or camelCase; the sender and the beneficiary always come out with PascalCase keys.
     *
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $valueDate = (string) Keys::pick($data, 'ValueDate', '');
        $sender = Keys::pick($data, 'Sender');
        $beneficiary = Keys::pick($data, 'Beneficiary');

        return new self(
            id: (int) Keys::pick($data, 'Id', 0),
            docKey: (int) Keys::pick($data, 'DocKey', 0),
            docNo: (string) Keys::pick($data, 'DocNo', ''),
            postDate: (string) Keys::pick($data, 'PostDate', ''),
            valueDate: $valueDate === '' || str_starts_with($valueDate, '0001-01-01') ? null : $valueDate,
            entryType: (string) Keys::pick($data, 'EntryType', ''),
            entryComment: (string) Keys::pick($data, 'EntryComment', ''),
            nomination: (string) Keys::pick($data, 'Nomination', ''),
            credit: (float) Keys::pick($data, 'Credit', 0),
            debit: (float) Keys::pick($data, 'Debit', 0),
            amount: (float) Keys::pick($data, 'Amount', 0),
            amountBase: (float) Keys::pick($data, 'AmountBase', 0),
            payerName: (string) Keys::pick($data, 'PayerName', ''),
            payerInn: (string) Keys::pick($data, 'PayerInn', ''),
            sender: is_array($sender) ? Keys::pascal($sender) : [],
            beneficiary: is_array($beneficiary) ? Keys::pascal($beneficiary) : [],
            rawData: $data,
            entryCommentEn: (string) Keys::pick($data, 'EntryCommentEn', ''),
        );
    }

    public function isCredit(): bool
    {
        return $this->credit > 0;
    }

    /**
     * The POS card payment behind this credit, if it is one.
     */
    public function cardPayment(): ?CardPaymentDto
    {
        return $this->isCredit() ? CardPaymentDto::fromText($this->nomination !== '' ? $this->nomination : $this->entryComment) : null;
    }

    /**
     * The record as the bank gave it, every field kept, with its keys in PascalCase whichever case they came in;
     * $rawData holds it untouched.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        if ($this->rawData !== []) {
            $record = Keys::pascal($this->rawData);
            foreach (['Sender', 'Beneficiary'] as $party) {
                if (is_array($record[$party] ?? null)) {
                    $record[$party] = Keys::pascal($record[$party]);
                }
            }

            return $record;
        }

        return [
            'Id' => $this->id,
            'DocKey' => $this->docKey,
            'DocNo' => $this->docNo,
            'PostDate' => $this->postDate,
            'ValueDate' => $this->valueDate,
            'EntryType' => $this->entryType,
            'EntryComment' => $this->entryComment,
            'EntryCommentEn' => $this->entryCommentEn,
            'Nomination' => $this->nomination,
            'Credit' => $this->credit,
            'Debit' => $this->debit,
            'Amount' => $this->amount,
            'AmountBase' => $this->amountBase,
            'PayerName' => $this->payerName,
            'PayerInn' => $this->payerInn,
            'Sender' => $this->sender,
            'Beneficiary' => $this->beneficiary,
        ];
    }
}
