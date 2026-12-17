<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\BogSdk\Payments\Endpoints;

use GiorgiGrdzelidze\BogSdk\Exceptions\BogPaymentValidationException;
use GiorgiGrdzelidze\BogSdk\Http\HttpClient;
use GiorgiGrdzelidze\BogSdk\Payments\Dto\ApplePayPaymentDto;
use GiorgiGrdzelidze\BogSdk\Payments\Support\Headers;

/**
 * Payments endpoint for Apple Pay from the business's own page or app.
 *
 * The order is created with payment_method ['apple_pay'] and config.apple_pay.external true
 * (OrderConfigDto::$applePayExternal); its answer carries Apple's result and the address accept() posts to.
 */
final class ApplePayEndpoint
{
    public function __construct(
        private readonly HttpClient $http,
        private readonly string $baseUrl,
    ) {}

    /**
     * Complete an Apple Pay payment started on the business's own page.
     *
     * @param  string  $orderId  The order created for the payment.
     * @param  string  $applePayToken  The whole string the Apple Pay SDK gave, unchanged.
     * @param  string|null  $idempotencyKey  UUID v4; a repeated request with the same key is not carried out twice.
     *
     * @throws BogPaymentValidationException For an empty token.
     */
    public function accept(string $orderId, string $applePayToken, ?string $idempotencyKey = null): ApplePayPaymentDto
    {
        if ($applePayToken === '') {
            throw new BogPaymentValidationException('Accepting an Apple Pay payment needs the apple_pay_token.');
        }

        $data = $this->http->post(
            'payments',
            $this->baseUrl.'/ecommerce/orders/'.$orderId.'/payment',
            ['apple_pay_token' => $applePayToken],
            Headers::of($idempotencyKey),
        );

        return ApplePayPaymentDto::fromArray($data);
    }
}
