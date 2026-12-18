<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\BogSdk\Payments\Dto;

use GiorgiGrdzelidze\BogSdk\Payments\Enums\CardType;
use GiorgiGrdzelidze\BogSdk\Payments\Enums\PaymentMethod;
use GiorgiGrdzelidze\BogSdk\Payments\Enums\PaymentOption;
use GiorgiGrdzelidze\BogSdk\Payments\Enums\PaymentResponseCode;
use GiorgiGrdzelidze\BogSdk\Payments\Enums\SaveCardType;
use GiorgiGrdzelidze\BogSdk\Payments\Support\Read;

/**
 * payment_detail of the payment details. Every value is the bank's own string; the methods give the
 * matching enum case, or null for a value the docs do not list.
 */
final readonly class PaymentDetailDto
{
    /**
     * @param  string|null  $transferMethodKey  transfer_method.key: how the order was paid. The English docs type transfer_method "string"; it is an object with key and value in their sample and in the Georgian docs.
     * @param  string|null  $transferMethodValue  transfer_method.value: the bank's description of the method.
     * @param  string|null  $authCode  Listed twice by the docs with two descriptions; one key in their sample.
     * @param  string|null  $payerIdentifier  A masked card number for card and google_pay, a device number for apple_pay, an account name for bog_p2p and bog_loyalty, the first letter of the customer's name for bog_loan and bnpl.
     * @param  string|null  $cardExpiryDate  Month/year, e.g. "03/24".
     * @param  string|null  $requestAccountTag  The POS tag the order asked for.
     * @param  string|null  $transferAccountTag  The POS tag the payment was processed on.
     * @param  string|null  $parentOrderId  The order the card was saved on, when paid by a saved card.
     */
    public function __construct(
        public ?string $transferMethodKey = null,
        public ?string $transferMethodValue = null,
        public ?string $transactionId = null,
        public ?string $authCode = null,
        public ?string $payerIdentifier = null,
        public ?string $paymentOption = null,
        public ?string $cardType = null,
        public ?string $cardExpiryDate = null,
        public ?string $requestAccountTag = null,
        public ?string $transferAccountTag = null,
        public ?string $savedCardType = null,
        public ?string $parentOrderId = null,
        public ?string $code = null,
        public ?string $codeDescription = null,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $transferMethod = Read::object($data, 'transfer_method');

        return new self(
            transferMethodKey: Read::text($transferMethod['key'] ?? null),
            transferMethodValue: Read::text($transferMethod['value'] ?? null),
            transactionId: Read::text($data['transaction_id'] ?? null),
            authCode: Read::text($data['auth_code'] ?? null),
            payerIdentifier: Read::text($data['payer_identifier'] ?? null),
            paymentOption: Read::text($data['payment_option'] ?? null),
            cardType: Read::text($data['card_type'] ?? null),
            cardExpiryDate: Read::text($data['card_expiry_date'] ?? null),
            requestAccountTag: Read::text($data['request_account_tag'] ?? null),
            transferAccountTag: Read::text($data['transfer_account_tag'] ?? null),
            savedCardType: Read::text($data['saved_card_type'] ?? null),
            parentOrderId: Read::text($data['parent_order_id'] ?? null),
            code: Read::text($data['code'] ?? null),
            codeDescription: Read::text($data['code_description'] ?? null),
        );
    }

    public function transferMethod(): ?PaymentMethod
    {
        return PaymentMethod::tryFrom((string) $this->transferMethodKey);
    }

    public function option(): ?PaymentOption
    {
        return PaymentOption::tryFrom((string) $this->paymentOption);
    }

    public function card(): ?CardType
    {
        return CardType::tryFrom((string) $this->cardType);
    }

    public function savedCard(): ?SaveCardType
    {
        return SaveCardType::tryFrom((string) $this->savedCardType);
    }

    public function responseCode(): ?PaymentResponseCode
    {
        return PaymentResponseCode::fromCode($this->code);
    }
}
