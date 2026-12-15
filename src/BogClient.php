<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\BogSdk;

use GiorgiGrdzelidze\BogSdk\Billing\BillingClient;
use GiorgiGrdzelidze\BogSdk\BogId\BogIdClient;
use GiorgiGrdzelidze\BogSdk\Bonline\BonlineClient;
use GiorgiGrdzelidze\BogSdk\Bonline\BonlineConnections;
use GiorgiGrdzelidze\BogSdk\Exceptions\BogConfigurationException;
use GiorgiGrdzelidze\BogSdk\Http\HttpClient;
use GiorgiGrdzelidze\BogSdk\Installment\InstallmentClient;
use GiorgiGrdzelidze\BogSdk\IPay\IPayClient;
use GiorgiGrdzelidze\BogSdk\OpenBanking\OpenBankingClient;
use GiorgiGrdzelidze\BogSdk\Payments\PaymentsClient;
use GiorgiGrdzelidze\BogSdk\Support\SignatureVerifier;
use Illuminate\Http\Client\Factory;

/**
 * Main entry point for the BOG SDK.
 *
 * Provides lazy-loaded access to all BOG API product clients:
 * Bonline, Payments, Billing, iPay, Installment, BOG-ID, and Open Banking.
 */
final class BogClient
{
    /** @var array<string, BonlineClient> */
    private array $bonlineClients = [];

    private ?BonlineConnections $bonlineConnections = null;

    private ?PaymentsClient $paymentsClient = null;

    private ?BillingClient $billingClient = null;

    private ?IPayClient $ipayClient = null;

    private ?InstallmentClient $installmentClient = null;

    private ?BogIdClient $bogIdClient = null;

    private ?OpenBankingClient $openBankingClient = null;

    /**
     * @param  array<string, mixed>  $config  Resolved bog-sdk config array.
     */
    public function __construct(
        private readonly HttpClient $http,
        private readonly Factory $httpFactory,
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

    /**
     * Get the Billing client for payment creation, status, and cancellation.
     *
     * @deprecated since 1.4.0, to be removed in 2.0: Bank of Georgia's Billing is called by the bank, not by you. See BillingClient.
     */
    public function billing(): BillingClient
    {
        return $this->billingClient ??= new BillingClient(
            $this->httpFactory,
            $this->http->tokens(),
            array_merge(
                (array) ($this->config['billing'] ?? []),
                ['http' => $this->config['http'] ?? []],
            ),
        );
    }

    /**
     * Get the iPay (legacy) client for checkout orders and subscriptions.
     *
     * @deprecated since 1.4.0: the bank no longer offers iPay. See IPayClient.
     */
    public function ipay(): IPayClient
    {
        return $this->ipayClient ??= new IPayClient(
            $this->http,
            rtrim((string) ($this->config['ipay']['base_url'] ?? ''), '/'),
        );
    }

    /**
     * Get the Installment client for calculator, checkout, and JS SDK config.
     *
     * @deprecated since 1.4.0: the bank has deprecated this API. See InstallmentClient.
     */
    public function installment(): InstallmentClient
    {
        return $this->installmentClient ??= new InstallmentClient(
            $this->http,
            rtrim((string) ($this->config['installment']['base_url'] ?? ''), '/'),
            (string) ($this->config['installment']['shop_id'] ?? ''),
        );
    }

    /**
     * Get the BOG-ID (OpenID Connect) client for SSO authentication.
     *
     * @deprecated since 1.4.0: does not match the bank's documentation. See BogIdClient.
     */
    public function bogId(): BogIdClient
    {
        return $this->bogIdClient ??= new BogIdClient(
            $this->httpFactory,
            (array) ($this->config['bog_id'] ?? []),
        );
    }

    /**
     * Get the Open Banking client for identity assurance and PSD2.
     */
    public function openBanking(): OpenBankingClient
    {
        return $this->openBankingClient ??= new OpenBankingClient(
            $this->http,
            rtrim((string) ($this->config['open_banking']['base_url'] ?? ''), '/'),
        );
    }
}
