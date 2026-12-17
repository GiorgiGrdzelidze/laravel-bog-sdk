<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\BogSdk\Tests\Unit;

use GiorgiGrdzelidze\BogSdk\Auth\TokenManager;
use GiorgiGrdzelidze\BogSdk\BogClient;
use GiorgiGrdzelidze\BogSdk\BogSdkServiceProvider;
use GiorgiGrdzelidze\BogSdk\Tests\TestCase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;

final class LongRunningAndApplePayTest extends TestCase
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

    public function test_the_apple_pay_file_is_the_banks_own_and_nothing_else_is_placed(): void
    {
        $target = public_path('.well-known/apple-developer-merchantid-domain-association');
        $bankFile = '7B227073704964223A2245394337424132463639383443453734384539393635443431393430363436423838';
        $answer = Http::response($bankFile."\n");
        Http::fake(['webstatic.bog.ge/*' => function () use (&$answer) {
            return $answer;
        }]);

        // nothing set, whatever the shell running the tests has exported: the bank's own file is downloaded from the
        // address its documentation gives
        $this->app['config']->set('bog-sdk.payments.apple_pay_domain_association_source', null);
        $this->app['config']->set('bog-sdk.open_banking.apple_pay_domain_association_source', null);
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
        $this->app['config']->set('bog-sdk.payments.apple_pay_domain_association_source', $local);
        $this->artisan('bog-sdk:publish-apple-domain-association')->assertSuccessful();
        $this->assertSame($bankFile, file_get_contents($target));
        foreach (['', 'REPLACE_WITH_ACTUAL_APPLE_PAY_DOMAIN_ASSOCIATION_CONTENT'] as $bad) {
            file_put_contents($local, $bad);
            $this->artisan('bog-sdk:publish-apple-domain-association')->expectsOutputToContain('not an Apple Pay domain association file')->assertFailed();
        }
        unlink($local);
        $this->app['config']->set('bog-sdk.payments.apple_pay_domain_association_source', '/no/such/file');
        $this->artisan('bog-sdk:publish-apple-domain-association')->expectsOutputToContain('No file at /no/such/file')->assertFailed();
        $this->app['config']->set('bog-sdk.payments.apple_pay_domain_association_source', sys_get_temp_dir());
        $this->artisan('bog-sdk:publish-apple-domain-association')->expectsOutputToContain('No file at')->assertFailed();
    }

    public function test_the_apple_pay_path_is_kept_with_payments(): void
    {
        $config = require __DIR__.'/../../config/bog-sdk.php';

        $this->assertArrayHasKey('apple_pay_domain_association_source', $config['payments']);
        $this->assertArrayNotHasKey('apple_pay_domain_association_source', $config['open_banking']);
    }

    public function test_a_config_published_by_1_4_still_gives_the_apple_pay_path(): void
    {
        // a published file replaces the package's payments block whole, and 1.4 kept the path under open_banking
        $this->app['config']->set('bog-sdk.payments', ['base_url' => 'https://api-test.bog.ge/payments/v1', 'token_url' => 'x', 'client_id' => 'a', 'client_secret' => 'b']);
        $this->app['config']->set('bog-sdk.open_banking.apple_pay_domain_association_source', '/srv/apple-file-1.4');

        (new BogSdkServiceProvider($this->app))->register();

        $this->assertSame('/srv/apple-file-1.4', config('bog-sdk.payments.apple_pay_domain_association_source'));
    }

    public function test_a_config_published_before_1_4_0_still_reads_the_apple_pay_path(): void
    {
        $this->app['config']->set('bog-sdk.payments', ['base_url' => 'https://api-test.bog.ge/payments/v1', 'token_url' => 'x', 'client_id' => 'a', 'client_secret' => 'b']);
        $this->app['config']->set('bog-sdk.open_banking', ['base_url' => 'https://api-test.bog.ge', 'token_url' => 'x', 'client_id' => 'a', 'client_secret' => 'b']);
        $this->withEnvironment(
            ['BOG_APPLE_PAY_DOMAIN_ASSOCIATION_PATH' => '/srv/apple-file'],
            fn () => (new BogSdkServiceProvider($this->app))->register(),
        );

        $this->assertSame('/srv/apple-file', config('bog-sdk.payments.apple_pay_domain_association_source'));
    }

    public function test_the_command_still_reads_a_path_set_under_the_old_key(): void
    {
        $local = tempnam(sys_get_temp_dir(), 'apple');
        file_put_contents($local, '7B2270737049');
        $this->app['config']->set('bog-sdk.payments.apple_pay_domain_association_source', null);
        $this->app['config']->set('bog-sdk.open_banking.apple_pay_domain_association_source', $local);
        Http::fake();

        $this->artisan('bog-sdk:publish-apple-domain-association')->assertSuccessful();
        $this->assertSame('7B2270737049', file_get_contents(public_path('.well-known/apple-developer-merchantid-domain-association')));
        Http::assertNothingSent();

        // the new key wins when both are set
        $other = tempnam(sys_get_temp_dir(), 'apple');
        file_put_contents($other, '7B22AA');
        $this->app['config']->set('bog-sdk.payments.apple_pay_domain_association_source', $other);
        $this->artisan('bog-sdk:publish-apple-domain-association')->assertSuccessful();
        $this->assertSame('7B22AA', file_get_contents(public_path('.well-known/apple-developer-merchantid-domain-association')));
        unlink($local);
        unlink($other);
    }

    public function test_an_answer_that_is_neither_success_nor_error_is_the_banks_answer_not_a_crash(): void
    {
        $this->app['config']->set('bog-sdk.http.retry_times', 2);
        Http::fake([
            'account-test.bog.ge/*' => Http::response(['access_token' => 'bonline-token', 'expires_in' => 3600]),
            'api-test.businessonline.ge/*' => Http::response('', 304),
        ]);

        $this->assertSame(0.0, $this->app->make(BogClient::class)->bonline()->balance()->get('GE00BG0000000000000001', 'GEL')->availableBalance);
    }
}
