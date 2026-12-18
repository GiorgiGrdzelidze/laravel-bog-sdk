<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\BogSdk\Payments\Endpoints;

use GiorgiGrdzelidze\BogSdk\Exceptions\BogHttpException;
use GiorgiGrdzelidze\BogSdk\Exceptions\BogPaymentDeclinedException;
use GiorgiGrdzelidze\BogSdk\Http\HttpClient;
use GiorgiGrdzelidze\BogSdk\Payments\Dto\CreateOrderResponseDto;
use GiorgiGrdzelidze\BogSdk\Payments\Support\Declined;
use GiorgiGrdzelidze\BogSdk\Payments\Support\Headers;

/**
 * Payments endpoint for saved cards: saving one on an order, charging it without the customer, deleting it.
 *
 * To let the customer pay by a saved card on the payment page, see OrdersEndpoint::createWithSavedCard().
 */
final class CardChargesEndpoint
{
    public function __construct(
        private readonly HttpClient $http,
        private readonly string $baseUrl,
    ) {}

    /**
     * Ask the bank to save the card the order is paid with, for later payments the customer starts.
     *
     * Call it after the order request and before sending the customer to the payment page; the card is
     * saved when the card payment succeeds, under this order's id. The bank answers 202; its documentation
     * shows no body, its sandbox sends a small JSON one, and this method returns nothing either way.
     * The docs do not say how this call relates to save_card in the order request; on the sandbox this call
     * saved the card and save_card alone, on the one order tried, did not.
     *
     * @param  string|null  $idempotencyKey  UUID v4; a repeated request with the same key is not carried out twice.
     */
    public function saveCardForRecurring(string $orderId, ?string $idempotencyKey = null): void
    {
        $this->http->put('payments', $this->baseUrl.'/orders/'.$orderId.'/cards', [], Headers::of($idempotencyKey));
    }

    /**
     * Ask the bank to save the card the order is paid with, for automatic charges without the customer.
     *
     * Call it after the order request and before sending the customer to the payment page; the card is
     * saved when a card, Google Pay or Apple Pay payment succeeds, under this order's id. The bank answers 202;
     * its documentation shows no body, its sandbox sends a small JSON one, and this method returns nothing either way.
     *
     * @param  string|null  $idempotencyKey  UUID v4; a repeated request with the same key is not carried out twice.
     */
    public function saveCardForAutomatic(string $orderId, ?string $idempotencyKey = null): void
    {
        $this->http->put('payments', $this->baseUrl.'/orders/'.$orderId.'/subscriptions', [], Headers::of($idempotencyKey));
    }

    /**
     * Charge a card saved for automatic payments, without the customer.
     *
     * Amount, currency, buyer and the rest are those of the parent order; only the two values below can
     * be given, and each falls back to the parent order's when left out. The answer has no redirect address.
     * An answer is not a payment: on the sandbox a charge the bank then refused was still answered 201, and
     * the refusal stood in the new order's details.
     *
     * @param  string  $parentOrderId  The order the card was saved on for automatic payments.
     * @param  string|null  $callbackUrl  Where the bank reports the outcome.
     * @param  string|null  $externalOrderId  The business's own id of this payment.
     * @param  string|null  $idempotencyKey  UUID v4; a repeated request with the same key is not carried out twice.
     *
     * @throws BogPaymentDeclinedException When the bank refuses the saved card outright, e.g. an expired one.
     */
    public function chargeAutomatically(
        string $parentOrderId,
        ?string $callbackUrl = null,
        ?string $externalOrderId = null,
        ?string $idempotencyKey = null,
    ): CreateOrderResponseDto {
        $body = array_filter([
            'callback_url' => $callbackUrl,
            'external_order_id' => $externalOrderId,
        ], static fn (?string $value): bool => $value !== null && $value !== '');

        try {
            $data = $this->http->post('payments', $this->baseUrl.'/ecommerce/orders/'.$parentOrderId.'/subscribe', $body, Headers::of($idempotencyKey));
        } catch (BogHttpException $e) {
            throw Declined::orSame($e);
        }

        return CreateOrderResponseDto::fromArray($data);
    }

    /**
     * Delete the card saved on an order. The bank documents a 202 with no body, its sandbox sends a small JSON
     * one, and this method returns nothing either way.
     *
     * @param  string  $parentOrderId  The order the card was saved on.
     * @param  string|null  $idempotencyKey  UUID v4; a repeated request with the same key is not carried out twice.
     */
    public function deleteCard(string $parentOrderId, ?string $idempotencyKey = null): void
    {
        $this->http->delete('payments', $this->baseUrl.'/charges/card/'.$parentOrderId, [], Headers::of($idempotencyKey));
    }
}
