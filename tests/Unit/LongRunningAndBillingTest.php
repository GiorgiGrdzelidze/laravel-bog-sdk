<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\BogSdk\Tests\Unit;

use GiorgiGrdzelidze\BogSdk\Auth\TokenManager;
use GiorgiGrdzelidze\BogSdk\Billing\Dto\PaymentRequestDto;
use GiorgiGrdzelidze\BogSdk\BogClient;
use GiorgiGrdzelidze\BogSdk\BogSdkServiceProvider;
use GiorgiGrdzelidze\BogSdk\Exceptions\BogHttpException;
use GiorgiGrdzelidze\BogSdk\Http\HttpClient;
use GiorgiGrdzelidze\BogSdk\Tests\TestCase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;

final class LongRunningAndBillingTest extends TestCase
{
    protected function tearDown(): void
    {
        Carbon::setTestNow();
        File::deleteDirectory(public_path('.well-known'));

        parent::tearDown();
    }

    public function test_a_worker_does_not_keep_a_token_past_its_expiry(): void
    {
        Carbon::setTestNow('2026-12-15 10:00:00');
        $issued = 0;
        Http::fake(['account-test.bog.ge/*' => function () use (&$issued) {
            return Http::response(['access_token' => 'token-'.(++$issued), 'expires_in' => 300]);
        }]);
        $tokens = $this->app->make(TokenManager::class);

        $seen = [$tokens->for('bonline')];
        Carbon::setTestNow('2026-12-15 10:03:00');
        $seen[] = $tokens->for('bonline');
        // the token lives 300 s, the safety margin is 60 s: at 10:04:01 it is due again, though the process is the same
        Cache::forget('bog-sdk:token:bonline');
        Carbon::setTestNow('2026-12-15 10:04:01');
        $seen[] = $tokens->for('bonline');
        $this->assertSame(['token-1', 'token-1', 'token-2'], $seen);
        $this->assertSame(2, $issued);
    }

    public function test_a_worker_asks_the_shared_cache_again_after_a_short_while(): void
    {
        Carbon::setTestNow('2026-12-15 10:00:00');
        Http::fake(['account-test.bog.ge/*' => Http::response(['access_token' => 'issued', 'expires_in' => 3600])]);
        Cache::put('bog-sdk:token:bonline', 'from-another-process', 3600);
        $tokens = $this->app->make(TokenManager::class);

        $seen = [$tokens->for('bonline')];
        // another process threw it away: this one does not hold on to it for long
        Cache::forget('bog-sdk:token:bonline');
        Carbon::setTestNow('2026-12-15 10:00:20');
        $seen[] = $tokens->for('bonline');
        Carbon::setTestNow('2026-12-15 10:00:31');
        $seen[] = $tokens->for('bonline');
        $this->assertSame(['from-another-process', 'from-another-process', 'issued'], $seen);
    }

    public function test_a_failed_billing_payment_is_sent_once(): void
    {
        $this->app['config']->set('bog-sdk.http.retry_times', 2);
        Http::fake([
            'oauth2-test.bog.ge/*' => Http::response(['access_token' => 'billing-token', 'expires_in' => 3600]),
            'api-test.bog.ge/billing/v1/payment' => Http::response(['message' => 'server error'], 500),
        ]);

        try {
            $this->app->make(BogClient::class)->billing()->payment(new PaymentRequestDto(amount: 10.0, currency: 'GEL', description: 'test'));
            $this->fail('a failed payment went through');
        } catch (BogHttpException $e) {
            $this->assertSame(500, $e->status);
        }
        $this->assertCount(1, Http::recorded(fn (Request $request): bool => str_contains($request->url(), '/billing/v1/payment')));
    }

    public function test_a_billing_payment_that_got_no_answer_is_not_sent_again(): void
    {
        $this->app['config']->set('bog-sdk.http.retry_times', 2);
        $this->app['config']->set('bog-sdk.http.retry_sleep_ms', 0);
        $tries = 0;
        Http::fake([
            'oauth2-test.bog.ge/*' => Http::response(['access_token' => 'billing-token', 'expires_in' => 3600]),
            'api-test.bog.ge/billing/v1/payment' => function () use (&$tries) {
                $tries++;

                throw new ConnectionException('timed out after the bank may have taken it');
            },
        ]);

        try {
            $this->app->make(BogClient::class)->billing()->payment(new PaymentRequestDto(amount: 10.0, currency: 'GEL', description: 'test'));
            $this->fail('no error');
        } catch (ConnectionException) {
            // the caller learns it, and decides
        }
        $this->assertSame(1, $tries);
    }

    public function test_a_billing_read_is_tried_again_only_when_it_got_no_answer(): void
    {
        $this->app['config']->set('bog-sdk.http.retry_times', 2);
        $this->app['config']->set('bog-sdk.http.retry_sleep_ms', 0);
        $tries = 0;
        Http::fake([
            'oauth2-test.bog.ge/*' => Http::response(['access_token' => 'billing-token', 'expires_in' => 3600]),
            'api-test.bog.ge/billing/v1/payment/P1' => function () use (&$tries) {
                if (++$tries === 1) {
                    throw new ConnectionException('timed out');
                }

                return Http::response(['payment_id' => 'P1', 'status' => 'completed']);
            },
            'api-test.bog.ge/billing/v1/payment/P2' => Http::response(['message' => 'not found'], 404),
        ]);
        $billing = $this->app->make(BogClient::class)->billing();

        $this->assertSame('P1', $billing->paymentStatus('P1')->paymentId);
        $this->assertSame(2, $tries);
        try {
            $billing->paymentStatus('P2');
            $this->fail('a missing payment was read');
        } catch (BogHttpException $e) {
            $this->assertSame(404, $e->status);
        }
        $this->assertCount(1, Http::recorded(fn (Request $request): bool => str_contains($request->url(), '/payment/P2')));
    }

    public function test_an_expired_billing_token_is_fetched_again_once(): void
    {
        $issued = 0;
        Http::fake([
            'oauth2-test.bog.ge/*' => function () use (&$issued) {
                return Http::response(['access_token' => 'billing-'.(++$issued), 'expires_in' => 3600]);
            },
            'api-test.bog.ge/billing/v1/payment/P1' => fn (Request $request) => $request->header('Authorization')[0] === 'Bearer billing-1'
                ? Http::response('expired', 401)
                : Http::response(['payment_id' => 'P1', 'status' => 'completed']),
        ]);

        $this->assertSame('P1', $this->app->make(BogClient::class)->billing()->paymentStatus('P1')->paymentId);
        $this->assertSame(2, $issued);
    }

    public function test_the_apple_pay_file_is_the_banks_own_and_nothing_else_is_placed(): void
    {
        $target = public_path('.well-known/apple-developer-merchantid-domain-association');
        $bankFile = '7B227073704964223A2245394337424132463639383443453734384539393635443431393430363436423838';
        $answer = Http::response($bankFile."\n");
        Http::fake(['webstatic.bog.ge/*' => function () use (&$answer) {
            return $answer;
        }]);

        // nothing set: the bank's own file is downloaded from the address its documentation gives
        $this->artisan('bog-sdk:publish-apple-domain-association')->expectsOutputToContain('ecommercemerchants@bog.ge')->assertSuccessful();
        $this->assertSame($bankFile."\n", file_get_contents($target));
        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://webstatic.bog.ge/apple-developer-merchantid-domain-association');
        File::deleteDirectory(public_path('.well-known'));

        // what is not the file is never placed: an error, an HTML page, an empty answer
        foreach ([Http::response('Not Found', 404), Http::response('<html>login</html>'), Http::response('   ')] as $wrong) {
            $answer = $wrong;
            $this->artisan('bog-sdk:publish-apple-domain-association')->expectsOutputToContain('Nothing was placed')->assertFailed();
            $this->assertDirectoryDoesNotExist(public_path('.well-known'));
        }
        $answer = fn () => throw new ConnectionException('no route');
        $this->artisan('bog-sdk:publish-apple-domain-association')->expectsOutputToContain('could not be downloaded')->assertFailed();

        // a local copy, when one is named
        $local = tempnam(sys_get_temp_dir(), 'apple');
        file_put_contents($local, $bankFile);
        $this->app['config']->set('bog-sdk.open_banking.apple_pay_domain_association_source', $local);
        $this->artisan('bog-sdk:publish-apple-domain-association')->assertSuccessful();
        $this->assertSame($bankFile, file_get_contents($target));
        foreach (['', 'REPLACE_WITH_ACTUAL_APPLE_PAY_DOMAIN_ASSOCIATION_CONTENT'] as $bad) {
            file_put_contents($local, $bad);
            $this->artisan('bog-sdk:publish-apple-domain-association')->expectsOutputToContain('not an Apple Pay domain association file')->assertFailed();
        }
        unlink($local);
        $this->app['config']->set('bog-sdk.open_banking.apple_pay_domain_association_source', '/no/such/file');
        $this->artisan('bog-sdk:publish-apple-domain-association')->expectsOutputToContain('No file at /no/such/file')->assertFailed();
        $this->app['config']->set('bog-sdk.open_banking.apple_pay_domain_association_source', sys_get_temp_dir());
        $this->artisan('bog-sdk:publish-apple-domain-association')->expectsOutputToContain('No file at')->assertFailed();
    }

    public function test_a_config_published_before_1_4_0_still_reads_the_apple_pay_path(): void
    {
        $this->app['config']->set('bog-sdk.open_banking', ['base_url' => 'https://api-test.bog.ge', 'token_url' => 'x', 'client_id' => 'a', 'client_secret' => 'b']);
        $_ENV['BOG_APPLE_PAY_DOMAIN_ASSOCIATION_PATH'] = $_SERVER['BOG_APPLE_PAY_DOMAIN_ASSOCIATION_PATH'] = '/srv/apple-file';
        putenv('BOG_APPLE_PAY_DOMAIN_ASSOCIATION_PATH=/srv/apple-file');
        try {
            (new BogSdkServiceProvider($this->app))->register();
        } finally {
            unset($_ENV['BOG_APPLE_PAY_DOMAIN_ASSOCIATION_PATH'], $_SERVER['BOG_APPLE_PAY_DOMAIN_ASSOCIATION_PATH']);
            putenv('BOG_APPLE_PAY_DOMAIN_ASSOCIATION_PATH');
        }

        $this->assertSame('/srv/apple-file', config('bog-sdk.open_banking.apple_pay_domain_association_source'));
    }

    public function test_an_answer_that_is_neither_success_nor_error_is_the_banks_answer_not_a_crash(): void
    {
        $this->app['config']->set('bog-sdk.http.retry_times', 2);
        Http::fake([
            'oauth2-test.bog.ge/*' => Http::response(['access_token' => 'billing-token', 'expires_in' => 3600]),
            'account-test.bog.ge/*' => Http::response(['access_token' => 'bonline-token', 'expires_in' => 3600]),
            'api-test.bog.ge/billing/v1/payment/P3' => Http::response('', 304),
            'api-test.businessonline.ge/*' => Http::response('', 304),
        ]);

        $this->assertSame('', $this->app->make(BogClient::class)->billing()->paymentStatus('P3')->paymentId);
        $this->assertSame(0.0, $this->app->make(BogClient::class)->bonline()->balance()->get('GE00BG0000000000000001', 'GEL')->availableBalance);
    }

    public function test_any_token_mode_fetches_a_new_billing_token_on_a_401_and_the_others_do_not(): void
    {
        foreach (['oauth2' => 2, '' => 2, 'OAuth2' => 2, 'basic' => 0, 'apikey' => 0, 'hmac-sha256' => 0] as $mode => $tokens) {
            $this->app['config']->set('bog-sdk.billing.auth_type', $mode);
            foreach ([BogClient::class, HttpClient::class, TokenManager::class] as $built) {
                $this->app->forgetInstance($built);
            }
            Cache::flush();
            $issued = 0;
            Http::swap(new Factory);
            Http::fake([
                'oauth2-test.bog.ge/*' => function () use (&$issued) {
                    return Http::response(['access_token' => 'billing-'.(++$issued), 'expires_in' => 3600]);
                },
                'api-test.bog.ge/billing/v1/payment/P1' => fn (Request $request) => ($request->header('Authorization')[0] ?? '') === 'Bearer billing-2'
                    ? Http::response(['payment_id' => 'P1'])
                    : Http::response('expired', 401),
            ]);

            try {
                $this->app->make(BogClient::class)->billing()->paymentStatus('P1');
                $this->assertSame(2, $tokens, $mode);
            } catch (BogHttpException $e) {
                $this->assertSame([0, 401], [$tokens, $e->status], $mode);
            }
            $this->assertSame($tokens, $issued, $mode);
            // a mode without a token sends its request once; a token mode once more after the 401
            $this->assertCount($tokens === 0 ? 1 : 2, Http::recorded(fn (Request $request): bool => str_contains($request->url(), '/payment/P1')), $mode);
        }
    }
}
