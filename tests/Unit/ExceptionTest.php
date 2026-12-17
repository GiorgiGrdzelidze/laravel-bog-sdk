<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\BogSdk\Tests\Unit;

use GiorgiGrdzelidze\BogSdk\Exceptions\BogAuthenticationException;
use GiorgiGrdzelidze\BogSdk\Exceptions\BogBonlineException;
use GiorgiGrdzelidze\BogSdk\Exceptions\BogConfigurationException;
use GiorgiGrdzelidze\BogSdk\Exceptions\BogHttpException;
use GiorgiGrdzelidze\BogSdk\Exceptions\BogIdException;
use GiorgiGrdzelidze\BogSdk\Exceptions\BogInvalidSignatureException;
use GiorgiGrdzelidze\BogSdk\Exceptions\BogOpenBankingException;
use GiorgiGrdzelidze\BogSdk\Exceptions\BogPaymentDeclinedException;
use GiorgiGrdzelidze\BogSdk\Exceptions\BogPaymentValidationException;
use GiorgiGrdzelidze\BogSdk\Exceptions\BogSdkException;
use GiorgiGrdzelidze\BogSdk\Payments\Enums\PaymentResponseCode;
use GuzzleHttp\Psr7\Response as PsrResponse;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\TestCase;

final class ExceptionTest extends TestCase
{
    public function test_all_exceptions_extend_bog_sdk_exception(): void
    {
        $exceptions = [
            new BogConfigurationException('test'),
            new BogHttpException(500, 'body', '/url', 'ERR'),
            new BogAuthenticationException('test'),
            new BogInvalidSignatureException('test'),
            new BogBonlineException('0001', 'Invalid credentials'),
            new BogPaymentDeclinedException(new BogHttpException(400), PaymentResponseCode::CARD_EXPIRED),
            new BogPaymentValidationException('test'),
            new BogIdException('test'),
            new BogOpenBankingException('test'),
        ];

        foreach ($exceptions as $e) {
            $this->assertInstanceOf(BogSdkException::class, $e);
        }
    }

    public function test_http_exception_carries_metadata(): void
    {
        $e = new BogHttpException(
            status: 422,
            body: '{"error":"validation"}',
            url: '/api/test',
            bogErrorCode: 'ERR-001',
        );

        $this->assertSame(422, $e->status);
        $this->assertSame('{"error":"validation"}', $e->body);
        $this->assertSame('/api/test', $e->url);
        $this->assertSame('ERR-001', $e->bogErrorCode);
        $this->assertStringContainsString('422', $e->getMessage());
        $this->assertStringContainsString('/api/test', $e->getMessage());
        $this->assertStringContainsString('ERR-001', $e->getMessage());
    }

    public function test_bonline_exception_message(): void
    {
        $e = new BogBonlineException('0002', 'Account not found');
        $this->assertSame('0002', $e->resultCode);
        $this->assertStringContainsString('0002', $e->getMessage());
        $this->assertStringContainsString('Account not found', $e->getMessage());
    }

    public function test_a_declined_payment_is_the_http_error_it_came_as(): void
    {
        $answer = $this->failed(400, '{"message":"Payment declined because the card has expired"}', ['x-correlationid' => '0HN7-abc']);
        $declined = new BogPaymentDeclinedException($answer, PaymentResponseCode::CARD_EXPIRED);

        $this->assertInstanceOf(BogHttpException::class, $declined);
        $this->assertSame(PaymentResponseCode::CARD_EXPIRED, $declined->responseCode);
        $this->assertSame(400, $declined->status);
        $this->assertSame(400, $declined->getCode());
        $this->assertSame($answer->body, $declined->body);
        $this->assertSame('https://api.bog.ge/x', $declined->url);
        $this->assertSame('Payment declined because the card has expired', $declined->bogMessage);
        $this->assertSame('0HN7-abc', $declined->correlationId);
        $this->assertNull($declined->retryAfter);
        $this->assertSame($answer, $declined->getPrevious());
        $this->assertSame($answer->getMessage(), $declined->getMessage());
    }

    public function test_a_declined_payment_keeps_everything_the_http_error_carried(): void
    {
        $body = '{"error":{"code":"E7"},"message":"Payment declined because the card has expired"}';
        $answer = $this->failed(400, $body, ['x-correlationid' => '0HN7-abc', 'Retry-After' => '12']);
        $declined = new BogPaymentDeclinedException($answer, PaymentResponseCode::CARD_EXPIRED);

        $this->assertSame(12, $declined->retryAfter);
        $this->assertSame('E7', $declined->bogErrorCode);
        $this->assertSame('Payment declined because the card has expired', $declined->bogMessage);
        $this->assertSame('0HN7-abc', $declined->correlationId);
        $this->assertSame(400, $declined->status);
        $this->assertSame($body, $declined->body);
    }

    public function test_a_validation_error_is_not_an_http_error(): void
    {
        $this->assertNotContains(BogHttpException::class, class_parents(new BogPaymentValidationException('Invalid')));
    }

    /**
     * @param  array<string, string>  $headers
     */
    private function failed(int $status, string $body, array $headers = []): BogHttpException
    {
        return BogHttpException::fromResponse(new Response(new PsrResponse($status, $headers, $body)), 'https://api.bog.ge/x');
    }

    public function test_http_exception_carries_the_banks_own_message(): void
    {
        $e = $this->failed(400, '{"message":"Payment declined because the card has expired"}');

        $this->assertSame(400, $e->status);
        $this->assertSame('Payment declined because the card has expired', $e->bogMessage);
        $this->assertSame('{"message":"Payment declined because the card has expired"}', $e->body);
        $this->assertNull($e->bogErrorCode);
        $this->assertNull($e->retryAfter);
        $this->assertNull($e->correlationId);

        $this->assertNull($this->failed(500, 'Internal Server Error')->bogMessage);
        $this->assertNull($this->failed(400, '{"message":{"text":"nested"}}')->bogMessage);
        $this->assertNull($this->failed(400, '{"message":""}')->bogMessage);
        $this->assertNull($this->failed(400, '"message"')->bogMessage);
    }

    public function test_http_exception_keeps_the_code_it_always_read(): void
    {
        $this->assertSame('E1', $this->failed(400, '{"error":{"code":"E1"},"message":"bad"}')->bogErrorCode);
        $this->assertSame('17', $this->failed(400, '{"ResultCode":17}')->bogErrorCode);
        $this->assertSame('BOG HTTP error 400 for https://api.bog.ge/x (code: E1)', $this->failed(400, '{"error":{"code":"E1"},"message":"bad"}')->getMessage());
    }

    public function test_http_exception_carries_the_seconds_to_wait_of_a_429(): void
    {
        $e = $this->failed(429, '', ['Retry-After' => '37']);
        $this->assertSame(429, $e->status);
        $this->assertSame(37, $e->retryAfter);

        $this->assertSame(0, $this->failed(429, '', ['retry-after' => '0'])->retryAfter);
        $this->assertNull($this->failed(429, '')->retryAfter);
        $this->assertSame(30, $this->failed(429, '', ['Retry-After' => '30'])->retryAfter);

        // HTTP also allows a date, in one of its three forms
        Carbon::setTestNow('2026-12-18 10:00:00 UTC');
        try {
            $this->assertSame(60, $this->failed(429, '', ['Retry-After' => 'Fri, 18 Dec 2026 10:01:00 GMT'])->retryAfter);
            $this->assertSame(90, $this->failed(429, '', ['Retry-After' => 'Fri, 18 Dec 2026 10:01:30 GMT'])->retryAfter);
            $this->assertSame(60, $this->failed(429, '', ['Retry-After' => 'Friday, 18-Dec-26 10:01:00 GMT'])->retryAfter);
            $this->assertSame(60, $this->failed(429, '', ['Retry-After' => 'Fri Dec 18 10:01:00 2026'])->retryAfter);
            $this->assertSame(0, $this->failed(429, '', ['Retry-After' => 'Fri, 18 Dec 2026 09:00:00 GMT'])->retryAfter);

            // what is neither a count of seconds nor such a date is no time to wait
            foreach (['-1', '-5', '+60', '1.5', 'tomorrow', 'now', '10:00', 'soon', '2026-12-18 10:01:00', 'Mon, 18 Dec 2026 10:01:00 GMT', 'Fri, 32 Dec 2026 10:01:00 GMT', 'Fri, 18 Dec 2026 10:01:00 GMT and more'] as $other) {
                $this->assertNull($this->failed(429, '', ['Retry-After' => $other])->retryAfter, $other);
            }
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_http_exception_carries_the_banks_id_of_the_request(): void
    {
        $this->assertSame('0HN7-abc', $this->failed(404, '', ['x-correlationid' => '0HN7-abc'])->correlationId);
        $this->assertSame('0HN7-abc', $this->failed(404, '', ['X-CorrelationId' => '0HN7-abc'])->correlationId);
        $this->assertNull($this->failed(404, '', ['x-correlationid' => ''])->correlationId);
    }
}
