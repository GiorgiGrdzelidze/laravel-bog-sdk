<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\BogSdk\Payments\Dto;

use GiorgiGrdzelidze\BogSdk\Payments\Enums\PaymentResponseCode;

/**
 * Parsed DTO from a verified BOG payment callback.
 *
 * BOG wraps the order payload under a top-level `body` key:
 * `{ "event": "order_payment", "zoned_request_time": "...", "body": { ...order... } }`.
 */
final readonly class OrderCallbackDto
{
    public function __construct(
        public string $id,
        public string $statusKey,
        public ?string $externalOrderId,
        public ?float $totalAmount,
        public ?string $currency,
        /** @var array<string, mixed> */
        public array $rawData,
        public ?string $event = null,
        public ?string $zonedRequestTime = null,
        public ?float $requestAmount = null,
        public ?float $transferAmount = null,
        public ?string $code = null,
        public ?string $codeDescription = null,
        public ?string $rejectReason = null,
        public ?string $transactionId = null,
        public ?string $authCode = null,
        public ?string $cardType = null,
        public ?string $paymentOption = null,
        public ?string $capture = null,
        /** @var list<array<string, mixed>> */
        public array $actions = [],
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $body = isset($data['body']) && is_array($data['body']) ? $data['body'] : $data;
        $purchaseUnits = isset($body['purchase_units']) && is_array($body['purchase_units']) ? $body['purchase_units'] : [];
        $paymentDetail = isset($body['payment_detail']) && is_array($body['payment_detail']) ? $body['payment_detail'] : [];

        $requestAmount = isset($purchaseUnits['request_amount']) ? (float) $purchaseUnits['request_amount'] : null;
        $transferAmount = isset($purchaseUnits['transfer_amount']) ? (float) $purchaseUnits['transfer_amount'] : null;
        $totalAmount = $transferAmount ?? $requestAmount
            ?? (isset($purchaseUnits['total_amount']) ? (float) $purchaseUnits['total_amount'] : null);

        return new self(
            id: (string) ($body['order_id'] ?? $body['id'] ?? ''),
            statusKey: (string) (is_array($body['order_status'] ?? null) ? ($body['order_status']['key'] ?? '') : ''),
            externalOrderId: $body['external_order_id'] ?? null,
            totalAmount: $totalAmount,
            currency: $purchaseUnits['currency_code'] ?? $purchaseUnits['currency'] ?? null,
            rawData: $data,
            event: isset($data['event']) ? (string) $data['event'] : null,
            zonedRequestTime: isset($data['zoned_request_time']) ? (string) $data['zoned_request_time'] : null,
            requestAmount: $requestAmount,
            transferAmount: $transferAmount,
            code: self::text($paymentDetail['code'] ?? null),
            codeDescription: self::text($paymentDetail['code_description'] ?? null),
            rejectReason: self::text($body['reject_reason'] ?? null),
            transactionId: self::text($paymentDetail['transaction_id'] ?? null),
            authCode: self::text($paymentDetail['auth_code'] ?? null),
            cardType: self::text($paymentDetail['card_type'] ?? null),
            paymentOption: self::text($paymentDetail['payment_option'] ?? null),
            capture: self::text($body['capture'] ?? null),
            actions: array_values(array_filter(is_array($body['actions'] ?? null) ? $body['actions'] : [], 'is_array')),
        );
    }

    /**
     * The payment response code as the bank lists it, or null when there is none or it is not a listed one.
     */
    public function responseCode(): ?PaymentResponseCode
    {
        return PaymentResponseCode::fromCode($this->code);
    }

    private static function text(mixed $value): ?string
    {
        return is_scalar($value) && (string) $value !== '' ? (string) $value : null;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return $this->rawData;
    }
}
