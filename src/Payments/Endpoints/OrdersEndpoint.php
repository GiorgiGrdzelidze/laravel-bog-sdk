<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\BogSdk\Payments\Endpoints;

use GiorgiGrdzelidze\BogSdk\Http\HttpClient;
use GiorgiGrdzelidze\BogSdk\Payments\Dto\CreateOrderRequestDto;
use GiorgiGrdzelidze\BogSdk\Payments\Dto\CreateOrderResponseDto;
use GiorgiGrdzelidze\BogSdk\Payments\Dto\OrderDetailsDto;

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
     * @param  string|null  $language  Language of the payment page: 'ka' (the bank's default) or 'en'.
     * @param  string|null  $theme  Payment page theme: 'light' (the bank's default) or 'dark'.
     */
    public function create(
        CreateOrderRequestDto $request,
        ?string $idempotencyKey = null,
        ?string $language = null,
        ?string $theme = null,
    ): CreateOrderResponseDto {
        $headers = array_filter([
            'Idempotency-Key' => $idempotencyKey,
            'Accept-Language' => $language,
            'Theme' => $theme,
        ], static fn (?string $value): bool => $value !== null && $value !== '');

        $data = $this->http->post('payments', $this->baseUrl.'/ecommerce/orders', $request->toArray(), $headers);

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
     * The bank answers that the request was received (key, message, action_id);
     * the refund itself is reported by callback and in the order details.
     *
     * @param  string  $orderId  The BOG order UUID.
     * @param  float|null  $amount  Partial refund amount, or null for full refund.
     * @param  string|null  $idempotencyKey  UUID v4; a repeated request with the same key is not carried out twice.
     * @return array<string, mixed>
     */
    public function refund(string $orderId, ?float $amount = null, ?string $idempotencyKey = null): array
    {
        $body = $amount !== null ? ['amount' => $amount] : [];

        return $this->http->post('payments', $this->baseUrl.'/payment/refund/'.$orderId, $body, $this->idempotency($idempotencyKey));
    }

    /**
     * Reject a pre-authorized (capture=manual) order in full and release the blocked amount.
     *
     * @param  string|null  $description  Reason for the rejection.
     * @param  string|null  $idempotencyKey  UUID v4; a repeated request with the same key is not carried out twice.
     * @return array<string, mixed>
     */
    public function cancel(string $orderId, ?string $description = null, ?string $idempotencyKey = null): array
    {
        $body = $description !== null ? ['description' => $description] : [];

        return $this->http->post('payments', $this->baseUrl.'/payment/authorization/cancel/'.$orderId, $body, $this->idempotency($idempotencyKey));
    }

    /**
     * Confirm a pre-authorized (capture=manual) order.
     *
     * @param  string  $orderId  The BOG order UUID.
     * @param  float|null  $amount  Amount to capture, or null for full amount.
     * @param  string|null  $description  Reason for the confirmation.
     * @param  string|null  $idempotencyKey  UUID v4; a repeated request with the same key is not carried out twice.
     * @return array<string, mixed>
     */
    public function confirm(string $orderId, ?float $amount = null, ?string $description = null, ?string $idempotencyKey = null): array
    {
        $body = array_filter([
            'amount' => $amount,
            'description' => $description,
        ], static fn (float|string|null $value): bool => $value !== null);

        return $this->http->post('payments', $this->baseUrl.'/payment/authorization/approve/'.$orderId, $body, $this->idempotency($idempotencyKey));
    }

    /**
     * @return array<string, string>
     */
    private function idempotency(?string $key): array
    {
        return $key !== null && $key !== '' ? ['Idempotency-Key' => $key] : [];
    }
}
