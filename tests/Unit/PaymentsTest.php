<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\BogSdk\Tests\Unit;

use GiorgiGrdzelidze\BogSdk\BogClient;
use GiorgiGrdzelidze\BogSdk\BogSdkServiceProvider;
use GiorgiGrdzelidze\BogSdk\Exceptions\BogInvalidSignatureException;
use GiorgiGrdzelidze\BogSdk\Payments\Dto\BasketItemDto;
use GiorgiGrdzelidze\BogSdk\Payments\Dto\BuyerDto;
use GiorgiGrdzelidze\BogSdk\Payments\Dto\CreateOrderRequestDto;
use GiorgiGrdzelidze\BogSdk\Payments\Dto\CreateOrderResponseDto;
use GiorgiGrdzelidze\BogSdk\Payments\Dto\OrderCallbackDto;
use GiorgiGrdzelidze\BogSdk\Payments\Dto\OrderDetailsDto;
use GiorgiGrdzelidze\BogSdk\Payments\Dto\SplitAccountDto;
use GiorgiGrdzelidze\BogSdk\Payments\Enums\PaymentResponseCode;
use GiorgiGrdzelidze\BogSdk\Payments\PaymentsClient;
use GiorgiGrdzelidze\BogSdk\Support\BogPublicKeys;
use GiorgiGrdzelidze\BogSdk\Tests\TestCase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\ServiceProvider;

final class PaymentsTest extends TestCase
{
    private function fakeTokenAndEndpoint(string $urlPattern, array $response): void
    {
        Http::fake([
            'oauth2-test.bog.ge/*' => Http::response([
                'access_token' => 'payments-token',
                'expires_in' => 3600,
                'token_type' => 'Bearer',
            ]),
            $urlPattern => Http::response($response),
        ]);
    }

    public function test_create_order(): void
    {
        $this->fakeTokenAndEndpoint(
            'api-test.bog.ge/payments/v1/ecommerce/orders',
            [
                'id' => 'order-uuid-123',
                '_links' => [
                    'redirect' => ['href' => 'https://payment.bog.ge/redirect/123'],
                    'details' => ['href' => 'https://api.bog.ge/payments/v1/receipt/order-uuid-123'],
                ],
            ],
        );

        /** @var BogClient $client */
        $client = $this->app->make(BogClient::class);
        $request = new CreateOrderRequestDto(
            callbackUrl: 'https://merchant.example/callback',
            externalOrderId: 'MERCHANT-001',
            currency: 'GEL',
            totalAmount: 12.34,
            basket: [
                new BasketItemDto('sku-1', 'Test product', 1, 12.34),
            ],
            successUrl: 'https://merchant.example/success',
            failUrl: 'https://merchant.example/fail',
            buyer: new BuyerDto('Test User', 'test@example.com', '+995599000000'),
        );

        $response = $client->payments()->orders()->create($request);

        $this->assertInstanceOf(CreateOrderResponseDto::class, $response);
        $this->assertSame('order-uuid-123', $response->id);
        $this->assertSame('https://payment.bog.ge/redirect/123', $response->redirectUrl);
    }

    public function test_get_order_details(): void
    {
        $this->fakeTokenAndEndpoint(
            'api-test.bog.ge/payments/v1/receipt/*',
            [
                'order_id' => 'order-uuid-123',
                'order_status' => ['key' => 'completed', 'value' => 'completed'],
                'external_order_id' => 'MERCHANT-001',
                'purchase_units' => [
                    'request_amount' => '12.34',
                    'transfer_amount' => '12.34',
                    'currency_code' => 'GEL',
                ],
                'payment_detail' => [
                    'transfer_method' => ['key' => 'card', 'value' => 'card'],
                    'payer_identifier' => '4***1234',
                    'request_rrn' => '123456789',
                ],
            ],
        );

        /** @var BogClient $client */
        $client = $this->app->make(BogClient::class);
        $details = $client->payments()->orders()->get('order-uuid-123');

        $this->assertInstanceOf(OrderDetailsDto::class, $details);
        $this->assertSame('order-uuid-123', $details->id);
        $this->assertSame('completed', $details->statusKey);
        $this->assertSame(12.34, $details->totalAmount);
        $this->assertSame('card', $details->paymentMethod);
        $this->assertSame('4***1234', $details->cardMask);
        $this->assertSame('123456789', $details->rrn);
    }

    public function test_order_details_carry_the_decline_code_and_the_actions(): void
    {
        $this->fakeTokenAndEndpoint(
            'api-test.bog.ge/payments/v1/receipt/*',
            [
                'order_id' => 'order-uuid-123',
                'capture' => 'automatic',
                'order_status' => ['key' => 'rejected', 'value' => 'rejected'],
                'purchase_units' => ['request_amount' => '12.34', 'currency_code' => 'GEL'],
                'payment_detail' => [
                    'transfer_method' => ['key' => 'card', 'value' => 'card'],
                    'transaction_id' => '230513868481',
                    'auth_code' => '',
                    'payment_option' => 'direct_debit',
                    'card_type' => 'mc',
                    'code' => '107',
                    'code_description' => 'Payment declined due to insufficient funds in the account',
                ],
                'actions' => [
                    ['action_id' => 'action-1', 'action' => 'partial_refund', 'status' => 'rejected', 'code' => '162', 'amount' => '5.00'],
                    'not an action',
                ],
                'reject_reason' => 'Payment declined due to insufficient funds in the account',
            ],
        );

        /** @var BogClient $client */
        $client = $this->app->make(BogClient::class);
        $details = $client->payments()->orders()->get('order-uuid-123');

        $this->assertSame('107', $details->code);
        $this->assertSame(PaymentResponseCode::INSUFFICIENT_FUNDS, $details->responseCode());
        $this->assertSame('Payment declined due to insufficient funds in the account', $details->codeDescription);
        $this->assertSame('Payment declined due to insufficient funds in the account', $details->rejectReason);
        $this->assertSame('230513868481', $details->transactionId);
        $this->assertNull($details->authCode);
        $this->assertSame('mc', $details->cardType);
        $this->assertSame('direct_debit', $details->paymentOption);
        $this->assertSame('automatic', $details->capture);
        $this->assertCount(1, $details->actions);
        $this->assertSame('162', $details->actions[0]['code']);
    }

    public function test_the_details_and_the_callback_map_every_new_field_from_its_own_key(): void
    {
        $order = [
            'order_id' => 'order-uuid-123',
            'capture' => 'manual',
            'order_status' => ['key' => 'rejected'],
            'payment_detail' => [
                'transfer_method' => ['key' => 'card'],
                'transaction_id' => 'trx-1',
                'auth_code' => 'auth-2',
                'payment_option' => 'recurrent',
                'card_type' => 'amex',
                'code' => '105',
                'code_description' => 'description-3',
                'reject_reason' => 'not here',
                'capture' => 'not here',
            ],
            'actions' => [
                ['action_id' => 'a-1', 'action' => 'refund', 'status' => 'completed', 'code' => '100', 'amount' => '1.00'],
                ['action_id' => 'a-2', 'action' => 'partial_refund', 'status' => 'rejected', 'code' => '162', 'amount' => '2.00'],
            ],
            'reject_reason' => 'reason-4',
        ];

        $details = OrderDetailsDto::fromArray($order);
        $callback = OrderCallbackDto::fromArray(['event' => 'order_payment', 'body' => $order]);

        foreach ([$details, $callback] as $dto) {
            $this->assertSame('105', $dto->code, $dto::class);
            $this->assertSame(PaymentResponseCode::CARD_EXPIRED, $dto->responseCode(), $dto::class);
            $this->assertSame('description-3', $dto->codeDescription, $dto::class);
            $this->assertSame('reason-4', $dto->rejectReason, $dto::class);
            $this->assertSame('trx-1', $dto->transactionId, $dto::class);
            $this->assertSame('auth-2', $dto->authCode, $dto::class);
            $this->assertSame('amex', $dto->cardType, $dto::class);
            $this->assertSame('recurrent', $dto->paymentOption, $dto::class);
            $this->assertSame('manual', $dto->capture, $dto::class);
            $this->assertSame(['a-1', 'a-2'], array_column($dto->actions, 'action_id'), $dto::class);
        }
    }

    public function test_a_code_that_only_looks_like_a_number_gives_no_response_code(): void
    {
        foreach (['1e2', '107abc', '107.9', ' 107'] as $code) {
            $this->assertNull(OrderDetailsDto::fromArray(['payment_detail' => ['code' => $code]])->responseCode(), $code);
            $this->assertNull(OrderCallbackDto::fromArray(['body' => ['payment_detail' => ['code' => $code]]])->responseCode(), $code);
        }
    }

    public function test_order_details_without_payment_data_leave_the_new_fields_empty(): void
    {
        $this->fakeTokenAndEndpoint(
            'api-test.bog.ge/payments/v1/receipt/*',
            ['order_id' => 'order-uuid-123', 'order_status' => ['key' => 'created'], 'payment_detail' => ['code' => 'abc'], 'actions' => 'none'],
        );

        /** @var BogClient $client */
        $client = $this->app->make(BogClient::class);
        $details = $client->payments()->orders()->get('order-uuid-123');

        $this->assertSame('abc', $details->code);
        $this->assertNull($details->responseCode());
        $this->assertNull($details->rejectReason);
        $this->assertNull($details->transactionId);
        $this->assertSame([], $details->actions);
    }

    public function test_a_code_the_bank_does_not_list_gives_no_response_code(): void
    {
        $details = OrderDetailsDto::fromArray(['order_id' => 'o', 'payment_detail' => ['code' => 113]]);

        $this->assertSame('113', $details->code);
        $this->assertNull($details->responseCode());
    }

    public function test_refund_goes_to_the_documented_address_with_the_amount(): void
    {
        $this->fakeTokenAndEndpoint(
            'api-test.bog.ge/payments/v1/payment/refund/*',
            ['key' => 'request_received', 'message' => 'Refund request received', 'action_id' => 'action-1'],
        );

        /** @var BogClient $client */
        $client = $this->app->make(BogClient::class);
        $result = $client->payments()->orders()->refund('order-uuid-123', 5.00);

        $this->assertSame('request_received', $result['key']);
        $this->assertSame('action-1', $result['action_id']);
        Http::assertSent(fn ($r) => $r->method() === 'POST'
            && $r->url() === 'https://api-test.bog.ge/payments/v1/payment/refund/order-uuid-123'
            && $r->data() === ['amount' => 5.0]
            && ! $r->hasHeader('Idempotency-Key'));
        Http::assertNotSent(fn ($r) => str_contains($r->url(), '/services/orders/'));
    }

    public function test_full_refund_sends_no_amount_and_carries_the_idempotency_key(): void
    {
        $this->fakeTokenAndEndpoint(
            'api-test.bog.ge/payments/v1/payment/refund/*',
            ['key' => 'request_received'],
        );

        /** @var BogClient $client */
        $client = $this->app->make(BogClient::class);
        $client->payments()->orders()->refund('order-uuid-123', idempotencyKey: '7f1c9e0a-3a55-4c0b-9d51-2f6f5f0f6a11');

        Http::assertSent(fn ($r) => $r->url() === 'https://api-test.bog.ge/payments/v1/payment/refund/order-uuid-123'
            && $r->body() === '{}'
            && ! array_key_exists('amount', $r->data())
            && $r->header('Idempotency-Key') === ['7f1c9e0a-3a55-4c0b-9d51-2f6f5f0f6a11']);
    }

    public function test_cancel_rejects_a_preauthorization_at_the_documented_address(): void
    {
        $this->fakeTokenAndEndpoint(
            'api-test.bog.ge/payments/v1/payment/authorization/cancel/*',
            ['key' => 'request_received', 'action_id' => 'action-2'],
        );

        /** @var BogClient $client */
        $client = $this->app->make(BogClient::class);
        $result = $client->payments()->orders()->cancel('order-uuid-123', 'out of stock', 'key-cancel-1');

        $this->assertSame('action-2', $result['action_id']);
        Http::assertSent(fn ($r) => $r->method() === 'POST'
            && $r->url() === 'https://api-test.bog.ge/payments/v1/payment/authorization/cancel/order-uuid-123'
            && $r->data() === ['description' => 'out of stock']
            && $r->header('Idempotency-Key') === ['key-cancel-1']);
        Http::assertNotSent(fn ($r) => str_contains($r->url(), '/services/orders/'));
    }

    public function test_cancel_without_a_description_sends_none(): void
    {
        $this->fakeTokenAndEndpoint(
            'api-test.bog.ge/payments/v1/payment/authorization/cancel/*',
            ['key' => 'request_received'],
        );

        /** @var BogClient $client */
        $client = $this->app->make(BogClient::class);
        $client->payments()->orders()->cancel('order-uuid-123');

        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/payment/authorization/cancel/order-uuid-123')
            && $r->body() === '{}'
            && ! array_key_exists('description', $r->data())
            && ! $r->hasHeader('Idempotency-Key'));
    }

    public function test_confirm_approves_a_preauthorization_at_the_documented_address(): void
    {
        $this->fakeTokenAndEndpoint(
            'api-test.bog.ge/payments/v1/payment/authorization/approve/*',
            ['key' => 'request_received', 'action_id' => 'action-3'],
        );

        /** @var BogClient $client */
        $client = $this->app->make(BogClient::class);
        $result = $client->payments()->orders()->confirm('order-uuid-123', 10.00, 'shipped in part', 'key-approve-1');

        $this->assertSame('action-3', $result['action_id']);
        Http::assertSent(fn ($r) => $r->method() === 'POST'
            && $r->url() === 'https://api-test.bog.ge/payments/v1/payment/authorization/approve/order-uuid-123'
            && $r->data() === ['amount' => 10.0, 'description' => 'shipped in part']
            && $r->header('Idempotency-Key') === ['key-approve-1']);
        Http::assertNotSent(fn ($r) => str_contains($r->url(), '/services/orders/'));
    }

    public function test_confirm_in_full_sends_neither_amount_nor_description(): void
    {
        $this->fakeTokenAndEndpoint(
            'api-test.bog.ge/payments/v1/payment/authorization/approve/*',
            ['key' => 'request_received'],
        );

        /** @var BogClient $client */
        $client = $this->app->make(BogClient::class);
        $client->payments()->orders()->confirm('order-uuid-123');

        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/payment/authorization/approve/order-uuid-123')
            && $r->body() === '{}'
            && $r->data() === []
            && ! $r->hasHeader('Idempotency-Key'));
    }

    public function test_create_order_carries_the_idempotency_key_language_and_theme(): void
    {
        $this->fakeTokenAndEndpoint(
            'api-test.bog.ge/payments/v1/ecommerce/orders',
            ['id' => 'order-uuid-123', '_links' => ['redirect' => ['href' => 'https://payment.bog.ge/?order_id=order-uuid-123']]],
        );

        /** @var BogClient $client */
        $client = $this->app->make(BogClient::class);
        $request = new CreateOrderRequestDto(
            callbackUrl: 'https://merchant.example/callback',
            externalOrderId: 'MERCHANT-001',
            currency: 'GEL',
            totalAmount: 12.34,
            basket: [new BasketItemDto('sku-1', 'Test product', 1, 12.34)],
        );

        $client->payments()->orders()->create($request, idempotencyKey: 'key-create-1', language: 'en', theme: 'dark');

        Http::assertSent(fn ($r) => $r->url() === 'https://api-test.bog.ge/payments/v1/ecommerce/orders'
            && $r->header('Idempotency-Key') === ['key-create-1']
            && $r->header('Accept-Language') === ['en']
            && $r->header('Theme') === ['dark']
            && $r->header('Authorization') === ['Bearer payments-token']
            && $r->header('Content-Type') === ['application/json']);
    }

    public function test_create_order_without_extras_sends_no_extra_headers(): void
    {
        $this->fakeTokenAndEndpoint(
            'api-test.bog.ge/payments/v1/ecommerce/orders',
            ['id' => 'order-uuid-123'],
        );

        /** @var BogClient $client */
        $client = $this->app->make(BogClient::class);
        $client->payments()->orders()->create(new CreateOrderRequestDto(
            callbackUrl: 'https://merchant.example/callback',
            externalOrderId: 'MERCHANT-001',
            currency: 'GEL',
            totalAmount: 12.34,
            basket: [new BasketItemDto('sku-1', 'Test product', 1, 12.34)],
        ));

        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/ecommerce/orders')
            && ! $r->hasHeader('Idempotency-Key')
            && ! $r->hasHeader('Accept-Language')
            && ! $r->hasHeader('Theme'));
    }

    public function test_empty_strings_are_not_sent_as_headers(): void
    {
        Http::fake([
            'oauth2-test.bog.ge/*' => Http::response(['access_token' => 'payments-token', 'expires_in' => 3600, 'token_type' => 'Bearer']),
            'api-test.bog.ge/payments/v1/*' => Http::response(['id' => 'order-uuid-123', 'key' => 'request_received']),
        ]);

        /** @var BogClient $client */
        $client = $this->app->make(BogClient::class);
        $orders = $client->payments()->orders();

        $orders->create(new CreateOrderRequestDto(
            callbackUrl: 'https://merchant.example/callback',
            externalOrderId: 'MERCHANT-001',
            currency: 'GEL',
            totalAmount: 12.34,
            basket: [new BasketItemDto('sku-1', 'Test product', 1, 12.34)],
        ), idempotencyKey: '', language: '', theme: '');
        $orders->refund('order-uuid-123', 5.00, '');
        $orders->cancel('order-uuid-123', null, '');
        $orders->confirm('order-uuid-123', null, null, '');

        Http::assertSentCount(5);
        Http::assertNotSent(fn ($r) => $r->hasHeader('Idempotency-Key') || $r->hasHeader('Accept-Language') || $r->hasHeader('Theme'));
    }

    public function test_the_idempotency_key_is_sent_again_after_a_401(): void
    {
        Http::fake([
            'oauth2-test.bog.ge/*' => Http::response(['access_token' => 'payments-token', 'expires_in' => 3600, 'token_type' => 'Bearer']),
            'api-test.bog.ge/payments/v1/payment/refund/*' => Http::sequence()
                ->push(null, 401)
                ->push(['key' => 'request_received'], 200),
        ]);

        /** @var BogClient $client */
        $client = $this->app->make(BogClient::class);
        $client->payments()->orders()->refund('order-uuid-123', 5.00, 'key-refund-1');

        Http::assertSentCount(4);
        $refunds = Http::recorded(fn ($r) => str_contains($r->url(), '/payment/refund/'));
        $this->assertCount(2, $refunds);
        foreach ($refunds as [$request]) {
            $this->assertSame(['key-refund-1'], $request->header('Idempotency-Key'));
        }
    }

    public function test_create_order_request_sends_delivery_and_discount_inside_purchase_units(): void
    {
        $dto = new CreateOrderRequestDto(
            callbackUrl: 'https://example.com/callback',
            externalOrderId: 'EXT-002',
            currency: 'GEL',
            totalAmount: 55.00,
            basket: [new BasketItemDto('p1', 'Product 1', 1, 60.00)],
            deliveryAmount: 5.00,
            totalDiscountAmount: 10.00,
        );

        $array = $dto->toArray();

        $this->assertSame(['amount' => 5.0], $array['purchase_units']['delivery']);
        $this->assertSame(10.0, $array['purchase_units']['total_discount_amount']);
        $this->assertArrayNotHasKey('delivery', $array);
        $this->assertArrayNotHasKey('total_discount_amount', $array);
    }

    public function test_create_order_request_leaves_delivery_and_discount_out_when_not_given(): void
    {
        $dto = new CreateOrderRequestDto(
            callbackUrl: 'https://example.com/callback',
            externalOrderId: 'EXT-003',
            currency: 'GEL',
            totalAmount: 60.00,
            basket: [new BasketItemDto('p1', 'Product 1', 1, 60.00)],
        );

        $units = $dto->toArray()['purchase_units'];

        $this->assertArrayNotHasKey('delivery', $units);
        $this->assertArrayNotHasKey('total_discount_amount', $units);
        $this->assertSame(['currency', 'total_amount', 'basket'], array_keys($units));
    }

    public function test_a_zero_delivery_amount_is_sent(): void
    {
        $dto = new CreateOrderRequestDto(
            callbackUrl: 'https://example.com/callback',
            externalOrderId: 'EXT-004',
            currency: 'GEL',
            totalAmount: 60.00,
            basket: [new BasketItemDto('p1', 'Product 1', 1, 60.00)],
            deliveryAmount: 0.0,
        );

        $this->assertSame(['amount' => 0.0], $dto->toArray()['purchase_units']['delivery']);
    }

    public function test_charge_saved_card(): void
    {
        $this->fakeTokenAndEndpoint(
            'api-test.bog.ge/payments/v1/charges/card/*',
            ['status' => 'completed', 'id' => 'charge-uuid'],
        );

        /** @var BogClient $client */
        $client = $this->app->make(BogClient::class);
        $result = $client->payments()->cardCharges()->charge('parent-order-id', 50.00);

        $this->assertSame('completed', $result['status']);
    }

    public function test_delete_saved_card(): void
    {
        Http::fake([
            'oauth2-test.bog.ge/*' => Http::response([
                'access_token' => 'payments-token',
                'expires_in' => 3600,
                'token_type' => 'Bearer',
            ]),
            'api-test.bog.ge/payments/v1/charges/card/*' => Http::response(['status' => 'deleted']),
        ]);

        /** @var BogClient $client */
        $client = $this->app->make(BogClient::class);
        $result = $client->payments()->cardCharges()->deleteCard('parent-order-id');

        $this->assertSame('deleted', $result['status']);
    }

    public function test_google_pay_complete(): void
    {
        $this->fakeTokenAndEndpoint(
            'api-test.bog.ge/payments/v1/googlepay/complete',
            ['status' => 'completed', 'order_id' => 'gp-order-123'],
        );

        /** @var BogClient $client */
        $client = $this->app->make(BogClient::class);
        $result = $client->payments()->googlePay()->complete([
            'token' => 'google-pay-token-data',
            'order_id' => 'merchant-order-001',
        ]);

        $this->assertSame('completed', $result['status']);
        $this->assertSame('gp-order-123', $result['order_id']);
    }

    public function test_apple_pay_complete(): void
    {
        $this->fakeTokenAndEndpoint(
            'api-test.bog.ge/payments/v1/applepay/complete',
            ['status' => 'completed', 'order_id' => 'ap-order-123'],
        );

        /** @var BogClient $client */
        $client = $this->app->make(BogClient::class);
        $result = $client->payments()->applePay()->complete([
            'token' => 'apple-pay-token-data',
        ]);

        $this->assertSame('completed', $result['status']);
    }

    public function test_split_payment(): void
    {
        $this->fakeTokenAndEndpoint(
            'api-test.bog.ge/payments/v1/services/split-payment/create',
            ['status' => 'created'],
        );

        /** @var BogClient $client */
        $client = $this->app->make(BogClient::class);
        $result = $client->payments()->splitPayment()->create('order-123', [
            new SplitAccountDto('GE00ACC1', 50.00),
            new SplitAccountDto('GE00ACC2', 50.00),
        ]);

        $this->assertSame('created', $result['status']);
    }

    public function test_subscription_charge(): void
    {
        $this->fakeTokenAndEndpoint(
            'api-test.bog.ge/payments/v1/charges/card/subscription/*',
            ['status' => 'completed', 'id' => 'sub-charge-uuid'],
        );

        /** @var BogClient $client */
        $client = $this->app->make(BogClient::class);
        $result = $client->payments()->cardCharges()->subscription('parent-order-id', 30.00, 'GEL', 'EXT-SUB-001');

        $this->assertSame('completed', $result['status']);
    }

    public function test_create_order_request_dto_to_array(): void
    {
        $dto = new CreateOrderRequestDto(
            callbackUrl: 'https://example.com/callback',
            externalOrderId: 'EXT-001',
            currency: 'GEL',
            totalAmount: 99.99,
            basket: [new BasketItemDto('p1', 'Product 1', 2, 49.995)],
            successUrl: 'https://example.com/success',
            capture: 'manual',
            saveCard: true,
            saveCardToDate: '12/28',
        );

        $array = $dto->toArray();

        $this->assertSame('https://example.com/callback', $array['callback_url']);
        $this->assertSame('EXT-001', $array['external_order_id']);
        $this->assertSame('manual', $array['capture']);
        $this->assertTrue($array['save_card']);
        $this->assertSame('12/28', $array['save_card_to_date']);
        $this->assertSame(99.99, $array['purchase_units']['total_amount']);
        $this->assertSame('GEL', $array['purchase_units']['currency']);
        $this->assertCount(1, $array['purchase_units']['basket']);
    }

    public function test_verify_callback_parses_wrapped_body(): void
    {
        $keyPair = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($keyPair, $privateKeyPem);
        $publicKeyPem = openssl_pkey_get_details($keyPair)['key'];

        $publicKeyPath = sys_get_temp_dir().'/bog-callback-'.uniqid().'.pem';
        file_put_contents($publicKeyPath, $publicKeyPem);
        $this->app['config']->set('bog-sdk.payments.callback_public_key_path', $publicKeyPath);

        $rawBody = json_encode([
            'event' => 'order_payment',
            'zoned_request_time' => '2022-11-23T18:06:37.240559Z',
            'body' => [
                'order_id' => 'order-uuid-123',
                'external_order_id' => 'MERCHANT-001',
                'order_status' => ['key' => 'completed', 'value' => 'completed'],
                'purchase_units' => [
                    'request_amount' => '49.99',
                    'transfer_amount' => '49.99',
                    'currency_code' => 'GEL',
                ],
                'payment_detail' => ['code' => '100', 'card_type' => 'visa'],
            ],
        ], JSON_THROW_ON_ERROR);

        openssl_sign($rawBody, $signature, openssl_pkey_get_private($privateKeyPem), OPENSSL_ALGO_SHA256);

        /** @var BogClient $client */
        $client = $this->app->make(BogClient::class);
        $callback = $client->payments()->verifyCallback($rawBody, base64_encode($signature));

        @unlink($publicKeyPath);

        $this->assertSame('order-uuid-123', $callback->id);
        $this->assertSame('completed', $callback->statusKey);
        $this->assertSame('MERCHANT-001', $callback->externalOrderId);
        $this->assertSame(49.99, $callback->totalAmount);
        $this->assertSame('GEL', $callback->currency);
        $this->assertSame('order_payment', $callback->event);
        $this->assertSame('100', $callback->code);
        $this->assertSame(PaymentResponseCode::SUCCESSFUL_PAYMENT, $callback->responseCode());
        $this->assertSame('visa', $callback->cardType);
        $this->assertSame([], $callback->actions);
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
        $previous = getenv('BOG_PAYMENTS_ENV');
        putenv('BOG_PAYMENTS_ENV=sandbox');
        $_ENV['BOG_PAYMENTS_ENV'] = $_SERVER['BOG_PAYMENTS_ENV'] = 'sandbox';
        try {
            $config = require __DIR__.'/../../config/bog-sdk.php';
        } finally {
            $previous === false ? putenv('BOG_PAYMENTS_ENV') : putenv('BOG_PAYMENTS_ENV='.$previous);
            unset($_ENV['BOG_PAYMENTS_ENV'], $_SERVER['BOG_PAYMENTS_ENV']);
        }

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
