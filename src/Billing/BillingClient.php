<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\BogSdk\Billing;

use GiorgiGrdzelidze\BogSdk\Auth\TokenManager;
use GiorgiGrdzelidze\BogSdk\Billing\Dto\CancelResponseDto;
use GiorgiGrdzelidze\BogSdk\Billing\Dto\PaymentInfoDto;
use GiorgiGrdzelidze\BogSdk\Billing\Dto\PaymentRequestDto;
use GiorgiGrdzelidze\BogSdk\Billing\Dto\PaymentResponseDto;
use GiorgiGrdzelidze\BogSdk\Billing\Dto\PaymentStatusDto;
use GiorgiGrdzelidze\BogSdk\Exceptions\BogBillingException;
use GiorgiGrdzelidze\BogSdk\Exceptions\BogHttpException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;

/**
 * BOG Billing API client.
 *
 * @deprecated since 1.4.0, to be removed in 2.0. Bank of Georgia's Billing (Payment Gateway) works the other way
 *             round: the bank calls the service provider's own server, which checks the bank's requests (Basic,
 *             Bearer, Auth-Key or an HMAC-SHA256 Hash header). The bank publishes no Billing API for a provider to
 *             call, so this client has no counterpart at the bank. See https://api.bog.ge/docs/en/paymentgateway/introduction
 */
final class BillingClient
{
    /**
     * @param  array<string, mixed>  $config  Billing domain config (merged with http config).
     */
    public function __construct(
        private readonly Factory $http,
        private readonly TokenManager $tokens,
        private readonly array $config,
    ) {}

    /**
     * Create a new billing payment.
     */
    public function payment(PaymentRequestDto $request): PaymentResponseDto
    {
        $data = $this->request('post', '/payment', $request->toArray());

        return PaymentResponseDto::fromArray($data);
    }

    /**
     * Get the status of a billing payment.
     */
    public function paymentStatus(string $paymentId): PaymentStatusDto
    {
        $data = $this->request('get', '/payment/'.$paymentId);

        return PaymentStatusDto::fromArray($data);
    }

    /**
     * Cancel a billing payment.
     */
    public function cancelPayment(string $paymentId): CancelResponseDto
    {
        $data = $this->request('post', '/payment/'.$paymentId.'/cancel');

        return CancelResponseDto::fromArray($data);
    }

    /**
     * Send additional information for a billing payment.
     */
    public function sendPaymentInfo(PaymentInfoDto $dto): void
    {
        $this->request('post', '/payment/info', $dto->toArray());
    }

    /**
     * Execute an authenticated request against the Billing API.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     *
     * @throws BogBillingException
     * @throws BogHttpException
     */
    private function request(string $method, string $path, array $data = []): array
    {
        $baseUrl = rtrim((string) ($this->config['base_url'] ?? ''), '/');
        $url = $baseUrl.$path;

        $response = $this->send($method, $url, $data);
        // an expired token is fetched again once; another error is the bank's answer
        if ($response->status() === 401 && $this->usesToken()) {
            $this->tokens->forget('billing');
            $response = $this->send($method, $url, $data);
        }

        if ($response->failed()) {
            $json = $response->json();
            if (is_array($json) && isset($json['error']['code'])) {
                throw new BogBillingException(
                    errorCode: (string) $json['error']['code'],
                    message: (string) ($json['error']['message'] ?? 'Unknown error'),
                    details: (array) ($json['error']['details'] ?? []),
                );
            }

            throw BogHttpException::fromResponse($response, $url);
        }

        $json = $response->json();

        return is_array($json) ? $json : [];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function send(string $method, string $url, array $data): Response
    {
        $pending = $this->buildPendingRequest($method === 'get');

        return match ($method) {
            'get' => $pending->get($url, $data),
            'post' => $pending->post($url, $data),
            default => $pending->send($method, $url, ['json' => $data]),
        };
    }

    private function authType(): string
    {
        return (string) ($this->config['auth_type'] ?? 'oauth2');
    }

    /** Whether requests carry an OAuth2 token: every auth type but the three that do not. */
    private function usesToken(): bool
    {
        return ! in_array($this->authType(), ['basic', 'apikey', 'hmac-sha256'], true);
    }

    /**
     * Build a PendingRequest with the configured authentication method. Only a GET is sent again, and only when it
     * got no answer at all: a POST may have reached the bank already, and an error status is the bank's answer.
     */
    private function buildPendingRequest(bool $idempotent): PendingRequest
    {
        $httpConfig = $this->config['http'] ?? [];
        $timeout = (int) ($httpConfig['timeout'] ?? 15);
        $pending = $this->http->acceptJson()->asJson()->timeout($timeout);
        if ($idempotent) {
            $pending = $pending->retry(
                (int) ($httpConfig['retry_times'] ?? 2),
                (int) ($httpConfig['retry_sleep_ms'] ?? 250),
                when: static fn (?\Throwable $exception): bool => $exception instanceof ConnectionException,
                throw: false,
            );
        }

        return match ($this->authType()) {
            'basic' => $pending->withBasicAuth(
                (string) ($this->config['client_id'] ?? ''),
                (string) ($this->config['client_secret'] ?? ''),
            ),
            'apikey' => $pending->withHeaders([
                'X-API-Key' => (string) ($this->config['api_key'] ?? ''),
            ]),
            'hmac-sha256' => $pending->withHeaders([
                'X-HMAC-Secret' => (string) ($this->config['hmac_secret'] ?? ''),
            ]),
            default => $pending->withToken($this->tokens->for('billing')),
        };
    }
}
