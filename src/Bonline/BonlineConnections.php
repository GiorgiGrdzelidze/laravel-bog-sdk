<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\BogSdk\Bonline;

use GiorgiGrdzelidze\BogSdk\Exceptions\BogConfigurationException;
use Illuminate\Support\Env;

/**
 * The Business Online connections an application is configured for: the default one under `bog-sdk.bonline`,
 * and any number of named ones under `bog-sdk.bonline.connections`, one for each company it reads.
 *
 * A named connection takes the default's `base_url`, `token_url` and `default_currency` when it does not set its
 * own. Its credentials, accounts and currencies are its own and are never taken from the default: a company is
 * not read with another company's login, nor asked for another company's accounts or currencies.
 */
final class BonlineConnections
{
    /** The prefix of the token domain of a named connection: `bonline@{name}`. */
    public const DOMAIN = 'bonline';

    private const NAME = '/^[a-z][a-z0-9_]*$/D';

    /**
     * @param  array<string, mixed>  $config  Resolved bog-sdk config array.
     */
    public function __construct(private readonly array $config) {}

    /**
     * Every connection's name, the default first, then the named ones in the order they are configured.
     *
     * @return list<string>
     *
     * @throws BogConfigurationException When a configured name is not a valid connection name.
     */
    public function names(): array
    {
        return [BonlineConnection::DEFAULT, ...array_keys($this->named())];
    }

    /**
     * @return list<BonlineConnection>
     *
     * @throws BogConfigurationException
     */
    public function all(): array
    {
        return array_map(fn (string $name): BonlineConnection => $this->get($name), $this->names());
    }

    /**
     * The connection of that name; the default one for null or `default`.
     *
     * @throws BogConfigurationException When no connection of that name is configured.
     */
    public function get(?string $name = null): BonlineConnection
    {
        $name ??= BonlineConnection::DEFAULT;
        $default = $this->bonline();

        if ($name === BonlineConnection::DEFAULT) {
            return $this->connection(BonlineConnection::DEFAULT, self::DOMAIN, $default, $default);
        }

        return $this->connection($name, self::domainOf($name), $this->entry($name), $default);
    }

    /**
     * The named connections the environment configures: BOG_BONLINE_CONNECTIONS=first,second names them, and each
     * takes BOG_BONLINE_{NAME}_CLIENT_ID, _CLIENT_SECRET, _ACCOUNTS, _DEFAULT_ACCOUNT, _CURRENCIES, _DEFAULT_CURRENCY,
     * _BASE_URL and _TOKEN_URL. Names are lower-cased and trimmed; blank ones are skipped.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function fromEnvironment(): array
    {
        $connections = [];
        foreach (explode(',', (string) Env::get('BOG_BONLINE_CONNECTIONS', '')) as $name) {
            $name = strtolower(trim($name));
            if ($name === '') {
                continue;
            }
            $prefix = 'BOG_BONLINE_'.strtoupper($name).'_';
            $connections[$name] = [
                'client_id' => Env::get($prefix.'CLIENT_ID'),
                'client_secret' => Env::get($prefix.'CLIENT_SECRET'),
                'accounts' => (string) Env::get($prefix.'ACCOUNTS', ''),
                'default_account' => Env::get($prefix.'DEFAULT_ACCOUNT'),
                'currencies' => (string) Env::get($prefix.'CURRENCIES', ''),
                'default_currency' => Env::get($prefix.'DEFAULT_CURRENCY'),
                'base_url' => Env::get($prefix.'BASE_URL'),
                'token_url' => Env::get($prefix.'TOKEN_URL'),
            ];
        }

        return $connections;
    }

    /**
     * The token endpoint and credentials of the connection of that name.
     *
     * @internal Used by the token manager; the values include the connection's secret.
     *
     * @return array{token_url: string, client_id: string, client_secret: string}
     *
     * @throws BogConfigurationException When no connection of that name is configured.
     */
    public function credentials(string $name): array
    {
        $default = $this->bonline();
        $entry = $name === BonlineConnection::DEFAULT ? $default : $this->entry($name);

        return [
            'token_url' => self::filled($entry['token_url'] ?? null) ?? (string) ($default['token_url'] ?? ''),
            'client_id' => (string) ($entry['client_id'] ?? ''),
            'client_secret' => (string) ($entry['client_secret'] ?? ''),
        ];
    }

    /**
     * The token domain a connection's requests are signed with.
     */
    public static function domainOf(string $name): string
    {
        return $name === BonlineConnection::DEFAULT ? self::DOMAIN : self::DOMAIN.'@'.$name;
    }

    /**
     * @param  array<string, mixed>  $entry
     * @param  array<string, mixed>  $default
     */
    private function connection(string $name, string $domain, array $entry, array $default): BonlineConnection
    {
        return new BonlineConnection(
            name: $name,
            domain: $domain,
            baseUrl: rtrim(self::filled($entry['base_url'] ?? null) ?? (string) ($default['base_url'] ?? ''), '/'),
            accounts: self::list($entry['accounts'] ?? null),
            defaultAccount: self::filled($entry['default_account'] ?? null),
            defaultCurrency: strtoupper(self::filled($entry['default_currency'] ?? null) ?? self::filled($default['default_currency'] ?? null) ?? 'GEL'),
            currencies: self::list($entry['currencies'] ?? null, upper: true),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function bonline(): array
    {
        $bonline = $this->config['bonline'] ?? [];

        return is_array($bonline) ? $bonline : [];
    }

    /**
     * @return array<string, array<string, mixed>>
     *
     * @throws BogConfigurationException
     */
    private function named(): array
    {
        $connections = $this->bonline()['connections'] ?? [];
        if (! is_array($connections)) {
            throw new BogConfigurationException('bog-sdk.bonline.connections must be an array of connections keyed by name.');
        }

        foreach ($connections as $name => $entry) {
            if (! is_string($name) || preg_match(self::NAME, $name) !== 1 || $name === BonlineConnection::DEFAULT) {
                throw new BogConfigurationException(sprintf(
                    "Invalid Bonline connection name '%s': use lower-case letters, digits and underscores, starting with a letter; '%s' is reserved for the connection under bog-sdk.bonline.",
                    $name,
                    BonlineConnection::DEFAULT,
                ));
            }
            if (! is_array($entry)) {
                throw new BogConfigurationException("Bonline connection '{$name}' must be an array of settings.");
            }
        }

        /** @var array<string, array<string, mixed>> $connections */
        return $connections;
    }

    /**
     * @return array<string, mixed>
     *
     * @throws BogConfigurationException
     */
    private function entry(string $name): array
    {
        $named = $this->named();
        if (! array_key_exists($name, $named)) {
            throw new BogConfigurationException(sprintf(
                "Bonline connection '%s' is not configured. Configured: %s.",
                $name,
                implode(', ', [BonlineConnection::DEFAULT, ...array_keys($named)]),
            ));
        }

        return $named[$name];
    }

    private static function filled(mixed $value): ?string
    {
        if (! is_scalar($value)) {
            return null;
        }
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    /**
     * A list given as an array or as a comma-separated string, trimmed, without blanks or repeats.
     *
     * @return list<string>
     */
    private static function list(mixed $value, bool $upper = false): array
    {
        $items = is_array($value) ? $value : explode(',', is_scalar($value) ? (string) $value : '');
        $items = array_map(static fn (mixed $item): string => trim(is_scalar($item) ? (string) $item : ''), $items);
        if ($upper) {
            $items = array_map(strtoupper(...), $items);
        }

        return array_values(array_unique(array_filter($items, static fn (string $item): bool => $item !== '')));
    }
}
