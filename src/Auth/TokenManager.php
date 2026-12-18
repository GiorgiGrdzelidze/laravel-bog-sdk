<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\BogSdk\Auth;

use GiorgiGrdzelidze\BogSdk\Auth\Dto\AccessToken;
use GiorgiGrdzelidze\BogSdk\Bonline\BonlineConnections;
use GiorgiGrdzelidze\BogSdk\Exceptions\BogAuthenticationException;
use GiorgiGrdzelidze\BogSdk\Exceptions\BogConfigurationException;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Carbon;

/**
 * Manages OAuth2 client-credentials tokens per BOG API domain.
 *
 * A domain is a product's config key (`bonline`, `payments`, ...), or `bonline@{name}` for a named Business
 * Online connection, so that each company's token is fetched with its own credentials and cached apart.
 *
 * Tokens are cached in both a runtime array (per process, each until it is due again) and the
 * Laravel cache store (cross-request), with a configurable safety TTL
 * to refresh tokens before they expire.
 */
final class TokenManager
{
    /** How long a token read from the shared cache is held in this process before the cache is asked again. */
    private const RECHECK_SECONDS = 30;

    /** The longest lifetime, in seconds, that expires_in is believed for. */
    private const LONGEST_LIFETIME = 86400;

    /** The lifetime, in seconds, a token is given when expires_in says nothing usable. */
    private const UNKNOWN_LIFETIME = 300;

    /** A token is never cached for less than this many seconds. */
    private const SHORTEST_TTL = 30;

    /**
     * Tokens held in this process, each until it is due to be fetched again: a long-running worker does not keep
     * one past its expiry.
     *
     * @var array<string, array{token: string, until: int}>
     */
    private array $runtimeCache = [];

    /**
     * @param  array<string, mixed>  $config  Resolved bog-sdk config array.
     */
    public function __construct(
        private readonly CacheRepository $cache,
        private readonly Factory $http,
        private readonly array $config,
    ) {}

    /**
     * Get a valid access token for the given API domain.
     *
     * Returns a cached token if available, otherwise fetches a new one
     * from the OAuth2 token endpoint.
     *
     * @throws BogAuthenticationException
     * @throws BogConfigurationException When the domain names a connection that is not configured.
     */
    public function for(string $domain): string
    {
        $now = Carbon::now()->getTimestamp();
        $held = $this->runtimeCache[$domain] ?? null;
        if ($held !== null && $held['until'] > $now) {
            return $held['token'];
        }

        $key = $this->key($domain);

        $token = $this->cache->get($key);
        if (is_string($token) && $token !== '') {
            // how long the shared cache still keeps it is not known here: it is asked again shortly
            $this->runtimeCache[$domain] = ['token' => $token, 'until' => $now + self::RECHECK_SECONDS];

            return $token;
        }

        $accessToken = $this->fetch($domain);
        $safetyTtl = (int) ($this->config['token_cache']['safety_ttl'] ?? 60);
        $ttl = max($this->lifetime($accessToken) - $safetyTtl, self::SHORTEST_TTL);

        $this->cache->put($key, $accessToken->accessToken, $ttl);
        $this->runtimeCache[$domain] = ['token' => $accessToken->accessToken, 'until' => $now + $ttl];

        return $accessToken->accessToken;
    }

    /**
     * The seconds a token is taken to live. The bank describes expires_in as a number of seconds, yet the sample on
     * its token pages is a timestamp in milliseconds (1634719923245): a value that cannot be a lifetime, or none at
     * all, is not believed, and the token is fetched again soon.
     */
    private function lifetime(AccessToken $token): int
    {
        return $token->expiresIn > 0 && $token->expiresIn <= self::LONGEST_LIFETIME
            ? $token->expiresIn
            : self::UNKNOWN_LIFETIME;
    }

    /**
     * Remove the cached token for the given domain (both runtime and persistent cache).
     */
    public function forget(string $domain): void
    {
        try {
            $key = $this->key($domain);
        } catch (BogConfigurationException) {
            // a connection no longer configured has no token to forget: its old one carries the old login's digest
            // and is never read again
            unset($this->runtimeCache[$domain]);

            return;
        }
        $this->cache->forget($key);
        unset($this->runtimeCache[$domain]);
    }

    /**
     * Fetch a fresh OAuth2 token from the token endpoint for the given domain.
     *
     * @throws BogAuthenticationException
     */
    private function fetch(string $domain): AccessToken
    {
        ['token_url' => $tokenUrl, 'client_id' => $clientId, 'client_secret' => $clientSecret] = $this->credentials($domain);

        if ($tokenUrl === '' || $clientId === '' || $clientSecret === '') {
            if (str_contains($domain, '@')) {
                $name = explode('@', $domain, 2)[1];
                $env = 'BOG_BONLINE_'.strtoupper($name);

                throw new BogAuthenticationException("Missing OAuth credentials for domain '{$domain}'. Set {$env}_CLIENT_ID and {$env}_CLIENT_SECRET, or client_id and client_secret under bog-sdk.bonline.connections.{$name}.");
            }

            throw new BogAuthenticationException("Missing OAuth credentials for domain '{$domain}'. Check config/bog-sdk.php.");
        }

        $response = $this->http
            ->withBasicAuth($clientId, $clientSecret)
            ->asForm()
            ->post($tokenUrl, ['grant_type' => 'client_credentials']);

        if ($response->failed()) {
            throw new BogAuthenticationException(
                "OAuth token request failed for '{$domain}': HTTP {$response->status()} — {$response->body()}"
            );
        }

        $data = $response->json();
        if (! is_array($data) || empty($data['access_token'])) {
            throw new BogAuthenticationException(
                "OAuth token response for '{$domain}' did not contain access_token."
            );
        }

        return AccessToken::fromArray($data);
    }

    /**
     * The cache key of a domain's token. A named connection's key also carries a digest of its login, so a name
     * pointed at another company's login, or two applications sharing a cache store, never reuse each other's
     * token; the default key stays as it always was.
     *
     * @throws BogConfigurationException
     */
    private function key(string $domain): string
    {
        $key = (string) ($this->config['token_cache']['key_prefix'] ?? 'bog-sdk:token:').$domain;
        if (! str_contains($domain, '@')) {
            return $key;
        }
        $credentials = $this->credentials($domain);

        return $key.':'.substr(hash('sha256', $credentials['token_url']."\n".$credentials['client_id']), 0, 16);
    }

    /**
     * @return array{token_url: string, client_id: string, client_secret: string}
     *
     * @throws BogConfigurationException
     */
    private function credentials(string $domain): array
    {
        if (str_contains($domain, '@')) {
            [$product, $name] = explode('@', $domain, 2);
            if ($product !== BonlineConnections::DOMAIN || $name === '') {
                throw new BogConfigurationException("Unknown token domain '{$domain}': only Business Online has named connections, as 'bonline@{name}'.");
            }

            return (new BonlineConnections($this->config))->credentials($name);
        }

        $domainConfig = $this->config[$domain] ?? [];

        return [
            'token_url' => (string) ($domainConfig['token_url'] ?? ''),
            'client_id' => (string) ($domainConfig['client_id'] ?? ''),
            'client_secret' => (string) ($domainConfig['client_secret'] ?? ''),
        ];
    }
}
