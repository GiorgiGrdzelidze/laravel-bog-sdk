<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\BogSdk\Tests\Unit;

use GiorgiGrdzelidze\BogSdk\Auth\TokenManager;
use GiorgiGrdzelidze\BogSdk\BogClient;
use GiorgiGrdzelidze\BogSdk\BogSdkServiceProvider;
use GiorgiGrdzelidze\BogSdk\Bonline\BonlineClient;
use GiorgiGrdzelidze\BogSdk\Bonline\BonlineConnection;
use GiorgiGrdzelidze\BogSdk\Bonline\BonlineConnections;
use GiorgiGrdzelidze\BogSdk\Bonline\Endpoints\TodayActivitiesEndpoint;
use GiorgiGrdzelidze\BogSdk\Exceptions\BogAuthenticationException;
use GiorgiGrdzelidze\BogSdk\Exceptions\BogConfigurationException;
use GiorgiGrdzelidze\BogSdk\Facades\Bog;
use GiorgiGrdzelidze\BogSdk\Http\HttpClient;
use GiorgiGrdzelidze\BogSdk\Tests\TestCase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

final class BonlineConnectionsTest extends TestCase
{
    private const TOKEN_URL = 'https://account-test.bog.ge/auth/realms/bog/protocol/openid-connect/token';

    private const API = 'https://api-test.businessonline.ge/api';

    /** @var array<string, string> client id => the token the bank gives it */
    private const TOKENS = [
        'test-bonline-id' => 'default-token',
        'first-shop-id' => 'first-shop-token',
        'second-shop-id' => 'second-shop-token',
        'third-shop-id' => 'third-shop-token',
    ];

    /**
     * The cache key a named connection's token is kept under: its name and a digest of its login.
     */
    private static function key(string $name, string $clientId, string $tokenUrl = self::TOKEN_URL): string
    {
        return 'bog-sdk:token:bonline@'.$name.':'.substr(hash('sha256', $tokenUrl."\n".$clientId), 0, 16);
    }

    /**
     * Runs the callback with these environment variables set the three ways Laravel reads them, and puts every one
     * of them back as it was afterwards, whatever the shell running the tests has exported.
     *
     * @param  array<string, string|null>  $variables  null unsets a variable
     */
    private function withEnvironment(array $variables, callable $callback): mixed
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

    /**
     * @param  array<string, array<string, mixed>>  $connections
     */
    private function connections(array $connections): void
    {
        $this->app['config']->set('bog-sdk.bonline.connections', $connections);
    }

    private function threeShops(): void
    {
        $this->app['config']->set('bog-sdk.bonline.accounts', ['GE00BG0000000000000001']);
        $this->app['config']->set('bog-sdk.bonline.currencies', ['GEL', 'USD']);
        $this->connections([
            'first_shop' => ['client_id' => 'first-shop-id', 'client_secret' => 'first-shop-secret', 'accounts' => 'GE00BG0000000000000011, GE00BG0000000000000012'],
            'second_shop' => ['client_id' => 'second-shop-id', 'client_secret' => 'second-shop-secret', 'accounts' => ['GE00BG0000000000000021'], 'currencies' => 'eur'],
            'third_shop' => ['client_id' => 'third-shop-id', 'client_secret' => 'third-shop-secret', 'accounts' => 'GE00BG0000000000000031'],
        ]);
    }

    /**
     * Each client id gets its own token; every API call answers with an empty list.
     *
     * @param  array<string, mixed>  $api
     */
    private function fakeBank(array $api = []): void
    {
        Http::fake(function (Request $request) use ($api) {
            if (str_starts_with($request->url(), self::TOKEN_URL) || str_contains($request->url(), '/openid-connect/token')) {
                $clientId = base64_decode(substr($request->header('Authorization')[0] ?? '', 6));
                $clientId = explode(':', $clientId)[0];

                return Http::response(['access_token' => self::TOKENS[$clientId] ?? 'unknown-token', 'expires_in' => 3600, 'token_type' => 'Bearer']);
            }
            foreach ($api as $pattern => $response) {
                if (str_contains($request->url(), $pattern)) {
                    return $response;
                }
            }

            return Http::response([]);
        });
    }

    /**
     * The bearer token of every API call made, in order.
     *
     * @return list<string>
     */
    private function bearers(): array
    {
        return Http::recorded()
            ->filter(fn (array $pair): bool => ! str_contains($pair[0]->url(), '/openid-connect/token'))
            ->map(fn (array $pair): string => $pair[0]->header('Authorization')[0] ?? '')
            ->values()
            ->all();
    }

    /**
     * The client id of every token request made, in order.
     *
     * @return list<string>
     */
    private function tokenRequests(): array
    {
        return Http::recorded()
            ->filter(fn (array $pair): bool => str_contains($pair[0]->url(), '/openid-connect/token'))
            ->map(fn (array $pair): string => explode(':', base64_decode(substr($pair[0]->header('Authorization')[0] ?? '', 6)))[0])
            ->values()
            ->all();
    }

    public function test_the_default_client_is_as_before(): void
    {
        $this->fakeBank();
        $bog = $this->app->make(BogClient::class);

        $this->assertSame($bog->bonline(), $bog->bonline(null));
        $this->assertSame($bog->bonline(), $bog->bonline('default'));
        $this->assertSame('default', $bog->bonline()->connection()->name);
        $this->assertTrue($bog->bonline()->connection()->isDefault());
        $this->assertSame('bonline', $bog->bonline()->connection()->domain);

        $bog->bonline()->todayActivities()->get('GE00BG0000000000000001', 'GEL');

        $this->assertSame(['Bearer default-token'], $this->bearers());
        $this->assertSame(['test-bonline-id'], $this->tokenRequests());
        // the cache key of the default token is unchanged, so a token cached before an upgrade is used
        $this->assertSame('default-token', Cache::get('bog-sdk:token:bonline'));
    }

    public function test_each_connection_reads_with_its_own_login_and_keeps_its_own_token(): void
    {
        $this->threeShops();
        $this->fakeBank();
        $bog = $this->app->make(BogClient::class);

        foreach (['default', 'first_shop', 'second_shop', 'third_shop', 'first_shop', 'default'] as $name) {
            $bog->bonline($name)->todayActivities()->get('GE00BG0000000000000001', 'GEL');
        }

        $this->assertSame(
            ['Bearer default-token', 'Bearer first-shop-token', 'Bearer second-shop-token', 'Bearer third-shop-token', 'Bearer first-shop-token', 'Bearer default-token'],
            $this->bearers(),
        );
        // one token request each, with each one's own credentials; the second call of a connection uses its cached token
        $this->assertSame(['test-bonline-id', 'first-shop-id', 'second-shop-id', 'third-shop-id'], $this->tokenRequests());
        $this->assertSame('first-shop-token', Cache::get(self::key('first_shop', 'first-shop-id')));
        $this->assertSame('third-shop-token', Cache::get(self::key('third_shop', 'third-shop-id')));
        $this->assertSame('default-token', Cache::get('bog-sdk:token:bonline'));
        $this->assertNotSame($bog->bonline('first_shop'), $bog->bonline('second_shop'));
        $this->assertSame($bog->bonline('first_shop'), $bog->bonline('first_shop'));
    }

    public function test_the_token_request_sends_the_connections_secret(): void
    {
        $this->threeShops();
        $this->fakeBank();

        $this->app->make(BogClient::class)->bonline('second_shop')->todayActivities()->get('GE00BG0000000000000021', 'EUR');

        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/openid-connect/token')
            && $request->header('Authorization')[0] === 'Basic '.base64_encode('second-shop-id:second-shop-secret')
            && $request['grant_type'] === 'client_credentials');
    }

    public function test_every_endpoint_of_a_connection_is_signed_with_its_token(): void
    {
        $this->threeShops();
        $this->fakeBank(['/rates/commercial/USD/EUR' => Http::response('2.7', 200)]);
        $bonline = $this->app->make(BogClient::class)->bonline('second_shop');
        $account = 'GE00BG0000000000000021';

        $bonline->accounts()->checkInn('000000000');
        $bonline->balance()->get($account, 'EUR');
        $bonline->statement()->forPeriod(new \DateTimeImmutable('2026-01-01'), new \DateTimeImmutable('2026-01-31'), 'EUR', $account);
        iterator_to_array($bonline->statement()->stream(new \DateTimeImmutable('2026-01-01'), new \DateTimeImmutable('2026-01-31'), 'EUR', $account));
        $bonline->statement()->page($account, 'EUR', 1, 2);
        $bonline->summary()->get($account, 'EUR', 1);
        $bonline->summary()->forPeriod($account, 'EUR', '2026-01-01', '2026-01-31');
        $bonline->todayActivities()->get($account, 'EUR');
        $bonline->currencyRates()->commercial('USD');
        $bonline->currencyRates()->crossRate('USD', 'EUR');
        $bonline->currencyRates()->nbg('USD');
        $bonline->currencyRates()->nbgHistory('USD', '2026-01-01', '2026-01-31');
        $bonline->currencyRates()->list(['USD']);
        $bonline->requisites()->get($account, 'EUR');

        $bearers = $this->bearers();
        $this->assertGreaterThanOrEqual(14, count($bearers));
        $this->assertSame(['Bearer second-shop-token'], array_values(array_unique($bearers)));
        $this->assertSame(['second-shop-id'], $this->tokenRequests());
    }

    public function test_an_expired_token_is_fetched_again_for_that_connection_alone(): void
    {
        $this->threeShops();
        $calls = 0;
        Http::fake(function (Request $request) use (&$calls) {
            if (str_contains($request->url(), '/openid-connect/token')) {
                $clientId = explode(':', base64_decode(substr($request->header('Authorization')[0], 6)))[0];

                return Http::response(['access_token' => self::TOKENS[$clientId].'-'.(++$calls), 'expires_in' => 3600]);
            }

            // the bank has let the first shop's first token expire
            return $request->header('Authorization')[0] === 'Bearer first-shop-token-2' ? Http::response('expired', 401) : Http::response([]);
        });
        $bog = $this->app->make(BogClient::class);

        $bog->bonline()->todayActivities()->get('GE00BG0000000000000001', 'GEL');
        $bog->bonline('first_shop')->todayActivities()->get('GE00BG0000000000000011', 'GEL');
        $bog->bonline()->todayActivities()->get('GE00BG0000000000000001', 'GEL');

        $this->assertSame(['test-bonline-id', 'first-shop-id', 'first-shop-id'], $this->tokenRequests());
        $this->assertSame('first-shop-token-3', Cache::get(self::key('first_shop', 'first-shop-id')));
        // the default token was not thrown away with it
        $this->assertSame('default-token-1', Cache::get('bog-sdk:token:bonline'));
        $this->assertSame(['Bearer default-token-1', 'Bearer first-shop-token-2', 'Bearer first-shop-token-3', 'Bearer default-token-1'], $this->bearers());
    }

    public function test_a_connection_never_borrows_the_defaults_login_or_accounts(): void
    {
        $this->app['config']->set('bog-sdk.bonline.accounts', ['GE00BG0000000000000001']);
        $this->app['config']->set('bog-sdk.bonline.default_account', 'GE00BG0000000000000001');
        $this->connections(['no_login' => ['accounts' => 'GE00BG0000000000000041'], 'no_accounts' => ['client_id' => 'first-shop-id', 'client_secret' => 's']]);
        $this->fakeBank();
        $bog = $this->app->make(BogClient::class);
        $bonline = $bog->bonline('no_login');

        $this->assertSame(['GE00BG0000000000000041'], $bonline->connection()->accounts);
        $this->assertNull($bonline->connection()->defaultAccount);
        $this->assertSame([], $bog->bonline('no_accounts')->connection()->accounts);
        $this->assertSame(['token_url' => self::TOKEN_URL, 'client_id' => '', 'client_secret' => ''], $bog->bonlineConnections()->credentials('no_login'));
        try {
            $bonline->todayActivities()->get('GE00BG0000000000000041', 'GEL');
            $this->fail('a connection without credentials was read');
        } catch (BogAuthenticationException $e) {
            $this->assertStringContainsString("'bonline@no_login'", $e->getMessage());
        }
        Http::assertNothingSent();
    }

    public function test_a_connection_takes_the_defaults_addresses_and_default_currency_unless_it_has_its_own(): void
    {
        $this->app['config']->set('bog-sdk.bonline.currencies', ['GEL', 'USD']);
        $this->app['config']->set('bog-sdk.bonline.default_currency', 'usd');
        $this->connections([
            'inherits' => ['client_id' => 'first-shop-id', 'client_secret' => 's', 'currencies' => '', 'default_currency' => null, 'base_url' => '', 'token_url' => null],
            'own' => [
                'client_id' => 'second-shop-id', 'client_secret' => 's',
                'currencies' => ' eur ,usd,EUR,', 'default_currency' => 'eur', 'default_account' => ' GE00BG0000000000000051 ',
                'base_url' => 'https://api-other.businessonline.ge/api/', 'token_url' => 'https://account-other.bog.ge/auth/realms/bog/protocol/openid-connect/token',
            ],
        ]);
        $this->fakeBank();
        $bog = $this->app->make(BogClient::class);

        $inherits = $bog->bonline('inherits')->connection();
        // its currencies are its own: another company's are not asked for on its accounts
        $this->assertSame([self::API, [], 'USD'], [$inherits->baseUrl, $inherits->currencies, $inherits->defaultCurrency]);
        $own = $bog->bonline('own')->connection();
        $this->assertSame(['https://api-other.businessonline.ge/api', ['EUR', 'USD'], 'EUR', 'GE00BG0000000000000051'], [$own->baseUrl, $own->currencies, $own->defaultCurrency, $own->defaultAccount]);

        $bog->bonline('inherits')->todayActivities()->get('GE00BG0000000000000001', 'GEL');
        $bog->bonline('own')->todayActivities()->get('GE00BG0000000000000051', 'EUR');

        $urls = Http::recorded()->map(fn (array $pair): string => $pair[0]->url())->values()->all();
        $this->assertSame(self::TOKEN_URL, $urls[0]);
        $this->assertStringStartsWith(self::API.'/documents/', $urls[1]);
        $this->assertSame('https://account-other.bog.ge/auth/realms/bog/protocol/openid-connect/token', $urls[2]);
        $this->assertStringStartsWith('https://api-other.businessonline.ge/api/documents/', $urls[3]);
    }

    public function test_the_connections_are_listed_default_first(): void
    {
        $this->threeShops();
        $connections = $this->app->make(BogClient::class)->bonlineConnections();

        $this->assertSame(['default', 'first_shop', 'second_shop', 'third_shop'], $connections->names());
        $this->assertSame(['default', 'first_shop', 'second_shop', 'third_shop'], array_map(fn (BonlineConnection $c): string => $c->name, $connections->all()));
        $this->assertSame(['GE00BG0000000000000011', 'GE00BG0000000000000012'], $connections->get('first_shop')->accounts);
        $this->assertSame(['GE00BG0000000000000001'], $connections->get()->accounts);
        $this->assertSame(['EUR'], $connections->get('second_shop')->currencies);
        $this->assertSame([], $connections->get('third_shop')->currencies);
        $this->assertSame(['GEL', 'USD'], $connections->get()->currencies);
        $this->assertSame(['bonline', 'bonline@first_shop'], [$connections->get()->domain, $connections->get('first_shop')->domain]);
        $this->assertSame(['bonline', 'bonline@first_shop'], [BonlineConnections::domainOf('default'), BonlineConnections::domainOf('first_shop')]);

        foreach ([[], null, 'missing'] as $none) {
            $config = $none === 'missing' ? ['bonline' => []] : ['bonline' => ['connections' => $none]];
            $this->assertSame(['default'], (new BonlineConnections($config))->names());
        }
        $this->assertSame(['default'], (new BonlineConnections([]))->names());
    }

    public function test_the_facade_reaches_the_connections(): void
    {
        $this->threeShops();
        $this->fakeBank();

        Bog::bonline('third_shop')->todayActivities()->get('GE00BG0000000000000031', 'GEL');

        $this->assertSame(['default', 'first_shop', 'second_shop', 'third_shop'], Bog::bonlineConnections()->names());
        $this->assertSame(['Bearer third-shop-token'], $this->bearers());
    }

    public function test_an_unknown_connection_is_refused_and_says_what_is_configured(): void
    {
        $this->threeShops();
        $this->fakeBank();

        foreach (['fourth_shop', 'First_Shop', ''] as $name) {
            try {
                $this->app->make(BogClient::class)->bonline($name);
                $this->fail("connection '{$name}' was given");
            } catch (BogConfigurationException $e) {
                $this->assertSame("Bonline connection '{$name}' is not configured. Configured: default, first_shop, second_shop, third_shop.", $e->getMessage());
            }
        }
        Http::assertNothingSent();
    }

    public function test_a_bad_connection_name_or_entry_in_the_config_is_refused(): void
    {
        $bad = [
            'upper case' => ['Shop' => ['client_id' => 'x']],
            'a dash' => ['my-shop' => ['client_id' => 'x']],
            'a digit first' => ['1shop' => ['client_id' => 'x']],
            'the reserved name' => ['default' => ['client_id' => 'x']],
            'a list' => [['client_id' => 'x']],
            'a trailing newline' => ["shop\n" => ['client_id' => 'x']],
        ];
        foreach ($bad as $why => $connections) {
            try {
                (new BonlineConnections(['bonline' => ['connections' => $connections]]))->names();
                $this->fail("accepted {$why}");
            } catch (BogConfigurationException $e) {
                $this->assertStringContainsString('Invalid Bonline connection name', $e->getMessage(), $why);
            }
        }

        try {
            (new BonlineConnections(['bonline' => ['connections' => ['shop' => 'not settings']]]))->get('shop');
            $this->fail('accepted a string entry');
        } catch (BogConfigurationException $e) {
            $this->assertSame("Bonline connection 'shop' must be an array of settings.", $e->getMessage());
        }
        try {
            (new BonlineConnections(['bonline' => ['connections' => 'shop']]))->names();
            $this->fail('accepted a string list');
        } catch (BogConfigurationException $e) {
            $this->assertStringContainsString('must be an array of connections keyed by name', $e->getMessage());
        }
    }

    public function test_a_token_domain_with_a_connection_is_only_for_business_online(): void
    {
        $this->fakeBank();
        $tokens = $this->app->make(TokenManager::class);

        foreach (['payments@shop', 'bonline@'] as $domain) {
            try {
                $tokens->for($domain);
                $this->fail("domain '{$domain}' was taken");
            } catch (BogConfigurationException $e) {
                $this->assertStringContainsString("Unknown token domain '{$domain}'", $e->getMessage());
            }
        }
        Http::assertNothingSent();
    }

    public function test_clients_built_by_hand_keep_working_with_the_default_login(): void
    {
        $this->fakeBank();
        $http = $this->app->make(HttpClient::class);

        (new BonlineClient($http, self::API))->todayActivities()->get('GE00BG0000000000000001', 'GEL');
        (new TodayActivitiesEndpoint($http, self::API))->get('GE00BG0000000000000001', 'GEL');

        $this->assertSame(['Bearer default-token', 'Bearer default-token'], $this->bearers());
        $connection = (new BonlineClient($http, self::API))->connection();
        $this->assertSame(['default', 'bonline', self::API], [$connection->name, $connection->domain, $connection->baseUrl]);
    }

    /**
     * The default connection's variables set beside the named ones: a named connection that took any of them
     * would show it.
     *
     * @return array<string, string|null>
     */
    private static function environment(): array
    {
        return [
            'BOG_BONLINE_CLIENT_ID' => 'default-id',
            'BOG_BONLINE_CLIENT_SECRET' => 'default-secret',
            'BOG_BONLINE_ACCOUNTS' => 'GE00BG0000000000000001',
            'BOG_BONLINE_DEFAULT_ACCOUNT' => 'GE00BG0000000000000001',
            'BOG_BONLINE_CURRENCIES' => 'GEL,USD',
            'BOG_BONLINE_DEFAULT_CURRENCY' => 'USD',
            'BOG_BONLINE_BASE_URL' => 'https://api-default.businessonline.ge/api',
            'BOG_BONLINE_TOKEN_URL' => 'https://account-default.bog.ge/token',
            'BOG_BONLINE_CONNECTIONS' => ' First_Shop , ,second_shop,third_shop',
            'BOG_BONLINE_FIRST_SHOP_CLIENT_ID' => 'first-shop-id',
            'BOG_BONLINE_FIRST_SHOP_CLIENT_SECRET' => 'first-shop-secret',
            'BOG_BONLINE_FIRST_SHOP_ACCOUNTS' => 'GE00BG0000000000000011, GE00BG0000000000000012',
            'BOG_BONLINE_FIRST_SHOP_DEFAULT_ACCOUNT' => 'GE00BG0000000000000011',
            'BOG_BONLINE_FIRST_SHOP_DEFAULT_CURRENCY' => 'EUR',
            'BOG_BONLINE_FIRST_SHOP_BASE_URL' => 'https://api-first.businessonline.ge/api',
            'BOG_BONLINE_SECOND_SHOP_CLIENT_ID' => 'second-shop-id',
            'BOG_BONLINE_SECOND_SHOP_CLIENT_SECRET' => 'second-shop-secret',
            'BOG_BONLINE_SECOND_SHOP_ACCOUNTS' => 'GE00BG0000000000000021',
            'BOG_BONLINE_SECOND_SHOP_CURRENCIES' => 'eur',
            'BOG_BONLINE_SECOND_SHOP_TOKEN_URL' => 'https://account-second.bog.ge/token',
            // the third sets nothing of its own
            'BOG_BONLINE_THIRD_SHOP_CLIENT_ID' => null,
            'BOG_BONLINE_THIRD_SHOP_ACCOUNTS' => null,
        ];
    }

    public function test_connections_are_named_from_the_environment_and_take_nothing_of_the_defaults_login(): void
    {
        $config = $this->withEnvironment(self::environment(), fn (): array => require __DIR__.'/../../config/bog-sdk.php');

        $this->assertSame(['first_shop', 'second_shop', 'third_shop'], array_keys($config['bonline']['connections']));
        // the config is a plain array, so config:cache keeps it whole
        $this->assertSame($config, eval('return '.var_export($config, true).';'));

        $connections = new BonlineConnections($config);
        $first = $connections->get('first_shop');
        $this->assertSame(
            [['GE00BG0000000000000011', 'GE00BG0000000000000012'], 'GE00BG0000000000000011', [], 'EUR', 'https://api-first.businessonline.ge/api'],
            [$first->accounts, $first->defaultAccount, $first->currencies, $first->defaultCurrency, $first->baseUrl],
        );
        $this->assertSame(['token_url' => 'https://account-default.bog.ge/token', 'client_id' => 'first-shop-id', 'client_secret' => 'first-shop-secret'], $connections->credentials('first_shop'));
        $second = $connections->get('second_shop');
        $this->assertSame([['GE00BG0000000000000021'], null, ['EUR'], 'USD', 'https://api-default.businessonline.ge/api'], [$second->accounts, $second->defaultAccount, $second->currencies, $second->defaultCurrency, $second->baseUrl]);
        $this->assertSame(['token_url' => 'https://account-second.bog.ge/token', 'client_id' => 'second-shop-id', 'client_secret' => 'second-shop-secret'], $connections->credentials('second_shop'));
        // nothing of its own: no login, no accounts, no currencies; the addresses and the default currency are the default's
        $third = $connections->get('third_shop');
        $this->assertSame([[], null, [], 'USD'], [$third->accounts, $third->defaultAccount, $third->currencies, $third->defaultCurrency]);
        $this->assertSame(['token_url' => 'https://account-default.bog.ge/token', 'client_id' => '', 'client_secret' => ''], $connections->credentials('third_shop'));
        $this->assertSame(['token_url' => 'https://account-default.bog.ge/token', 'client_id' => 'default-id', 'client_secret' => 'default-secret'], $connections->credentials('default'));
    }

    public function test_no_connection_is_named_when_the_environment_names_none(): void
    {
        foreach ([null, '', ' , '] as $named) {
            $config = $this->withEnvironment(['BOG_BONLINE_CONNECTIONS' => $named], fn (): array => require __DIR__.'/../../config/bog-sdk.php');

            $this->assertSame([], $config['bonline']['connections']);
            $this->assertSame(['default'], (new BonlineConnections($config))->names());
        }
    }

    public function test_a_config_published_before_connections_still_reads_the_ones_the_environment_names(): void
    {
        // the bonline block of a config file published from v1.3.0, which has no connections key
        $published = [
            'base_url' => self::API, 'token_url' => self::TOKEN_URL, 'client_id' => 'test-bonline-id', 'client_secret' => 'test-bonline-secret',
            'accounts' => ['GE00BG0000000000000001'], 'default_account' => null, 'default_currency' => 'GEL', 'currencies' => [],
        ];
        $this->app['config']->set('bog-sdk.bonline', $published);
        $this->fakeBank();

        $this->withEnvironment([
            'BOG_BONLINE_CONNECTIONS' => 'first_shop',
            'BOG_BONLINE_FIRST_SHOP_CLIENT_ID' => 'first-shop-id',
            'BOG_BONLINE_FIRST_SHOP_CLIENT_SECRET' => 'first-shop-secret',
        ], fn () => (new BogSdkServiceProvider($this->app))->register());

        $bog = $this->app->make(BogClient::class);
        $this->assertSame(['default', 'first_shop'], $bog->bonlineConnections()->names());
        $bog->bonline('first_shop')->todayActivities()->get('GE00BG0000000000000011', 'GEL');
        $this->assertSame(['Bearer first-shop-token'], $this->bearers());

        // a published file that writes its own connections out is taken as it is
        $this->app['config']->set('bog-sdk.bonline', $published + ['connections' => []]);
        $this->withEnvironment(['BOG_BONLINE_CONNECTIONS' => 'first_shop'], fn () => (new BogSdkServiceProvider($this->app))->register());
        $this->assertSame(['default'], $this->app->make(BogClient::class)->bonlineConnections()->names());
    }

    public function test_a_name_pointed_at_another_login_does_not_reuse_the_old_token(): void
    {
        $this->connections(['shop' => ['client_id' => 'first-shop-id', 'client_secret' => 's']]);
        $this->fakeBank();
        $this->app->make(BogClient::class)->bonline('shop')->todayActivities()->get('GE00BG0000000000000011', 'GEL');

        // the operator points the name at another company's login; a new process starts on the same cache store
        $this->connections(['shop' => ['client_id' => 'second-shop-id', 'client_secret' => 's']]);
        $this->app->forgetInstance(BogClient::class);
        $this->app->forgetInstance(HttpClient::class);
        $this->app->forgetInstance(TokenManager::class);
        $this->app->make(BogClient::class)->bonline('shop')->todayActivities()->get('GE00BG0000000000000021', 'GEL');

        $this->assertSame(['Bearer first-shop-token', 'Bearer second-shop-token'], $this->bearers());
        $this->assertSame(['first-shop-id', 'second-shop-id'], $this->tokenRequests());
        $this->assertSame('first-shop-token', Cache::get(self::key('shop', 'first-shop-id')));
        $this->assertSame('second-shop-token', Cache::get(self::key('shop', 'second-shop-id')));
        // and a forget reaches the token of the login in use
        $this->app->make(TokenManager::class)->forget('bonline@shop');
        $this->assertNull(Cache::get(self::key('shop', 'second-shop-id')));

        // a connection no longer configured, or a domain that never could be, has nothing to forget, as before
        foreach (['bonline@old_shop', 'payments@shop', 'bonline@'] as $gone) {
            $this->app->make(TokenManager::class)->forget($gone);
        }
        $this->assertSame('first-shop-token', Cache::get(self::key('shop', 'first-shop-id')));
    }

    public function test_a_connection_without_a_login_says_which_variables_to_set(): void
    {
        $this->connections(['second_company' => ['accounts' => 'GE00BG0000000000000041']]);
        $this->fakeBank();

        try {
            $this->app->make(BogClient::class)->bonline('second_company')->balance()->get('GE00BG0000000000000041', 'GEL');
            $this->fail('read without a login');
        } catch (BogAuthenticationException $e) {
            $this->assertSame("Missing OAuth credentials for domain 'bonline@second_company'. Set BOG_BONLINE_SECOND_COMPANY_CLIENT_ID and BOG_BONLINE_SECOND_COMPANY_CLIENT_SECRET, or client_id and client_secret under bog-sdk.bonline.connections.second_company.", $e->getMessage());
        }
        Http::assertNothingSent();
    }
}
