<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\BogSdk\Tests;

use GiorgiGrdzelidze\BogSdk\BogSdkServiceProvider;
use Orchestra\Testbench\TestCase as OrchestraTestCase;

abstract class TestCase extends OrchestraTestCase
{
    protected function getPackageProviders($app): array
    {
        return [
            BogSdkServiceProvider::class,
        ];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('cache.default', 'array');

        $app['config']->set('bog-sdk.http.timeout', 10);
        $app['config']->set('bog-sdk.http.retry_times', 0);
        $app['config']->set('bog-sdk.http.retry_sleep_ms', 0);

        $app['config']->set('bog-sdk.bonline.base_url', 'https://api-test.businessonline.ge/api');
        $app['config']->set('bog-sdk.bonline.token_url', 'https://account-test.bog.ge/auth/realms/bog/protocol/openid-connect/token');
        $app['config']->set('bog-sdk.bonline.client_id', 'test-bonline-id');
        $app['config']->set('bog-sdk.bonline.client_secret', 'test-bonline-secret');

        $app['config']->set('bog-sdk.payments.base_url', 'https://api-test.bog.ge/payments/v1');
        $app['config']->set('bog-sdk.payments.token_url', 'https://oauth2-test.bog.ge/auth/realms/bog/protocol/openid-connect/token');
        $app['config']->set('bog-sdk.payments.client_id', 'test-payments-id');
        $app['config']->set('bog-sdk.payments.client_secret', 'test-payments-secret');

        $app['config']->set('bog-sdk.bog_id.issuer', 'https://account-test.bog.ge/auth/realms/bog');
        $app['config']->set('bog-sdk.bog_id.client_id', 'test-bogid-id');
        $app['config']->set('bog-sdk.bog_id.client_secret', 'test-bogid-secret');

        $app['config']->set('bog-sdk.open_banking.base_url', 'https://api-test.bog.ge');
        $app['config']->set('bog-sdk.open_banking.token_url', 'https://oauth2-test.bog.ge/auth/realms/bog/protocol/openid-connect/token');
        $app['config']->set('bog-sdk.open_banking.client_id', 'test-ob-id');
        $app['config']->set('bog-sdk.open_banking.client_secret', 'test-ob-secret');
    }

    /**
     * Runs the callback with these environment variables set the three ways Laravel reads them, and puts every one
     * of them back as it was afterwards, whatever the shell running the tests has exported.
     *
     * @param  array<string, string|null>  $variables  null unsets a variable
     */
    protected function withEnvironment(array $variables, callable $callback): mixed
    {
        $saved = [];
        foreach ($variables as $key => $value) {
            $saved[$key] = [getenv($key), $_ENV[$key] ?? null, $_SERVER[$key] ?? null, array_key_exists($key, $_ENV), array_key_exists($key, $_SERVER)];
            if ($value === null) {
                putenv($key);
                unset($_ENV[$key], $_SERVER[$key]);
            } else {
                putenv("{$key}={$value}");
                $_ENV[$key] = $_SERVER[$key] = $value;
            }
        }
        try {
            return $callback();
        } finally {
            foreach ($saved as $key => [$env, $envArray, $server, $inEnv, $inServer]) {
                $env === false ? putenv($key) : putenv("{$key}={$env}");
                if ($inEnv) {
                    $_ENV[$key] = $envArray;
                } else {
                    unset($_ENV[$key]);
                }
                if ($inServer) {
                    $_SERVER[$key] = $server;
                } else {
                    unset($_SERVER[$key]);
                }
            }
        }
    }
}
