<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\BogSdk;

use GiorgiGrdzelidze\BogSdk\Auth\TokenManager;
use GiorgiGrdzelidze\BogSdk\Bonline\BonlineConnections;
use GiorgiGrdzelidze\BogSdk\Console\InstallCommand;
use GiorgiGrdzelidze\BogSdk\Console\PublishAppleDomainAssociationCommand;
use GiorgiGrdzelidze\BogSdk\Http\HttpClient;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Env;
use Illuminate\Support\ServiceProvider;

/**
 * Laravel service provider for the BOG SDK.
 *
 * Registers singletons for TokenManager, HttpClient, and BogClient,
 * and publishes the config file.
 */
final class BogSdkServiceProvider extends ServiceProvider
{
    /**
     * Register SDK services into the container.
     */
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/bog-sdk.php', 'bog-sdk');

        // a config file published before connections existed replaces the package's bonline block whole: the
        // connections the environment names are still read
        $bonline = config('bog-sdk.bonline');
        if (is_array($bonline) && ! array_key_exists('connections', $bonline)) {
            config(['bog-sdk.bonline.connections' => BonlineConnections::fromEnvironment()]);
        }
        // the same for the Apple Pay file's path: a config file published by 1.4 keeps it under open_banking, an older
        // one has no key for it at all
        $payments = config('bog-sdk.payments');
        if (is_array($payments) && ! array_key_exists('apple_pay_domain_association_source', $payments)) {
            config(['bog-sdk.payments.apple_pay_domain_association_source' => config('bog-sdk.open_banking.apple_pay_domain_association_source')
                ?? Env::get('BOG_APPLE_PAY_DOMAIN_ASSOCIATION_PATH')]);
        }

        $this->app->singleton(TokenManager::class, function ($app): TokenManager {
            $store = config('bog-sdk.token_cache.store');

            return new TokenManager(
                cache: $store ? $app->make('cache')->store($store) : $app->make(CacheRepository::class),
                http: $app->make(Factory::class),
                config: (array) config('bog-sdk'),
            );
        });

        $this->app->singleton(HttpClient::class, function ($app): HttpClient {
            return new HttpClient(
                http: $app->make(Factory::class),
                tokens: $app->make(TokenManager::class),
                config: (array) config('bog-sdk'),
            );
        });

        $this->app->singleton(BogClient::class, function ($app): BogClient {
            return new BogClient(
                http: $app->make(HttpClient::class),
                httpFactory: $app->make(Factory::class),
                config: (array) config('bog-sdk'),
            );
        });

        $this->app->alias(BogClient::class, 'bog');
    }

    /**
     * Bootstrap SDK services (publish the config file and register console commands).
     */
    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/bog-sdk.php' => config_path('bog-sdk.php'),
            ], 'bog-sdk-config');

            $this->commands([
                InstallCommand::class,
                PublishAppleDomainAssociationCommand::class,
            ]);
        }
    }

    /**
     * Get the services provided by the provider.
     *
     * @return array<int, string>
     */
    public function provides(): array
    {
        return [BogClient::class, 'bog', TokenManager::class, HttpClient::class];
    }
}
