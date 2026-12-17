<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\BogSdk\Payments;

use GiorgiGrdzelidze\BogSdk\Exceptions\BogInvalidSignatureException;
use GiorgiGrdzelidze\BogSdk\Http\HttpClient;
use GiorgiGrdzelidze\BogSdk\Payments\Dto\OrderCallbackDto;
use GiorgiGrdzelidze\BogSdk\Payments\Endpoints\ApplePayEndpoint;
use GiorgiGrdzelidze\BogSdk\Payments\Endpoints\CardChargesEndpoint;
use GiorgiGrdzelidze\BogSdk\Payments\Endpoints\OrdersEndpoint;
use GiorgiGrdzelidze\BogSdk\Support\SignatureVerifier;

/**
 * BOG Payments v1 API client.
 *
 * Provides access to e-commerce orders, saved cards, Apple Pay acceptance and callback signature verification.
 * A split payment and a Google Pay token are part of the order request (OrderConfigDto).
 */
final class PaymentsClient
{
    private ?OrdersEndpoint $ordersEndpoint = null;

    private ?CardChargesEndpoint $cardChargesEndpoint = null;

    private ?ApplePayEndpoint $applePayEndpoint = null;

    public function __construct(
        private readonly HttpClient $http,
        private readonly string $baseUrl,
        private readonly SignatureVerifier $signatureVerifier,
    ) {}

    /**
     * Get the orders endpoint for creating, querying, refunding, and confirming orders, and paying by a saved card.
     */
    public function orders(): OrdersEndpoint
    {
        return $this->ordersEndpoint ??= new OrdersEndpoint($this->http, $this->baseUrl);
    }

    /**
     * Get the saved-card endpoint: save a card on an order, charge it automatically, delete it.
     */
    public function cardCharges(): CardChargesEndpoint
    {
        return $this->cardChargesEndpoint ??= new CardChargesEndpoint($this->http, $this->baseUrl);
    }

    /**
     * Get the Apple Pay endpoint for accepting a payment made on the business's own page.
     */
    public function applePay(): ApplePayEndpoint
    {
        return $this->applePayEndpoint ??= new ApplePayEndpoint($this->http, $this->baseUrl);
    }

    /**
     * Verify a BOG callback signature and return the parsed callback DTO.
     *
     * @param  string  $rawBody  The raw request body from the callback.
     * @param  string  $signatureHeader  The Callback-Signature header value (base64-encoded).
     *
     * @throws BogInvalidSignatureException If the signature is invalid or the body is not a JSON object.
     */
    public function verifyCallback(string $rawBody, string $signatureHeader): OrderCallbackDto
    {
        $this->signatureVerifier->verifyOrFail($rawBody, $signatureHeader);

        // read as an object first: an empty list and an empty object are the same array
        if (! json_decode($rawBody) instanceof \stdClass) {
            throw new BogInvalidSignatureException('Callback body is not a JSON object.');
        }
        /** @var array<string, mixed> $data */
        $data = json_decode($rawBody, true);

        return OrderCallbackDto::fromArray($data);
    }
}
