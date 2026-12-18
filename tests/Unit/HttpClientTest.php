<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\BogSdk\Tests\Unit;

use GiorgiGrdzelidze\BogSdk\Contracts\HttpClientContract;
use GiorgiGrdzelidze\BogSdk\Exceptions\BogHttpException;
use GiorgiGrdzelidze\BogSdk\Http\HttpClient;
use GiorgiGrdzelidze\BogSdk\Tests\TestCase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;

final class HttpClientTest extends TestCase
{
    private function fakeTokenAndApi(string $urlPattern, array $response, int $status = 200): void
    {
        Http::fake([
            'account-test.bog.ge/*' => Http::response([
                'access_token' => 'test-token',
                'expires_in' => 3600,
                'token_type' => 'Bearer',
            ]),
            $urlPattern => Http::response($response, $status),
        ]);
    }

    public function test_implements_contract(): void
    {
        $client = $this->app->make(HttpClient::class);
        $this->assertInstanceOf(HttpClientContract::class, $client);
    }

    public function test_get_request(): void
    {
        $this->fakeTokenAndApi('api-test.businessonline.ge/api/test', ['result' => 'ok']);

        $client = $this->app->make(HttpClient::class);
        $result = $client->get('bonline', 'https://api-test.businessonline.ge/api/test');

        $this->assertSame('ok', $result['result']);
        Http::assertSent(fn ($r) => $r->method() === 'GET');
    }

    public function test_post_request(): void
    {
        $this->fakeTokenAndApi('api-test.businessonline.ge/api/test', ['created' => true]);

        $client = $this->app->make(HttpClient::class);
        $result = $client->post('bonline', 'https://api-test.businessonline.ge/api/test', ['data' => 'value']);

        $this->assertTrue($result['created']);
        Http::assertSent(fn ($r) => $r->method() === 'POST');
    }

    public function test_put_request(): void
    {
        $this->fakeTokenAndApi('api-test.businessonline.ge/api/test', ['updated' => true]);

        $client = $this->app->make(HttpClient::class);
        $result = $client->put('bonline', 'https://api-test.businessonline.ge/api/test', ['data' => 'value']);

        $this->assertTrue($result['updated']);
        Http::assertSent(fn ($r) => $r->method() === 'PUT');
    }

    public function test_patch_request(): void
    {
        $this->fakeTokenAndApi('api-test.businessonline.ge/api/test', ['patched' => true]);

        $client = $this->app->make(HttpClient::class);
        $result = $client->patch('bonline', 'https://api-test.businessonline.ge/api/test', ['field' => 'new']);

        $this->assertTrue($result['patched']);
        Http::assertSent(fn ($r) => $r->method() === 'PATCH');
    }

    public function test_delete_request(): void
    {
        $this->fakeTokenAndApi('api-test.businessonline.ge/api/test', ['deleted' => true]);

        $client = $this->app->make(HttpClient::class);
        $result = $client->delete('bonline', 'https://api-test.businessonline.ge/api/test');

        $this->assertTrue($result['deleted']);
        Http::assertSent(fn ($r) => $r->method() === 'DELETE');
    }

    public function test_an_empty_body_is_sent_as_a_json_object_on_every_writing_verb(): void
    {
        $this->fakeTokenAndApi('api-test.businessonline.ge/api/test', ['ok' => true]);

        $client = $this->app->make(HttpClient::class);

        foreach (['post', 'put', 'patch'] as $verb) {
            $client->{$verb}('bonline', 'https://api-test.businessonline.ge/api/test');

            Http::assertSent(fn ($r) => $r->method() === strtoupper($verb)
                && $r->body() === '{}'
                && $r->header('Content-Type') === ['application/json']);
            Http::assertNotSent(fn ($r) => $r->method() === strtoupper($verb) && $r->body() === '[]');
        }
    }

    public function test_a_delete_without_fields_has_no_body(): void
    {
        $this->fakeTokenAndApi('api-test.businessonline.ge/api/test', ['ok' => true]);

        $client = $this->app->make(HttpClient::class);
        $client->delete('bonline', 'https://api-test.businessonline.ge/api/test');
        $client->delete('bonline', 'https://api-test.businessonline.ge/api/test', ['a' => 1]);

        $sent = Http::recorded(fn ($r) => $r->method() === 'DELETE')->values();
        $this->assertCount(2, $sent);
        $this->assertSame('', $sent[0][0]->body());
        $this->assertSame('{"a":1}', $sent[1][0]->body());
    }

    public function test_a_body_with_fields_is_sent_as_given(): void
    {
        $this->fakeTokenAndApi('api-test.businessonline.ge/api/test', ['ok' => true]);

        $client = $this->app->make(HttpClient::class);
        $client->post('bonline', 'https://api-test.businessonline.ge/api/test', ['amount' => 5.5, 'list' => []]);

        Http::assertSent(fn ($r) => $r->method() === 'POST' && $r->body() === '{"amount":5.5,"list":[]}');
    }

    public function test_an_empty_body_stays_an_object_on_the_retry_after_a_401(): void
    {
        Http::fake([
            'account-test.bog.ge/*' => Http::response(['access_token' => 't', 'expires_in' => 3600, 'token_type' => 'Bearer']),
            'api-test.businessonline.ge/api/test' => Http::sequence()->push(null, 401)->push(['ok' => true], 200),
        ]);

        $client = $this->app->make(HttpClient::class);
        $client->post('bonline', 'https://api-test.businessonline.ge/api/test', [], ['Idempotency-Key' => 'key-1']);

        $sent = Http::recorded(fn ($r) => str_ends_with($r->url(), '/api/test'));
        $this->assertCount(2, $sent);
        foreach ($sent as [$request]) {
            $this->assertSame('{}', $request->body());
            $this->assertSame(['key-1'], $request->header('Idempotency-Key'));
        }
    }

    public function test_extra_headers_are_sent_on_every_writing_verb(): void
    {
        $this->fakeTokenAndApi('api-test.businessonline.ge/api/test', ['ok' => true]);

        $client = $this->app->make(HttpClient::class);

        foreach (['post', 'put', 'patch', 'delete'] as $verb) {
            $client->{$verb}('bonline', 'https://api-test.businessonline.ge/api/test', ['a' => 1], ['Idempotency-Key' => 'key-'.$verb]);

            Http::assertSent(fn ($r) => $r->method() === strtoupper($verb)
                && $r->header('Idempotency-Key') === ['key-'.$verb]);
        }
    }

    public function test_extra_headers_survive_the_retry_after_a_401_on_every_writing_verb(): void
    {
        foreach (['post', 'put', 'patch', 'delete'] as $verb) {
            Http::fake([
                'account-test.bog.ge/*' => Http::response(['access_token' => 't', 'expires_in' => 3600, 'token_type' => 'Bearer']),
                'api-test.businessonline.ge/api/'.$verb => Http::sequence()
                    ->push(null, 401)
                    ->push(['ok' => true], 200),
            ]);

            $client = $this->app->make(HttpClient::class);
            $client->{$verb}('bonline', 'https://api-test.businessonline.ge/api/'.$verb, ['a' => 1], ['Idempotency-Key' => 'key-'.$verb]);

            $sent = Http::recorded(fn ($r) => str_ends_with($r->url(), '/api/'.$verb));
            $this->assertCount(2, $sent, $verb);
            foreach ($sent as [$request]) {
                $this->assertSame(['key-'.$verb], $request->header('Idempotency-Key'), $verb);
            }
        }
    }

    public function test_extra_headers_never_touch_the_headers_the_client_sets_itself(): void
    {
        $this->fakeTokenAndApi('api-test.businessonline.ge/api/test', ['ok' => true]);

        $client = $this->app->make(HttpClient::class);
        $client->post('bonline', 'https://api-test.businessonline.ge/api/test', ['a' => 1], [
            'Authorization' => 'Bearer other',
            'accept' => 'text/plain',
            'CONTENT-TYPE' => 'text/plain',
            'Idempotency-Key' => 'key-1',
        ]);

        Http::assertSent(fn ($r) => $r->method() === 'POST'
            && $r->header('Authorization') === ['Bearer test-token']
            && $r->header('Accept') === ['application/json']
            && $r->header('Content-Type') === ['application/json']
            && $r->header('Idempotency-Key') === ['key-1']);
    }

    public function test_extra_headers_do_not_reach_the_next_request(): void
    {
        $this->fakeTokenAndApi('api-test.businessonline.ge/api/*', ['ok' => true]);

        $client = $this->app->make(HttpClient::class);
        $client->post('bonline', 'https://api-test.businessonline.ge/api/first', [], ['Idempotency-Key' => 'key-1']);
        $client->post('bonline', 'https://api-test.businessonline.ge/api/second');

        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/api/second') && ! $r->hasHeader('Idempotency-Key'));
    }

    public function test_retries_on_401(): void
    {
        Http::fake([
            'account-test.bog.ge/*' => Http::response([
                'access_token' => 'new-token',
                'expires_in' => 3600,
                'token_type' => 'Bearer',
            ]),
            'api-test.businessonline.ge/api/test' => Http::sequence()
                ->push(null, 401)
                ->push(['retry_success' => true], 200),
        ]);

        $client = $this->app->make(HttpClient::class);
        $result = $client->get('bonline', 'https://api-test.businessonline.ge/api/test');

        $this->assertTrue($result['retry_success']);
    }

    public function test_throws_on_http_error(): void
    {
        Http::fake([
            'account-test.bog.ge/*' => Http::response([
                'access_token' => 'test-token',
                'expires_in' => 3600,
                'token_type' => 'Bearer',
            ]),
            'api-test.businessonline.ge/api/test' => Http::response(['error' => 'not found'], 404),
        ]);

        $client = $this->app->make(HttpClient::class);

        $this->expectException(BogHttpException::class);
        $client->get('bonline', 'https://api-test.businessonline.ge/api/test');
    }

    public function test_returns_empty_array_for_non_json_response(): void
    {
        Http::fake([
            'account-test.bog.ge/*' => Http::response([
                'access_token' => 'test-token',
                'expires_in' => 3600,
                'token_type' => 'Bearer',
            ]),
            'api-test.businessonline.ge/api/test' => Http::response('OK', 200),
        ]);

        $client = $this->app->make(HttpClient::class);
        $result = $client->get('bonline', 'https://api-test.businessonline.ge/api/test');

        $this->assertSame([], $result);
    }

    public function test_raw_returns_http_factory(): void
    {
        $client = $this->app->make(HttpClient::class);
        $this->assertInstanceOf(Factory::class, $client->raw());
    }

    public function test_post_is_not_retried_on_connection_exception(): void
    {
        config(['bog-sdk.http.retry_times' => 2, 'bog-sdk.http.retry_sleep_ms' => 0]);

        $attempts = 0;
        Http::fake([
            'account-test.bog.ge/*' => Http::response(['access_token' => 't', 'expires_in' => 3600, 'token_type' => 'Bearer']),
            'api-test.businessonline.ge/*' => function () use (&$attempts) {
                $attempts++;
                throw new ConnectionException('timeout');
            },
        ]);

        $client = $this->app->make(HttpClient::class);

        try {
            $client->post('bonline', 'https://api-test.businessonline.ge/api/test', ['a' => 1]);
        } catch (\Throwable) {
            // expected — connection failed
        }

        $this->assertSame(1, $attempts, 'a non-idempotent POST must not be retried on a connection failure');
    }

    public function test_get_is_retried_on_connection_exception(): void
    {
        config(['bog-sdk.http.retry_times' => 2, 'bog-sdk.http.retry_sleep_ms' => 0]);

        $attempts = 0;
        Http::fake([
            'account-test.bog.ge/*' => Http::response(['access_token' => 't', 'expires_in' => 3600, 'token_type' => 'Bearer']),
            'api-test.businessonline.ge/*' => function () use (&$attempts) {
                $attempts++;
                throw new ConnectionException('timeout');
            },
        ]);

        $client = $this->app->make(HttpClient::class);

        try {
            $client->get('bonline', 'https://api-test.businessonline.ge/api/test');
        } catch (\Throwable) {
            // expected — connection failed after retries
        }

        $this->assertSame(2, $attempts, 'an idempotent GET should retry on a connection failure (retry_times attempts)');
    }

    public function test_a_429_reaches_the_caller_with_the_seconds_to_wait_and_is_not_tried_again(): void
    {
        $this->app['config']->set('bog-sdk.http.retry_times', 2);
        Http::fake([
            'account-test.bog.ge/*' => Http::response(['access_token' => 't', 'expires_in' => 3600, 'token_type' => 'Bearer']),
            'api-test.businessonline.ge/api/*' => Http::response('', 429, ['Retry-After' => '42', 'x-correlationid' => 'req-7']),
        ]);
        $client = $this->app->make(HttpClient::class);

        foreach (['get', 'getRaw', 'post'] as $verb) {
            try {
                $client->{$verb}('bonline', 'https://api-test.businessonline.ge/api/'.$verb);
                $this->fail('no error');
            } catch (BogHttpException $e) {
                $this->assertSame(429, $e->status, $verb);
                $this->assertSame(42, $e->retryAfter, $verb);
                $this->assertSame('req-7', $e->correlationId, $verb);
            }
            $this->assertCount(1, Http::recorded(fn ($r) => str_ends_with($r->url(), '/api/'.$verb)), $verb);
        }
    }

    public function test_an_error_answer_reaches_the_caller_with_the_banks_message(): void
    {
        $this->fakeTokenAndApi('api-test.businessonline.ge/api/test', ['message' => 'File extension is not allowed'], 400);

        try {
            $this->app->make(HttpClient::class)->post('bonline', 'https://api-test.businessonline.ge/api/test', ['a' => 1]);
            $this->fail('no error');
        } catch (BogHttpException $e) {
            $this->assertSame('File extension is not allowed', $e->bogMessage);
            $this->assertNull($e->retryAfter);
        }
    }

    public function test_the_contract_takes_extra_headers_on_every_writing_verb(): void
    {
        $this->fakeTokenAndApi('api-test.businessonline.ge/api/test', ['ok' => true]);
        $client = $this->app->make(HttpClient::class);
        $send = static fn (HttpClientContract $http, string $verb): array => $http->{$verb}('bonline', 'https://api-test.businessonline.ge/api/test', ['a' => 1], ['Idempotency-Key' => 'key-'.$verb]);

        foreach (['post', 'put', 'patch', 'delete'] as $verb) {
            $parameters = (new \ReflectionMethod(HttpClientContract::class, $verb))->getParameters();
            $this->assertSame(['domain', 'url', 'body', 'headers'], array_map(fn (\ReflectionParameter $p): string => $p->getName(), $parameters), $verb);
            $this->assertSame([], $parameters[3]->getDefaultValue(), $verb);

            $send($client, $verb);
            Http::assertSent(fn ($r) => $r->method() === strtoupper($verb) && $r->header('Idempotency-Key') === ['key-'.$verb]);
        }
    }
}
