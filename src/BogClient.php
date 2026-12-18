<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\BogSdk;

use GiorgiGrdzelidze\BogSdk\Bonline\BonlineClient;
use GiorgiGrdzelidze\BogSdk\Bonline\BonlineConnections;
use GiorgiGrdzelidze\BogSdk\Exceptions\BogConfigurationException;
use GiorgiGrdzelidze\BogSdk\Http\HttpClient;
use GiorgiGrdzelidze\BogSdk\Payments\PaymentsClient;
use GiorgiGrdzelidze\BogSdk\Support\SignatureVerifier;

/**
 * Main entry point for the BOG SDK.
 *
 * Provides lazy-loaded access to the BOG API product clients:
 * Bonline and Payments.
 */
final class BogClient
{
    /** @var array<string, BonlineClient> */
    private array $bonlineClients = [];

    private ?BonlineConnections $bonlineConnections = null;

    private ?PaymentsClient $paymentsClient = null;

    /**
     * @param  array<string, mixed>  $config  Resolved bog-sdk config array.
     */
    public function __construct(
        private readonly HttpClient $http,
        private readonly array $config,
    ) {}

    /**
     * Get the Business Online (Bonline) client for accounts, statements, and rates.
     *
     * @param  string|null  $connection  The name of a connection under `bog-sdk.bonline.connections`; the default one when null or `default`.
     *
     * @throws BogConfigurationException When no connection of that name is configured.
     */
    public function bonline(?string $connection = null): BonlineClient
    {
        $settings = $this->bonlineConnections()->get($connection);

        return $this->bonlineClients[$settings->name] ??= new BonlineClient($this->http, $settings->baseUrl, $settings);
    }

    /**
     * The Business Online connections configured: the default one and every named one.
     */
    public function bonlineConnections(): BonlineConnections
    {
        return $this->bonlineConnections ??= new BonlineConnections($this->config);
    }

    /**
     * Get the Payments v1 client for e-commerce orders, refunds, and card operations.
     */
    public function payments(): PaymentsClient
    {
        return $this->paymentsClient ??= new PaymentsClient(
            $this->http,
            rtrim((string) ($this->config['payments']['base_url'] ?? ''), '/'),
            new SignatureVerifier(
                ($this->config['payments']['callback_public_key_path'] ?? null) ?: null,
                // the key goes by the host really talked to, whatever the env setting says:
                // a sandbox-signed callback must never pass where the live API is used
                str_contains(strtolower((string) parse_url((string) ($this->config['payments']['base_url'] ?? ''), PHP_URL_HOST)), 'sandbox'),
            ),
        );
    }
}
