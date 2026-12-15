<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\BogSdk\Http;

use GiorgiGrdzelidze\BogSdk\Auth\TokenManager;
use GiorgiGrdzelidze\BogSdk\Contracts\HttpClientContract;
use GiorgiGrdzelidze\BogSdk\Exceptions\BogHttpException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;

/**
 * Token-aware HTTP client that automatically attaches Bearer tokens
 * and retries on 401 (token expired) responses.
 */
final class HttpClient implements HttpClientContract
{
    /**
     * @param  array<string, mixed>  $config  Resolved bog-sdk config array.
     */
    public function __construct(
        private readonly Factory $http,
        private readonly TokenManager $tokens,
        private readonly array $config,
    ) {}

    /** {@inheritDoc} */
    public function get(string $domain, string $url, array $query = []): array
    {
        return $this->request('get', $domain, $url, $query);
    }

    /**
     * {@inheritDoc}
     *
     * @param  array<string, string>  $headers  Extra request headers, e.g. Idempotency-Key. Authorization, Accept and Content-Type are set by the client and cannot be given here.
     */
    public function post(string $domain, string $url, array $body = [], array $headers = []): array
    {
        return $this->request('post', $domain, $url, $body, $headers);
    }

    /**
     * {@inheritDoc}
     *
     * @param  array<string, string>  $headers  Extra request headers, e.g. Idempotency-Key. Authorization, Accept and Content-Type are set by the client and cannot be given here.
     */
    public function put(string $domain, string $url, array $body = [], array $headers = []): array
    {
        return $this->request('put', $domain, $url, $body, $headers);
    }

    /**
     * {@inheritDoc}
     *
     * @param  array<string, string>  $headers  Extra request headers, e.g. Idempotency-Key. Authorization, Accept and Content-Type are set by the client and cannot be given here.
     */
    public function patch(string $domain, string $url, array $body = [], array $headers = []): array
    {
        return $this->request('patch', $domain, $url, $body, $headers);
    }

    /**
     * {@inheritDoc}
     *
     * @param  array<string, string>  $headers  Extra request headers, e.g. Idempotency-Key. Authorization, Accept and Content-Type are set by the client and cannot be given here.
     */
    public function delete(string $domain, string $url, array $body = [], array $headers = []): array
    {
        return $this->request('delete', $domain, $url, $body, $headers);
    }

    /** {@inheritDoc} */
    public function getRaw(string $domain, string $url, array $query = []): string
    {
        $token = $this->tokens->for($domain);
        $response = $this->send('get', $token, $url, $query);

        if ($response->status() === 401) {
            $this->tokens->forget($domain);
            $token = $this->tokens->for($domain);
            $response = $this->send('get', $token, $url, $query);
        }

        if ($response->failed()) {
            throw BogHttpException::fromResponse($response, $url);
        }

        return $response->body();
    }

    /**
     * Send an authenticated request, retry once on 401, and return parsed JSON.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, string>  $headers
     * @return array<string, mixed>
     *
     * @throws BogHttpException
     */
    private function request(string $method, string $domain, string $url, array $data = [], array $headers = []): array
    {
        $token = $this->tokens->for($domain);
        $response = $this->send($method, $token, $url, $data, $headers);

        if ($response->status() === 401) {
            $this->tokens->forget($domain);
            $token = $this->tokens->for($domain);
            $response = $this->send($method, $token, $url, $data, $headers);
        }

        if ($response->failed()) {
            throw BogHttpException::fromResponse($response, $url);
        }

        $json = $response->json();

        return is_array($json) ? $json : [];
    }

    /**
     * Execute the raw HTTP request using Laravel's HTTP client.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, string>  $headers
     */
    private function send(string $method, string $token, string $url, array $data, array $headers = []): Response
    {
        $pending = $this->pending($token, idempotent: $method === 'get');

        // the token and the JSON content headers are the client's own: an extra header of the same name would go out twice
        $headers = array_filter(
            $headers,
            static fn (string $name): bool => ! in_array(strtolower($name), ['authorization', 'accept', 'content-type'], true),
            ARRAY_FILTER_USE_KEY,
        );

        if ($headers !== []) {
            $pending = $pending->withHeaders($headers);
        }

        // an empty array would be encoded as the JSON list "[]", which the bank does not read as "no fields";
        // a DELETE without fields has no body and stays so
        if (in_array($method, ['post', 'put', 'patch'], true) && $data === []) {
            return $pending->withBody('{}', 'application/json')->send(strtoupper($method), $url);
        }

        return match ($method) {
            'get' => $pending->get($url, $data),
            'post' => $pending->post($url, $data),
            'put' => $pending->put($url, $data),
            'patch' => $pending->patch($url, $data),
            'delete' => $pending->delete($url, $data),
            default => $pending->send($method, $url, ['json' => $data]),
        };
    }

    /**
     * Build a PendingRequest pre-configured with token, headers, timeout, and
     * (for idempotent requests only) transport-level retry.
     */
    private function pending(string $token, bool $idempotent): PendingRequest
    {
        $httpConfig = $this->config['http'] ?? [];

        $request = $this->http
            ->withToken($token)
            ->acceptJson()
            ->asJson()
            ->timeout((int) ($httpConfig['timeout'] ?? 15));

        // Retry only idempotent (GET) requests on a transport failure. A POST/PUT/
        // PATCH/DELETE may already have reached BOG before the connection dropped,
        // so re-sending could create a duplicate order or a double refund. HTTP error
        // statuses are never retried either — they are returned to request()/getRaw().
        if ($idempotent) {
            $request = $request->retry(
                (int) ($httpConfig['retry_times'] ?? 2),
                (int) ($httpConfig['retry_sleep_ms'] ?? 250),
                when: static fn (?\Throwable $exception): bool => $exception instanceof ConnectionException,
                throw: false,
            );
        }

        return $request;
    }

    /**
     * Get the underlying Laravel HTTP factory for advanced/custom requests.
     */
    public function raw(): Factory
    {
        return $this->http;
    }

    /**
     * Get the token manager instance for manual token operations.
     */
    public function tokens(): TokenManager
    {
        return $this->tokens;
    }
}
