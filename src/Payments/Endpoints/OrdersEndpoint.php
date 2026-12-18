<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\BogSdk\Payments\Endpoints;

use GiorgiGrdzelidze\BogSdk\Exceptions\BogHttpException;
use GiorgiGrdzelidze\BogSdk\Exceptions\BogPaymentDeclinedException;
use GiorgiGrdzelidze\BogSdk\Exceptions\BogPaymentValidationException;
use GiorgiGrdzelidze\BogSdk\Http\HttpClient;
use GiorgiGrdzelidze\BogSdk\Payments\Dto\ActionReceivedDto;
use GiorgiGrdzelidze\BogSdk\Payments\Dto\CreateOrderRequestDto;
use GiorgiGrdzelidze\BogSdk\Payments\Dto\CreateOrderResponseDto;
use GiorgiGrdzelidze\BogSdk\Payments\Dto\OrderDetailsDto;
use GiorgiGrdzelidze\BogSdk\Payments\Enums\Language;
use GiorgiGrdzelidze\BogSdk\Payments\Enums\Theme;
use GiorgiGrdzelidze\BogSdk\Payments\Support\Declined;
use GiorgiGrdzelidze\BogSdk\Payments\Support\Headers;

/**
 * Payments endpoint for e-commerce order operations.
 */
final class OrdersEndpoint
{
    public function __construct(
        private readonly HttpClient $http,
        private readonly string $baseUrl,
    ) {}

    /**
     * Create a new e-commerce payment order.
     *
     * @param  string|null  $idempotencyKey  UUID v4; a repeated request with the same key is not carried out twice.
     * @param  Language|string|null  $language  Language of the payment page: 'ka' (the bank's default) or 'en'.
     * @param  Theme|string|null  $theme  Payment page theme: 'light' (the bank's default) or 'dark'.
     *
     * @throws BogPaymentValidationException For a language or theme the bank does not list.
     */
    public function create(
        CreateOrderRequestDto $request,
        ?string $idempotencyKey = null,
        Language|string|null $language = null,
        Theme|string|null $theme = null,
    ): CreateOrderResponseDto {
        $data = $this->http->post(
            'payments',
            $this->baseUrl.'/ecommerce/orders',
            $request->toArray(),
            Headers::of($idempotencyKey, $language, $theme),
        );

        return CreateOrderResponseDto::fromArray($data);
    }

    /**
     * Create an order to be paid by a card saved earlier: the customer still goes to the payment page,
     * but enters no card details. Request, headers and answer are those of create().
     *
     * @param  string  $parentOrderId  The order the card was saved on.
     *
     * @throws BogPaymentDeclinedException When the bank refuses the saved card outright, e.g. an expired one.
     * @throws BogPaymentValidationException For a language or theme the bank does not list.
     */
    public function createWithSavedCard(
        string $parentOrderId,
        CreateOrderRequestDto $request,
        ?string $idempotencyKey = null,
        Language|string|null $language = null,
        Theme|string|null $theme = null,
    ): CreateOrderResponseDto {
        $headers = Headers::of($idempotencyKey, $language, $theme);

        try {
            $data = $this->http->post('payments', $this->baseUrl.'/ecommerce/orders/'.$parentOrderId, $request->toArray(), $headers);
        } catch (BogHttpException $e) {
            throw Declined::orSame($e);
        }

        return CreateOrderResponseDto::fromArray($data);
    }

    /**
     * Get order details and payment status by order ID.
     */
    public function get(string $orderId): OrderDetailsDto
    {
        $data = $this->http->get('payments', $this->baseUrl.'/receipt/'.$orderId);

        return OrderDetailsDto::fromArray($data);
    }

    /**
     * Refund an order (full or partial).
     *
     * The bank answers that the request was received; the refund itself is reported by callback
     * and in the order's actions.
     *
     * @param  string  $orderId  The BOG order UUID.
     * @param  float|null  $amount  Partial refund amount, or null for a full refund. Sent as a JSON number, as the docs type it; their curl sample sends the string "10.5".
     * @param  string|null  $idempotencyKey  UUID v4; a repeated request with the same key is not carried out twice.
     */
    public function refund(string $orderId, ?float $amount = null, ?string $idempotencyKey = null): ActionReceivedDto
    {
        $body = $amount !== null ? ['amount' => $amount] : [];

        return ActionReceivedDto::fromArray(
            $this->http->post('payments', $this->baseUrl.'/payment/refund/'.$orderId, $body, Headers::of($idempotencyKey)),
        );
    }

    /**
     * Reject a pre-authorized (capture=manual) order in full and release the blocked amount. On the sandbox
     * the order's status was "refunded" afterwards.
     *
     * @param  string|null  $description  Reason for the rejection.
     * @param  string|null  $idempotencyKey  UUID v4; a repeated request with the same key is not carried out twice.
     */
    public function cancel(string $orderId, ?string $description = null, ?string $idempotencyKey = null): ActionReceivedDto
    {
        $body = $description !== null ? ['description' => $description] : [];

        return ActionReceivedDto::fromArray(
            $this->http->post('payments', $this->baseUrl.'/payment/authorization/cancel/'.$orderId, $body, Headers::of($idempotencyKey)),
        );
    }

    /**
     * Confirm a pre-authorized (capture=manual) order.
     *
     * @param  string  $orderId  The BOG order UUID.
     * @param  float|null  $amount  Amount to capture, or null for the whole blocked amount. Sent as a JSON number, as the docs type it; their curl sample sends the string "10.5".
     * @param  string|null  $description  Reason for the confirmation.
     * @param  string|null  $idempotencyKey  UUID v4; a repeated request with the same key is not carried out twice.
     */
    public function confirm(string $orderId, ?float $amount = null, ?string $description = null, ?string $idempotencyKey = null): ActionReceivedDto
    {
        $body = array_filter([
            'amount' => $amount,
            'description' => $description,
        ], static fn (float|string|null $value): bool => $value !== null);

        return ActionReceivedDto::fromArray(
            $this->http->post('payments', $this->baseUrl.'/payment/authorization/approve/'.$orderId, $body, Headers::of($idempotencyKey)),
        );
    }
}
