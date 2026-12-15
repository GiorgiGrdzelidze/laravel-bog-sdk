<p align="center">
  <img src="https://upload.wikimedia.org/wikipedia/en/thumb/4/4c/Bank_of_Georgia_logo.png/250px-Bank_of_Georgia_logo.png" alt="Bank of Georgia" width="250">
</p>

# 🏦 Laravel BOG SDK

A comprehensive Laravel SDK for **Bank of Georgia** APIs. Covers all major BOG product lines with typed DTOs, automatic OAuth2 token management and a PHPUnit test suite.

[![CI](https://github.com/GiorgiGrdzelidze/laravel-bog-sdk/actions/workflows/ci.yml/badge.svg)](https://github.com/GiorgiGrdzelidze/laravel-bog-sdk/actions)
[![PHP Version](https://img.shields.io/badge/php-%3E%3D8.3-blue)](composer.json)
[![License](https://img.shields.io/github/license/GiorgiGrdzelidze/laravel-bog-sdk)](LICENSE.md)

---

## 📋 Supported APIs

Each part was checked against [Bank of Georgia's API documentation](https://api.bog.ge/docs) for 1.4.0.

| API | Description | Status |
|-----|-------------|--------|
| 🏢 **Business Online (Bonline)** | Account balances, statements, today activities, currency rates; several companies | ✅ Works with the bank's documented endpoints (v2 statement calls written as `statement/v2/…`, which the bank accepts) |
| 💳 **Payments v1** | E-commerce orders, order details, refunds, pre-authorisation, callback signatures | ✅ Matches the bank's documentation |
| 💾 **Payments: saved cards, split** | Saved-card charges, split payments | ⚠️ Deprecated: the bank's endpoints differ, to be replaced in 2.0 (deleting a saved card matches) |
| 🍎 **Apple Pay / 📱 Google Pay** | Payment completion | ⚠️ Deprecated: the bank's flow differs, to be replaced in 2.0 |
| 💰 **iPay** | Orders, refunds, subscriptions, pre-auth | ⚠️ Deprecated: the bank no longer offers it |
| 📆 **Installment** | Calculator, checkout, order details | ⚠️ Deprecated: the bank has deprecated it; installments are a Payments method |
| 🧾 **Billing** | The bank calls your server, see [Billing](#-billing) | ⚠️ Deprecated |
| 🆔 **BOG-ID** | OpenID Connect: redirect, code exchange, user data | ⚠️ Deprecated: the bank's realm and user-data call differ, to be replaced in 2.0 |
| 🌐 **Open Banking** | Identity assurance | ⚠️ Deprecated: the bank's flow differs (OIDC with mutual TLS), to be replaced in 2.0 |
| 🔮 **PSD2** | AIS/PIS (scaffolded for future) | 🔜 Planned |

---

## 📦 Requirements

- PHP 8.3+
- Laravel 12.x or 13.x

## 🚀 Installation

```bash
composer require giorgigrdzelidze/laravel-bog-sdk
```

The service provider is auto-discovered. To publish the config file:

```bash
php artisan bog-sdk:install
```

The command publishes `config/bog-sdk.php` (`--force` overwrites one published before) and, when you typed it at a
terminal, asks whether you would like to star the repository on GitHub (default no); a yes prints the address and
opens it in your browser. It asks nothing with
`--no-interaction` or `--no-star`, when called from code, or when stdin or stdout is not a terminal, as in a deploy,
a CI run or output sent to a log. If you put it in a Composer script, add `--no-star`.
`php artisan vendor:publish --tag=bog-sdk-config` publishes the file alone.

The public keys Bank of Georgia signs its Payments callbacks with ship with the SDK, the live one and the sandbox one; nothing has to be published. To check callbacks against a key file of your own, set `BOG_PAYMENTS_CALLBACK_KEY_PATH`.

## ⚙️ Configuration

Add the following to your `.env` file. Only configure the APIs you plan to use:

```dotenv
# 🏢 Business Online (Bonline)
BOG_BONLINE_CLIENT_ID=your-client-id
BOG_BONLINE_CLIENT_SECRET=your-client-secret
BOG_BONLINE_ACCOUNTS=GE00BG0000000000000001,GE00BG0000000000000002
BOG_BONLINE_DEFAULT_ACCOUNT=GE00BG0000000000000001
BOG_BONLINE_DEFAULT_CURRENCY=GEL
BOG_BONLINE_CURRENCIES=GEL,USD,EUR

# 💳 Payments
BOG_PAYMENTS_CLIENT_ID=your-client-id
BOG_PAYMENTS_CLIENT_SECRET=your-client-secret

# 💰 iPay (legacy)
BOG_IPAY_CLIENT_ID=your-client-id
BOG_IPAY_CLIENT_SECRET=your-client-secret

# 📆 Installment
BOG_INSTALLMENT_CLIENT_ID=your-client-id
BOG_INSTALLMENT_CLIENT_SECRET=your-client-secret
BOG_INSTALLMENT_SHOP_ID=your-shop-id

# 🧾 Billing
BOG_BILLING_CLIENT_ID=your-client-id
BOG_BILLING_CLIENT_SECRET=your-client-secret
BOG_BILLING_AUTH=oauth2  # oauth2 | basic | apikey | hmac-sha256 (deprecated client, see Billing below)
BOG_BILLING_API_KEY=your-api-key          # only with BOG_BILLING_AUTH=apikey
BOG_BILLING_HMAC_SECRET=your-hmac-secret  # only with BOG_BILLING_AUTH=hmac-sha256

# 🆔 BOG-ID (OpenID Connect)
BOG_ID_CLIENT_ID=your-client-id
BOG_ID_CLIENT_SECRET=your-client-secret
BOG_ID_REDIRECT_URI=https://your-app.com/auth/bog/callback  # not read by the SDK: pass it to redirectUrl() and exchangeCode()

# 🍎 Apple Pay (optional): a local copy of the domain association file; empty, the bank's own is downloaded
BOG_APPLE_PAY_DOMAIN_ASSOCIATION_PATH=

# 🌐 Open Banking
BOG_OB_CLIENT_ID=your-client-id
BOG_OB_CLIENT_SECRET=your-client-secret
```

### 🔧 Optional tuning

```dotenv
BOG_HTTP_TIMEOUT=15
BOG_HTTP_RETRY_TIMES=2
BOG_HTTP_RETRY_SLEEP_MS=250
BOG_TOKEN_CACHE_STORE=redis   # null = default cache driver
BOG_TOKEN_CACHE_PREFIX=bog-sdk:token:
BOG_TOKEN_CACHE_SAFETY_TTL=60 # seconds before token expiry to refresh
```

### 🧪 Sandbox (Payments)

The BOG Payments sandbox works like production; its hosts, its credentials and the key it signs callbacks with
differ. Set `BOG_PAYMENTS_ENV=sandbox` and the SDK targets the `*-sandbox.bog.ge` hosts and checks callbacks against
the sandbox key automatically:

```dotenv
BOG_PAYMENTS_ENV=sandbox            # 'live' (default) or 'sandbox'
BOG_PAYMENTS_CLIENT_ID=your-sandbox-client-id
BOG_PAYMENTS_CLIENT_SECRET=your-sandbox-client-secret
```

| | Sandbox (`BOG_PAYMENTS_ENV=sandbox`) | Production (default) |
|---|---|---|
| Token | `oauth2-sandbox.bog.ge` | `oauth2.bog.ge` |
| API | `api-sandbox.bog.ge` | `api.bog.ge` |
| Checkout | `payment-sandbox.bog.ge` | `payment.bog.ge` |

The checkout host is returned by BOG in the order's `redirect` link, so you
never configure it. To pin hosts manually, `BOG_PAYMENTS_BASE_URL` and
`BOG_PAYMENTS_TOKEN_URL` still override the defaults.

Test cards (any future expiry / any CVV):

| Card | Outcome |
|---|---|
| `4000 0000 0000 0001` | ✅ success (Mastercard `5300…0001`, Amex `3700…0001`) |
| `4000 0000 0000 0002` | ❌ declined — insufficient funds |
| `4000 0000 0000 0003` | ✅ first payment, then refund/preauth/subscription declined |

---

## ⚡ Quick Start

Use the `Bog` facade or resolve `BogClient` from the container:

```php
use GiorgiGrdzelidze\BogSdk\Facades\Bog;
// or
use GiorgiGrdzelidze\BogSdk\BogClient;

$client = app(BogClient::class);
```

---

## 🏢 Business Online (Bonline)

### 💰 Account Balance

```php
$balance = Bog::bonline()->balance()->get('GE29BG0000000123456789', 'GEL');

$balance->accountNumber;    // "GE29BG0000000123456789" (from the request)
$balance->currency;         // "GEL"
$balance->availableBalance; // 5432.10
$balance->currentBalance;   // 5500.00
$balance->blockedAmount;    // 67.90 (current − available)
$balance->accountKey;       // 12345678901
$balance->statementBalance; // null unless requested

// Ask Bonline to also fill StatementBalance
$balance = Bog::bonline()->balance()->get('GE29BG0000000123456789', 'GEL', initStatementBalance: true);
```

### ⏱️ Rate Limits

The bank limits each application (client): 5 requests a second on every method; currency rates 60 a minute per
method; today's activities 10,000 a day per account and currency (the bank's older page says 800); a statement or a
statement summary by period **1 a minute per account and currency**. Over a limit the bank answers 429 with a
`Retry-After` header. You get `BogHttpException` with `$e->status === 429`, without the header's value: wait at least
a minute before asking for the same account's statement again. The SDK does not wait and retry by itself.

### 📄 Statement (with auto-pagination)

```php
// Single page (max 1000 records per request)
$page = Bog::bonline()->statement()->forPeriod(
    from: new DateTimeImmutable('2026-01-01'),
    to: new DateTimeImmutable('2026-01-31'),
    currency: 'GEL',
    accountNumber: 'GE29BG0000000123456789',
);

$page->id;         // statement ID for paging
$page->count;      // records on this page (max 1000)
$page->totalCount; // records across all pages
$page->records;    // TransactionDto[]

// 🔄 Stream all pages automatically (generator) — follows TotalCount across pages
// Tip: keep each period to a year or less; Bonline rejects longer ranges.
foreach (Bog::bonline()->statement()->stream(
    from: new DateTimeImmutable('2026-01-01'),
    to: new DateTimeImmutable('2026-03-31'),
    currency: 'GEL',
    accountNumber: 'GE29BG0000000123456789',
) as $transaction) {
    echo $transaction->entryDate . ' — ' . $transaction->entryAmount;
    echo $transaction->senderName() . ' → ' . $transaction->beneficiaryName();
    echo $transaction->documentNomination;
}
```

### 📑 Statement Paging (manual)

Pages must be fetched sequentially — skipping is not allowed by the API.

```php
// Returns TransactionDto[] (the page's Records)
$records = Bog::bonline()->statement()->page(
    accountNumber: 'GE29BG0000000123456789',
    currency: 'GEL',
    statementId: (int) $page->id,
    pageNumber: 2,
);
```

### 📊 Statement Summary

```php
// V2 — by date range (no statement ID needed)
$summary = Bog::bonline()->summary()->forPeriod('GE29BG0000000123456789', 'GEL', '2026-01-01', '2026-01-31');

$summary['GlobalSummary']['CreditSum'];
$summary['GlobalSummary']['DebitSum'];
$summary['DailySummaries']; // day-by-day breakdown

// V1 — by statement ID
$summary = Bog::bonline()->summary()->get('GE29BG0000000123456789', 'GEL', $statementId);
```

### 📅 Today's Activities

Near-live movements of the current day (statements only contain closed days). The feed has its own
field names, so it returns `TodayActivityDto`:

```php
$activities = Bog::bonline()->todayActivities()->get('GE29BG0000000123456789', 'GEL');

foreach ($activities as $activity) {
    echo $activity->credit . ' / ' . $activity->debit . ' — ' . $activity->nomination;
    $activity->postDate;    // "2026-10-16T00:00:00"
    $activity->entryType;   // "TRN", "PMD", …
    $activity->beneficiary; // ['Name' => …, 'AccountNumber' => …]
}
```

### 💳 POS Card Payments

Card payments taken on your BOG terminals arrive as one credit each, described only in the narrative
(`გადახდა - თარიღი: … თანხა:GEL … საკომისიო: … ტერმინალის ID: …`). The SDK parses it for you — on
statement transactions and on today's activities alike:

```php
use GiorgiGrdzelidze\BogSdk\Bonline\Dto\CardPaymentDto;

foreach (Bog::bonline()->todayActivities()->get($iban, 'GEL') as $activity) {
    if ($payment = $activity->cardPayment()) {
        $payment->purchasedAt; // DateTimeImmutable 2026-02-02 11:20:00
        $payment->amount;      // 50.00 — what the customer paid
        $payment->commission;  // 0.75
        $payment->netAmount(); // 49.25 — what was credited
        $payment->terminalId;  // "POS0TEST"
        $payment->card;        // "VISA, 400000***0000"
        $payment->address;     // "სატესტო ქ. 1"
    }
}

// Statement rows too (older statements keep the text in EntryComment — handled)
$payment = $transaction->cardPayment(); // ?CardPaymentDto

// Or parse any narrative directly
CardPaymentDto::fromText($text); // null for transfers, cash deposits, your own card spending, …
```

### 💱 Currency Rates

```php
// Commercial rate for a currency
$rate = Bog::bonline()->currencyRates()->commercial('USD');
echo "Buy: {$rate->buyRate}, Sell: {$rate->sellRate}";

// All major rates (USD, EUR, GBP)
$rates = Bog::bonline()->currencyRates()->list();

// Cross rate between two currencies (returns float)
$crossRate = Bog::bonline()->currencyRates()->crossRate('USD', 'EUR');

// NBG official rate (returns float)
$nbgRate = Bog::bonline()->currencyRates()->nbg('USD');
```

### 🏦 Multiple Accounts & Currencies

The SDK supports managing multiple bank accounts and currencies via comma-separated env variables:

```dotenv
BOG_BONLINE_ACCOUNTS=GE00BG0000000000000001,GE00BG0000000000000002
BOG_BONLINE_DEFAULT_ACCOUNT=GE00BG0000000000000001
BOG_BONLINE_CURRENCIES=GEL,USD,EUR
BOG_BONLINE_DEFAULT_CURRENCY=GEL
```

Access the configured lists in your code:

```php
$accounts = config('bog-sdk.bonline.accounts');
// ['GE00BG0000000000000001', 'GE00BG0000000000000002']

$currencies = config('bog-sdk.bonline.currencies');
// ['GEL', 'USD', 'EUR']

// Fetch balance for all accounts and currencies
foreach ($accounts as $iban) {
    foreach ($currencies as $currency) {
        $balance = Bog::bonline()->balance()->get($iban, $currency);
        echo "{$iban}: {$balance->availableBalance} {$currency}";
    }
}

// Stream transactions across all accounts and currencies
foreach ($accounts as $iban) {
    foreach ($currencies as $currency) {
        foreach (Bog::bonline()->statement()->stream($from, $to, $currency, $iban) as $tx) {
            // process each transaction
        }
    }
}
```

- The SDK itself never falls back to these settings: every call takes its account and currency, and no command of
  the SDK reads them. They are there for your own code, as in the loops above.
- `Bog::bonline()->connection()` gives the same lists trimmed and without repeats (currencies upper-cased), with
  `defaultAccount` and `defaultCurrency` (`GEL` unless `BOG_BONLINE_DEFAULT_CURRENCY` says otherwise).

### 🏢 Several Companies (Connections)

A Business Online login reads the accounts of one company. To read the statements of several companies, each with
its own login, name a connection for each besides the default one, as many as you need:

```dotenv
BOG_BONLINE_CONNECTIONS=second_company,third_company

BOG_BONLINE_SECOND_COMPANY_CLIENT_ID=...
BOG_BONLINE_SECOND_COMPANY_CLIENT_SECRET=...
BOG_BONLINE_SECOND_COMPANY_ACCOUNTS=GE00BG0000000000000011
BOG_BONLINE_SECOND_COMPANY_DEFAULT_ACCOUNT=GE00BG0000000000000011

BOG_BONLINE_THIRD_COMPANY_CLIENT_ID=...
BOG_BONLINE_THIRD_COMPANY_CLIENT_SECRET=...
BOG_BONLINE_THIRD_COMPANY_ACCOUNTS=GE00BG0000000000000021,GE00BG0000000000000022
BOG_BONLINE_THIRD_COMPANY_CURRENCIES=GEL,USD
```

A connection's name is lower-case letters, digits and underscores, starting with a letter, and not `default`, which
is the connection under `bog-sdk.bonline`; names in `BOG_BONLINE_CONNECTIONS` are trimmed and lower-cased first. Its
settings are read
from `BOG_BONLINE_{NAME}_...` with the name upper-cased. `CLIENT_ID`, `CLIENT_SECRET`, `ACCOUNTS`,
`DEFAULT_ACCOUNT` and `CURRENCIES` are the connection's own and are never taken from the default connection: a
company is not read with another company's login, nor asked for another company's accounts or currencies.
`DEFAULT_CURRENCY`, `BASE_URL` and `TOKEN_URL` may be left out to use the default connection's.

The configuration is read once per process, when the client is first made; a connection added or changed at runtime
with `config()` is seen by the next process, as with every other setting of the SDK.

```php
// the default connection, as before
Bog::bonline()->statement()->stream($from, $to, 'GEL', $iban);

// another company, signed with its own login
Bog::bonline('second_company')->statement()->stream($from, $to, 'GEL', 'GE00BG0000000000000011');

// every company, each with the accounts and currencies configured for it
foreach (Bog::bonlineConnections()->all() as $connection) {
    foreach ($connection->accounts as $iban) {
        foreach ($connection->currencies ?: [$connection->defaultCurrency] as $currency) {
            $balance = Bog::bonline($connection->name)->balance()->get($iban, $currency);
        }
    }
}

Bog::bonlineConnections()->names(); // ['default', 'second_company', 'third_company']
Bog::bonline('second_company')->connection()->accounts; // ['GE00BG0000000000000011']
```

Each connection's token is fetched with its own credentials and cached under its own key
(`bog-sdk:token:bonline@second_company:` followed by a digest of the login, so a name pointed at another login never reuses the old token); the default connection's key is unchanged (`bog-sdk:token:bonline`).
An expired token of one connection is fetched again for that connection alone.

Connections may also be written out in a published config file, under `bonline.connections`. A config file
published from an earlier version has no such key, and the connections named in the environment are still read:

```php
'connections' => [
    'second_company' => [
        'client_id' => env('SECOND_COMPANY_BOG_CLIENT_ID'),
        'client_secret' => env('SECOND_COMPANY_BOG_CLIENT_SECRET'),
        'accounts' => ['GE00BG0000000000000011'],
    ],
],
```

A name that is not configured throws `BogConfigurationException`, naming the connections that are; a connection
without credentials throws `BogAuthenticationException` on its first call, before anything is sent.

### 🏛️ Account Requisites

Not in the bank's published documentation (nor `accounts()->checkInn()`); kept as they are.

```php
$requisites = Bog::bonline()->requisites()->get('GE29BG0000000123456789', 'GEL');

$requisites['BankName'];  // "Bank of Georgia"
$requisites['SwiftCode']; // "BAGAGE22"
```

---

## 💳 Payments v1

### 🛒 Create an Order

```php
use GiorgiGrdzelidze\BogSdk\Payments\Dto\CreateOrderRequestDto;
use GiorgiGrdzelidze\BogSdk\Payments\Dto\BasketItemDto;
use GiorgiGrdzelidze\BogSdk\Payments\Dto\BuyerDto;

$order = Bog::payments()->orders()->create(new CreateOrderRequestDto(
    callbackUrl: 'https://your-app.com/bog/callback',
    externalOrderId: 'ORDER-001',
    currency: 'GEL',
    totalAmount: 49.99,
    basket: [
        new BasketItemDto('SKU-001', 'Product name', quantity: 1, unitPrice: 49.99),
    ],
    successUrl: 'https://your-app.com/success',
    failUrl: 'https://your-app.com/fail',
    buyer: new BuyerDto('Test Buyer', 'buyer@example.com', '+995599000000'),
    capture: 'automatic', // or 'manual' for pre-auth
    saveCard: false,
));

$order->id;          // BOG order UUID
$order->redirectUrl; // redirect the customer here 🔗
$order->detailsUrl;  // API URL to check status
```

### 🔍 Get Order Details

```php
$details = Bog::payments()->orders()->get($orderId);

$details->statusKey;       // "completed", "rejected", etc.
$details->totalAmount;     // 49.99
$details->currency;        // "GEL"
$details->paymentMethod;   // "card"
$details->cardMask;        // "4***1234"
$details->rrn;             // filled only when the bank sends request_rrn or rrn, which its documentation does not list
$details->externalOrderId; // "ORDER-001"

// why a payment was declined
$details->code;                             // "107"
$details->responseCode();                   // PaymentResponseCode::INSUFFICIENT_FUNDS, or null for a code the bank does not list
$details->responseCode()?->description('ka'); // the bank's own wording, 'en' or 'ka'
$details->rejectReason;                     // "expiration", "unknown" or the code's description

$details->transactionId;   // the bank's transaction id
$details->authCode;        // authorization code, as on the settlement statement
$details->cardType;        // "visa", "mc", "amex"
$details->refundAmount;    // what has been refunded so far
$details->actions;         // refunds and pre-authorization steps, each with action, status, code, amount
```

The callback object (`verifyCallback()`) has `code`, `responseCode()`, `codeDescription`, `rejectReason`, `transactionId`, `authCode`, `cardType`, `paymentOption`, `capture` and `actions` too. It has no `paymentMethod`, `cardMask`, `rrn` or `refundAmount`: read those from `$callback->rawData` or from the order details.

### ↩️ Refund / ❌ Cancel / ✅ Confirm Pre-auth

```php
// Full refund
Bog::payments()->orders()->refund($orderId);

// Partial refund
Bog::payments()->orders()->refund($orderId, amount: 10.00);

// Reject a pre-authorization (capture = manual): the blocked amount is released in full
Bog::payments()->orders()->cancel($orderId, description: 'Out of stock');

// Confirm a pre-authorization, in full or in part
Bog::payments()->orders()->confirm($orderId);
Bog::payments()->orders()->confirm($orderId, amount: 49.99, description: 'Shipped in part');
```

Each of these answers with `key`, `message` and `action_id`: the bank has received the request. The outcome comes with the callback and in the order details.

### 🔑 Idempotency key, language and theme

`create()`, `refund()`, `cancel()` and `confirm()` take an optional `idempotencyKey` (UUID v4). A request repeated with the same key is not carried out twice, so it is safe to send again after a timeout:

```php
use Illuminate\Support\Str;

// make the key once, store it with your own record, and send the stored key on every attempt
$payment->idempotency_key ??= (string) Str::uuid();
$payment->save();

$order = Bog::payments()->orders()->create($request, idempotencyKey: $payment->idempotency_key, language: 'en', theme: 'dark');

// the same for a refund: one stored key per refund you mean to make
Bog::payments()->orders()->refund($orderId, amount: 10.00, idempotencyKey: $refund->idempotency_key);
```

A key made at the call site (`Str::uuid()` inside the call) protects nothing: a retried job would send a new key, and a partial refund would be made twice.

`language` is `ka` (the bank's default) or `en`; `theme` is `light` (default) or `dark`.

### 🚚 Delivery and discounts

```php
new CreateOrderRequestDto(
    // ...
    totalAmount: 55.00,          // the full amount the customer pays
    basket: [new BasketItemDto('SKU-001', 'Product name', quantity: 1, unitPrice: 60.00)],
    deliveryAmount: 5.00,        // purchase_units.delivery.amount
    totalDiscountAmount: 10.00,  // purchase_units.total_discount_amount
);
```

### 💾 Saved Card Charges

> ⚠️ **Deprecated since 1.4.0.** The bank charges a saved card with `POST /ecommerce/orders/{parent_order_id}` (and `/subscribe`) and saves one with `PUT /orders/{id}/cards` or `/subscriptions` ([docs](https://api.bog.ge/docs/en/payments/saved-card/recurrent-payment)); `charge()` and `subscription()` differ and are to be replaced in 2.0. `deleteCard()` matches the bank's `DELETE /charges/card/{order_id}`.


```php
// Charge a saved card
Bog::payments()->cardCharges()->charge($parentOrderId, 25.00, 'GEL');

// Subscription charge
Bog::payments()->cardCharges()->subscription($parentOrderId, 9.99, 'GEL', 'SUB-001');

// Delete saved card
Bog::payments()->cardCharges()->deleteCard($parentOrderId);
```

### ✂️ Split Payments

> ⚠️ **Deprecated since 1.4.0.** The bank documents no split endpoint: a split is part of the order request, `config.split.split_payments` with an IBAN and an amount or a percent, at most 10 parts, GEL only ([docs](https://api.bog.ge/docs/en/payments/split-payment)). To be replaced in 2.0.


```php
use GiorgiGrdzelidze\BogSdk\Payments\Dto\SplitAccountDto;

Bog::payments()->splitPayment()->create($orderId, [
    new SplitAccountDto('GE00ACCOUNT1', 30.00),
    new SplitAccountDto('GE00ACCOUNT2', 19.99),
]);
```

### 🍎 Apple Pay / 📱 Google Pay

> ⚠️ **Deprecated since 1.4.0.** The bank completes an Apple Pay order with `POST /ecommerce/orders/{order_id}/payment` and an `apple_pay_token` ([docs](https://api.bog.ge/docs/en/payments/external-orders/complete-external-applepay)); a Google Pay token goes in the order request itself ([docs](https://api.bog.ge/docs/en/payments/external-orders/external-googlepay)). To be replaced in 2.0.


```php
Bog::payments()->applePay()->complete($applePayTokenData);
Bog::payments()->googlePay()->complete($googlePayTokenData);
```

### 🔏 Verify Callback Signature

BOG sends the callback as a POST whose RSA-SHA256 signature is carried in the
`Callback-Signature` header. The order payload is nested under a `body` key —
the SDK unwraps it for you.

```php
// In your callback controller:
$callback = Bog::payments()->verifyCallback(
    rawBody: $request->getContent(),
    signatureHeader: (string) $request->header('Callback-Signature'),
);

$callback->id;              // order ID (from body.order_id)
$callback->statusKey;       // "completed"
$callback->externalOrderId; // your order reference
$callback->totalAmount;     // transfer_amount, falling back to request_amount
$callback->transferAmount;  // amount actually transferred
$callback->requestAmount;   // amount originally requested
$callback->event;           // "order_payment"
```

> 🔑 The signature is checked against the bank's public key shipped with the SDK. The bank's two environments sign with different keys: the SDK takes the sandbox key when the host of the Payments API in use contains `sandbox` (as `BOG_PAYMENTS_ENV=sandbox` sets it; a host pinned with `BOG_PAYMENTS_BASE_URL` decides the same way), the live key otherwise. `BOG_PAYMENTS_CALLBACK_KEY_PATH` points to a key file of your own instead.

---

## 💰 iPay (Legacy)

> ⚠️ **Deprecated since 1.4.0.** The bank says iPay integration is no longer available and points to Payments ([docs](https://api.bog.ge/docs/en/ipay/introduction)). To be removed in 2.0.


```php
use GiorgiGrdzelidze\BogSdk\IPay\Dto\IPayOrderRequestDto;
use GiorgiGrdzelidze\BogSdk\IPay\Dto\IPayItemDto;

$order = Bog::ipay()->orders()->create(new IPayOrderRequestDto(
    intent: 'CAPTURE',
    amount: 25.00,
    currency: 'GEL',
    items: [new IPayItemDto('SKU-1', 'Product', 1, 25.00)],
    callbackUrl: 'https://your-app.com/ipay/callback',
    redirectUrl: 'https://your-app.com/ipay/redirect',
));

$order->orderId;     // iPay order ID
$order->redirectUrl; // redirect customer 🔗

// 🔍 Check payment
$details = Bog::ipay()->orders()->get($orderId);

// ↩️ Refund
Bog::ipay()->orders()->refund($orderId);
Bog::ipay()->orders()->refund($orderId, amount: 10.00); // partial

// 🔄 Subscription
Bog::ipay()->orders()->subscription($orderId, 9.99);

// ✅ Pre-auth confirm
Bog::ipay()->orders()->preAuthConfirm($orderId, 25.00);
```

---

## 📆 Installment

> ⚠️ **Deprecated since 1.4.0.** The bank has deprecated this API; installments are now a Payments method, `payment_method` `bog_loan` or `bnpl` with `config.loan` ([docs](https://api.bog.ge/docs/en/installment/introduction)). To be removed in 2.0.


### 🧮 Calculate Discounts

```php
use GiorgiGrdzelidze\BogSdk\Installment\Dto\CalculatorRequestDto;
use GiorgiGrdzelidze\BogSdk\Installment\Dto\InstallmentBasketItemDto;

$discounts = Bog::installment()->calculator()->discounts(new CalculatorRequestDto(
    clientType: 'standard',
    invoiceCurrency: 'GEL',
    basket: [new InstallmentBasketItemDto('PROD-1', 500.00, 1)],
    totalItemAmount: 500.00,
    totalAmount: 500.00,
));

foreach ($discounts as $discount) {
    echo "{$discount->month} months: {$discount->description} (fee: {$discount->amount})";
}
```

### 🛍️ Checkout & Details

```php
$result = Bog::installment()->checkout()->create([
    'shop_id' => config('bog-sdk.installment.shop_id'),
    'amount' => 500.00,
    'currency' => 'GEL',
    // ... other fields
]);

$details = Bog::installment()->checkout()->details($orderId);
$details->orderId; // "inst-order-123"
$details->status;  // "approved" ✅
```

### 🖥️ JS SDK Config Helper

```php
$jsConfig = Bog::installment()->jsConfig(
    basket: [
        ['product_id' => 'P1', 'total_item_amount' => 300.00, 'total_item_qty' => 1],
        ['product_id' => 'P2', 'total_item_amount' => 200.00, 'total_item_qty' => 1],
    ],
    onCompleteUrl: 'https://your-app.com/installment/complete',
);
// Returns: ['shop_id' => '...', 'basket' => [...], 'currency' => 'GEL', 'amount' => 500.00, ...]
```

### 📏 Validation Rules

```php
use GiorgiGrdzelidze\BogSdk\Support\InstallmentRules;

InstallmentRules::MIN_AMOUNT;     // 100.00 💵
InstallmentRules::MAX_AMOUNT;     // 10,000.00 💵
InstallmentRules::CURRENCY;       // "GEL"
InstallmentRules::ALLOWED_MONTHS; // [3, 6, 9, 12, 18, 24]
```

---

## 🧾 Billing

> ⚠️ **Deprecated since 1.4.0, to be removed in 2.0.** Bank of Georgia's Billing (Payment Gateway) works the other way
> round: the bank calls **your** server, and your server checks the bank's requests (HTTP Basic, a Bearer token, an
> `Auth-Key` header, or an HMAC-SHA256 `Hash` header over the body or the query string). The bank publishes no Billing
> API for you to call, so `Bog::billing()` has no counterpart at the bank. See the bank's
> [Payment Gateway documentation](https://api.bog.ge/docs/en/paymentgateway/introduction).

The client is kept for applications that already use it. Its `hmac-sha256` mode sends `BOG_BILLING_HMAC_SECRET` as
it is in an `X-HMAC-Secret` header; no signature is computed. A request that gets an error or no answer is not sent
again, with two exceptions: a read (GET) that got no answer at all, and, when a token is used, any request answered
401, which is sent once more with a new token.

```php
use GiorgiGrdzelidze\BogSdk\Billing\Dto\PaymentRequestDto;
use GiorgiGrdzelidze\BogSdk\Billing\Dto\PaymentInfoDto;

// 💵 Create payment
$response = Bog::billing()->payment(new PaymentRequestDto(
    amount: 100.00,
    currency: 'GEL',
    description: 'Invoice #123',
    externalId: 'INV-123',
));
$response->paymentId;   // "pay-uuid"
$response->status;      // "pending"
$response->redirectUrl; // redirect customer 🔗

// 🔍 Check status
$status = Bog::billing()->paymentStatus($paymentId);
$status->status; // "completed" ✅

// ❌ Cancel
$cancel = Bog::billing()->cancelPayment($paymentId);
$cancel->status; // "cancelled"

// ℹ️ Send additional info
Bog::billing()->sendPaymentInfo(new PaymentInfoDto($paymentId, ['note' => 'Extra info']));
```

---

## 🆔 BOG-ID (OpenID Connect)

> ⚠️ **Deprecated since 1.4.0.** The bank's BOG-ID documentation, no longer published ([archived copy](https://web.archive.org/web/20260722234305/https://api.bog.ge/docs/en/bogid/userinfo)), uses the realm `bog-id` and returns customer data from `GET https://bogid.bog.ge/v1/customer-data`, not from `/userinfo`. To be replaced in 2.0.


```php
use GiorgiGrdzelidze\BogSdk\BogId\Enums\BogIdClaim;

// 1️⃣ Generate redirect URL
$url = Bog::bogId()->redirectUrl(
    scopes: [BogIdClaim::FPI->value, BogIdClaim::CI->value],
    redirectUri: 'https://your-app.com/auth/bog/callback',
    state: csrf_token(),
);
// Redirect user to $url 🔗

// 2️⃣ Exchange code for tokens (in callback controller)
$tokens = Bog::bogId()->exchangeCode($request->code, 'https://your-app.com/auth/bog/callback');
$tokens->accessToken;
$tokens->idToken;
$tokens->refreshToken;
$tokens->expiresIn;

// 3️⃣ Get user info
$user = Bog::bogId()->userinfo($tokens->accessToken);
$user->sub;            // unique user ID
$user->name;           // "Test Buyer"
$user->email;          // "buyer@example.com"
$user->emailVerified;  // true ✅
$user->phoneNumber;    // "+995599000000"
$user->personalNumber; // "01001012345"
```

### 📋 Available BOG-ID Scopes

| Scope | Description |
|-------|-------------|
| `FPI` | 👤 Full personal info |
| `BPI` | 👤 Basic personal info |
| `PI`  | 👤 Personal info |
| `DI`  | 📄 Document info |
| `BI`  | 🎂 Birth info |
| `CI`  | 📞 Contact info |

---

## 🌐 Open Banking

> ⚠️ **Deprecated since 1.4.0.** The bank documents no `/identity/v1/assurance` endpoint; its identity assurance is an OpenID Connect redirect flow with mutual TLS ([docs](https://api.bog.ge/docs/en/obidentity/process)). To be replaced in 2.0.


### 🔐 Identity Assurance

```php
use GiorgiGrdzelidze\BogSdk\OpenBanking\Identity\Dto\IdentityRequestDto;

$result = Bog::openBanking()->identity()->assure(new IdentityRequestDto(
    personalNumber: '01001012345',
    documentNumber: 'DOC123456',
    birthDate: '1990-01-01',
));

$result->verified;   // true ✅
$result->firstName;  // "Test"
$result->lastName;   // "Buyer"
$result->confidence; // "HIGH"
```

---

## 🏷️ Enums

The SDK ships with typed enums for all known API codes:

```php
use GiorgiGrdzelidze\BogSdk\Payments\Enums\PaymentResponseCode;
use GiorgiGrdzelidze\BogSdk\Payments\Enums\ActionResponseCode;
use GiorgiGrdzelidze\BogSdk\Payments\Enums\OrderStatus;
use GiorgiGrdzelidze\BogSdk\Payments\Enums\PaymentMethod;
use GiorgiGrdzelidze\BogSdk\Payments\Enums\CaptureMethod;
use GiorgiGrdzelidze\BogSdk\Billing\Enums\BillingErrorCode;
use GiorgiGrdzelidze\BogSdk\Bonline\Enums\BonlineResultCode; // deprecated: not the bank's codes
use GiorgiGrdzelidze\BogSdk\BogId\Enums\BogIdClaim;
use GiorgiGrdzelidze\BogSdk\Support\CurrencyCode;

// The response codes carry the bank's own wording, in English and Georgian 📖
PaymentResponseCode::INSUFFICIENT_FUNDS->value;             // 107
PaymentResponseCode::INSUFFICIENT_FUNDS->description();     // "Payment declined due to insufficient funds in the account"
PaymentResponseCode::INSUFFICIENT_FUNDS->description('ka'); // "გადახდა უარყოფილია ანგარიშზე არასაკმარისი თანხის გამო"
PaymentResponseCode::from(100)->isSuccessful();             // true (100 payment, 200 pre-authorization)

ActionResponseCode::from(162)->description(); // a refund's outcome: "The card issuing bank declined the refund."

// the bank sends codes as strings: fromCode() takes a string of digits or an integer, and gives null for anything else
PaymentResponseCode::fromCode($details->code);
ActionResponseCode::fromCode($details->actions[0]['code'] ?? null);

OrderStatus::COMPLETED->value; // "completed"
PaymentMethod::CARD->value;    // "card"
CurrencyCode::GEL->value;     // "GEL"
```

---

## 🚨 Error Handling

The SDK's own exceptions all extend `BogSdkException`. A request that gets no answer at all (a timeout, DNS, a
refused connection) arrives as Laravel's `Illuminate\Http\Client\ConnectionException`, which Open Banking's
`assure()` alone wraps in `BogOpenBankingException`:

```php
use GiorgiGrdzelidze\BogSdk\Exceptions\BogSdkException;
use GiorgiGrdzelidze\BogSdk\Exceptions\BogHttpException;
use GiorgiGrdzelidze\BogSdk\Exceptions\BogAuthenticationException;
use GiorgiGrdzelidze\BogSdk\Exceptions\BogBillingException;
use GiorgiGrdzelidze\BogSdk\Exceptions\BogInvalidSignatureException;

try {
    $balance = Bog::bonline()->balance()->get($iban, 'GEL');
} catch (BogAuthenticationException $e) {
    // 🔑 OAuth credentials invalid or token fetch failed
} catch (BogHttpException $e) {
    $e->status;       // HTTP status code
    $e->body;         // raw response body
    $e->url;          // request URL
    $e->bogErrorCode; // BOG-specific error code (if present)
} catch (\Illuminate\Http\Client\ConnectionException $e) {
    // 📡 no answer from the bank: timeout, DNS, refused connection
} catch (BogSdkException $e) {
    // 🛡️ any other SDK error
}
```

### 🌳 Exception Hierarchy

```
BogSdkException (abstract)
├── 🔑 BogAuthenticationException     — OAuth2 token failures
├── ⚙️ BogConfigurationException      — Missing or invalid config: callback key file, connection name, token domain
├── 🌐 BogHttpException               — HTTP errors (4xx, 5xx) with metadata
├── 🔏 BogInvalidSignatureException   — Callback signature verification failed
├── 🏢 BogBonlineException            — Bonline-specific errors with result codes
├── 💳 BogPaymentException            — Payment errors
│   ├── ❌ BogPaymentDeclinedException  — Payment was declined
│   └── ⚠️ BogPaymentValidationException — Validation errors
├── 🧾 BogBillingException            — Billing errors with error codes and details (deprecated client)
├── 💰 BogIPayException               — iPay errors
├── 📆 BogInstallmentException        — Installment errors
├── 🆔 BogIdException                 — BOG-ID/OIDC errors
└── 🌐 BogOpenBankingException        — Open Banking errors
```

Business Online, Payments, iPay and Installment errors arrive as `BogHttpException` (a Bonline `ResultCode` or a
Payments `error.code` is in `$e->bogErrorCode`). `BogBonlineException`, `BogPaymentException` with its two children,
`BogIPayException` and `BogInstallmentException` are part of the hierarchy but not thrown by the SDK at present.

---

## 🔐 Token Management

The SDK automatically manages OAuth2 tokens per domain:

- 🧠 **Runtime cache** — a token is held in the process only until it is due again: one fetched by the process until
  its safety TTL runs out, one read from the shared cache for at most 30 seconds before the cache is asked again
- 💾 **Laravel cache** — tokens are persisted across requests using your configured cache driver
- ⏱️ **Safety TTL** — a cached token expires 60 seconds (configurable) before the token itself does, never sooner than
  30 seconds
- 🔄 **Automatic retry** — on a 401 a new token is fetched and the request sent once more: Business Online,
  Payments, iPay, Installment, Open Banking and, in its token modes, Billing. BOG-ID returns its own tokens to you
  and throws `BogIdException` on a 401

You can customize the cache store:

```dotenv
BOG_TOKEN_CACHE_STORE=redis
BOG_TOKEN_CACHE_PREFIX=bog-sdk:token:
BOG_TOKEN_CACHE_SAFETY_TTL=60
```

---

## 🍎 Apple Pay Domain Verification

To set up Apple Pay, publish the domain association file:

```bash
php artisan bog-sdk:publish-apple-domain-association
```

Bank of Georgia serves the Apple Pay domain association file for its merchants at
`https://webstatic.bog.ge/apple-developer-merchantid-domain-association` and asks you to place it on your site
([the bank's Apple Pay guide](https://api.bog.ge/docs/en/payments/external-orders/external-applepay)). The command
downloads it and places it at `public/.well-known/apple-developer-merchantid-domain-association`; to use a local copy
instead, name it in `BOG_APPLE_PAY_DOMAIN_ASSOCIATION_PATH`. An empty answer, an HTML page or an error is never
placed. Then, as the bank asks, send your API Public Key and the address of the page with the Apple Pay button to
ecommercemerchants@bog.ge.

---

## 🏗️ Architecture

```
src/
├── 🔑 Auth/
│   ├── Dto/AccessToken.php          — OAuth2 token DTO
│   └── TokenManager.php             — Per-domain OAuth2 token management with caching
├── 🧾 Billing/
│   ├── Dto/                         — PaymentRequest, PaymentResponse, PaymentStatus, CancelResponse, PaymentInfo
│   ├── Enums/BillingErrorCode.php   — Error code enum
│   └── BillingClient.php            — Billing client (deprecated, see Billing)
├── 🆔 BogId/
│   ├── Dto/                         — BogIdToken, BogIdUser
│   ├── Enums/BogIdClaim.php         — OIDC scope enum
│   └── BogIdClient.php              — Redirect, code exchange, userinfo
├── 🏢 Bonline/
│   ├── Dto/                         — Account, Balance, CardPayment, CurrencyRate, StatementPage, Summary, TodayActivity, Transaction
│   ├── Endpoints/                   — Accounts, Balance, CurrencyRates, Requisites, Statement, Summary, TodayActivities
│   ├── Enums/BonlineResultCode.php  — Result code enum (deprecated: not the bank's codes)
│   ├── BonlineClient.php            — Lazy-loaded endpoint orchestrator
│   ├── BonlineConnection.php        — One company's connection: name, accounts, currencies
│   └── BonlineConnections.php       — The default and the named connections, read from config or env
├── 🖥️ Console/
│   ├── InstallCommand.php           — Publishes the config file
│   └── PublishAppleDomainAssociationCommand.php
├── 📝 Contracts/
│   └── HttpClientContract.php       — Interface for HTTP client (get/post/put/patch/delete/getRaw)
├── 🚨 Exceptions/                   — 14 exception classes with full hierarchy
├── 🌐 Http/
│   └── HttpClient.php               — Token-aware HTTP client with 401 retry
├── 📆 Installment/
│   ├── Dto/                         — CalculatorRequest, Discount, InstallmentBasketItem, InstallmentOrderDetails
│   ├── Endpoints/                   — Calculator, Checkout
│   └── InstallmentClient.php        — Checkout, calculator, JS config helper
├── 💰 IPay/
│   ├── Dto/                         — IPayItem, IPayOrderRequest, IPayOrderResponse, IPayPaymentDetails
│   ├── Endpoints/IPayOrdersEndpoint.php
│   └── IPayClient.php
├── 🌐 OpenBanking/
│   ├── Identity/
│   │   ├── Dto/                     — IdentityRequest, IdentityAssurance
│   │   └── IdentityClient.php
│   ├── Psd2/Psd2Client.php         — Scaffolded for future PSD2 implementation
│   └── OpenBankingClient.php
├── 💳 Payments/
│   ├── Dto/                         — BasketItem, Buyer, CreateOrderRequest/Response, OrderDetails, OrderCallback, SplitAccount
│   ├── Endpoints/                   — Orders, CardCharges, SplitPayment, ApplePay, GooglePay
│   ├── Enums/                       — PaymentResponseCode, ActionResponseCode, OrderStatus, PaymentMethod, CaptureMethod, BogPaymentResponseCode (deprecated)
│   └── PaymentsClient.php           — Endpoint orchestrator + callback verification
├── 🛠️ Support/
│   ├── CurrencyCode.php             — Currency enum (GEL, USD, EUR, GBP)
│   ├── InstallmentRules.php         — Installment validation constants
│   ├── BogPublicKeys.php            — The bank's callback public keys, live and sandbox
│   └── SignatureVerifier.php        — RSA SHA256 callback signature verification
├── BogClient.php                    — Main client (bonline, bonlineConnections, payments, billing, ipay, installment, bogId, openBanking)
├── BogSdkServiceProvider.php        — Auto-discovery, config, singletons
└── Facades/Bog.php                  — Facade with @method notes for every client
```

---

## 🧪 Testing

The SDK ships with **241 tests and 1034 assertions** ✅

```bash
# Run tests
composer test

# Run PHPStan (level 6)
composer phpstan

# Run code style check
composer pint -- --test

# Run all CI checks
composer ci
```

### 🧪 Testing in Your Application

The SDK works seamlessly with `Http::fake()`:

```php
use Illuminate\Support\Facades\Http;
use GiorgiGrdzelidze\BogSdk\BogClient;

// the SDK asks for a token only when credentials are set: set them before the SDK is first used in the test
config(['bog-sdk.bonline.client_id' => 'test-id', 'bog-sdk.bonline.client_secret' => 'test-secret']);

Http::fake([
    // Fake the OAuth token endpoint
    'account.bog.ge/*' => Http::response([
        'access_token' => 'test-token',
        'expires_in' => 3600,
        'token_type' => 'Bearer',
    ]),
    // Fake the API endpoint
    'api.businessonline.ge/api/accounts/*/GEL' => Http::response([
        'AccountNumber' => 'GE00TEST',
        'Currency' => 'GEL',
        'AvailableBalance' => 1000.00,
        'CurrentBalance' => 1000.00,
        'BlockedAmount' => 0.0,
    ]),
]);

$balance = app(BogClient::class)->bonline()->balance()->get('GE00TEST', 'GEL');
assert($balance->availableBalance === 1000.00); // ✅
```

---

## 📝 Changelog

See [CHANGELOG.md](CHANGELOG.md) for release history.

## 📄 License

MIT. See [LICENSE.md](LICENSE.md).

---

<p align="center">
  Made with ❤️ for the 🇬🇪 Georgian developer community
</p>
