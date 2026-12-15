<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\BogSdk\IPay;

use GiorgiGrdzelidze\BogSdk\Http\HttpClient;
use GiorgiGrdzelidze\BogSdk\IPay\Endpoints\IPayOrdersEndpoint;

/**
 * BOG iPay (legacy) API client for checkout orders and subscriptions.
 *
 * @deprecated since 1.4.0: the bank says iPay integration is no longer available and points to Payments
 *             (https://api.bog.ge/docs/en/ipay/introduction). To be removed in 2.0.
 */
final class IPayClient
{
    private ?IPayOrdersEndpoint $ordersEndpoint = null;

    public function __construct(
        private readonly HttpClient $http,
        private readonly string $baseUrl,
    ) {}

    /**
     * Get the iPay orders endpoint for creating, querying, and refunding orders.
     */
    public function orders(): IPayOrdersEndpoint
    {
        return $this->ordersEndpoint ??= new IPayOrdersEndpoint($this->http, $this->baseUrl);
    }
}
