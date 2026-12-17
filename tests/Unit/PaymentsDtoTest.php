<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\BogSdk\Tests\Unit;

use GiorgiGrdzelidze\BogSdk\Exceptions\BogPaymentValidationException;
use GiorgiGrdzelidze\BogSdk\Payments\Dto\ActionReceivedDto;
use GiorgiGrdzelidze\BogSdk\Payments\Dto\BasketItemDto;
use GiorgiGrdzelidze\BogSdk\Payments\Dto\BuyerDto;
use GiorgiGrdzelidze\BogSdk\Payments\Dto\CreateOrderRequestDto;
use GiorgiGrdzelidze\BogSdk\Payments\Dto\CreateOrderResponseDto;
use GiorgiGrdzelidze\BogSdk\Payments\Dto\OrderActionDto;
use GiorgiGrdzelidze\BogSdk\Payments\Dto\OrderCallbackDto;
use GiorgiGrdzelidze\BogSdk\Payments\Dto\OrderConfigDto;
use GiorgiGrdzelidze\BogSdk\Payments\Dto\OrderDetailsDto;
use GiorgiGrdzelidze\BogSdk\Payments\Dto\SplitPaymentDto;
use GiorgiGrdzelidze\BogSdk\Payments\Enums\ActionResponseCode;
use GiorgiGrdzelidze\BogSdk\Payments\Enums\ActionStatus;
use GiorgiGrdzelidze\BogSdk\Payments\Enums\ActionType;
use GiorgiGrdzelidze\BogSdk\Payments\Enums\ApplicationType;
use GiorgiGrdzelidze\BogSdk\Payments\Enums\CampaignCard;
use GiorgiGrdzelidze\BogSdk\Payments\Enums\CampaignType;
use GiorgiGrdzelidze\BogSdk\Payments\Enums\CaptureMethod;
use GiorgiGrdzelidze\BogSdk\Payments\Enums\CardType;
use GiorgiGrdzelidze\BogSdk\Payments\Enums\Language;
use GiorgiGrdzelidze\BogSdk\Payments\Enums\OrderStatus;
use GiorgiGrdzelidze\BogSdk\Payments\Enums\PaymentMethod;
use GiorgiGrdzelidze\BogSdk\Payments\Enums\PaymentOption;
use GiorgiGrdzelidze\BogSdk\Payments\Enums\PaymentResponseCode;
use GiorgiGrdzelidze\BogSdk\Payments\Enums\RejectReason;
use GiorgiGrdzelidze\BogSdk\Payments\Enums\RequestChannel;
use GiorgiGrdzelidze\BogSdk\Payments\Enums\SaveCardType;
use GiorgiGrdzelidze\BogSdk\Payments\Enums\SplitStatus;
use GiorgiGrdzelidze\BogSdk\Support\CurrencyCode;
use Illuminate\Contracts\Support\Arrayable;
use PHPUnit\Framework\TestCase;

final class PaymentsDtoTest extends TestCase
{
    /**
     * The docs' sample of the payment details, key for key.
     *
     * @return array<string, mixed>
     */
    private function receipt(): array
    {
        return json_decode((string) file_get_contents(__DIR__.'/../Fixtures/payments-receipt.json'), true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * @param  array<string, mixed>  $with
     */
    private function order(array $with = []): CreateOrderRequestDto
    {
        return new CreateOrderRequestDto(...array_merge([
            'callbackUrl' => 'https://example.com/callback',
            'totalAmount' => 1.0,
            'basket' => [new BasketItemDto('product123', null, 1, 1.0)],
        ], $with));
    }

    /**
     * Arguments as an application without static analysis might pass them.
     *
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    private function loose(array $arguments): array
    {
        return $arguments;
    }

    /**
     * @param  callable(): mixed  $build
     */
    private function assertRefused(callable $build, string $saying): void
    {
        try {
            $build();
            $this->fail('accepted: '.$saying);
        } catch (BogPaymentValidationException $e) {
            $this->assertStringContainsString($saying, $e->getMessage());
        }
    }

    public function test_an_order_request_with_nothing_optional_has_only_the_required_fields(): void
    {
        $this->assertSame([
            'callback_url' => 'https://example.com/callback',
            'purchase_units' => [
                'total_amount' => 1.0,
                'basket' => [['product_id' => 'product123', 'quantity' => 1, 'unit_price' => 1.0]],
            ],
        ], $this->order()->toArray());
    }

    public function test_the_payment_method_is_no_longer_card_unless_asked_for(): void
    {
        $this->assertSame([], $this->order()->paymentMethods);
        $this->assertArrayNotHasKey('payment_method', $this->order()->toArray());
        $this->assertArrayNotHasKey('payment_method', $this->order(['paymentMethods' => []])->toArray());
        $this->assertSame(['card'], $this->order(['paymentMethods' => ['card']])->toArray()['payment_method']);
    }

    public function test_an_order_request_sends_every_documented_field_under_its_own_name(): void
    {
        $request = new CreateOrderRequestDto(
            callbackUrl: 'https://example.com/callback',
            totalAmount: 99.99,
            basket: [
                new BasketItemDto(
                    productId: 'p1',
                    description: 'Product 1',
                    quantity: 2,
                    unitPrice: 49.995,
                    unitDiscountPrice: 1.5,
                    vat: 15.25,
                    vatPercent: 18.0,
                    totalPrice: 96.99,
                    image: 'https://example.com/p1.png',
                    packageCode: 'A000123',
                    tin: '123456789',
                    pinfl: '01001012345',
                    productDiscountId: 'BF222R5',
                ),
            ],
            externalOrderId: 'EXT-001',
            currency: CurrencyCode::USD,
            successUrl: 'https://example.com/success',
            failUrl: 'https://example.com/fail',
            paymentMethods: [PaymentMethod::CARD, PaymentMethod::APPLE_PAY, 'bog_p2p'],
            ttl: 30,
            buyer: new BuyerDto('Test User', 'test@example.com', '+995599000000'),
            capture: CaptureMethod::MANUAL,
            saveCard: SaveCardType::SUBSCRIPTION,
            config: new OrderConfigDto(accountTag: 'category1'),
            deliveryAmount: 5.0,
            totalDiscountAmount: 3.0,
            applicationType: ApplicationType::MOBILE,
        );

        $this->assertSame([
            'callback_url' => 'https://example.com/callback',
            'external_order_id' => 'EXT-001',
            'purchase_units' => [
                'currency' => 'USD',
                'total_amount' => 99.99,
                'basket' => [[
                    'product_id' => 'p1',
                    'description' => 'Product 1',
                    'quantity' => 2,
                    'unit_price' => 49.995,
                    'unit_discount_price' => 1.5,
                    'vat' => 15.25,
                    'vat_percent' => 18.0,
                    'total_price' => 96.99,
                    'image' => 'https://example.com/p1.png',
                    'package_code' => 'A000123',
                    'tin' => '123456789',
                    'pinfl' => '01001012345',
                    'product_discount_id' => 'BF222R5',
                ]],
                'delivery' => ['amount' => 5.0],
                'total_discount_amount' => 3.0,
            ],
            'redirect_urls' => ['success' => 'https://example.com/success', 'fail' => 'https://example.com/fail'],
            'buyer' => ['full_name' => 'Test User', 'masked_email' => 'test@example.com', 'masked_phone' => '+995599000000'],
            'payment_method' => ['card', 'apple_pay', 'bog_p2p'],
            'ttl' => 30,
            'capture' => 'manual',
            'save_card' => 'subscription',
            'application_type' => 'mobile',
            'config' => ['account' => ['tag' => 'category1']],
        ], $request->toArray());
    }

    public function test_a_value_given_as_a_string_is_sent_like_its_case(): void
    {
        $typed = $this->order(['currency' => CurrencyCode::GEL, 'capture' => CaptureMethod::AUTOMATIC, 'paymentMethods' => [PaymentMethod::BNPL]]);
        $plain = $this->order(['currency' => 'GEL', 'capture' => 'automatic', 'paymentMethods' => ['bnpl']]);

        $this->assertSame($typed->toArray(), $plain->toArray());
        $this->assertSame('GEL', $plain->toArray()['purchase_units']['currency']);
        $this->assertSame('automatic', $plain->toArray()['capture']);
        $this->assertSame(['bnpl'], $plain->toArray()['payment_method']);
        $this->assertSame('recurrent', $this->order(['saveCard' => SaveCardType::RECURRENT])->toArray()['save_card']);
        $this->assertSame('web', $this->order(['applicationType' => ApplicationType::WEB])->toArray()['application_type']);
    }

    public function test_one_redirect_address_is_sent_alone_and_a_zero_delivery_is_sent(): void
    {
        $this->assertSame(['fail' => 'https://example.com/fail'], $this->order(['failUrl' => 'https://example.com/fail'])->toArray()['redirect_urls']);
        $this->assertSame(['amount' => 0.0], $this->order(['deliveryAmount' => 0.0])->toArray()['purchase_units']['delivery']);
        $this->assertSame(0.0, $this->order(['totalDiscountAmount' => 0.0])->toArray()['purchase_units']['total_discount_amount']);
        $this->assertArrayNotHasKey('buyer', $this->order(['buyer' => new BuyerDto])->toArray());
    }

    public function test_the_order_requests_of_the_docs_come_out_as_printed(): void
    {
        $standard = [
            'callbackUrl' => 'https://example.com/callback',
            'externalOrderId' => 'id123',
            'currency' => 'GEL',
            'totalAmount' => 1.0,
            'basket' => [new BasketItemDto('product123', null, 1, 1.0)],
            'successUrl' => 'https://example.com/success',
            'failUrl' => 'https://example.com/fail',
        ];
        $printed = [
            'callback_url' => 'https://example.com/callback',
            'external_order_id' => 'id123',
            'purchase_units' => ['currency' => 'GEL', 'total_amount' => 1, 'basket' => [['quantity' => 1, 'unit_price' => 1, 'product_id' => 'product123']]],
            'redirect_urls' => ['fail' => 'https://example.com/fail', 'success' => 'https://example.com/success'],
        ];

        $this->assertEquals($printed, (new CreateOrderRequestDto(...$standard))->toArray());

        $this->assertEquals(
            $printed + ['config' => ['account' => ['tag' => 'category1']]],
            (new CreateOrderRequestDto(...$standard, config: new OrderConfigDto(accountTag: 'category1')))->toArray(),
        );

        $this->assertEquals(
            $printed + ['config' => ['split' => ['split_payments' => [
                ['amount' => 0.30, 'iban' => 'GE00BG0000000000000123', 'description' => 'Split1'],
                ['amount' => 0.20, 'iban' => 'GE00BG0000000000000321', 'description' => 'Split2'],
            ]]]],
            (new CreateOrderRequestDto(...$standard, config: new OrderConfigDto(splitPayments: [
                new SplitPaymentDto('GE00BG0000000000000123', amount: 0.30, description: 'Split1'),
                new SplitPaymentDto('GE00BG0000000000000321', amount: 0.20, description: 'Split2'),
            ])))->toArray(),
        );

        $loan = array_merge($standard, ['totalAmount' => 45.0, 'basket' => [new BasketItemDto('product123', null, 1, 45.0)]]);
        $this->assertEquals(
            array_merge($printed, [
                'purchase_units' => ['currency' => 'GEL', 'total_amount' => 45, 'basket' => [['quantity' => 1, 'unit_price' => 45, 'product_id' => 'product123']]],
                'payment_method' => ['bog_loan'],
                'config' => ['loan' => ['type' => 'standard', 'month' => 3]],
            ]),
            (new CreateOrderRequestDto(...$loan, paymentMethods: [PaymentMethod::BOG_LOAN], config: new OrderConfigDto(loanType: 'standard', loanMonth: 3)))->toArray(),
        );
    }

    public function test_an_order_request_outside_the_documented_limits_is_refused(): void
    {
        $this->assertRefused(fn () => $this->order(['callbackUrl' => 'http://example.com/callback']), 'https');
        $this->assertRefused(fn () => $this->order(['callbackUrl' => '']), 'https');
        $this->assertRefused(fn () => $this->order(['basket' => []]), 'at least one item');
        $this->assertRefused(fn () => $this->order(['basket' => [['product_id' => 'p1']]]), 'BasketItemDto');
        $this->assertRefused(fn () => $this->order(['ttl' => 1]), '2 to 1440');
        $this->assertRefused(fn () => $this->order(['ttl' => 1441]), '2 to 1440');
        $this->assertRefused(fn () => $this->order(['ttl' => 0]), '2 to 1440');
        $this->assertRefused(fn () => $this->order(['capture' => 'later']), 'later');
        // the bank's two words as it writes them, in lower case
        $this->assertRefused(fn () => $this->order(['capture' => 'MANUAL']), 'MANUAL');
        $this->assertRefused(fn () => $this->order(['capture' => 'Automatic']), 'Automatic');
        $this->assertRefused(fn () => $this->order(['paymentMethods' => ['']]), 'payment method');
        $this->assertRefused(fn () => $this->order(['paymentMethods' => [5]]), 'payment method');

        $this->assertSame(2, $this->order(['ttl' => 2])->toArray()['ttl']);
        $this->assertSame(1440, $this->order(['ttl' => 1440])->toArray()['ttl']);
        $this->assertSame('HTTPS://EXAMPLE.COM/cb', $this->order(['callbackUrl' => 'HTTPS://EXAMPLE.COM/cb'])->toArray()['callback_url']);
    }

    public function test_the_save_card_arguments_of_1_x_fail_loudly(): void
    {
        foreach ([['saveCard' => true], ['saveCard' => 'recurrent'], ['saveCardToDate' => '12/28']] as $old) {
            try {
                $this->order($old);
                $this->fail('accepted '.json_encode($old));
            } catch (\Error $e) {
                $this->assertStringContainsString(array_key_first($old), $e->getMessage());
            }
        }
    }

    public function test_a_basket_item_leaves_out_what_is_not_given_and_refuses_a_quantity_below_one(): void
    {
        $this->assertSame(['product_id' => 'p1', 'quantity' => 1, 'unit_price' => 10.5], (new BasketItemDto('p1', null, 1, 10.5))->toArray());
        $this->assertSame(['product_id' => 'p1', 'quantity' => 1, 'unit_price' => 10.5], (new BasketItemDto('p1', '', 1, 10.5))->toArray());
        $this->assertSame(1.5, (new BasketItemDto('p1', null, 1.5, 10.5))->toArray()['quantity']);
        $this->assertSame(0.0, (new BasketItemDto('p1', null, 1, 10.5, vat: 0.0))->toArray()['vat']);

        $this->assertRefused(fn () => new BasketItemDto('p1', null, 0, 10.5), 'at least 1');
        $this->assertRefused(fn () => new BasketItemDto('p1', null, 0.5, 10.5), 'at least 1');
        $this->assertRefused(fn () => new BasketItemDto('p1', null, -2, 10.5), 'at least 1');
        $this->assertRefused(fn () => new BasketItemDto('', null, 1, 10.5), 'product_id');
    }

    public function test_a_basket_item_reads_back_the_shape_it_sends(): void
    {
        $data = [
            'product_id' => 'p1', 'description' => 'Test', 'quantity' => 2, 'unit_price' => 10.5, 'unit_discount_price' => 1.0,
            'vat' => 1.6, 'vat_percent' => 18.0, 'total_price' => 19.0, 'image' => 'https://example.com/p1.png',
            'package_code' => 'A1', 'tin' => 't', 'pinfl' => 'p', 'product_discount_id' => 'd',
        ];

        $this->assertSame($data, BasketItemDto::fromArray($data)->toArray());
        $this->assertSame(2, BasketItemDto::fromArray($data)->quantity);
    }

    public function test_a_basket_quantity_written_as_text_keeps_its_fraction(): void
    {
        $quantity = static fn (mixed $given): int|float => BasketItemDto::fromArray(['product_id' => 'p1', 'quantity' => $given, 'unit_price' => 1])->quantity;

        $this->assertSame(1.5, $quantity('1.500'));
        $this->assertSame(2, $quantity('2'));
        $this->assertSame(2.5, $quantity(2.5));
        $this->assertSame(3, $quantity(3));
        $this->assertSame(1, BasketItemDto::fromArray(['product_id' => 'p1', 'unit_price' => 1])->quantity);
        $this->assertSame(1.5, BasketItemDto::fromArray(['product_id' => 'p1', 'quantity' => '1.500', 'unit_price' => 1])->toArray()['quantity']);
        $this->assertRefused(fn () => $quantity('many'), 'at least 1');
    }

    public function test_a_keyed_basket_keyed_methods_and_keyed_split_parts_go_out_as_json_lists(): void
    {
        $order = $this->order([
            'basket' => ['first' => new BasketItemDto('p1', null, 1, 1.0), 'second' => new BasketItemDto('p2', null, 1, 2.0)],
            'paymentMethods' => ['a' => 'card', 'b' => PaymentMethod::GOOGLE_PAY],
            'config' => new OrderConfigDto(splitPayments: [
                'seller' => new SplitPaymentDto('GE00BG0000000000000001', percent: 10),
                5 => new SplitPaymentDto('GE00BG0000000000000002', percent: 20),
            ]),
        ])->toArray();

        $this->assertTrue(array_is_list($order['purchase_units']['basket']));
        $this->assertTrue(array_is_list($order['payment_method']));
        $this->assertTrue(array_is_list($order['config']['split']['split_payments']));

        $json = json_encode($order, JSON_THROW_ON_ERROR);
        $this->assertStringContainsString('"basket":[{"product_id":"p1"', $json);
        $this->assertStringContainsString('"payment_method":["card","google_pay"]', $json);
        $this->assertStringContainsString('"split_payments":[{"iban":"GE00BG0000000000000001","percent":10},{"iban":"GE00BG0000000000000002","percent":20}]', $json);
    }

    public function test_a_split_part_takes_an_iban_and_exactly_one_of_amount_and_percent(): void
    {
        $this->assertSame(['iban' => 'GE00BG0000000000000123', 'amount' => 0.3], (new SplitPaymentDto('GE00BG0000000000000123', amount: 0.3))->toArray());
        $this->assertSame(['iban' => 'GE00BG0000000000000123', 'percent' => 25, 'description' => 'Partner'], (new SplitPaymentDto('GE00BG0000000000000123', percent: 25, description: 'Partner'))->toArray());
        $this->assertSame(1, (new SplitPaymentDto('GE00', percent: 1))->percent);
        $this->assertSame(100, (new SplitPaymentDto('GE00', percent: 100))->percent);
        $this->assertSame(12.5, (new SplitPaymentDto('GE00', percent: 12.5))->toArray()['percent']);

        $this->assertRefused(fn () => new SplitPaymentDto('GE00', amount: 1.0, percent: 10), 'either an amount or a percent');
        $this->assertRefused(fn () => new SplitPaymentDto('GE00'), 'either an amount or a percent');
        $this->assertRefused(fn () => new SplitPaymentDto('GE00', percent: 0), 'from 1 to 100');
        $this->assertRefused(fn () => new SplitPaymentDto('GE00', percent: 0.5), 'from 1 to 100');
        $this->assertRefused(fn () => new SplitPaymentDto('GE00', percent: 101), 'from 1 to 100');
        $this->assertRefused(fn () => new SplitPaymentDto('GE00', percent: -5), 'from 1 to 100');
        $this->assertRefused(fn () => new SplitPaymentDto(' ', amount: 1.0), 'iban');
    }

    public function test_an_order_is_split_into_at_most_ten_parts(): void
    {
        $parts = fn (int $count): array => array_map(
            static fn (int $i): SplitPaymentDto => new SplitPaymentDto('GE00BG00000000000001'.str_pad((string) $i, 2, '0', STR_PAD_LEFT), percent: 5),
            range(1, $count),
        );

        $this->assertCount(10, (new OrderConfigDto(splitPayments: $parts(10)))->toArray()['split']['split_payments']);
        $this->assertRefused(fn () => new OrderConfigDto(splitPayments: $parts(11)), 'at most 10');
        $this->assertRefused(fn () => new OrderConfigDto(...$this->loose(['splitPayments' => [['iban' => 'GE00', 'amount' => 1]]])), 'SplitPaymentDto');
    }

    public function test_the_config_sends_each_part_under_the_banks_names_and_only_what_is_given(): void
    {
        $this->assertSame([], (new OrderConfigDto)->toArray());
        $this->assertArrayNotHasKey('config', $this->order(['config' => new OrderConfigDto])->toArray());
        $this->assertArrayNotHasKey('config', $this->order(['config' => []])->toArray());

        $this->assertSame(['loan' => ['type' => 'zero', 'month' => 4]], (new OrderConfigDto(loanType: 'zero', loanMonth: 4))->toArray());
        $this->assertSame(['loan' => ['month' => 6]], (new OrderConfigDto(loanMonth: 6))->toArray());
        $this->assertSame(
            ['campaign' => ['card' => 'solo', 'type' => 'client_discount']],
            (new OrderConfigDto(campaignCard: CampaignCard::SOLO, campaignType: CampaignType::CLIENT_DISCOUNT))->toArray(),
        );
        $this->assertSame(
            ['google_pay' => ['external' => true, 'google_pay_token' => 'tok']],
            (new OrderConfigDto(googlePayToken: 'tok', googlePayExternal: true))->toArray(),
        );
        // false is the bank's default, and is still sent when said
        $this->assertSame(['google_pay' => ['external' => false]], (new OrderConfigDto(googlePayExternal: false))->toArray());
        $this->assertSame(['apple_pay' => ['external' => false]], (new OrderConfigDto(applePayExternal: false))->toArray());
        $this->assertSame(['apple_pay' => ['external' => true]], (new OrderConfigDto(applePayExternal: true))->toArray());
        $this->assertSame(['account' => ['tag' => 'category1']], (new OrderConfigDto(accountTag: 'category1'))->toArray());
        $this->assertSame(['account' => ['tag' => '0']], (new OrderConfigDto(accountTag: '0'))->toArray());
    }

    public function test_the_config_has_a_way_out_for_what_the_sdk_does_not_know(): void
    {
        // a whole config of the application's own
        $raw = ['loan' => ['type' => 'standard', 'month' => 3], 'something_new' => ['on' => true]];
        $this->assertSame($raw, $this->order(['config' => $raw])->toArray()['config']);

        // or extra keys beside the typed ones, the extra laid over them
        $config = new OrderConfigDto(accountTag: 'category1', googlePayExternal: true, extra: ['google_pay' => ['token' => 'other-name'], 'something_new' => 1]);
        $this->assertSame([
            'google_pay' => ['external' => true, 'token' => 'other-name'],
            'account' => ['tag' => 'category1'],
            'something_new' => 1,
        ], $config->toArray());
    }

    public function test_the_details_read_every_documented_field_of_the_docs_sample(): void
    {
        $details = OrderDetailsDto::fromArray($this->receipt());

        $this->assertSame('a767a276-cddd-43ec-9db3-9f9b39eee02d', $details->id);
        $this->assertSame('ecommerce', $details->industry);
        $this->assertSame('automatic', $details->capture);
        $this->assertSame(CaptureMethod::AUTOMATIC, $details->captureMethod());
        $this->assertSame('123456', $details->externalOrderId);
        $this->assertSame('2022-11-01T13:19:43.021178Z', $details->zonedCreateDate);
        $this->assertSame('2022-11-01T13:39:43.021178Z', $details->zonedExpireDate);
        $this->assertSame('refunded', $details->statusKey);
        $this->assertSame('დაბრუნებული', $details->statusValue);
        $this->assertSame(OrderStatus::REFUNDED, $details->status());
        $this->assertSame('ka', $details->lang);
        $this->assertSame(Language::KA, $details->language());
        $this->assertNull($details->rejectReason);
        $this->assertNull($details->rejection());
        $this->assertNull($details->split);

        $this->assertSame('10000', $details->client?->id);
        $this->assertSame('საქართველოს ბანკი', $details->client->brandKa);
        $this->assertSame('BOG', $details->client->brandEn);
        $this->assertSame('https://api.bog.ge', $details->client->url);

        $this->assertSame('John Doe', $details->buyer?->fullName);
        $this->assertSame('johndoe@gmail.com', $details->buyer->email);
        $this->assertSame('+995555000000', $details->buyer->phoneNumber);

        // the bank's own strings, and the same as numbers
        $this->assertSame('100.5', $details->purchaseUnits->requestAmount);
        $this->assertSame('0.0', $details->purchaseUnits->transferAmount);
        $this->assertSame('100.5', $details->purchaseUnits->refundAmount);
        $this->assertSame('GEL', $details->purchaseUnits->currencyCode);
        $this->assertSame(100.5, $details->requestAmount);
        $this->assertSame(0.0, $details->transferAmount);
        $this->assertSame(100.5, $details->refundAmount);
        $this->assertSame('GEL', $details->currency);

        $this->assertCount(1, $details->purchaseUnits->items);
        $item = $details->purchaseUnits->items[0];
        $this->assertSame(
            ['id_1', 'product 1', '1', '25.35', '0', '0', '0', '25.35', 'A000123', null, null, 'BF222R5'],
            [$item->externalItemId, $item->description, $item->quantity, $item->unitPrice, $item->unitDiscountPrice, $item->vat, $item->vatPercent, $item->totalPrice, $item->packageCode, $item->tin, $item->pinfl, $item->productDiscountId],
        );

        $this->assertSame('https://payment.bog.ge/receipt?order_id=a767a276-cddd-43ec-9db3-9f9b39eee02d', $details->redirectLinks?->success);
        $this->assertSame('https://payment.bog.ge/receipt?order_id=a767a276-cddd-43ec-9db3-9f9b39eee02d', $details->redirectLinks->fail);

        $payment = $details->paymentDetail;
        $this->assertSame('card', $payment->transferMethodKey);
        $this->assertSame('ბარათით გადახდა', $payment->transferMethodValue);
        $this->assertSame(PaymentMethod::CARD, $payment->transferMethod());
        $this->assertSame('100', $payment->code);
        $this->assertSame(PaymentResponseCode::SUCCESSFUL_PAYMENT, $payment->responseCode());
        $this->assertSame('Successful payment', $payment->codeDescription);
        $this->assertSame('230513868679', $payment->transactionId);
        $this->assertSame('548888xxxxxx9893', $payment->payerIdentifier);
        $this->assertSame('direct_debit', $payment->paymentOption);
        $this->assertSame(PaymentOption::DIRECT_DEBIT, $payment->option());
        $this->assertSame('mc', $payment->cardType);
        $this->assertSame(CardType::MC, $payment->card());
        $this->assertSame('03/24', $payment->cardExpiryDate);
        $this->assertSame('1212', $payment->requestAccountTag);
        $this->assertSame('gev2', $payment->transferAccountTag);
        $this->assertSame('recurrent', $payment->savedCardType);
        $this->assertSame(SaveCardType::RECURRENT, $payment->savedCard());
        $this->assertSame('8d52130d-cb1b-45ea-b048-0f040a44e2a3', $payment->parentOrderId);
        $this->assertSame('483921', $payment->authCode);

        // the shortcuts kept from 1.x say the same
        $this->assertSame('card', $details->paymentMethod);
        $this->assertSame('548888xxxxxx9893', $details->payerIdentifier);
        $this->assertSame('100', $details->code);
        $this->assertSame(PaymentResponseCode::SUCCESSFUL_PAYMENT, $details->responseCode());
        $this->assertSame('Successful payment', $details->codeDescription);
        $this->assertSame('230513868679', $details->transactionId);
        $this->assertSame('483921', $details->authCode);
        $this->assertSame('mc', $details->cardType);
        $this->assertSame('direct_debit', $details->paymentOption);

        $discount = $details->discount;
        $this->assertNotNull($discount);
        foreach (['bankDiscountAmount', 'bankDiscountDesc', 'systemDiscountAmount', 'systemDiscountDesc', 'discountedAmount', 'originalOrderAmount'] as $property) {
            $this->assertSame('string', $discount->{$property}, $property);
        }

        $this->assertCount(2, $details->actions);
        [$authorize, $refund] = $details->actions;
        $this->assertInstanceOf(OrderActionDto::class, $authorize);
        $this->assertSame('b70968ca-eda9-47ae-8811-26fd1ab733f8', $authorize->actionId);
        $this->assertSame('public_api', $authorize->requestChannel);
        $this->assertSame(RequestChannel::PUBLIC_API, $authorize->channel());
        $this->assertSame('authorize', $authorize->action);
        $this->assertSame(ActionType::AUTHORIZE, $authorize->type());
        $this->assertSame('completed', $authorize->status);
        $this->assertSame(ActionStatus::COMPLETED, $authorize->status());
        $this->assertSame('2022-11-28T13:42:40.668439Z', $authorize->zonedActionDate);
        $this->assertSame('100.5', $authorize->amount);
        $this->assertNull($authorize->code);
        $this->assertNull($authorize->codeDescription);
        $this->assertNull($authorize->responseCode());
        $this->assertSame('a89b872a-9700-4025-b3fb-047cbba7a5e6', $refund->actionId);
        $this->assertSame(RequestChannel::BUSINESS_MANAGER, $refund->channel());
        $this->assertSame(ActionType::REFUND, $refund->type());

        // keys that are only in the sample stay reachable
        $this->assertSame($this->receipt(), $details->rawData);
        $this->assertSame($this->receipt(), $details->toArray());
        $this->assertSame('K4T2XMAZ9EBVQ3WN', $details->rawData['payment_detail']['pg_trx_id']);
        $this->assertSame('2022-11-28T13:42:40.668439', $authorize->rawData['action_date']);
        $this->assertArrayHasKey('disputes', $details->rawData);
    }

    public function test_every_field_of_a_receipt_is_read_from_its_own_key(): void
    {
        // a made-up receipt: each value is the path of its own key, the three amounts apart
        $receipt = json_decode((string) file_get_contents(__DIR__.'/../Fixtures/payments-receipt-every-field.json'), true, flags: JSON_THROW_ON_ERROR);
        $details = OrderDetailsDto::fromArray($receipt);

        $read = [
            'order_id' => $details->id,
            'industry' => $details->industry,
            'capture' => $details->capture,
            'external_order_id' => $details->externalOrderId,
            'client.id' => $details->client?->id,
            'client.brand_ka' => $details->client?->brandKa,
            'client.brand_en' => $details->client?->brandEn,
            'client.url' => $details->client?->url,
            'zoned_create_date' => $details->zonedCreateDate,
            'zoned_expire_date' => $details->zonedExpireDate,
            'order_status.key' => $details->statusKey,
            'order_status.value' => $details->statusValue,
            'buyer.full_name' => $details->buyer?->fullName,
            'buyer.email' => $details->buyer?->email,
            'buyer.phone_number' => $details->buyer?->phoneNumber,
            'purchase_units.request_amount' => $details->purchaseUnits->requestAmount,
            'purchase_units.transfer_amount' => $details->purchaseUnits->transferAmount,
            'purchase_units.refund_amount' => $details->purchaseUnits->refundAmount,
            'purchase_units.currency_code' => $details->purchaseUnits->currencyCode,
            'redirect_links.success' => $details->redirectLinks?->success,
            'redirect_links.fail' => $details->redirectLinks?->fail,
            'payment_detail.transfer_method.key' => $details->paymentDetail->transferMethodKey,
            'payment_detail.transfer_method.value' => $details->paymentDetail->transferMethodValue,
            'payment_detail.code' => $details->paymentDetail->code,
            'payment_detail.code_description' => $details->paymentDetail->codeDescription,
            'payment_detail.transaction_id' => $details->paymentDetail->transactionId,
            'payment_detail.payer_identifier' => $details->paymentDetail->payerIdentifier,
            'payment_detail.payment_option' => $details->paymentDetail->paymentOption,
            'payment_detail.card_type' => $details->paymentDetail->cardType,
            'payment_detail.card_expiry_date' => $details->paymentDetail->cardExpiryDate,
            'payment_detail.request_account_tag' => $details->paymentDetail->requestAccountTag,
            'payment_detail.transfer_account_tag' => $details->paymentDetail->transferAccountTag,
            'payment_detail.saved_card_type' => $details->paymentDetail->savedCardType,
            'payment_detail.parent_order_id' => $details->paymentDetail->parentOrderId,
            'payment_detail.auth_code' => $details->paymentDetail->authCode,
            'discount.bank_discount_amount' => $details->discount?->bankDiscountAmount,
            'discount.bank_discount_desc' => $details->discount?->bankDiscountDesc,
            'discount.discounted_amount' => $details->discount?->discountedAmount,
            'discount.original_order_amount' => $details->discount?->originalOrderAmount,
            'discount.system_discount_amount' => $details->discount?->systemDiscountAmount,
            'discount.system_discount_desc' => $details->discount?->systemDiscountDesc,
            'split.split_status' => $details->split?->splitStatus,
            'split.currency' => $details->split?->currency,
            'split.request_channel' => $details->split?->requestChannel,
            'lang' => $details->lang,
            'reject_reason' => $details->rejectReason,
        ];
        $this->assertCount(2, $details->purchaseUnits->items);
        foreach ($details->purchaseUnits->items as $i => $item) {
            $read += [
                "purchase_units.items.{$i}.external_item_id" => $item->externalItemId,
                "purchase_units.items.{$i}.description" => $item->description,
                "purchase_units.items.{$i}.quantity" => $item->quantity,
                "purchase_units.items.{$i}.unit_price" => $item->unitPrice,
                "purchase_units.items.{$i}.unit_discount_price" => $item->unitDiscountPrice,
                "purchase_units.items.{$i}.vat" => $item->vat,
                "purchase_units.items.{$i}.vat_percent" => $item->vatPercent,
                "purchase_units.items.{$i}.total_price" => $item->totalPrice,
                "purchase_units.items.{$i}.package_code" => $item->packageCode,
                "purchase_units.items.{$i}.tin" => $item->tin,
                "purchase_units.items.{$i}.pinfl" => $item->pinfl,
                "purchase_units.items.{$i}.product_discount_id" => $item->productDiscountId,
            ];
        }
        $this->assertCount(2, $details->actions);
        foreach ($details->actions as $i => $action) {
            $read += [
                "actions.{$i}.action_id" => $action->actionId,
                "actions.{$i}.request_channel" => $action->requestChannel,
                "actions.{$i}.action" => $action->action,
                "actions.{$i}.status" => $action->status,
                "actions.{$i}.zoned_action_date" => $action->zonedActionDate,
                "actions.{$i}.amount" => $action->amount,
                "actions.{$i}.code" => $action->code,
                "actions.{$i}.code_description" => $action->codeDescription,
            ];
            $this->assertSame($receipt['actions'][$i], $action->rawData);
        }

        // every value of the fixture by its path, none of them twice
        $written = [];
        $walk = function (array $node, string $path) use (&$walk, &$written): void {
            foreach ($node as $key => $value) {
                is_array($value) ? $walk($value, $path.$key.'.') : $written[$path.$key] = $value;
            }
        };
        $walk($receipt, '');
        $this->assertCount(count($written), array_unique($written));

        ksort($written);
        ksort($read);
        $this->assertSame($written, $read);

        // the shortcuts on the order point at the same values
        $this->assertSame('101.01', $details->purchaseUnits->requestAmount);
        $this->assertSame('102.02', $details->purchaseUnits->transferAmount);
        $this->assertSame('103.03', $details->purchaseUnits->refundAmount);
        $this->assertSame(101.01, $details->requestAmount);
        $this->assertSame(102.02, $details->transferAmount);
        $this->assertSame(103.03, $details->refundAmount);
        $this->assertSame('purchase_units.currency_code', $details->currency);
        $this->assertSame('payment_detail.transfer_method.key', $details->paymentMethod);
        $this->assertSame('payment_detail.payer_identifier', $details->payerIdentifier);
        $this->assertSame('payment_detail.code', $details->code);
        $this->assertSame('payment_detail.code_description', $details->codeDescription);
        $this->assertSame('payment_detail.transaction_id', $details->transactionId);
        $this->assertSame('payment_detail.auth_code', $details->authCode);
        $this->assertSame('payment_detail.card_type', $details->cardType);
        $this->assertSame('payment_detail.payment_option', $details->paymentOption);
        $this->assertSame($receipt['split'], $details->split?->rawData);
        $this->assertSame($receipt, $details->rawData);
    }

    public function test_a_json_number_where_the_bank_writes_text_is_kept(): void
    {
        $details = OrderDetailsDto::fromArray([
            'order_id' => 77,
            'purchase_units' => ['request_amount' => 100.5, 'transfer_amount' => 0, 'refund_amount' => '7', 'items' => [['quantity' => 2, 'unit_price' => 25.35]]],
            'payment_detail' => ['code' => 100, 'transaction_id' => 230513868679],
            'actions' => [['amount' => 10.5, 'code' => 165]],
        ]);

        $this->assertSame('77', $details->id);
        $this->assertSame('100.5', $details->purchaseUnits->requestAmount);
        $this->assertSame(100.5, $details->requestAmount);
        $this->assertSame('0', $details->purchaseUnits->transferAmount);
        $this->assertSame(0.0, $details->transferAmount);
        $this->assertSame(7.0, $details->refundAmount);
        $this->assertSame('2', $details->purchaseUnits->items[0]->quantity);
        $this->assertSame('25.35', $details->purchaseUnits->items[0]->unitPrice);
        $this->assertSame('100', $details->code);
        $this->assertSame(PaymentResponseCode::SUCCESSFUL_PAYMENT, $details->responseCode());
        $this->assertSame('230513868679', $details->transactionId);
        $this->assertSame('10.5', $details->actions[0]->amount);
        $this->assertSame('165', $details->actions[0]->code);
    }

    public function test_the_details_read_a_rejected_order_a_rejected_refund_and_a_split(): void
    {
        $details = OrderDetailsDto::fromArray([
            'order_id' => 'order-uuid-123',
            'capture' => 'manual',
            'order_status' => ['key' => 'rejected', 'value' => 'rejected'],
            'payment_detail' => [
                'transfer_method' => ['key' => 'apple_pay', 'value' => 'Apple Pay'],
                'payment_option' => 'subscription',
                'card_type' => 'amex',
                'saved_card_type' => 'subscription',
                'code' => '107',
                'code_description' => 'Payment declined due to insufficient funds in the account',
                'reject_reason' => 'not here',
                'capture' => 'not here',
            ],
            'actions' => [
                ['action_id' => 'a-1', 'request_channel' => 'support', 'action' => 'partial_refund', 'status' => 'rejected', 'code' => '162', 'code_description' => 'The card issuing bank declined the refund.', 'amount' => '5.00'],
                'not an action',
                ['action_id' => 'a-2', 'action' => 'cancel_authorize', 'status' => 'completed'],
                ['action_id' => 'a-3', 'action' => 'partial_authorize', 'status' => 'completed'],
            ],
            'reject_reason' => 'expiration',
            'lang' => 'en',
            'split' => ['split_status' => 'canceled', 'currency' => 'GEL', 'request_channel' => 'public_api', 'later' => 1],
        ]);

        $this->assertSame(OrderStatus::REJECTED, $details->status());
        $this->assertSame(CaptureMethod::MANUAL, $details->captureMethod());
        $this->assertSame('expiration', $details->rejectReason);
        $this->assertSame(RejectReason::EXPIRATION, $details->rejection());
        $this->assertSame(Language::EN, $details->language());
        $this->assertSame(PaymentResponseCode::INSUFFICIENT_FUNDS, $details->responseCode());
        $this->assertSame(PaymentMethod::APPLE_PAY, $details->paymentDetail->transferMethod());
        $this->assertSame(PaymentOption::SUBSCRIPTION, $details->paymentDetail->option());
        $this->assertSame(CardType::AMEX, $details->paymentDetail->card());
        $this->assertSame(SaveCardType::SUBSCRIPTION, $details->paymentDetail->savedCard());

        $this->assertSame(['a-1', 'a-2', 'a-3'], array_map(static fn (OrderActionDto $a): ?string => $a->actionId, $details->actions));
        $this->assertSame(ActionType::PARTIAL_REFUND, $details->actions[0]->type());
        $this->assertSame(ActionStatus::REJECTED, $details->actions[0]->status());
        $this->assertSame(RequestChannel::SUPPORT, $details->actions[0]->channel());
        $this->assertSame(ActionResponseCode::DECLINED_BY_ISSUER, $details->actions[0]->responseCode());
        $this->assertSame('The card issuing bank declined the refund.', $details->actions[0]->codeDescription);
        $this->assertSame('5.00', $details->actions[0]->amount);
        $this->assertSame(ActionType::CANCEL_AUTHORIZE, $details->actions[1]->type());
        $this->assertSame(ActionType::PARTIAL_AUTHORIZE, $details->actions[2]->type());

        $this->assertSame('canceled', $details->split?->splitStatus);
        $this->assertSame(SplitStatus::CANCELED, $details->split->status());
        $this->assertSame('GEL', $details->split->currency);
        $this->assertSame('public_api', $details->split->requestChannel);
        $this->assertSame(1, $details->split->rawData['later']);

        $this->assertSame(RejectReason::UNKNOWN, OrderDetailsDto::fromArray(['reject_reason' => 'unknown'])->rejection());
    }

    public function test_a_value_the_docs_do_not_list_is_kept_as_text_and_never_throws(): void
    {
        $details = OrderDetailsDto::fromArray([
            'order_id' => 'o',
            'capture' => 'delayed',
            'order_status' => ['key' => 'frozen'],
            'payment_detail' => [
                'transfer_method' => ['key' => 'crypto'],
                'payment_option' => 'wallet',
                'card_type' => 'unionpay',
                'saved_card_type' => 'forever',
                'code' => 113,
            ],
            'actions' => [['action' => 'chargeback', 'status' => 'pending', 'request_channel' => 'branch', 'code' => '100']],
            'lang' => 'ru',
            'reject_reason' => 'Payment declined due to insufficient funds in the account',
            'split' => ['split_status' => 'paused'],
        ]);

        $this->assertSame('frozen', $details->statusKey);
        $this->assertNull($details->status());
        $this->assertSame('delayed', $details->capture);
        $this->assertNull($details->captureMethod());
        $this->assertSame('ru', $details->lang);
        $this->assertNull($details->language());
        $this->assertSame('Payment declined due to insufficient funds in the account', $details->rejectReason);
        $this->assertNull($details->rejection());
        $this->assertSame('113', $details->code);
        $this->assertNull($details->responseCode());

        $this->assertSame('crypto', $details->paymentDetail->transferMethodKey);
        $this->assertNull($details->paymentDetail->transferMethod());
        $this->assertSame('wallet', $details->paymentDetail->paymentOption);
        $this->assertNull($details->paymentDetail->option());
        $this->assertSame('unionpay', $details->paymentDetail->cardType);
        $this->assertNull($details->paymentDetail->card());
        $this->assertSame('forever', $details->paymentDetail->savedCardType);
        $this->assertNull($details->paymentDetail->savedCard());
        $this->assertNull($details->paymentDetail->responseCode());

        $this->assertSame('chargeback', $details->actions[0]->action);
        $this->assertNull($details->actions[0]->type());
        $this->assertSame('pending', $details->actions[0]->status);
        $this->assertNull($details->actions[0]->status());
        $this->assertSame('branch', $details->actions[0]->requestChannel);
        $this->assertNull($details->actions[0]->channel());
        // 100 is a payment code, not an action code
        $this->assertNull($details->actions[0]->responseCode());

        $this->assertSame('paused', $details->split?->splitStatus);
        $this->assertNull($details->split->status());

        foreach (['1e2', '107abc', '107.9', ' 107'] as $code) {
            $this->assertNull(OrderDetailsDto::fromArray(['payment_detail' => ['code' => $code]])->responseCode(), $code);
        }
    }

    public function test_an_answer_of_the_wrong_shape_gives_empty_details_and_never_throws(): void
    {
        foreach ([
            [],
            ['order_id' => ['x'], 'order_status' => 'completed', 'purchase_units' => 'none', 'payment_detail' => null, 'actions' => 'none', 'client' => 5, 'buyer' => 'John', 'discount' => false, 'split' => 'x', 'redirect_links' => null],
            ['order_status' => ['key' => ['x']], 'purchase_units' => ['request_amount' => 'abc', 'transfer_amount' => ['1'], 'refund_amount' => true, 'items' => 'x'], 'payment_detail' => ['transfer_method' => 'card', 'auth_code' => '']],
        ] as $answer) {
            $details = OrderDetailsDto::fromArray($answer);

            $this->assertSame('', $details->id);
            $this->assertSame('', $details->statusKey);
            $this->assertNull($details->status());
            $this->assertNull($details->requestAmount);
            $this->assertNull($details->transferAmount);
            $this->assertNull($details->refundAmount);
            $this->assertNull($details->paymentMethod);
            $this->assertNull($details->authCode);
            $this->assertNull($details->client);
            $this->assertNull($details->buyer);
            $this->assertNull($details->discount);
            $this->assertNull($details->split);
            $this->assertNull($details->redirectLinks);
            $this->assertSame([], $details->actions);
            $this->assertSame([], $details->purchaseUnits->items);
            $this->assertSame($answer, $details->rawData);
        }
    }

    public function test_names_the_docs_do_not_have_are_not_read(): void
    {
        $details = OrderDetailsDto::fromArray([
            'id' => 'not-the-order-id',
            'body' => ['order_id' => 'wrapped', 'order_status' => ['key' => 'completed']],
            'purchase_units' => ['total_amount' => 5, 'currency' => 'USD'],
            'payment_detail' => ['payment_method' => 'card', 'card_mask' => '4***1234', 'request_rrn' => '111', 'rrn' => '222'],
            'buyer' => ['masked_email' => 't***@example.com', 'masked_phone' => '+9955*****00'],
        ]);

        $this->assertSame('', $details->id);
        $this->assertSame('', $details->statusKey);
        $this->assertNull($details->currency);
        $this->assertNull($details->requestAmount);
        $this->assertNull($details->transferAmount);
        $this->assertNull($details->paymentMethod);
        $this->assertNull($details->payerIdentifier);
        $this->assertNull($details->buyer?->email);
        $this->assertNull($details->buyer?->phoneNumber);

        // an amount is read from its own key alone: an order not paid yet has no processed amount
        $unpaid = OrderDetailsDto::fromArray(['purchase_units' => ['request_amount' => '12.34']]);
        $this->assertSame(12.34, $unpaid->requestAmount);
        $this->assertNull($unpaid->transferAmount);
        $this->assertNull($unpaid->refundAmount);

        foreach (['rrn', 'cardMask', 'totalAmount'] as $gone) {
            $this->assertFalse(property_exists(OrderDetailsDto::class, $gone), $gone);
            $this->assertFalse(property_exists(OrderCallbackDto::class, $gone), $gone);
        }
    }

    public function test_a_callback_is_its_event_its_time_and_the_order_of_its_body(): void
    {
        $data = ['event' => 'order_payment', 'zoned_request_time' => '2022-11-23T18:06:37.240559Z', 'body' => $this->receipt()];

        $callback = OrderCallbackDto::fromArray($data);

        $this->assertSame('a767a276-cddd-43ec-9db3-9f9b39eee02d', $callback->id);
        $this->assertSame('order_payment', $callback->event);
        $this->assertSame('2022-11-23T18:06:37.240559Z', $callback->zonedRequestTime);
        $this->assertSame($data, $callback->rawData);
        $this->assertSame($data, $callback->toArray());
        $this->assertEquals(OrderDetailsDto::fromArray($this->receipt()), $callback->order);
        $this->assertSame($this->receipt(), $callback->order->rawData);
        $this->assertSame('548888xxxxxx9893', $callback->order->payerIdentifier);
        $this->assertSame(100.5, $callback->order->refundAmount);
        $this->assertCount(2, $callback->order->actions);
    }

    public function test_a_callback_without_a_body_names_no_order(): void
    {
        // the order is read from `body` alone, never from the top level
        foreach ([['order_id' => 'top-level'], ['event' => 'order_payment', 'body' => 'x'], []] as $data) {
            $callback = OrderCallbackDto::fromArray($data);

            $this->assertSame('', $callback->id);
            $this->assertSame('', $callback->order->id);
            $this->assertSame([], $callback->order->rawData);
            $this->assertSame($data, $callback->rawData);
        }
    }

    public function test_the_answer_to_a_refund_or_an_approval_reads_as_an_object_and_as_the_array_it_was(): void
    {
        $data = ['key' => 'request_received', 'message' => 'Refund request received', 'action_id' => '5b666901-eb05-4f83-abeb-8311e175f337'];
        $answer = ActionReceivedDto::fromArray($data);

        $this->assertSame('request_received', $answer->key);
        $this->assertSame('Refund request received', $answer->message);
        $this->assertSame('5b666901-eb05-4f83-abeb-8311e175f337', $answer->actionId);
        $this->assertSame($data, $answer->rawData);
        $this->assertSame($data, $answer->toArray());

        $this->assertSame('5b666901-eb05-4f83-abeb-8311e175f337', $answer['action_id']);
        $this->assertSame('request_received', $answer['key']);
        $this->assertTrue(isset($answer['message']));
        $this->assertFalse(isset($answer['status']));
        $this->assertNull($answer['status'] ?? null);

        $empty = ActionReceivedDto::fromArray([]);
        $this->assertNull($empty->key);
        $this->assertNull($empty->actionId);
        $this->assertNull($empty['action_id'] ?? null);
    }

    public function test_the_answer_stands_in_for_the_array_wherever_php_lets_an_object(): void
    {
        $json = '{"key":"request_received","message":"Refund request received","action_id":"5b666901-eb05-4f83-abeb-8311e175f337"}';
        $data = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        $answer = ActionReceivedDto::fromArray($data);

        $this->assertSame($json, json_encode($answer));
        $this->assertSame('{"refund":'.$json.'}', json_encode(['refund' => $answer]));
        $this->assertSame('[]', json_encode(ActionReceivedDto::fromArray([])));

        $this->assertInstanceOf(Arrayable::class, $answer);
        $this->assertSame($data, $answer->toArray());
        $this->assertSame('5b666901-eb05-4f83-abeb-8311e175f337', collect($answer)->get('action_id'));
        $this->assertSame($data, collect($answer)->all());

        $seen = [];
        foreach ($answer as $key => $value) {
            $seen[$key] = $value;
        }
        $this->assertSame($data, $seen);
        $this->assertSame(['key', 'message', 'action_id'], array_keys(iterator_to_array($answer)));

        $this->assertCount(3, $answer);
        $this->assertSame(3, count($answer));
        $this->assertSame(0, count(ActionReceivedDto::fromArray([])));
    }

    public function test_a_key_the_bank_sent_as_null_is_not_set_as_it_was_not_in_the_array(): void
    {
        $answer = ActionReceivedDto::fromArray(['key' => 'request_received', 'message' => null, 'action_id' => null]);

        $this->assertFalse(isset($answer['action_id']));
        $this->assertFalse(isset($answer['message']));
        $this->assertTrue(isset($answer['key']));
        $this->assertSame('none', $answer['action_id'] ?? 'none');
        $this->assertNull($answer['action_id']);
    }

    public function test_the_answer_cannot_be_written_to(): void
    {
        $answer = ActionReceivedDto::fromArray(['key' => 'request_received']);

        foreach ([
            static function () use ($answer): void {
                $answer['key'] = 'changed';
            },
            static function () use ($answer): void {
                unset($answer['key']);
            },
        ] as $write) {
            try {
                $write();
                $this->fail('written');
            } catch (\LogicException) {
                $this->assertSame('request_received', $answer['key']);
            }
        }
    }

    public function test_the_answer_to_an_order_request_reads_the_documented_links_only(): void
    {
        $standard = CreateOrderResponseDto::fromArray([
            'id' => 'order-1',
            '_links' => [
                'details' => ['href' => 'https://api.bog.ge/payments/v1/receipt/order-1'],
                'redirect' => ['href' => 'https://payment.bog.ge/?order_id=order-1'],
            ],
        ]);
        $this->assertSame('order-1', $standard->id);
        $this->assertSame('https://payment.bog.ge/?order_id=order-1', $standard->redirectUrl);
        $this->assertSame('https://api.bog.ge/payments/v1/receipt/order-1', $standard->detailsUrl);
        $this->assertSame(
            ['id' => 'order-1', 'redirect_url' => 'https://payment.bog.ge/?order_id=order-1', 'details_url' => 'https://api.bog.ge/payments/v1/receipt/order-1', 'status' => null, 'accept_url' => null],
            $standard->toArray(),
        );

        $odd = CreateOrderResponseDto::fromArray(['id' => 7, '_links' => 'none', 'order_details' => 'none', 'result' => 'none', 'status' => ['x']]);
        $this->assertSame('7', $odd->id);
        $this->assertNull($odd->redirectUrl);
        $this->assertNull($odd->detailsUrl);
        $this->assertNull($odd->acceptUrl);
        $this->assertNull($odd->orderDetails);
        $this->assertNull($odd->applePayResult);
        $this->assertNull($odd->status);

        $this->assertSame('', CreateOrderResponseDto::fromArray([])->id);
    }

    public function test_the_buyer_of_a_request_keeps_its_masked_names(): void
    {
        $this->assertSame(['full_name' => 'Test'], (new BuyerDto(fullName: 'Test'))->toArray());
        $this->assertSame(
            ['full_name' => 'Test', 'masked_email' => 'test@example.com', 'masked_phone' => '+995599000000'],
            (new BuyerDto('Test', 'test@example.com', '+995599000000'))->toArray(),
        );
    }
}
