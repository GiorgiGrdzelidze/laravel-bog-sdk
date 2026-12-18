<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\BogSdk\Tests\Unit;

use GiorgiGrdzelidze\BogSdk\Auth\TokenManager;
use GiorgiGrdzelidze\BogSdk\Exceptions\BogAuthenticationException;
use GiorgiGrdzelidze\BogSdk\Tests\TestCase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;

final class TokenManagerTest extends TestCase
{
    public function test_fetches_and_caches_token(): void
    {
        Http::fake([
            'account-test.bog.ge/*' => Http::response([
                'access_token' => 'test-token-abc',
                'expires_in' => 3600,
                'token_type' => 'Bearer',
            ]),
        ]);

        $tm = $this->app->make(TokenManager::class);
        $token = $tm->for('bonline');

        $this->assertSame('test-token-abc', $token);

        // Second call should use cache (no additional HTTP call)
        $token2 = $tm->for('bonline');
        $this->assertSame('test-token-abc', $token2);

        Http::assertSentCount(1);
    }

    public function test_forget_clears_cache(): void
    {
        Http::fake([
            'account-test.bog.ge/*' => Http::response([
                'access_token' => 'test-token-abc',
                'expires_in' => 3600,
                'token_type' => 'Bearer',
            ]),
        ]);

        $tm = $this->app->make(TokenManager::class);
        $tm->for('bonline');
        $tm->forget('bonline');
        $tm->for('bonline');

        Http::assertSentCount(2);
    }

    public function test_throws_on_missing_credentials(): void
    {
        $this->app['config']->set('bog-sdk.bonline.client_id', '');

        $tm = $this->app->make(TokenManager::class);

        $this->expectException(BogAuthenticationException::class);
        $this->expectExceptionMessage("Missing OAuth credentials for domain 'bonline'");

        $tm->for('bonline');
    }

    public function test_throws_on_failed_token_request(): void
    {
        Http::fake([
            'account-test.bog.ge/*' => Http::response('Unauthorized', 401),
        ]);

        $tm = $this->app->make(TokenManager::class);

        $this->expectException(BogAuthenticationException::class);
        $this->expectExceptionMessage("OAuth token request failed for 'bonline'");

        $tm->for('bonline');
    }

    public function test_throws_when_response_missing_access_token(): void
    {
        Http::fake([
            'account-test.bog.ge/*' => Http::response(['error' => 'invalid_grant']),
        ]);

        $tm = $this->app->make(TokenManager::class);

        $this->expectException(BogAuthenticationException::class);
        $this->expectExceptionMessage('did not contain access_token');

        $tm->for('bonline');
    }

    /**
     * @return array<string, array{array<string, mixed>, int}>
     */
    public static function lifetimes(): array
    {
        return [
            'an hour, as the bank describes it' => [['expires_in' => 3600], 3540],
            'a day is still believed' => [['expires_in' => 86400], 86340],
            'more than a day is not' => [['expires_in' => 86401], 240],
            'the timestamp in milliseconds of the bank\'s own sample' => [['expires_in' => 1634719923245], 240],
            'the same as a string' => [['expires_in' => '1634719923245'], 240],
            'zero' => [['expires_in' => 0], 240],
            'a negative number' => [['expires_in' => -5], 240],
            'none at all' => [[], 240],
            'shorter than the safety margin' => [['expires_in' => 45], 30],
        ];
    }

    /**
     * @param  array<string, mixed>  $answer
     */
    #[DataProvider('lifetimes')]
    public function test_a_token_is_kept_for_its_lifetime_less_the_safety_margin_when_the_lifetime_can_be_one(array $answer, int $keptFor): void
    {
        Carbon::setTestNow('2026-12-18 10:00:00');
        $issued = 0;
        Http::fake(['account-test.bog.ge/*' => function () use (&$issued, $answer) {
            return Http::response(['access_token' => 'token-'.(++$issued)] + $answer);
        }]);

        try {
            // in the shared cache, as another process finds it
            $this->app->make(TokenManager::class)->for('bonline');
            Carbon::setTestNow(Carbon::parse('2026-12-18 10:00:00')->addSeconds($keptFor - 1));
            $this->assertSame('token-1', $this->app->make('cache')->get('bog-sdk:token:bonline'));
            Carbon::setTestNow(Carbon::parse('2026-12-18 10:00:00')->addSeconds($keptFor + 1));
            $this->assertNull($this->app->make('cache')->get('bog-sdk:token:bonline'));

            // and in the process that fetched it
            Carbon::setTestNow('2026-12-18 10:00:00');
            $this->app->forgetInstance(TokenManager::class);
            $tokens = $this->app->make(TokenManager::class);
            $seen = [$tokens->for('bonline')];
            Carbon::setTestNow(Carbon::parse('2026-12-18 10:00:00')->addSeconds($keptFor - 1));
            $seen[] = $tokens->for('bonline');
            Carbon::setTestNow(Carbon::parse('2026-12-18 10:00:00')->addSeconds($keptFor + 1));
            $seen[] = $tokens->for('bonline');
            $this->assertSame(['token-2', 'token-2', 'token-3'], $seen);
        } finally {
            Carbon::setTestNow();
        }
    }
}
