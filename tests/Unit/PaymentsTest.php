<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\BogSdk\Tests\Unit;

use GiorgiGrdzelidze\BogSdk\BogClient;
use GiorgiGrdzelidze\BogSdk\BogSdkServiceProvider;
use GiorgiGrdzelidze\BogSdk\Exceptions\BogHttpException;
use GiorgiGrdzelidze\BogSdk\Exceptions\BogInvalidSignatureException;
use GiorgiGrdzelidze\BogSdk\Exceptions\BogPaymentDeclinedException;
use GiorgiGrdzelidze\BogSdk\Exceptions\BogPaymentValidationException;
use GiorgiGrdzelidze\BogSdk\Payments\Dto\ActionReceivedDto;
use GiorgiGrdzelidze\BogSdk\Payments\Dto\ApplePayPaymentDto;
use GiorgiGrdzelidze\BogSdk\Payments\Dto\BasketItemDto;
use GiorgiGrdzelidze\BogSdk\Payments\Dto\BuyerDto;
use GiorgiGrdzelidze\BogSdk\Payments\Dto\CreateOrderRequestDto;
use GiorgiGrdzelidze\BogSdk\Payments\Dto\CreateOrderResponseDto;
use GiorgiGrdzelidze\BogSdk\Payments\Dto\OrderCallbackDto;
use GiorgiGrdzelidze\BogSdk\Payments\Dto\OrderConfigDto;
use GiorgiGrdzelidze\BogSdk\Payments\Dto\OrderDetailsDto;
use GiorgiGrdzelidze\BogSdk\Payments\Endpoints\ApplePayEndpoint;
use GiorgiGrdzelidze\BogSdk\Payments\Endpoints\CardChargesEndpoint;
use GiorgiGrdzelidze\BogSdk\Payments\Enums\Language;
use GiorgiGrdzelidze\BogSdk\Payments\Enums\OrderStatus;
use GiorgiGrdzelidze\BogSdk\Payments\Enums\PaymentMethod;
use GiorgiGrdzelidze\BogSdk\Payments\Enums\PaymentResponseCode;
use GiorgiGrdzelidze\BogSdk\Payments\Enums\Theme;
use GiorgiGrdzelidze\BogSdk\Payments\PaymentsClient;
use GiorgiGrdzelidze\BogSdk\Support\BogPublicKeys;
use GiorgiGrdzelidze\BogSdk\Tests\TestCase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\ServiceProvider;

final class PaymentsTest extends TestCase
{
    private const string BASE = 'https://api-test.bog.ge/payments/v1';

    private const string EXPIRED = 'Payment declined because the card has expired';

    /**
     * @param  array<string, mixed>|string  $answer
     */
    private function fakeBank(array|string $answer = [], int $status = 200): void
    {
        Http::fake([
            'oauth2-test.bog.ge/*' => Http::response(['access_token' => 'payments-token', 'expires_in' => 3600, 'token_type' => 'Bearer']),
            'api-test.bog.ge/payments/v1/*' => Http::response($answer, $status),
        ]);
    }

    private function payments(): PaymentsClient
    {
        return $this->app->make(BogClient::class)->payments();
    }

    /**
     * The one request that went to the Payments API.
     */
    private function sent(): Request
    {
        $sent = Http::recorded(fn (Request $r): bool => str_starts_with($r->url(), self::BASE))->values();
        $this->assertCount(1, $sent);

        return $sent[0][0];
    }

    /**
     * @return array<string, mixed>
     */
    private function body(Request $request): array
    {
        return json_decode($request->body(), true, flags: JSON_THROW_ON_ERROR);
    }

    private function order(): CreateOrderRequestDto
    {
        return new CreateOrderRequestDto(
            callbackUrl: 'https://merchant.example/callback',
            totalAmount: 12.34,
            basket: [new BasketItemDto('sku-1', 'Test product', 1, 12.34)],
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function receipt(): array
    {
        return json_decode((string) file_get_contents(__DIR__.'/../Fixtures/payments-receipt.json'), true, flags: JSON_THROW_ON_ERROR);
    }

    public function test_an_order_request_goes_out_as_an_application_builds_it(): void
    {
        $this->fakeBank([
            'id' => 'order-uuid-123',
            '_links' => [
                'details' => ['href' => 'https://api.bog.ge/payments/v1/receipt/order-uuid-123'],
                'redirect' => ['href' => 'https://payment.bog.ge/?order_id=order-uuid-123'],
            ],
        ]);

        // named arguments in their 1.x order, as an application written against 1.x passes them
        $request = new CreateOrderRequestDto(
            callbackUrl: 'https://merchant.example/callback',
            externalOrderId: 'MERCHANT-001',
            currency: 'GEL',
            totalAmount: 55.5,
            basket: [new BasketItemDto(productId: 'sku-1', description: 'Test product', quantity: 2, unitPrice: 30.25)],
            successUrl: 'https://merchant.example/success',
            failUrl: 'https://merchant.example/fail',
            paymentMethods: ['card'],
            ttl: 20,
            buyer: new BuyerDto('Test User', 'test@example.com', '+995599000000'),
            deliveryAmount: 5.00,
            totalDiscountAmount: 10.00,
        );

        $response = $this->payments()->orders()->create($request, idempotencyKey: 'key-create-1', language: 'en');

        $this->assertInstanceOf(CreateOrderResponseDto::class, $response);
        $this->assertSame('order-uuid-123', $response->id);
        $this->assertSame('https://payment.bog.ge/?order_id=order-uuid-123', $response->redirectUrl);
        $this->assertSame('https://api.bog.ge/payments/v1/receipt/order-uuid-123', $response->detailsUrl);
        $this->assertNull($response->status);
        $this->assertNull($response->orderDetails);
        $this->assertNull($response->applePayResult);
        $this->assertNull($response->acceptUrl);

        $sent = $this->sent();
        $this->assertSame('POST', $sent->method());
        $this->assertSame(self::BASE.'/ecommerce/orders', $sent->url());
        $this->assertSame(['Bearer payments-token'], $sent->header('Authorization'));
        $this->assertSame(['application/json'], $sent->header('Content-Type'));
        $this->assertSame(['key-create-1'], $sent->header('Idempotency-Key'));
        $this->assertSame(['en'], $sent->header('Accept-Language'));
        $this->assertFalse($sent->hasHeader('Theme'));
        $this->assertSame([
            'callback_url' => 'https://merchant.example/callback',
            'external_order_id' => 'MERCHANT-001',
            'purchase_units' => [
                'currency' => 'GEL',
                'total_amount' => 55.5,
                'basket' => [['product_id' => 'sku-1', 'description' => 'Test product', 'quantity' => 2, 'unit_price' => 30.25]],
                // a whole amount goes out as the JSON number 5, as the docs write theirs
                'delivery' => ['amount' => 5],
                'total_discount_amount' => 10,
            ],
            'redirect_urls' => ['success' => 'https://merchant.example/success', 'fail' => 'https://merchant.example/fail'],
            'buyer' => ['full_name' => 'Test User', 'masked_email' => 'test@example.com', 'masked_phone' => '+995599000000'],
            'payment_method' => ['card'],
            'ttl' => 20,
        ], $this->body($sent));
    }

    public function test_an_order_with_nothing_optional_sends_only_what_the_bank_requires(): void
    {
        $this->fakeBank(['id' => 'order-uuid-123']);

        $this->payments()->orders()->create($this->order());

        $sent = $this->sent();
        // no payment_method: the bank then offers every method the business has activated; no ttl, no capture
        $this->assertSame(
            '{"callback_url":"https:\/\/merchant.example\/callback","purchase_units":{"total_amount":12.34,"basket":[{"product_id":"sku-1","description":"Test product","quantity":1,"unit_price":12.34}]}}',
            $sent->body(),
        );
        $this->assertFalse($sent->hasHeader('Idempotency-Key'));
        $this->assertFalse($sent->hasHeader('Accept-Language'));
        $this->assertFalse($sent->hasHeader('Theme'));
    }

    public function test_language_and_theme_are_sent_from_a_case_or_its_value(): void
    {
        $this->fakeBank(['id' => 'order-uuid-123']);
        $orders = $this->payments()->orders();

        $orders->create($this->order(), language: Language::KA, theme: Theme::DARK);
        $orders->create($this->order(), language: 'ka', theme: 'dark');

        $sent = Http::recorded(fn (Request $r): bool => str_starts_with($r->url(), self::BASE))->values();
        $this->assertCount(2, $sent);
        foreach ($sent as [$request]) {
            $this->assertSame(['ka'], $request->header('Accept-Language'));
            $this->assertSame(['dark'], $request->header('Theme'));
        }
    }

    public function test_a_language_or_theme_the_bank_does_not_list_is_refused_before_anything_is_sent(): void
    {
        $this->fakeBank(['id' => 'order-uuid-123']);
        $orders = $this->payments()->orders();

        foreach ([['language' => 'ru'], ['language' => 'KA'], ['theme' => 'blue'], ['theme' => 'Dark']] as $extras) {
            try {
                $orders->create($this->order(), ...$extras);
                $this->fail('accepted '.json_encode($extras));
            } catch (BogPaymentValidationException $e) {
                $this->assertStringContainsString((string) current($extras), $e->getMessage());
            }
            try {
                $orders->createWithSavedCard('parent-1', $this->order(), ...$extras);
                $this->fail('accepted '.json_encode($extras));
            } catch (BogPaymentValidationException $e) {
                $this->assertStringContainsString((string) current($extras), $e->getMessage());
            }
        }

        Http::assertNothingSent();
    }

    public function test_empty_strings_are_not_sent_as_headers(): void
    {
        $this->fakeBank(['id' => 'order-uuid-123', 'key' => 'request_received']);
        $payments = $this->payments();
        $orders = $payments->orders();

        $orders->create($this->order(), idempotencyKey: '', language: '', theme: '');
        $orders->createWithSavedCard('parent-1', $this->order(), '', '', '');
        $orders->refund('order-uuid-123', 5.00, '');
        $orders->cancel('order-uuid-123', null, '');
        $orders->confirm('order-uuid-123', null, null, '');
        $payments->cardCharges()->saveCardForRecurring('order-uuid-123', '');
        $payments->cardCharges()->saveCardForAutomatic('order-uuid-123', '');
        $payments->cardCharges()->chargeAutomatically('parent-1', '', '', '');
        $payments->cardCharges()->deleteCard('order-uuid-123', '');
        $payments->applePay()->accept('order-uuid-123', 'token', '');

        Http::assertSentCount(11);
        Http::assertNotSent(fn (Request $r): bool => $r->hasHeader('Idempotency-Key') || $r->hasHeader('Accept-Language') || $r->hasHeader('Theme'));
        // an empty callback address or id of an automatic payment is left out too
        Http::assertSent(fn (Request $r): bool => str_ends_with($r->url(), '/subscribe') && $r->body() === '{}');
    }

    public function test_google_pay_from_the_business_page_goes_in_the_order_and_its_answer_is_read(): void
    {
        $this->fakeBank([
            'id' => 'order-uuid-123',
            'status' => 'completed',
            'order_details' => $this->receipt(),
            '_links' => [
                'details' => ['href' => 'https://api.bog.ge/payments/v1/receipt/order-uuid-123'],
                'redirect' => ['href' => 'https://payment.bog.ge/api/3ds/post-form?fieldName=a&fieldValue=b&baseUrl=c'],
            ],
        ]);

        $response = $this->payments()->orders()->create(new CreateOrderRequestDto(
            callbackUrl: 'https://merchant.example/callback',
            totalAmount: 1.0,
            basket: [new BasketItemDto('product123', null, 1, 1.0)],
            paymentMethods: [PaymentMethod::GOOGLE_PAY],
            config: new OrderConfigDto(googlePayToken: '{"signature":"MEQ","protocolVersion":"ECv2"}', googlePayExternal: true),
        ));

        $this->assertSame([
            'callback_url' => 'https://merchant.example/callback',
            'purchase_units' => ['total_amount' => 1, 'basket' => [['product_id' => 'product123', 'quantity' => 1, 'unit_price' => 1]]],
            'payment_method' => ['google_pay'],
            'config' => ['google_pay' => ['external' => true, 'google_pay_token' => '{"signature":"MEQ","protocolVersion":"ECv2"}']],
        ], $this->body($this->sent()));

        $this->assertSame('completed', $response->status);
        $this->assertInstanceOf(OrderDetailsDto::class, $response->orderDetails);
        $this->assertSame('a767a276-cddd-43ec-9db3-9f9b39eee02d', $response->orderDetails->id);
        $this->assertSame('https://payment.bog.ge/api/3ds/post-form?fieldName=a&fieldValue=b&baseUrl=c', $response->redirectUrl);
        $this->assertSame('https://api.bog.ge/payments/v1/receipt/order-uuid-123', $response->detailsUrl);
    }

    public function test_apple_pay_from_the_business_page_answers_with_apples_result_and_the_accept_address(): void
    {
        $answer = [
            'id' => 'order-uuid-123',
            'result' => ['merchantSessionIdentifier' => 'SSH1', 'nonce' => 'n-1'],
            '_links' => ['accept' => ['href' => 'https://api.bog.ge/payments/v1/ecommerce/orders/order-uuid-123/payment']],
        ];
        $this->fakeBank($answer);

        $response = $this->payments()->orders()->create(new CreateOrderRequestDto(
            callbackUrl: 'https://merchant.example/callback',
            totalAmount: 1.0,
            basket: [new BasketItemDto('product123', null, 1, 1.0)],
            paymentMethods: ['apple_pay'],
            config: new OrderConfigDto(applePayExternal: true),
        ));

        $body = $this->body($this->sent());
        $this->assertSame(['apple_pay'], $body['payment_method']);
        $this->assertSame(['apple_pay' => ['external' => true]], $body['config']);

        $this->assertSame('order-uuid-123', $response->id);
        $this->assertSame(['merchantSessionIdentifier' => 'SSH1', 'nonce' => 'n-1'], $response->applePayResult);
        $this->assertSame('https://api.bog.ge/payments/v1/ecommerce/orders/order-uuid-123/payment', $response->acceptUrl);
        $this->assertNull($response->redirectUrl);
        $this->assertNull($response->detailsUrl);
        $this->assertSame($answer, $response->rawData);
    }

    public function test_apple_pay_is_accepted_at_the_orders_payment_address_with_the_token(): void
    {
        $this->fakeBank([
            'id' => 'order-uuid-123',
            'status' => 'completed',
            'order_details' => $this->receipt(),
            '_links' => ['details' => ['href' => 'https://api.bog.ge/payments/v1/receipt/order-uuid-123']],
        ]);

        $token = '{"token":{"paymentData":{"version":"EC_v1","data":"V2Vy"}}}';
        $payment = $this->payments()->applePay()->accept('order-uuid-123', $token, 'key-accept-1');

        $sent = $this->sent();
        $this->assertSame('POST', $sent->method());
        $this->assertSame(self::BASE.'/ecommerce/orders/order-uuid-123/payment', $sent->url());
        $this->assertSame(['Bearer payments-token'], $sent->header('Authorization'));
        $this->assertSame(['application/json'], $sent->header('Content-Type'));
        $this->assertSame(['key-accept-1'], $sent->header('Idempotency-Key'));
        $this->assertSame(['apple_pay_token' => $token], $this->body($sent));

        $this->assertInstanceOf(ApplePayPaymentDto::class, $payment);
        $this->assertSame('order-uuid-123', $payment->id);
        $this->assertSame('completed', $payment->status);
        $this->assertSame('https://api.bog.ge/payments/v1/receipt/order-uuid-123', $payment->detailsUrl);
        $this->assertSame('refunded', $payment->orderDetails?->statusKey);
        $this->assertSame('completed', $payment->rawData['status']);
    }

    public function test_apple_pay_accept_without_a_key_sends_none_and_without_a_token_sends_nothing(): void
    {
        $this->fakeBank(['id' => 'order-uuid-123']);

        $payment = $this->payments()->applePay()->accept('order-uuid-123', 'token');
        $this->assertFalse($this->sent()->hasHeader('Idempotency-Key'));
        $this->assertNull($payment->status);
        $this->assertNull($payment->orderDetails);
        $this->assertNull($payment->detailsUrl);

        try {
            $this->payments()->applePay()->accept('order-uuid-123', '');
            $this->fail('an empty token was sent');
        } catch (BogPaymentValidationException $e) {
            $this->assertStringContainsString('apple_pay_token', $e->getMessage());
        }
        Http::assertSentCount(2);
    }

    public function test_an_order_by_a_saved_card_is_an_order_request_to_the_parent_orders_address(): void
    {
        $this->fakeBank([
            'id' => 'child-order-1',
            '_links' => [
                'details' => ['href' => 'https://api.bog.ge/payments/v1/receipt/child-order-1'],
                'redirect' => ['href' => 'https://payment.bog.ge/?order_id=child-order-1'],
            ],
        ]);

        $response = $this->payments()->orders()->createWithSavedCard('parent-order-1', $this->order(), 'key-saved-1', Language::EN, Theme::DARK);

        $sent = $this->sent();
        $this->assertSame('POST', $sent->method());
        $this->assertSame(self::BASE.'/ecommerce/orders/parent-order-1', $sent->url());
        $this->assertSame(['Bearer payments-token'], $sent->header('Authorization'));
        $this->assertSame(['application/json'], $sent->header('Content-Type'));
        $this->assertSame(['key-saved-1'], $sent->header('Idempotency-Key'));
        $this->assertSame(['en'], $sent->header('Accept-Language'));
        $this->assertSame(['dark'], $sent->header('Theme'));
        $this->assertSame($this->order()->toArray(), $this->body($sent));
        $this->assertSame(['callback_url', 'purchase_units'], array_keys($this->body($sent)));

        $this->assertSame('child-order-1', $response->id);
        $this->assertSame('https://payment.bog.ge/?order_id=child-order-1', $response->redirectUrl);
    }

    public function test_an_expired_saved_card_is_a_declined_payment_and_still_an_http_error(): void
    {
        $this->fakeBank(['message' => self::EXPIRED], 400);

        $calls = [
            fn () => $this->payments()->orders()->createWithSavedCard('parent-order-1', $this->order()),
            fn () => $this->payments()->cardCharges()->chargeAutomatically('parent-order-1'),
        ];

        foreach ($calls as $call) {
            try {
                $call();
                $this->fail('no exception');
            } catch (BogHttpException $e) {
                $this->assertInstanceOf(BogPaymentDeclinedException::class, $e);
                $this->assertSame(PaymentResponseCode::CARD_EXPIRED, $e->responseCode);
                $this->assertSame(400, $e->status);
                $this->assertSame(self::EXPIRED, $e->bogMessage);
                $this->assertSame('{"message":"'.self::EXPIRED.'"}', $e->body);
                $this->assertStringContainsString('/ecommerce/orders/parent-order-1', (string) $e->url);
                $this->assertInstanceOf(BogHttpException::class, $e->getPrevious());
            }
        }
    }

    public function test_only_a_400_worded_as_a_listed_decline_is_a_declined_payment(): void
    {
        $answers = [
            [400, ['message' => 'Error during request']],
            [400, ['message' => 'Successful payment']],
            [400, ['error' => 'bad']],
            [404, ['message' => self::EXPIRED]],
            [500, ['message' => self::EXPIRED]],
        ];

        $bank = Http::sequence();
        foreach ($answers as [$status, $answer]) {
            $bank->push($answer, $status);
        }
        // the Georgian wording of a listed decline counts too
        $bank->push(['message' => 'გადახდა უარყოფილია ანგარიშზე არასაკმარისი თანხის გამო'], 400);
        Http::fake([
            'oauth2-test.bog.ge/*' => Http::response(['access_token' => 'payments-token', 'expires_in' => 3600, 'token_type' => 'Bearer']),
            'api-test.bog.ge/payments/v1/*' => $bank,
        ]);

        foreach ($answers as [$status, $answer]) {
            try {
                $this->payments()->orders()->createWithSavedCard('parent-order-1', $this->order());
                $this->fail('no exception');
            } catch (BogHttpException $e) {
                $this->assertSame(BogHttpException::class, $e::class, $status.' '.json_encode($answer));
                $this->assertSame($status, $e->status);
            }
        }

        try {
            $this->payments()->cardCharges()->chargeAutomatically('parent-order-1');
            $this->fail('no exception');
        } catch (BogPaymentDeclinedException $e) {
            $this->assertSame(PaymentResponseCode::INSUFFICIENT_FUNDS, $e->responseCode);
        }
    }

    public function test_a_refused_order_request_or_refund_is_never_reworded_as_declined(): void
    {
        $this->fakeBank(['message' => self::EXPIRED], 400);

        foreach ([
            fn () => $this->payments()->orders()->create($this->order()),
            fn () => $this->payments()->orders()->refund('order-uuid-123'),
        ] as $call) {
            try {
                $call();
                $this->fail('no exception');
            } catch (BogHttpException $e) {
                $this->assertSame(BogHttpException::class, $e::class);
            }
        }
    }

    public function test_a_card_is_saved_for_recurring_payments_with_a_put_to_the_orders_cards(): void
    {
        $this->fakeBank('', 202);

        $this->payments()->cardCharges()->saveCardForRecurring('order-uuid-123', 'key-save-1');

        $sent = $this->sent();
        $this->assertSame('PUT', $sent->method());
        // {base}/orders/..., without the /ecommerce part the order request has
        $this->assertSame(self::BASE.'/orders/order-uuid-123/cards', $sent->url());
        $this->assertSame(['Bearer payments-token'], $sent->header('Authorization'));
        $this->assertSame(['key-save-1'], $sent->header('Idempotency-Key'));
        // the docs' curl has no body; the client sends the empty JSON object it sends for every call without fields
        $this->assertSame('{}', $sent->body());
    }

    public function test_a_card_is_saved_for_automatic_payments_with_a_put_to_the_orders_subscriptions(): void
    {
        $this->fakeBank('', 202);

        $this->payments()->cardCharges()->saveCardForAutomatic('order-uuid-123');

        $sent = $this->sent();
        $this->assertSame('PUT', $sent->method());
        $this->assertSame(self::BASE.'/orders/order-uuid-123/subscriptions', $sent->url());
        $this->assertSame(['Bearer payments-token'], $sent->header('Authorization'));
        $this->assertFalse($sent->hasHeader('Idempotency-Key'));
        $this->assertSame('{}', $sent->body());
    }

    public function test_an_automatic_payment_posts_to_subscribe_with_nothing_of_the_amount(): void
    {
        $this->fakeBank(['id' => 'child-order-2', '_links' => ['details' => ['href' => 'https://api.bog.ge/payments/v1/receipt/child-order-2']]]);

        $response = $this->payments()->cardCharges()->chargeAutomatically('parent-order-1');

        $sent = $this->sent();
        $this->assertSame('POST', $sent->method());
        $this->assertSame(self::BASE.'/ecommerce/orders/parent-order-1/subscribe', $sent->url());
        $this->assertSame(['Bearer payments-token'], $sent->header('Authorization'));
        $this->assertSame(['application/json'], $sent->header('Content-Type'));
        $this->assertFalse($sent->hasHeader('Idempotency-Key'));
        $this->assertSame('{}', $sent->body());

        $this->assertInstanceOf(CreateOrderResponseDto::class, $response);
        $this->assertSame('child-order-2', $response->id);
        $this->assertSame('https://api.bog.ge/payments/v1/receipt/child-order-2', $response->detailsUrl);
        $this->assertNull($response->redirectUrl);
    }

    public function test_an_automatic_payment_carries_its_own_callback_address_id_and_key(): void
    {
        $this->fakeBank(['id' => 'child-order-2']);

        $this->payments()->cardCharges()->chargeAutomatically('parent-order-1', 'https://merchant.example/callback-2', 'SUB-002', 'key-sub-1');

        $sent = $this->sent();
        $this->assertSame(self::BASE.'/ecommerce/orders/parent-order-1/subscribe', $sent->url());
        $this->assertSame(['key-sub-1'], $sent->header('Idempotency-Key'));
        $this->assertSame('{"callback_url":"https:\/\/merchant.example\/callback-2","external_order_id":"SUB-002"}', $sent->body());
    }

    public function test_a_saved_card_is_deleted_with_a_bodiless_delete(): void
    {
        $this->fakeBank('', 202);

        $this->payments()->cardCharges()->deleteCard('order-uuid-123', 'key-delete-1');

        $sent = $this->sent();
        $this->assertSame('DELETE', $sent->method());
        $this->assertSame(self::BASE.'/charges/card/order-uuid-123', $sent->url());
        $this->assertSame(['Bearer payments-token'], $sent->header('Authorization'));
        $this->assertSame(['key-delete-1'], $sent->header('Idempotency-Key'));
        $this->assertSame('', $sent->body());
    }

    public function test_deleting_a_card_without_a_key_sends_none(): void
    {
        $this->fakeBank('', 202);

        // named as in 1.4 and as its siblings name it
        $this->payments()->cardCharges()->deleteCard(parentOrderId: 'order-uuid-123');

        $sent = $this->sent();
        $this->assertSame(self::BASE.'/charges/card/order-uuid-123', $sent->url());
        $this->assertFalse($sent->hasHeader('Idempotency-Key'));
    }

    public function test_saving_a_card_for_automatic_payments_carries_its_idempotency_key(): void
    {
        $this->fakeBank('', 202);

        $this->payments()->cardCharges()->saveCardForAutomatic('order-uuid-123', 'key-save-2');

        $sent = $this->sent();
        $this->assertSame(self::BASE.'/orders/order-uuid-123/subscriptions', $sent->url());
        $this->assertSame(['key-save-2'], $sent->header('Idempotency-Key'));
    }

    public function test_the_sandbox_answer_to_saving_a_card_is_taken_without_being_read(): void
    {
        // on 2026-12-18 the sandbox answered both calls 202 with a small JSON body; whatever it holds, nothing is returned
        $this->fakeBank(['anything' => 'at all'], 202);

        $this->payments()->cardCharges()->saveCardForRecurring('order-uuid-123');
        $this->payments()->cardCharges()->saveCardForAutomatic('order-uuid-123');

        $this->assertCount(2, Http::recorded(fn (Request $r): bool => str_starts_with($r->url(), self::BASE)));
    }

    public function test_an_amount_of_nought_is_sent_as_nought_never_left_out(): void
    {
        $this->fakeBank(['key' => 'request_received']);

        $this->payments()->orders()->refund('order-uuid-123', 0.0);
        $this->payments()->orders()->confirm('order-uuid-123', 0.0);

        $bodies = Http::recorded(fn (Request $r): bool => str_starts_with($r->url(), self::BASE))
            ->map(fn (array $pair): string => $pair[0]->body())->values()->all();
        $this->assertSame(['{"amount":0}', '{"amount":0}'], $bodies);
    }

    public function test_the_calls_the_bank_does_not_document_are_gone(): void
    {
        foreach ([
            [PaymentsClient::class, 'splitPayment'],
            [PaymentsClient::class, 'googlePay'],
            [CardChargesEndpoint::class, 'charge'],
            [CardChargesEndpoint::class, 'subscription'],
            [ApplePayEndpoint::class, 'complete'],
        ] as [$class, $method]) {
            $this->assertFalse(method_exists($class, $method), $class.'::'.$method);
        }

        foreach ([
            'Payments/Endpoints/SplitPaymentEndpoint.php',
            'Payments/Endpoints/GooglePayEndpoint.php',
            'Payments/Dto/SplitAccountDto.php',
            'Payments/Enums/BogPaymentResponseCode.php',
            'Exceptions/BogPaymentException.php',
        ] as $file) {
            $this->assertFileDoesNotExist(__DIR__.'/../../src/'.$file);
        }
    }

    public function test_the_products_removed_in_2_0_are_gone(): void
    {
        foreach (['ipay', 'installment', 'billing', 'bogId', 'openBanking'] as $method) {
            $this->assertFalse(method_exists(BogClient::class, $method), $method);
        }

        foreach (['IPay', 'Installment', 'Billing', 'BogId', 'OpenBanking'] as $folder) {
            $this->assertDirectoryDoesNotExist(__DIR__.'/../../src/'.$folder);
        }

        foreach (['BogIPayException', 'BogInstallmentException', 'BogBillingException', 'BogIdException', 'BogOpenBankingException'] as $exception) {
            $this->assertFileDoesNotExist(__DIR__.'/../../src/Exceptions/'.$exception.'.php');
        }
    }

    public function test_order_details_are_read_from_the_receipt_address(): void
    {
        $this->fakeBank($this->receipt());

        $details = $this->payments()->orders()->get('a767a276-cddd-43ec-9db3-9f9b39eee02d');

        $sent = $this->sent();
        $this->assertSame('GET', $sent->method());
        $this->assertSame(self::BASE.'/receipt/a767a276-cddd-43ec-9db3-9f9b39eee02d', $sent->url());
        $this->assertSame(['Bearer payments-token'], $sent->header('Authorization'));

        $this->assertInstanceOf(OrderDetailsDto::class, $details);
        $this->assertSame('a767a276-cddd-43ec-9db3-9f9b39eee02d', $details->id);
        $this->assertSame(OrderStatus::REFUNDED, $details->status());
        $this->assertSame($this->receipt(), $details->rawData);
    }

    public function test_refund_goes_to_the_documented_address_with_the_amount_as_a_number(): void
    {
        $answer = ['key' => 'request_received', 'message' => 'Refund request received', 'action_id' => '5b666901-eb05-4f83-abeb-8311e175f337'];
        $this->fakeBank($answer);

        $result = $this->payments()->orders()->refund('order-uuid-123', 10.5);

        $this->assertInstanceOf(ActionReceivedDto::class, $result);
        $this->assertSame('request_received', $result->key);
        $this->assertSame('Refund request received', $result->message);
        $this->assertSame('5b666901-eb05-4f83-abeb-8311e175f337', $result->actionId);
        $this->assertSame($answer, $result->rawData);
        // read as the array it was in 1.x
        $this->assertSame('request_received', $result['key']);
        $this->assertSame('5b666901-eb05-4f83-abeb-8311e175f337', $result['action_id'] ?? null);

        $sent = $this->sent();
        $this->assertSame('POST', $sent->method());
        $this->assertSame(self::BASE.'/payment/refund/order-uuid-123', $sent->url());
        $this->assertSame(['application/json'], $sent->header('Content-Type'));
        $this->assertFalse($sent->hasHeader('Idempotency-Key'));
        $this->assertSame('{"amount":10.5}', $sent->body());
    }

    public function test_full_refund_sends_no_amount_and_carries_the_idempotency_key(): void
    {
        $this->fakeBank(['key' => 'request_received']);

        $result = $this->payments()->orders()->refund('order-uuid-123', idempotencyKey: '7f1c9e0a-3a55-4c0b-9d51-2f6f5f0f6a11');

        $sent = $this->sent();
        $this->assertSame(self::BASE.'/payment/refund/order-uuid-123', $sent->url());
        $this->assertSame('{}', $sent->body());
        $this->assertSame(['7f1c9e0a-3a55-4c0b-9d51-2f6f5f0f6a11'], $sent->header('Idempotency-Key'));
        $this->assertNull($result->actionId);
        $this->assertNull($result->message);
    }

    public function test_cancel_rejects_a_preauthorization_at_the_documented_address(): void
    {
        $this->fakeBank(['key' => 'request_received', 'message' => 'Pre-authorization payment cancellation request received', 'action_id' => 'action-2']);

        $result = $this->payments()->orders()->cancel('order-uuid-123', 'out of stock', 'key-cancel-1');

        $this->assertInstanceOf(ActionReceivedDto::class, $result);
        $this->assertSame('action-2', $result->actionId);
        $this->assertSame('Pre-authorization payment cancellation request received', $result->message);

        $sent = $this->sent();
        $this->assertSame('POST', $sent->method());
        $this->assertSame(self::BASE.'/payment/authorization/cancel/order-uuid-123', $sent->url());
        $this->assertSame('{"description":"out of stock"}', $sent->body());
        $this->assertSame(['key-cancel-1'], $sent->header('Idempotency-Key'));
    }

    public function test_cancel_without_a_description_sends_none(): void
    {
        $this->fakeBank(['key' => 'request_received']);

        $this->payments()->orders()->cancel('order-uuid-123');

        $sent = $this->sent();
        $this->assertSame(self::BASE.'/payment/authorization/cancel/order-uuid-123', $sent->url());
        $this->assertSame('{}', $sent->body());
        $this->assertFalse($sent->hasHeader('Idempotency-Key'));
    }

    public function test_confirm_approves_a_preauthorization_at_the_documented_address(): void
    {
        $this->fakeBank(['key' => 'request_received', 'message' => 'Pre-authorization payment approval request received', 'action_id' => 'action-3']);

        $result = $this->payments()->orders()->confirm('order-uuid-123', 10.5, 'shipped in part', 'key-approve-1');

        $this->assertInstanceOf(ActionReceivedDto::class, $result);
        $this->assertSame('action-3', $result->actionId);
        $this->assertSame('request_received', $result->key);

        $sent = $this->sent();
        $this->assertSame('POST', $sent->method());
        $this->assertSame(self::BASE.'/payment/authorization/approve/order-uuid-123', $sent->url());
        $this->assertSame('{"amount":10.5,"description":"shipped in part"}', $sent->body());
        $this->assertSame(['key-approve-1'], $sent->header('Idempotency-Key'));
    }

    public function test_confirm_in_full_sends_neither_amount_nor_description_nor_a_split(): void
    {
        $this->fakeBank(['key' => 'request_received']);

        $this->payments()->orders()->confirm('order-uuid-123');

        $sent = $this->sent();
        $this->assertSame(self::BASE.'/payment/authorization/approve/order-uuid-123', $sent->url());
        $this->assertSame('{}', $sent->body());
        $this->assertFalse($sent->hasHeader('Idempotency-Key'));
    }

    public function test_the_idempotency_key_is_sent_again_after_a_401(): void
    {
        Http::fake([
            'oauth2-test.bog.ge/*' => Http::response(['access_token' => 'payments-token', 'expires_in' => 3600, 'token_type' => 'Bearer']),
            'api-test.bog.ge/payments/v1/payment/refund/*' => Http::sequence()
                ->push(null, 401)
                ->push(['key' => 'request_received'], 200),
        ]);

        $this->payments()->orders()->refund('order-uuid-123', 5.00, 'key-refund-1');

        Http::assertSentCount(4);
        $refunds = Http::recorded(fn (Request $r): bool => str_contains($r->url(), '/payment/refund/'));
        $this->assertCount(2, $refunds);
        foreach ($refunds as [$request]) {
            $this->assertSame(['key-refund-1'], $request->header('Idempotency-Key'));
        }
    }

    public function test_verify_callback_gives_the_order_of_the_body_and_keeps_the_whole_callback(): void
    {
        $keyPair = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($keyPair, $privateKeyPem);
        $publicKeyPem = openssl_pkey_get_details($keyPair)['key'];

        $publicKeyPath = sys_get_temp_dir().'/bog-callback-'.uniqid().'.pem';
        file_put_contents($publicKeyPath, $publicKeyPem);
        $this->app['config']->set('bog-sdk.payments.callback_public_key_path', $publicKeyPath);

        $callback = [
            'event' => 'order_payment',
            'zoned_request_time' => '2022-11-23T18:06:37.240559Z',
            'body' => $this->receipt(),
        ];
        $rawBody = json_encode($callback, JSON_THROW_ON_ERROR);

        openssl_sign($rawBody, $signature, openssl_pkey_get_private($privateKeyPem), OPENSSL_ALGO_SHA256);

        $dto = $this->payments()->verifyCallback($rawBody, base64_encode($signature));

        @unlink($publicKeyPath);

        $this->assertInstanceOf(OrderCallbackDto::class, $dto);
        $this->assertSame('a767a276-cddd-43ec-9db3-9f9b39eee02d', $dto->id);
        $this->assertSame($callback, $dto->rawData);
        $this->assertSame($this->receipt(), $dto->rawData['body']);
        $this->assertSame('order_payment', $dto->event);
        $this->assertSame('2022-11-23T18:06:37.240559Z', $dto->zonedRequestTime);
        $this->assertSame('refunded', $dto->order->statusKey);
        $this->assertSame(100.5, $dto->order->refundAmount);
        $this->assertSame(PaymentResponseCode::SUCCESSFUL_PAYMENT, $dto->order->responseCode());
    }

    public function test_a_correctly_signed_callback_that_is_not_a_json_object_is_refused(): void
    {
        $keyPair = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($keyPair, $privateKeyPem);
        $publicKeyPath = sys_get_temp_dir().'/bog-callback-'.uniqid().'.pem';
        file_put_contents($publicKeyPath, openssl_pkey_get_details($keyPair)['key']);
        $this->app['config']->set('bog-sdk.payments.callback_public_key_path', $publicKeyPath);

        try {
            foreach (['"order_payment"', '5', 'null', 'true', '[1,2]', '["order_payment"]', '[]', ' [ ] ', '', 'not json', '{"event":'] as $rawBody) {
                openssl_sign($rawBody, $signature, openssl_pkey_get_private($privateKeyPem), OPENSSL_ALGO_SHA256);
                try {
                    $this->payments()->verifyCallback($rawBody, base64_encode($signature));
                    $this->fail('accepted: '.$rawBody);
                } catch (BogInvalidSignatureException $e) {
                    $this->assertSame('Callback body is not a JSON object.', $e->getMessage(), $rawBody);
                }
            }

            // an object with nothing in it is still a callback, one that names no order
            openssl_sign('{}', $signature, openssl_pkey_get_private($privateKeyPem), OPENSSL_ALGO_SHA256);
            $this->assertSame('', $this->payments()->verifyCallback('{}', base64_encode($signature))->id);
            // and so is an object whose keys happen to count from nought
            openssl_sign('{"0":"x"}', $signature, openssl_pkey_get_private($privateKeyPem), OPENSSL_ALGO_SHA256);
            $this->assertSame('', $this->payments()->verifyCallback('{"0":"x"}', base64_encode($signature))->id);
        } finally {
            @unlink($publicKeyPath);
        }
    }

    public function test_the_client_checks_callbacks_against_the_key_of_the_host_it_talks_to(): void
    {
        $pem = function (): string {
            $this->app->forgetInstance(BogClient::class);
            $verifier = (new \ReflectionProperty(PaymentsClient::class, 'signatureVerifier'))->getValue($this->app->make(BogClient::class)->payments());

            return $verifier->publicKeyPem();
        };
        $config = $this->app['config'];
        $config->set('bog-sdk.payments.callback_public_key_path', null);

        foreach ([
            ['https://api.bog.ge/payments/v1', 'live', BogPublicKeys::PAYMENTS_LIVE],
            ['https://api-sandbox.bog.ge/payments/v1', 'sandbox', BogPublicKeys::PAYMENTS_SANDBOX],
            // hosts pinned by hand: the host decides, never the env word
            ['https://api-sandbox.bog.ge/payments/v1', 'live', BogPublicKeys::PAYMENTS_SANDBOX],
            ['https://API-SANDBOX.BOG.GE/payments/v1', 'live', BogPublicKeys::PAYMENTS_SANDBOX],
            // no scheme, no host to read: never the sandbox key by guess
            ['api-sandbox.bog.ge/payments/v1', 'sandbox', BogPublicKeys::PAYMENTS_LIVE],
            ['https://api.bog.ge/payments/v1', 'sandbox', BogPublicKeys::PAYMENTS_LIVE],
            ['https://api.bog.ge/payments/v1?via=sandbox', 'live', BogPublicKeys::PAYMENTS_LIVE],
            ['', 'sandbox', BogPublicKeys::PAYMENTS_LIVE],
        ] as [$url, $env, $expected]) {
            $config->set('bog-sdk.payments.base_url', $url);
            $config->set('bog-sdk.payments.env', $env);

            $this->assertSame($expected, $pem(), $url.' / '.$env);
        }

        $own = sys_get_temp_dir().'/bog-own-key-'.uniqid();
        $mine = openssl_pkey_get_details(openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]))['key'];
        file_put_contents($own, $mine);
        $config->set('bog-sdk.payments.callback_public_key_path', $own);
        $used = $pem();
        @unlink($own);

        $this->assertSame(trim($mine), $used);
    }

    public function test_a_sandbox_setup_as_the_config_derives_it_uses_the_sandbox_key(): void
    {
        $config = $this->withEnvironment(['BOG_PAYMENTS_ENV' => 'sandbox'], fn (): array => require __DIR__.'/../../config/bog-sdk.php');

        $this->assertStringContainsString('sandbox', (string) parse_url($config['payments']['base_url'], PHP_URL_HOST));

        $this->app['config']->set('bog-sdk.payments', array_merge($config['payments'], ['callback_public_key_path' => null]));
        $this->app->forgetInstance(BogClient::class);
        $verifier = (new \ReflectionProperty(PaymentsClient::class, 'signatureVerifier'))->getValue($this->app->make(BogClient::class)->payments());

        $this->assertSame(BogPublicKeys::PAYMENTS_SANDBOX, $verifier->publicKeyPem());
    }

    public function test_there_is_no_key_file_left_to_publish(): void
    {
        $this->assertSame([], ServiceProvider::pathsToPublish(BogSdkServiceProvider::class, 'bog-sdk-keys'));
        $this->assertNotSame([], ServiceProvider::pathsToPublish(BogSdkServiceProvider::class, 'bog-sdk-config'));
    }

    public function test_a_callback_signed_by_someone_else_is_refused_with_the_shipped_key(): void
    {
        $this->app['config']->set('bog-sdk.payments.callback_public_key_path', null);
        $this->app->forgetInstance(BogClient::class);

        $this->expectException(BogInvalidSignatureException::class);
        $this->app->make(BogClient::class)->payments()->verifyCallback('{"event":"order_payment","body":{"order_id":"x"}}', base64_encode('forged'));
    }
}
