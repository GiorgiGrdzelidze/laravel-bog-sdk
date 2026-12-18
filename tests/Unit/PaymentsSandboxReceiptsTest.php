<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\BogSdk\Tests\Unit;

use GiorgiGrdzelidze\BogSdk\Payments\Dto\OrderDetailsDto;
use GiorgiGrdzelidze\BogSdk\Payments\Enums\ActionResponseCode;
use GiorgiGrdzelidze\BogSdk\Payments\Enums\ActionStatus;
use GiorgiGrdzelidze\BogSdk\Payments\Enums\ActionType;
use GiorgiGrdzelidze\BogSdk\Payments\Enums\CaptureMethod;
use GiorgiGrdzelidze\BogSdk\Payments\Enums\OrderStatus;
use GiorgiGrdzelidze\BogSdk\Payments\Enums\PaymentOption;
use GiorgiGrdzelidze\BogSdk\Payments\Enums\PaymentResponseCode;
use GiorgiGrdzelidze\BogSdk\Payments\Enums\RequestChannel;
use PHPUnit\Framework\TestCase;

final class PaymentsSandboxReceiptsTest extends TestCase
{
    private function receipt(string $name): OrderDetailsDto
    {
        $all = json_decode((string) file_get_contents(__DIR__.'/../Fixtures/payments-sandbox-receipts.json'), true, flags: JSON_THROW_ON_ERROR);

        return OrderDetailsDto::fromArray($all[$name]);
    }

    public function test_a_refund_in_two_steps_is_two_actions_and_no_money_left(): void
    {
        $details = $this->receipt('refunded_in_two_steps');

        $this->assertSame(OrderStatus::REFUNDED, $details->status());
        $this->assertSame(1.5, $details->requestAmount);
        $this->assertSame(0.0, $details->transferAmount);
        $this->assertSame(1.5, $details->refundAmount);
        $this->assertSame(PaymentResponseCode::SUCCESSFUL_PAYMENT, $details->responseCode());

        $this->assertCount(2, $details->actions);
        [$part, $rest] = $details->actions;
        $this->assertSame(ActionType::PARTIAL_REFUND, $part->type());
        $this->assertSame('0.5', $part->amount);
        $this->assertSame(ActionType::REFUND, $rest->type());
        $this->assertSame('1.0', $rest->amount);
        foreach ($details->actions as $action) {
            $this->assertSame(ActionStatus::COMPLETED, $action->status());
            $this->assertSame(RequestChannel::PUBLIC_API, $action->channel());
            $this->assertNull($action->responseCode());
            $this->assertNotSame('', (string) $action->actionId);
        }
    }

    public function test_a_part_approved_leaves_the_order_partly_completed(): void
    {
        $details = $this->receipt('approved_in_part');

        $this->assertSame(OrderStatus::PARTIAL_COMPLETED, $details->status());
        $this->assertSame(CaptureMethod::MANUAL, $details->captureMethod());
        $this->assertSame(1.0, $details->transferAmount);
        $this->assertNull($details->refundAmount);
        $this->assertCount(1, $details->actions);
        $this->assertSame(ActionType::PARTIAL_AUTHORIZE, $details->actions[0]->type());
        $this->assertSame('1.0', $details->actions[0]->amount);
    }

    public function test_a_rejected_pre_authorization_reads_as_refunded(): void
    {
        $details = $this->receipt('pre_authorization_rejected');

        $this->assertSame(OrderStatus::REFUNDED, $details->status());
        $this->assertSame(CaptureMethod::MANUAL, $details->captureMethod());
        $this->assertSame(0.0, $details->transferAmount);
        $this->assertSame(1.5, $details->refundAmount);
        $this->assertSame(ActionType::CANCEL_AUTHORIZE, $details->actions[0]->type());
        $this->assertSame(ActionStatus::COMPLETED, $details->actions[0]->status());
    }

    public function test_an_order_paid_by_a_saved_card_names_its_parent(): void
    {
        $details = $this->receipt('paid_by_saved_card');

        $this->assertSame(OrderStatus::COMPLETED, $details->status());
        $this->assertSame(PaymentOption::RECURRENT, $details->paymentDetail->option());
        $this->assertSame('5fc93bb9-8d9f-4e12-ad60-4185024bec0a', $details->paymentDetail->parentOrderId);
        $this->assertNull($details->paymentDetail->savedCard());
        $this->assertSame([], $details->actions);
    }

    public function test_a_charge_the_bank_refused_is_a_rejected_order_with_its_code(): void
    {
        $details = $this->receipt('charge_refused');

        $this->assertSame(OrderStatus::REJECTED, $details->status());
        $this->assertSame(PaymentResponseCode::AUTHENTICATION_DECLINED, $details->responseCode());
        $this->assertSame('Authentication Declined', $details->codeDescription);
        // the sandbox repeats the code's wording as the reject reason: no fixed reason to name
        $this->assertSame('Authentication Declined', $details->rejectReason);
        $this->assertNull($details->rejection());
        $this->assertSame(PaymentOption::SUBSCRIPTION, $details->paymentDetail->option());
        $this->assertSame('ea811cbc-6542-4460-bc76-29a314c4f693', $details->paymentDetail->parentOrderId);
        $this->assertNull($details->transferAmount);
        $this->assertNull($details->transactionId);
    }

    public function test_a_refund_the_bank_refused_stays_in_the_actions_and_the_order_stays_paid(): void
    {
        $details = $this->receipt('refund_refused');

        $this->assertSame(OrderStatus::COMPLETED, $details->status());
        $this->assertSame(1.5, $details->transferAmount);
        $this->assertNull($details->refundAmount);
        $this->assertCount(1, $details->actions);
        $this->assertSame(ActionType::REFUND, $details->actions[0]->type());
        $this->assertSame(ActionStatus::REJECTED, $details->actions[0]->status());
        $this->assertSame(ActionResponseCode::UNKNOWN_RESPONSE, $details->actions[0]->responseCode());
        $this->assertSame('Unknown Response', $details->actions[0]->codeDescription);
    }
}
