<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\BogSdk\Payments\Dto;

use GiorgiGrdzelidze\BogSdk\Exceptions\BogPaymentValidationException;
use GiorgiGrdzelidze\BogSdk\Payments\Enums\ApplicationType;
use GiorgiGrdzelidze\BogSdk\Payments\Enums\CaptureMethod;
use GiorgiGrdzelidze\BogSdk\Payments\Enums\PaymentMethod;
use GiorgiGrdzelidze\BogSdk\Payments\Enums\SaveCardType;
use GiorgiGrdzelidze\BogSdk\Support\CurrencyCode;

/**
 * The body of an order request, also used to pay by a saved card.
 *
 * Only callback_url and purchase_units (total_amount, basket) are required by the bank; every other field
 * is left out of the request unless given, so the bank's own defaults apply.
 */
final readonly class CreateOrderRequestDto
{
    public const int MIN_TTL = 2;

    public const int MAX_TTL = 1440;

    /**
     * @param  string  $callbackUrl  Must be an https address.
     * @param  BasketItemDto[]  $basket  At least one item.
     * @param  string|null  $externalOrderId  The business's own id; its first 25 characters show on bank statements.
     * @param  CurrencyCode|string|null  $currency  The bank's default is GEL.
     * @param  array<PaymentMethod|string>  $paymentMethods  Empty: every method the business has activated is offered. Each one named must be activated.
     * @param  int|null  $ttl  Minutes the order can be paid for, 2 to 1440; the bank's default is 15.
     * @param  CaptureMethod|string|null  $capture  'manual' blocks the amount until it is confirmed or rejected.
     * @param  SaveCardType|null  $saveCard  Ask to save the paying card: recurrent for the customer's later payments, subscription for automatic charges. Alone it saved no card on the sandbox.
     * @param  OrderConfigDto|array<string, mixed>|null  $config  An array is sent as it is.
     * @param  float|null  $deliveryAmount  purchase_units.delivery.amount.
     * @param  float|null  $totalDiscountAmount  purchase_units.total_discount_amount.
     * @param  ApplicationType|null  $applicationType  For Apple Pay from the business's own page or app.
     *
     * @throws BogPaymentValidationException
     */
    public function __construct(
        public string $callbackUrl,
        public float $totalAmount,
        public array $basket,
        public ?string $externalOrderId = null,
        public CurrencyCode|string|null $currency = null,
        public ?string $successUrl = null,
        public ?string $failUrl = null,
        public array $paymentMethods = [],
        public ?int $ttl = null,
        public ?BuyerDto $buyer = null,
        public CaptureMethod|string|null $capture = null,
        public ?SaveCardType $saveCard = null,
        public OrderConfigDto|array|null $config = null,
        public ?float $deliveryAmount = null,
        public ?float $totalDiscountAmount = null,
        public ?ApplicationType $applicationType = null,
    ) {
        if (! str_starts_with(strtolower($callbackUrl), 'https://')) {
            throw new BogPaymentValidationException('The callback_url of an order must be an https address.');
        }
        if ($basket === []) {
            throw new BogPaymentValidationException('The basket of an order needs at least one item.');
        }
        foreach ($basket as $item) {
            if (! $item instanceof BasketItemDto) {
                throw new BogPaymentValidationException('Every basket item must be a BasketItemDto.');
            }
        }
        if ($ttl !== null && ($ttl < self::MIN_TTL || $ttl > self::MAX_TTL)) {
            throw new BogPaymentValidationException('The ttl of an order is '.self::MIN_TTL.' to '.self::MAX_TTL." minutes, {$ttl} given.");
        }
        if (is_string($capture) && CaptureMethod::tryFrom($capture) === null) {
            throw new BogPaymentValidationException("The capture of an order is 'automatic' or 'manual', not '{$capture}'.");
        }
        foreach ($paymentMethods as $method) {
            if (! $method instanceof PaymentMethod && (! is_string($method) || $method === '')) {
                throw new BogPaymentValidationException('Every payment method must be a PaymentMethod or its name.');
            }
        }
    }

    /**
     * Convert the DTO to the BOG Payments API request format.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $present = static fn (mixed $value): bool => $value !== null;

        $data = ['callback_url' => $this->callbackUrl];

        if ($this->externalOrderId !== null) {
            $data['external_order_id'] = $this->externalOrderId;
        }

        $data['purchase_units'] = array_filter([
            'currency' => $this->currency instanceof CurrencyCode ? $this->currency->value : $this->currency,
            'total_amount' => $this->totalAmount,
            'basket' => array_map(
                static fn (BasketItemDto $item): array => $item->toArray(),
                array_values($this->basket),
            ),
            'delivery' => $this->deliveryAmount !== null ? ['amount' => $this->deliveryAmount] : null,
            'total_discount_amount' => $this->totalDiscountAmount,
        ], $present);

        $redirects = array_filter(['success' => $this->successUrl, 'fail' => $this->failUrl], $present);
        if ($redirects !== []) {
            $data['redirect_urls'] = $redirects;
        }

        $buyer = $this->buyer?->toArray() ?? [];
        if ($buyer !== []) {
            $data['buyer'] = $buyer;
        }

        if ($this->paymentMethods !== []) {
            $data['payment_method'] = array_map(
                static fn (PaymentMethod|string $method): string => $method instanceof PaymentMethod ? $method->value : $method,
                array_values($this->paymentMethods),
            );
        }

        if ($this->ttl !== null) {
            $data['ttl'] = $this->ttl;
        }

        if ($this->capture !== null) {
            $data['capture'] = $this->capture instanceof CaptureMethod ? $this->capture->value : $this->capture;
        }

        if ($this->saveCard !== null) {
            $data['save_card'] = $this->saveCard->value;
        }

        if ($this->applicationType !== null) {
            $data['application_type'] = $this->applicationType->value;
        }

        $config = $this->config instanceof OrderConfigDto ? $this->config->toArray() : ($this->config ?? []);
        if ($config !== []) {
            $data['config'] = $config;
        }

        return $data;
    }
}
