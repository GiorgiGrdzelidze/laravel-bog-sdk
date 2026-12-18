<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\BogSdk\Tests\Unit;

use GiorgiGrdzelidze\BogSdk\BogClient;
use GiorgiGrdzelidze\BogSdk\Exceptions\BogInvalidSignatureException;
use GiorgiGrdzelidze\BogSdk\Payments\Enums\OrderStatus;
use GiorgiGrdzelidze\BogSdk\Payments\Enums\PaymentOption;
use GiorgiGrdzelidze\BogSdk\Payments\Enums\PaymentResponseCode;
use GiorgiGrdzelidze\BogSdk\Payments\PaymentsClient;
use GiorgiGrdzelidze\BogSdk\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class PaymentsSandboxCallbacksTest extends TestCase
{
    private const DIR = __DIR__.'/../Fixtures/sandbox-callbacks/';

    private function payments(string $baseUrl = 'https://api-sandbox.bog.ge/payments/v1'): PaymentsClient
    {
        $this->app['config']->set('bog-sdk.payments.base_url', $baseUrl);
        $this->app['config']->set('bog-sdk.payments.callback_public_key_path', null);
        $this->app->forgetInstance(BogClient::class);

        return $this->app->make(BogClient::class)->payments();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function callbacks(): array
    {
        return ['declined' => ['declined'], 'refunded in part' => ['refunded-in-part'], 'automatic charge' => ['automatic-charge']];
    }

    #[DataProvider('callbacks')]
    public function test_the_shipped_sandbox_key_accepts_what_the_sandbox_signed(string $name): void
    {
        $body = (string) file_get_contents(self::DIR.$name.'.json');
        $signature = (string) file_get_contents(self::DIR.$name.'.sig');

        $callback = $this->payments()->verifyCallback($body, $signature);

        $this->assertSame('order_payment', $callback->event);
        $this->assertNotSame('', $callback->id);
        $this->assertSame($callback->id, $callback->order->id);
        $this->assertStringEndsWith('Z', (string) $callback->zonedRequestTime);
    }

    #[DataProvider('callbacks')]
    public function test_one_byte_changed_or_the_live_key_refuses_it(string $name): void
    {
        $body = (string) file_get_contents(self::DIR.$name.'.json');
        $signature = (string) file_get_contents(self::DIR.$name.'.sig');

        foreach ([[$this->payments(), $body.' '], [$this->payments(), str_replace('"1.5"', '"9.5"', $body)], [$this->payments('https://api.bog.ge/payments/v1'), $body]] as [$payments, $sent]) {
            try {
                $payments->verifyCallback($sent, $signature);
                $this->fail('A callback that should be refused was accepted.');
            } catch (BogInvalidSignatureException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_each_callback_reads_as_what_happened(): void
    {
        $read = fn (string $name) => $this->payments()->verifyCallback(
            (string) file_get_contents(self::DIR.$name.'.json'),
            (string) file_get_contents(self::DIR.$name.'.sig'),
        )->order;

        $declined = $read('declined');
        $this->assertSame(OrderStatus::REJECTED, $declined->status());
        $this->assertSame(PaymentResponseCode::INSUFFICIENT_FUNDS, $declined->responseCode());
        $this->assertNull($declined->rejection());
        $this->assertSame([], $declined->actions);

        $refunded = $read('refunded-in-part');
        $this->assertSame(OrderStatus::REFUNDED_PARTIALLY, $refunded->status());
        $this->assertSame(1.0, $refunded->transferAmount);
        $this->assertSame(0.5, $refunded->refundAmount);
        $this->assertCount(1, $refunded->actions);

        $charge = $read('automatic-charge');
        $this->assertSame(OrderStatus::COMPLETED, $charge->status());
        $this->assertSame(PaymentOption::SUBSCRIPTION, $charge->paymentDetail->option());
        $this->assertNotNull($charge->paymentDetail->parentOrderId);
    }
}
