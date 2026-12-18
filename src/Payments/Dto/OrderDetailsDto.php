<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\BogSdk\Payments\Dto;

use GiorgiGrdzelidze\BogSdk\Payments\Enums\CaptureMethod;
use GiorgiGrdzelidze\BogSdk\Payments\Enums\Language;
use GiorgiGrdzelidze\BogSdk\Payments\Enums\OrderStatus;
use GiorgiGrdzelidze\BogSdk\Payments\Enums\PaymentResponseCode;
use GiorgiGrdzelidze\BogSdk\Payments\Enums\RejectReason;
use GiorgiGrdzelidze\BogSdk\Payments\Support\Read;

/**
 * The payment details of an order: the answer of GET /receipt/{order_id}, and the body of a callback.
 *
 * Only fields the bank documents are read. Text values are the bank's own strings and the methods give the
 * matching enum case, or null for a value the docs do not list. Keys that are only in the docs' sample
 * (create_date, expire_date, pg_trx_id, action_date, disputes) stay in rawData.
 */
final readonly class OrderDetailsDto
{
    /**
     * @param  string  $id  order_id.
     * @param  string  $statusKey  order_status.key; empty when the bank sent none.
     * @param  array<string, mixed>  $rawData  The order as the bank sent it.
     * @param  string|null  $statusValue  order_status.value: the bank's description of the status.
     * @param  string|null  $capture  'automatic' or 'manual' (a pre-authorization order).
     * @param  string|null  $zonedCreateDate  UTC, "YYYY-MM-DDTHH:MM:SS.ssssssZ".
     * @param  string|null  $zonedExpireDate  UTC, "YYYY-MM-DDTHH:MM:SS.ssssssZ".
     * @param  float|null  $requestAmount  purchase_units.request_amount as a number; the bank's string is in purchaseUnits.
     * @param  float|null  $transferAmount  purchase_units.transfer_amount as a number: the amount processed, 0 once an order is refunded in full.
     * @param  float|null  $refundAmount  purchase_units.refund_amount as a number.
     * @param  string|null  $currency  purchase_units.currency_code.
     * @param  string|null  $paymentMethod  Shortcut to paymentDetail->transferMethodKey.
     * @param  string|null  $payerIdentifier  Shortcut to paymentDetail->payerIdentifier: a masked card number only for card and google_pay.
     * @param  string|null  $code  Shortcut to paymentDetail->code, as are codeDescription, transactionId, authCode, cardType and paymentOption.
     * @param  string|null  $rejectReason  Only on a rejected order: 'expiration', 'unknown' or the payment response code's description.
     * @param  string|null  $lang  The payment page's language, 'ka' or 'en'.
     * @param  list<OrderActionDto>  $actions
     */
    public function __construct(
        public string $id,
        public string $statusKey,
        public array $rawData = [],
        public ?string $statusValue = null,
        public ?string $externalOrderId = null,
        public ?string $industry = null,
        public ?string $capture = null,
        public ?string $zonedCreateDate = null,
        public ?string $zonedExpireDate = null,
        public ?float $requestAmount = null,
        public ?float $transferAmount = null,
        public ?float $refundAmount = null,
        public ?string $currency = null,
        public ?string $paymentMethod = null,
        public ?string $payerIdentifier = null,
        public ?string $code = null,
        public ?string $codeDescription = null,
        public ?string $transactionId = null,
        public ?string $authCode = null,
        public ?string $cardType = null,
        public ?string $paymentOption = null,
        public ?string $rejectReason = null,
        public ?string $lang = null,
        public ?OrderClientDto $client = null,
        public ?OrderBuyerDto $buyer = null,
        public PurchaseUnitsDto $purchaseUnits = new PurchaseUnitsDto,
        public ?RedirectLinksDto $redirectLinks = null,
        public PaymentDetailDto $paymentDetail = new PaymentDetailDto,
        public ?OrderDiscountDto $discount = null,
        public array $actions = [],
        public ?OrderSplitDto $split = null,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $status = Read::object($data, 'order_status');
        $purchaseUnits = PurchaseUnitsDto::fromArray(Read::object($data, 'purchase_units'));
        $paymentDetail = PaymentDetailDto::fromArray(Read::object($data, 'payment_detail'));
        $part = static fn (string $key): ?array => Read::object($data, $key) ?: null;

        return new self(
            id: (string) Read::text($data['order_id'] ?? null),
            statusKey: (string) Read::text($status['key'] ?? null),
            rawData: $data,
            statusValue: Read::text($status['value'] ?? null),
            externalOrderId: Read::text($data['external_order_id'] ?? null),
            industry: Read::text($data['industry'] ?? null),
            capture: Read::text($data['capture'] ?? null),
            zonedCreateDate: Read::text($data['zoned_create_date'] ?? null),
            zonedExpireDate: Read::text($data['zoned_expire_date'] ?? null),
            requestAmount: Read::amount($purchaseUnits->requestAmount),
            transferAmount: Read::amount($purchaseUnits->transferAmount),
            refundAmount: Read::amount($purchaseUnits->refundAmount),
            currency: $purchaseUnits->currencyCode,
            paymentMethod: $paymentDetail->transferMethodKey,
            payerIdentifier: $paymentDetail->payerIdentifier,
            code: $paymentDetail->code,
            codeDescription: $paymentDetail->codeDescription,
            transactionId: $paymentDetail->transactionId,
            authCode: $paymentDetail->authCode,
            cardType: $paymentDetail->cardType,
            paymentOption: $paymentDetail->paymentOption,
            rejectReason: Read::text($data['reject_reason'] ?? null),
            lang: Read::text($data['lang'] ?? null),
            client: ($client = $part('client')) !== null ? OrderClientDto::fromArray($client) : null,
            buyer: ($buyer = $part('buyer')) !== null ? OrderBuyerDto::fromArray($buyer) : null,
            purchaseUnits: $purchaseUnits,
            redirectLinks: ($links = $part('redirect_links')) !== null ? RedirectLinksDto::fromArray($links) : null,
            paymentDetail: $paymentDetail,
            discount: ($discount = $part('discount')) !== null ? OrderDiscountDto::fromArray($discount) : null,
            actions: array_map(OrderActionDto::fromArray(...), Read::objects($data, 'actions')),
            split: ($split = $part('split')) !== null ? OrderSplitDto::fromArray($split) : null,
        );
    }

    /**
     * The order's status, or null for one the docs do not list.
     */
    public function status(): ?OrderStatus
    {
        return OrderStatus::tryFrom($this->statusKey);
    }

    public function captureMethod(): ?CaptureMethod
    {
        return CaptureMethod::tryFrom((string) $this->capture);
    }

    public function language(): ?Language
    {
        return Language::tryFrom((string) $this->lang);
    }

    /**
     * One of the two fixed reject reasons; null when there is none or it is a response code's description.
     */
    public function rejection(): ?RejectReason
    {
        return RejectReason::tryFrom((string) $this->rejectReason);
    }

    /**
     * The payment response code as the bank lists it, or null when there is none or it is not a listed one.
     */
    public function responseCode(): ?PaymentResponseCode
    {
        return PaymentResponseCode::fromCode($this->code);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return $this->rawData;
    }
}
