<p align="center">
  <img src="https://upload.wikimedia.org/wikipedia/en/thumb/4/4c/Bank_of_Georgia_logo.png/250px-Bank_of_Georgia_logo.png" alt="Bank of Georgia" width="250">
</p>

# Laravel BOG SDK

A Laravel SDK for **Bank of Georgia**'s Payments and Business Online APIs, with typed DTOs, OAuth2 tokens fetched and cached for you, and a PHPUnit test suite.

[![CI](https://github.com/GiorgiGrdzelidze/laravel-bog-sdk/actions/workflows/ci.yml/badge.svg)](https://github.com/GiorgiGrdzelidze/laravel-bog-sdk/actions)
[![PHP Version](https://img.shields.io/badge/php-%3E%3D8.3-blue)](composer.json)
[![License](https://img.shields.io/github/license/GiorgiGrdzelidze/laravel-bog-sdk)](LICENSE.md)

Coming from 1.x? Read [UPGRADING.md](UPGRADING.md) first: 2.0 removes three products and changes how an order is requested.

---

## What it covers

Written from [Bank of Georgia's API documentation](https://api.bog.ge/docs).

| API | What the SDK does | Checked against |
|-----|-------------------|-----------------|
| **Payments** | Order request, payment details, refund, pre-authorization approve and reject, saved cards (save, pay, charge automatically, delete), split payments, installment and campaign settings, Google Pay and Apple Pay from your own page, callback signatures | The bank's documentation, and its sandbox on 2026-12-18 for the calls listed under [Sandbox](#sandbox-payments) |
| **Business Online** | Balance, statement with paging, today's activities, statement summary, currency rates; several companies, each with its own login | Balance, statement and today's activities were checked against the live bank for 1.1.0 and are unchanged. The four calls added or re-addressed in 2.0 were each run once against the live bank on 2026-12-18 |

### What it does not cover

- **Payments add-ons**: top-ups and payouts (`/funds-transfer/*`).
- **Link Payment.**
- **Business Online** documents, transfers, document signing, file upload and deposits. The SDK reads; it moves no money.
- **A split on pre-authorization approval.** The bank's split page mentions one; its approval page lists no such field, so `confirm()` sends the amount and the description only.
- **Payment Gateway (Billing)**: there the bank calls your server, so there is nothing for an SDK to call.

### Still in the package, not matching the bank's documentation

`Bog::bogId()` (BOG-ID) and `Bog::openBanking()->identity()` (Open Banking identity) are kept from 1.x unchanged in 2.0. They do **not** match the bank's current documentation: the bank's BOG-ID uses another realm and returns customer data from another address, and its identity assurance is an OpenID Connect redirect flow with mutual TLS, not the call this package makes. Both are marked `@deprecated` in the code. See [BOG-ID and Open Banking](#bog-id-and-open-banking).

---

## Requirements

- PHP 8.3+
- Laravel 12.x or 13.x

## Installation

```bash
composer require giorgigrdzelidze/laravel-bog-sdk
```

The service provider is auto-discovered. To publish the config file:

```bash
php artisan bog-sdk:install
```

The command publishes `config/bog-sdk.php` (`--force` overwrites one published before) and, when you typed it at a
terminal, asks whether you would like to star the repository on GitHub (default no); a yes prints the address and
opens it in your browser. It asks nothing with `--no-interaction` or `--no-star`, when called from code, or when stdin
or stdout is not a terminal, as in a deploy, a CI run or output sent to a log. If you put it in a Composer script, add
`--no-star`. `php artisan vendor:publish --tag=bog-sdk-config` publishes the file alone.

The public keys Bank of Georgia signs its Payments callbacks with ship with the SDK, the live one and the sandbox one; nothing has to be published. To check callbacks against a key file of your own, set `BOG_PAYMENTS_CALLBACK_KEY_PATH`.

## Configuration

Add to your `.env` what you use. This is every variable `config/bog-sdk.php` reads:

```dotenv
# Payments
BOG_PAYMENTS_CLIENT_ID=your-client-id
BOG_PAYMENTS_CLIENT_SECRET=your-client-secret
BOG_PAYMENTS_ENV=live                    # 'live' (default) or 'sandbox'
BOG_PAYMENTS_BASE_URL=                   # optional: overrides the host BOG_PAYMENTS_ENV picks
BOG_PAYMENTS_TOKEN_URL=                  # optional: the same for the token address
BOG_PAYMENTS_CALLBACK_KEY_PATH=          # optional: a callback key file of your own
BOG_APPLE_PAY_DOMAIN_ASSOCIATION_PATH=   # optional: a local copy of the Apple Pay domain association file

# Business Online
BOG_BONLINE_CLIENT_ID=your-client-id
BOG_BONLINE_CLIENT_SECRET=your-client-secret
BOG_BONLINE_ACCOUNTS=GE00BG0000000000000001,GE00BG0000000000000002
BOG_BONLINE_DEFAULT_ACCOUNT=GE00BG0000000000000001
BOG_BONLINE_DEFAULT_CURRENCY=GEL
BOG_BONLINE_CURRENCIES=GEL,USD,EUR
BOG_BONLINE_BASE_URL=                    # optional, default https://api.businessonline.ge/api
BOG_BONLINE_TOKEN_URL=                   # optional
BOG_BONLINE_CONNECTIONS=                 # optional: further companies, see "Several companies"

# HTTP and the token cache (the values shown are the defaults)
BOG_HTTP_TIMEOUT=15
BOG_HTTP_RETRY_TIMES=2
BOG_HTTP_RETRY_SLEEP_MS=250
BOG_TOKEN_CACHE_STORE=                   # empty = the default cache store
BOG_TOKEN_CACHE_PREFIX=bog-sdk:token:
BOG_TOKEN_CACHE_SAFETY_TTL=60            # seconds before a token's expiry at which it is fetched again

# BOG-ID and Open Banking (kept from 1.x, see the note above)
BOG_ID_ISSUER=https://account.bog.ge/auth/realms/bog
BOG_ID_CLIENT_ID=
BOG_ID_CLIENT_SECRET=
BOG_ID_REDIRECT_URI=                     # not read by the SDK: pass it to redirectUrl() and exchangeCode()
BOG_OB_BASE_URL=https://api.bog.ge
BOG_OB_TOKEN_URL=https://oauth2.bog.ge/auth/realms/bog/protocol/openid-connect/token
BOG_OB_CLIENT_ID=
BOG_OB_CLIENT_SECRET=
```

`BOG_HTTP_RETRY_TIMES` applies to reads (GET) that got no answer at all. A POST, PUT, PATCH or DELETE is never sent again by itself, and neither is a request the bank answered with an error. The one exception: any request answered 401 is sent once more with a new token.

The config file has six blocks: `http`, `token_cache`, `bonline` (with `connections`), `payments`, `bog_id` and `open_banking`.

### Sandbox (Payments)

The bank's Payments sandbox has its own hosts, its own credentials and its own callback key. Set `BOG_PAYMENTS_ENV=sandbox` and the SDK targets the `*-sandbox.bog.ge` hosts and checks callbacks against the sandbox key:

```dotenv
BOG_PAYMENTS_ENV=sandbox
BOG_PAYMENTS_CLIENT_ID=your-sandbox-client-id
BOG_PAYMENTS_CLIENT_SECRET=your-sandbox-client-secret
```

| | Sandbox (`BOG_PAYMENTS_ENV=sandbox`) | Production (default) |
|---|---|---|
| Token | `oauth2-sandbox.bog.ge` | `oauth2.bog.ge` |
| API | `api-sandbox.bog.ge` | `api.bog.ge` |
| Payment page | `payment-sandbox.bog.ge` | `payment.bog.ge` |

The payment page's address comes back from the bank in the order's `redirect` link, so you never configure it.

What the bank's documentation says about the sandbox:

- **Only card payments are available in it.** Other payment methods are not.
- Test cards, from the bank's [test cards page](https://api.bog.ge/docs/en/sandbox/payments/test-cards) as it stood on 2026-12-18; any expiry date and CVV work with them, and they work in the sandbox only:

  | Visa | Mastercard | Amex | What the bank says happens |
  |---|---|---|---|
  | `4000 0000 0000 0001` | `5300 0000 0000 0001` | `3700 0000 0000 0001` | Every operation succeeds: payment, refund, pre-authorization, automatic and recurring payments. |
  | `4000 0000 0000 0002` | `5300 0000 0000 0002` | `3700 0000 0000 0002` | The payment is declined for insufficient funds. |
  | `4000 0000 0000 0003` | `5300 0000 0000 0003` | `3700 0000 0000 0003` | The payment succeeds and the card is saved; the refund, the pre-authorization and later payments by the saved card are rejected. |
- Sandbox credentials and tokens work in the sandbox only.

What the sandbox answered on 2026-12-18, through this SDK:

- The token came with `expires_in` 300.
- An order request was answered **201** with `id` and the `details` and `redirect` links; with only `callback_url` and `purchase_units` in it, the order's details showed `capture` `automatic` and an expiry 15 minutes after its creation.
- A second order request with the same `Idempotency-Key` was answered 201 with **the same order**.
- Both save-card calls (`PUT .../cards`, `PUT .../subscriptions`) were answered **202** with a small JSON body; a second one for the same order was answered 400, "Card save request already received".
- Every refusal by the API itself was a JSON body of one key, **`{"message": "..."}`**: 400 "Order can not be refunded" for an unpaid order, 400 "Invalid order_id" for an unknown one, 404 for a saved-card call on an order with no saved card, 400 "Unable to configure payment method: bog_loan" for an installment order. The text is in `$e->bogMessage`.
- The bank's firewall, before the API, answered **403 with an HTML page** to an order request whose `callback_url` was on `webhook.site`; other hosts passed. Such an answer is a `BogHttpException` with status 403 and no `bogMessage`.

What orders paid with the test cards showed there the same day:

- A paid order is `completed`, with `code` `"100"`; one with manual capture is `blocked` until it is approved or rejected, and it too carried `"100"`, not the `200` the bank lists for a successful pre-authorization.
- `refund()`, `confirm()` and `cancel()` were answered **202** with `key` `request_received`, a message and an `action_id`; the order's details showed the outcome at once, as a status and an entry in `actions`: `refunded_partially` then `refunded`, `partial_completed` after approving a part, and **`refunded`** after `cancel()`.
- A second refund request with the same `Idempotency-Key` came back with the same `action_id`, and the money was refunded once.
- A declined payment left the order `rejected`, with the response code in `code` and its wording in both `code_description` and `reject_reason`.
- A card was saved on each of the four orders a save-card call was made for, and the order's details then showed `saved_card_type`. On the one order that had `save_card` `recurrent` in its request and no such call, the card was **not** saved, and paying by that order afterwards was answered 404. `subscription` in the request, and the field together with a call, were not tried. The payment page asked the customer nothing about saving on any of them.
- An order made by `createWithSavedCard()` stayed `created` until the customer opened the payment page, and was paid there without typing a card. `chargeAutomatically()` was answered 201 and the new order was paid at once. The paid ones carry the parent's id in `payment_detail.parent_order_id`, and so does an automatic charge the bank refused; an order still `created` does not.
- By the test card `4000 0000 0000 0003`, `chargeAutomatically()` was **still answered 201**: the refusal showed in the new order's details, `rejected` with code `108`. A refund of that card's payment was answered 202 and then stood in `actions` as `rejected`, code `179`.
- After `deleteCard()` (202), paying or charging by that order, or deleting again, was answered 404.
- Seven callbacks were received, for five orders: a payment, a declined payment, a blocked amount, a refund of a part, an approval of a part, a payment that saved a card, and the order an automatic charge made. Each was signed, and `verifyCallback()` accepted every one with the sandbox key the SDK ships and refused a body changed by one byte. Callbacks for a refused automatic charge, a full refund, a refused refund and `cancel()` were not received: those orders had no address that could be reached.

---

## Quick start

Use the `Bog` facade or resolve `BogClient` from the container:

```php
use GiorgiGrdzelidze\BogSdk\Facades\Bog;
// or
use GiorgiGrdzelidze\BogSdk\BogClient;

$client = app(BogClient::class);
```

---

## Payments

### Create an order

Only the callback address, the total and the basket are required. Everything else is left out of the request unless you give it, and the bank's own defaults apply.

```php
use GiorgiGrdzelidze\BogSdk\Payments\Dto\BasketItemDto;
use GiorgiGrdzelidze\BogSdk\Payments\Dto\CreateOrderRequestDto;

$order = Bog::payments()->orders()->create(new CreateOrderRequestDto(
    callbackUrl: 'https://your-app.com/bog/callback', // must be https
    totalAmount: 49.99,
    basket: [
        new BasketItemDto('SKU-001', 'Product name', quantity: 1, unitPrice: 49.99),
    ],
));

$order->id;          // the bank's order id
$order->redirectUrl; // send the customer here
$order->detailsUrl;  // the address of the order's payment details
```

With the optional fields:

```php
use GiorgiGrdzelidze\BogSdk\Payments\Dto\BuyerDto;
use GiorgiGrdzelidze\BogSdk\Payments\Enums\CaptureMethod;
use GiorgiGrdzelidze\BogSdk\Payments\Enums\PaymentMethod;

$request = new CreateOrderRequestDto(
    callbackUrl: 'https://your-app.com/bog/callback',
    totalAmount: 55.00,                     // what the customer pays
    basket: [
        new BasketItemDto('SKU-001', 'Product name', quantity: 1, unitPrice: 60.00),
    ],
    externalOrderId: 'ORDER-001',           // your own id
    currency: 'GEL',                        // or CurrencyCode::GEL; the bank's default is GEL
    successUrl: 'https://your-app.com/success',
    failUrl: 'https://your-app.com/fail',
    paymentMethods: [PaymentMethod::CARD],  // or ['card']
    ttl: 30,                                // minutes the order can be paid for, 2 to 1440
    buyer: new BuyerDto('Test Buyer', 'buyer@example.com', '+995599000000'),
    capture: CaptureMethod::AUTOMATIC,      // or 'automatic'; 'manual' is a pre-authorization
    deliveryAmount: 5.00,                   // purchase_units.delivery.amount
    totalDiscountAmount: 10.00,             // purchase_units.total_discount_amount
);
```

**`paymentMethods` has no default.** Left empty, no `payment_method` is sent and the bank offers the customer every method the business has activated. Every method you do name must be activated for the business.

**`ttl` and `capture` are sent only when given.** The bank documents 15 minutes as the default lifetime.

A request is checked when it is **built**, not when it is sent: `new CreateOrderRequestDto(...)` and `new BasketItemDto(...)` throw `BogPaymentValidationException` for a callback address that is not https, an empty basket, a ttl outside 2 to 1440, a capture other than `automatic` or `manual`, an empty product id or a quantity below 1. Put the construction inside your `try`. Payment method names and currencies are not checked and are sent as given.

A basket item has more optional fields: `unitDiscountPrice`, `vat`, `vatPercent`, `totalPrice`, `image`, `packageCode`, `tin`, `pinfl`, `productDiscountId`. The quantity may be a fraction.

### Idempotency key, language and theme

Every call that changes something takes an optional `idempotencyKey` (UUID v4): `create()`, `createWithSavedCard()`, `refund()`, `cancel()`, `confirm()`, the saved-card calls and `applePay()->accept()`. The bank answers a request repeated with the same key as it answered the first, so it is safe to send again after a timeout:

```php
use Illuminate\Support\Str;

// make the key once, store it with your own record, and send the stored key on every attempt
$payment->idempotency_key ??= (string) Str::uuid();
$payment->save();

$order = Bog::payments()->orders()->create($request, idempotencyKey: $payment->idempotency_key, language: 'en', theme: 'dark');
```

A key made at the call site (`Str::uuid()` inside the call) protects nothing: a retried job would send a new key, and a partial refund would be made twice.

`language` is `ka` (the bank's default) or `en`; `theme` is `light` (the default) or `dark`. Both also take the `Language` and `Theme` enums; any other value throws `BogPaymentValidationException`. An empty string counts as not given.

### Get payment details

```php
$details = Bog::payments()->orders()->get($orderId);

$details->id;              // the bank's order id
$details->statusKey;       // "completed", "rejected", ...
$details->status();        // OrderStatus::COMPLETED, or null for a status the bank does not list
$details->externalOrderId; // "ORDER-001"
$details->requestAmount;   // 49.99, what the order asked for
$details->transferAmount;  // 49.99, what was processed; null for an order not paid yet
$details->refundAmount;    // what has been refunded so far
$details->currency;        // "GEL"
$details->paymentMethod;   // "card"
$details->payerIdentifier; // a masked card number for card and google_pay
$details->capture;         // "automatic" or "manual"

// why a payment was declined
$details->code;                               // "107"
$details->responseCode();                     // PaymentResponseCode::INSUFFICIENT_FUNDS, or null for a code the bank does not list
$details->responseCode()?->description('ka'); // the bank's own wording, 'en' or 'ka'
$details->rejectReason;                       // "expiration", "unknown" or the code's description

$details->transactionId;   // the bank's transaction id
$details->authCode;        // authorization code
$details->cardType;        // "visa", "mc", "amex"
$details->paymentOption;   // "direct_debit", "recurrent", "subscription"

// the whole answer, part by part
$details->client;          // ?OrderClientDto: id, brandKa, brandEn, url
$details->buyer;           // ?OrderBuyerDto: fullName, email, phoneNumber
$details->purchaseUnits;   // PurchaseUnitsDto: the amounts as the bank's strings, currencyCode, items (PurchaseItemDto[])
$details->paymentDetail;   // PaymentDetailDto: the above and cardExpiryDate, savedCardType, parentOrderId, the account tags
$details->redirectLinks;   // ?RedirectLinksDto: success, fail
$details->discount;        // ?OrderDiscountDto
$details->split;           // ?OrderSplitDto: splitStatus, currency, requestChannel
$details->actions;         // OrderActionDto[]: refunds and pre-authorization steps
$details->rawData;         // the answer as the bank sent it

foreach ($details->actions as $action) {
    $action->actionId;       // the action_id a refund or an approval was answered with
    $action->action;         // "refund", "partial_refund", "authorize", ...
    $action->status;         // "completed" or "rejected"
    $action->amount;         // "10.5", the bank's string
    $action->responseCode(); // ?ActionResponseCode, why a refund was rejected
}
```

Text values are the bank's own strings. Beside them, a method gives the enum case, or null for a value the bank does not list, and never throws: `status()`, `captureMethod()`, `language()`, `rejection()`, `responseCode()` on the order; `transferMethod()`, `option()`, `card()`, `savedCard()`, `responseCode()` on `paymentDetail`; `channel()`, `type()`, `status()`, `responseCode()` on an action.

### Refund

```php
// in full
$answer = Bog::payments()->orders()->refund($orderId);

// in part
$answer = Bog::payments()->orders()->refund($orderId, amount: 10.00, idempotencyKey: $refund->idempotency_key);

$answer->key;      // "request_received"
$answer->message;
$answer->actionId; // the refund's id: the same id is on the order's action
```

The answer says the bank has received the request. Whether the refund was made comes with the callback and in the order's `actions`. `$answer` is an `ActionReceivedDto`; it also reads as an array (`$answer['action_id']`, `foreach`, `count()`, `json_encode()`), and `$answer->toArray()` is the bank's answer.

### Pre-authorization

Create the order with `capture: 'manual'`: the amount is blocked on the card until you approve or reject it.

```php
// approve, in full or in part
Bog::payments()->orders()->confirm($orderId);
Bog::payments()->orders()->confirm($orderId, amount: 30.00, description: 'Shipped in part');

// reject: the blocked amount is released in full
Bog::payments()->orders()->cancel($orderId, description: 'Out of stock');
```

Both answer with an `ActionReceivedDto`, as a refund does. `cancel()` is for a pre-authorization only; it does not cancel an ordinary order.

### Saved cards

Saving a card takes the customer's consent and one successful payment. The bank documents two ways to ask for it, and on its sandbox only the second saved a card, so use the second until you have seen the first work for you. The first is a field of the order request:

```php
use GiorgiGrdzelidze\BogSdk\Payments\Enums\SaveCardType;

$order = Bog::payments()->orders()->create(new CreateOrderRequestDto(
    callbackUrl: 'https://your-app.com/bog/callback',
    totalAmount: 49.99,
    basket: [new BasketItemDto('SKU-001', 'Product name', 1, 49.99)],
    saveCard: SaveCardType::RECURRENT, // for payments the customer starts later
    // saveCard: SaveCardType::SUBSCRIPTION, // for charges without the customer
));
```

The second is a call of its own for each kind, made after the order request and before the customer is sent to the payment page:

```php
Bog::payments()->cardCharges()->saveCardForRecurring($order->id);
Bog::payments()->cardCharges()->saveCardForAutomatic($order->id);
```

Both return nothing; a refusal throws `BogHttpException`. The bank's documentation does not say how these calls relate to `save_card` in the order request. On the sandbox a call alone saved the card, and `save_card` `recurrent` alone, on the one order tried, did not; sending both for one order was not tried, and a second save-card call for an order is refused. Whether a card was saved shows only after the payment, as `saved_card_type` in the order's details. The card is saved only when the payment succeeds, under that order's id, the "parent order" of what follows.

**Pay by the saved card, the customer present.** An order request sent to the parent order; the customer goes to the payment page and confirms without typing the card:

```php
$order = Bog::payments()->orders()->createWithSavedCard($parentOrderId, new CreateOrderRequestDto(
    callbackUrl: 'https://your-app.com/bog/callback',
    totalAmount: 25.00,
    basket: [new BasketItemDto('SKU-002', 'Product name', 1, 25.00)],
));

$order->redirectUrl;
```

**Charge the saved card without the customer.** The amount, the currency and the basket are the parent order's; only the callback address and your own id can be given:

```php
$charge = Bog::payments()->cardCharges()->chargeAutomatically(
    $parentOrderId,
    callbackUrl: 'https://your-app.com/bog/callback',
    externalOrderId: 'SUB-2026-02',
    idempotencyKey: $subscription->idempotency_key,
);

$charge->id;         // the new order's id
$charge->detailsUrl; // there is no redirectUrl
```

**Delete the saved card:**

```php
Bog::payments()->cardCharges()->deleteCard($parentOrderId);
```

When the bank refuses a saved card outright, both paying calls throw `BogPaymentDeclinedException`:

```php
use GiorgiGrdzelidze\BogSdk\Exceptions\BogPaymentDeclinedException;

try {
    $charge = Bog::payments()->cardCharges()->chargeAutomatically($parentOrderId);
} catch (BogPaymentDeclinedException $e) {
    $e->responseCode;                // PaymentResponseCode::CARD_EXPIRED
    $e->responseCode->description(); // "Payment declined because the card has expired"
    $e->bogMessage;                  // the bank's own words
}
```

The bank documents this for an expired card: a 400 whose message is the wording of response code 105. The SDK raises the exception for a 400 whose message is, word for word, the wording of any of the bank's decline codes, in English or Georgian; every other failure is a plain `BogHttpException`. The sandbox has not answered a charge this way yet.

No exception does not mean the money was taken. On the sandbox the one charge the bank refused was still answered 201, and the new order turned `rejected`, with the response code in its details. Read the outcome there; the bank documents a callback for it too, which the sandbox run did not receive:

```php
$details = Bog::payments()->orders()->get($charge->id);

$details->status();       // e.g. OrderStatus::REJECTED
$details->responseCode(); // e.g. PaymentResponseCode::AUTHENTICATION_DECLINED
```

### Split payments

A split is part of the order request: up to 10 parts, each an IBAN with either an amount or a percent.

```php
use GiorgiGrdzelidze\BogSdk\Payments\Dto\OrderConfigDto;
use GiorgiGrdzelidze\BogSdk\Payments\Dto\SplitPaymentDto;

$request = new CreateOrderRequestDto(
    callbackUrl: 'https://your-app.com/bog/callback',
    totalAmount: 100.00,
    basket: [new BasketItemDto('SKU-001', 'Product name', 1, 100.00)],
    config: new OrderConfigDto(splitPayments: [
        new SplitPaymentDto('GE00BG0000000000000001', amount: 30.00, description: 'Partner share'),
        new SplitPaymentDto('GE00BG0000000000000002', percent: 10),
    ]),
);
```

The SDK checks the number of parts, that each part has exactly one of amount and percent, and that a percent is 1 to 100. It does not add the parts up. By the bank's documentation a split works in GEL only and for `card`, `google_pay`, `apple_pay`, `bog_loyalty` and `bog_p2p`; the function must be activated for the shop; and a refund does not reverse a split. The split's state is in `$details->split`.

### Installments, campaigns, the POS terminal

The rest of the order's `config` is on the same object. Only what you give is sent.

```php
use GiorgiGrdzelidze\BogSdk\Payments\Enums\CampaignCard;
use GiorgiGrdzelidze\BogSdk\Payments\Enums\CampaignType;

// an order paid only by installment (or only by 'bnpl'): the discount code and the month the bank's calculator returned
new OrderConfigDto(loanType: $discountCode, loanMonth: 6);

// a discount tied to a card type
new OrderConfigDto(campaignCard: CampaignCard::VISA, campaignType: CampaignType::CLIENT_DISCOUNT);

// which of your e-commerce POS terminals takes the payment
new OrderConfigDto(accountTag: 'category1');

// anything the SDK has no name for yet, as the bank names it
new OrderConfigDto(extra: ['something_new' => ['enabled' => true]]);
```

`config` also takes a plain array, sent as it is. The bank's installment calculator is not part of this package.

### Google Pay from your own page

The token the Google Pay SDK gave goes in the order request, unchanged:

```php
$order = Bog::payments()->orders()->create(new CreateOrderRequestDto(
    callbackUrl: 'https://your-app.com/bog/callback',
    totalAmount: 49.99,
    basket: [new BasketItemDto('SKU-001', 'Product name', 1, 49.99)],
    paymentMethods: [PaymentMethod::GOOGLE_PAY],
    config: new OrderConfigDto(googlePayToken: $tokenFromGooglePay, googlePayExternal: true),
));

$order->status;       // the order's status
$order->orderDetails; // ?OrderDetailsDto, when the payment ended without 3DS
$order->redirectUrl;  // the 3DS page, when 3DS is needed
```

### Apple Pay from your own page

Create the order for Apple Pay, then hand the bank the token the Apple Pay SDK gave:

```php
use GiorgiGrdzelidze\BogSdk\Payments\Enums\ApplicationType;

$order = Bog::payments()->orders()->create(new CreateOrderRequestDto(
    callbackUrl: 'https://your-app.com/bog/callback',
    totalAmount: 49.99,
    basket: [new BasketItemDto('SKU-001', 'Product name', 1, 49.99)],
    paymentMethods: [PaymentMethod::APPLE_PAY],
    config: new OrderConfigDto(applePayExternal: true),
    applicationType: ApplicationType::WEB, // or ApplicationType::MOBILE
));

$order->applePayResult; // what Apple returned when the payment was started, when the bank sent it as an object
$order->acceptUrl;      // the address accept() posts to

$payment = Bog::payments()->applePay()->accept($order->id, $applePayToken);

$payment->status;       // "completed" in the bank's sample
$payment->orderDetails; // ?OrderDetailsDto
```

Google Pay and Apple Pay are not available in the bank's sandbox, so neither flow has been run against the bank. Your domain must be verified for Apple Pay first: see [Apple Pay domain verification](#apple-pay-domain-verification).

### Verify a callback

The bank reports every outcome with a POST to your callback address, signed in the `Callback-Signature` header, and expects HTTP 200 back. Verify the raw body before anything else reads it:

```php
use GiorgiGrdzelidze\BogSdk\Exceptions\BogInvalidSignatureException;

try {
    $callback = Bog::payments()->verifyCallback(
        rawBody: $request->getContent(),
        signatureHeader: (string) $request->header('Callback-Signature'),
    );
} catch (BogInvalidSignatureException $e) {
    abort(400);
}

$callback->id;               // the order's id, '' when the callback names none
$callback->event;            // "order_payment"
$callback->zonedRequestTime; // when the bank sent it
$callback->order;            // OrderDetailsDto: the same fields as the payment details
$callback->order->statusKey;
$callback->order->externalOrderId;
$callback->order->transferAmount;
$callback->order->responseCode();
$callback->rawData;          // the whole callback, the order under 'body'
```

The order is read from the callback's `body` alone. A correctly signed body that is not a JSON object throws `BogInvalidSignatureException` too.

The signature is checked against the bank's public key shipped with the SDK. The bank's two environments sign with different keys: the SDK takes the sandbox key when the host of the Payments API in use contains `sandbox` (as `BOG_PAYMENTS_ENV=sandbox` sets it; a host pinned with `BOG_PAYMENTS_BASE_URL` decides the same way), the live key otherwise. `BOG_PAYMENTS_CALLBACK_KEY_PATH` points to a key file of your own instead.

### Enums

```php
use GiorgiGrdzelidze\BogSdk\Payments\Enums\ActionResponseCode;
use GiorgiGrdzelidze\BogSdk\Payments\Enums\OrderStatus;
use GiorgiGrdzelidze\BogSdk\Payments\Enums\PaymentMethod;
use GiorgiGrdzelidze\BogSdk\Payments\Enums\PaymentResponseCode;
use GiorgiGrdzelidze\BogSdk\Support\CurrencyCode;

// the response codes carry the bank's own wording, in English and Georgian
PaymentResponseCode::INSUFFICIENT_FUNDS->value;             // 107
PaymentResponseCode::INSUFFICIENT_FUNDS->description();     // "Payment declined due to insufficient funds in the account"
PaymentResponseCode::INSUFFICIENT_FUNDS->description('ka'); // "გადახდა უარყოფილია ანგარიშზე არასაკმარისი თანხის გამო"
PaymentResponseCode::from(100)->isSuccessful();             // true (100 payment, 200 pre-authorization)

ActionResponseCode::from(162)->description(); // a refund's outcome: "The card issuing bank declined the refund."

// the bank sends codes as strings: fromCode() takes a string of digits or an integer, and gives null for anything else
PaymentResponseCode::fromCode($details->code);
ActionResponseCode::fromCode($details->actions[0]->code ?? null);

// the code whose wording, English or Georgian, is exactly this text
PaymentResponseCode::fromDescription('Payment declined because the card has expired'); // PaymentResponseCode::CARD_EXPIRED

OrderStatus::COMPLETED->value; // "completed"
PaymentMethod::CARD->value;    // "card"
CurrencyCode::GEL->value;      // "GEL"
```

Also under `Payments\Enums`: `ActionStatus`, `ActionType`, `ApplicationType`, `CampaignCard`, `CampaignType`, `CaptureMethod`, `CardType`, `Language`, `PaymentOption`, `RejectReason`, `RequestChannel`, `SaveCardType`, `SplitStatus`, `Theme`.

---

## Business Online

Balance, statement, paging and today's activities were checked against the live bank for 1.1.0; they are asked for and read in 2.0 as they were. The SDK asks for the v2 statement and today's activities at `statement/v2/...` and `documents/v2/todayactivities/...`. Answers are read whether their keys are in PascalCase, as the live API sends them on these routes, or in camelCase, as the `api/v2` routes send them.

### Rate limits

The bank limits each application (client):

| Method | Limit |
|---|---|
| Every method | 5 requests a second |
| Currency rates | 60 a minute for each method |
| Today's activities | 10,000 a day for an account and currency (the bank's page for the older `api/documents/todayactivities` says 800) |
| Statement summary by period | 1 a minute for an account and currency |
| **Statement by period** | **1 a minute for an account and currency** |

Over a limit the bank answers 429 with a `Retry-After` header. You get a `BogHttpException` with `$e->status === 429` and the seconds to wait in `$e->retryAfter`. The SDK does not wait or try again by itself.

```php
use GiorgiGrdzelidze\BogSdk\Exceptions\BogHttpException;

try {
    $page = Bog::bonline()->statement()->forPeriod($from, $to, 'GEL', $iban);
} catch (BogHttpException $e) {
    if ($e->status === 429) {
        $wait = $e->retryAfter ?? 60; // ask again after this many seconds
    }
}
```

### Account balance

```php
$balance = Bog::bonline()->balance()->get('GE00BG0000000000000001', 'GEL');

$balance->accountNumber;    // "GE00BG0000000000000001" (from the request)
$balance->currency;         // "GEL"
$balance->availableBalance; // 5432.10
$balance->currentBalance;   // 5500.00
$balance->blockedAmount;    // 67.90 (current − available)
$balance->accountKey;       // 12345678901
$balance->statementBalance; // null unless requested

// ask Business Online to also fill StatementBalance
$balance = Bog::bonline()->balance()->get('GE00BG0000000000000001', 'GEL', initStatementBalance: true);
```

### Statement

```php
// the first page (at most 1000 records)
$page = Bog::bonline()->statement()->forPeriod(
    from: new DateTimeImmutable('2026-01-01'),
    to: new DateTimeImmutable('2026-01-31'),
    currency: 'GEL',
    accountNumber: 'GE00BG0000000000000001',
);

$page->id;         // statement id, for paging
$page->count;      // records on this page (at most 1000)
$page->totalCount; // records across all pages
$page->records;    // TransactionDto[]

// every page, one record at a time (a generator): follows TotalCount across pages
foreach (Bog::bonline()->statement()->stream(
    from: new DateTimeImmutable('2026-01-01'),
    to: new DateTimeImmutable('2026-03-31'),
    currency: 'GEL',
    accountNumber: 'GE00BG0000000000000001',
) as $transaction) {
    echo $transaction->entryDate.' '.$transaction->entryAmount;
    echo $transaction->senderName().' → '.$transaction->beneficiaryName();
    echo $transaction->documentNomination;
}
```

Each `forPeriod()` and each `stream()` makes one statement-by-period request, the one the bank allows once a minute for an account and currency.

Further pages by hand; they must be fetched in order, without skipping:

```php
// TransactionDto[]
$records = Bog::bonline()->statement()->page(
    accountNumber: 'GE00BG0000000000000001',
    currency: 'GEL',
    statementId: (int) $page->id,
    pageNumber: 2,
);
```

A statement that can include revaluation records and today's operations. Run once against the live bank on 2026-12-18; a `take` of 2 came back with every record of the period:

```php
$page = Bog::bonline()->statement()->withRevaluation(
    from: new DateTimeImmutable('2026-01-01'),
    to: new DateTimeImmutable('2026-01-31'),
    currency: 'GEL',
    accountNumber: 'GE00BG0000000000000001',
    includeToday: true,
    orderByDate: true,
    take: 500,          // documented as a limit on the number of records; the live bank returned them all
    revaluation: true,
);
```

### Statement summary

```php
// by statement id
$summary = Bog::bonline()->summary()->get('GE00BG0000000000000001', 'GEL', (int) $page->id);

$summary->globalSummary->creditSum;
$summary->globalSummary->debitSum;
$summary->globalSummary->inAmount;  // the bank's "income amount"
$summary->globalSummary->outAmount; // the bank's "outcome amount"

foreach ($summary->dailySummaries as $day) {
    $day->date;
    $day->balance;
    $day->creditSum;
    $day->debitSum;
    $day->entryCount;
}

$summary->toArray(); // ['GlobalSummary' => [...], 'DailySummaries' => [...]], the bank's shape
```

A number or a date the answer does not hold is null.

By date range, without a statement id. Run once against the live bank on 2026-12-18 (`GET api/v2/statement/summary/{account}/{currency}/{start}/{end}`); limited to one request a minute for an account and currency:

```php
$summary = Bog::bonline()->summary()->forPeriod('GE00BG0000000000000001', 'GEL', '2026-01-01', '2026-01-31');
```

### Today's activities

Movements of the current day. The feed has its own field names, so it returns `TodayActivityDto`:

```php
$activities = Bog::bonline()->todayActivities()->get('GE00BG0000000000000001', 'GEL');

foreach ($activities as $activity) {
    echo $activity->credit.' / '.$activity->debit.' '.$activity->nomination;
    $activity->postDate;       // "2026-10-16T00:00:00"
    $activity->entryType;      // "TRN", "PMD", ...
    $activity->entryCommentEn; // the entry's comment in English
    $activity->beneficiary;    // ['Name' => ..., 'AccountNumber' => ...]
    $activity->isCredit();
}
```

### POS card payments

Card payments taken on your BOG terminals arrive as one credit each, described only in the narrative
(`გადახდა - თარიღი: … თანხა:GEL … საკომისიო: … ტერმინალის ID: …`). The SDK parses it, on statement transactions and on today's activities alike:

```php
use GiorgiGrdzelidze\BogSdk\Bonline\Dto\CardPaymentDto;

foreach (Bog::bonline()->todayActivities()->get($iban, 'GEL') as $activity) {
    if ($payment = $activity->cardPayment()) {
        $payment->purchasedAt; // DateTimeImmutable 2026-02-02 11:20:00
        $payment->amount;      // 50.00, what the customer paid
        $payment->commission;  // 0.75
        $payment->netAmount(); // 49.25, what was credited
        $payment->terminalId;  // "POS0TEST"
        $payment->card;        // "VISA, 400000***0000"
        $payment->address;     // "სატესტო ქ. 1"
    }
}

// statement rows too (older statements keep the text in EntryComment)
$payment = $transaction->cardPayment(); // ?CardPaymentDto

// or parse any narrative directly
CardPaymentDto::fromText($text); // null for transfers, cash deposits, your own card spending, ...
```

### Currency rates

```php
// the bank's commercial rate of a currency against the lari
$rate = Bog::bonline()->currencyRates()->commercial('USD');
echo "{$rate->currency}: buy {$rate->buy}, sell {$rate->sell}";

// several at once: a convenience of the SDK, one request for each currency (USD, EUR, GBP by default)
$rates = Bog::bonline()->currencyRates()->list();
$rates = Bog::bonline()->currencyRates()->list(['USD', 'EUR']);

// commercial cross rate between two currencies (float)
$crossRate = Bog::bonline()->currencyRates()->crossRate('USD', 'EUR');

// the National Bank's official rate (float), and its history (the bank's answer as an array)
$nbgRate = Bog::bonline()->currencyRates()->nbg('USD');
$history = Bog::bonline()->currencyRates()->nbgHistory('USD', '2026-01-01', '2026-01-31');
```

Two more, each run once against the live bank on 2026-12-18:

```php
// every rate of a currency in one request
$rates = Bog::bonline()->currencyRates()->details('USD'); // RateDetailsDto
$rates->nbgRate;
$rates->standardBuyRate;
$rates->standardSellRate;
$rates->digitalBuyRate;
$rates->digitalSellRate;

// the digital-channel cross rate, with the currency it is expressed against
$cross = Bog::bonline()->currencyRates()->crossRateV2('USD', 'EUR'); // CrossRateDto
$cross->rate;    // ?float
$cross->baseCcy; // ?string
```

### Requisites and INN check

`requisites()->get()` and `accounts()->checkInn()` are **not in the bank's documentation**: neither the request nor the answer can be checked against it. They are kept as they were and return the bank's answer as an array.

```php
$requisites = Bog::bonline()->requisites()->get('GE00BG0000000000000001', 'GEL');
$result = Bog::bonline()->accounts()->checkInn('123456789');
```

### Multiple accounts and currencies

Lists of accounts and currencies can be kept in the environment:

```dotenv
BOG_BONLINE_ACCOUNTS=GE00BG0000000000000001,GE00BG0000000000000002
BOG_BONLINE_DEFAULT_ACCOUNT=GE00BG0000000000000001
BOG_BONLINE_CURRENCIES=GEL,USD,EUR
BOG_BONLINE_DEFAULT_CURRENCY=GEL
```

```php
$accounts = config('bog-sdk.bonline.accounts');
// ['GE00BG0000000000000001', 'GE00BG0000000000000002']

$currencies = config('bog-sdk.bonline.currencies');
// ['GEL', 'USD', 'EUR']

foreach ($accounts as $iban) {
    foreach ($currencies as $currency) {
        $balance = Bog::bonline()->balance()->get($iban, $currency);
        echo "{$iban}: {$balance->availableBalance} {$currency}";
    }
}
```

- The SDK itself never falls back to these settings: every call takes its account and currency, and no command of
  the SDK reads them. They are there for your own code, as in the loop above.
- `Bog::bonline()->connection()` gives the same lists trimmed and without repeats (currencies upper-cased), with
  `defaultAccount` and `defaultCurrency` (`GEL` unless `BOG_BONLINE_DEFAULT_CURRENCY` says otherwise).

### Several companies (connections)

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
settings are read from `BOG_BONLINE_{NAME}_...` with the name upper-cased. `CLIENT_ID`, `CLIENT_SECRET`, `ACCOUNTS`,
`DEFAULT_ACCOUNT` and `CURRENCIES` are the connection's own and are never taken from the default connection: a
company is not read with another company's login, nor asked for another company's accounts or currencies.
`DEFAULT_CURRENCY`, `BASE_URL` and `TOKEN_URL` may be left out to use the default connection's.

The configuration is read once per process, when the client is first made; a connection added or changed at runtime
with `config()` is seen by the next process, as with every other setting of the SDK.

```php
// the default connection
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
(`bog-sdk:token:bonline@second_company:` followed by a digest of the login, so a name pointed at another login never reuses the old token); the default connection's key is `bog-sdk:token:bonline`.
An expired token of one connection is fetched again for that connection alone.

Connections may also be written out in a published config file, under `bonline.connections`. A config file
published before 1.4 has no such key, and the connections named in the environment are still read:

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

---

## Error handling

The SDK's own exceptions all extend `BogSdkException`. A request that gets no answer at all (a timeout, DNS, a
refused connection) arrives as Laravel's `Illuminate\Http\Client\ConnectionException`, which Open Banking's
`assure()` alone wraps in `BogOpenBankingException`.

```php
use GiorgiGrdzelidze\BogSdk\Exceptions\BogAuthenticationException;
use GiorgiGrdzelidze\BogSdk\Exceptions\BogHttpException;
use GiorgiGrdzelidze\BogSdk\Exceptions\BogPaymentValidationException;
use GiorgiGrdzelidze\BogSdk\Exceptions\BogSdkException;

try {
    $request = new CreateOrderRequestDto(/* ... */); // checked here, so it belongs inside the try
    $order = Bog::payments()->orders()->create($request);
} catch (BogPaymentValidationException $e) {
    // the request breaks a limit the bank documents; nothing was sent
} catch (BogAuthenticationException $e) {
    // the token could not be fetched: wrong credentials, or the token address did not answer with one
} catch (BogHttpException $e) {
    $e->status;        // HTTP status code
    $e->bogMessage;    // the bank's own words: the "message" of its JSON error body, or null
    $e->retryAfter;    // seconds to wait, from the Retry-After header of a 429, or null
    $e->correlationId; // the x-correlationid header: the bank's id of the request, to quote to its support
    $e->body;          // the raw response body
    $e->url;           // the address asked
    $e->bogErrorCode;  // error.code or ResultCode of the body, when it has one
} catch (\Illuminate\Http\Client\ConnectionException $e) {
    // no answer from the bank: timeout, DNS, refused connection
} catch (BogSdkException $e) {
    // any other error of the SDK
}
```

Payments refuses a request with a JSON body of one key, `{"message": "..."}`; that text is `$e->bogMessage`. An answer that is not the API's own, such as the 403 HTML page of the bank's firewall, leaves it null. `$e->retryAfter` is the header's count of seconds, or the seconds until the date when the header holds an HTTP date; any other value gives null. Business Online returns `x-correlationid` on each request and recommends keeping it for its support.

### Exception hierarchy

```
BogSdkException (abstract)
├── BogAuthenticationException       token could not be fetched
├── BogConfigurationException        missing or invalid config: callback key file, connection name, token domain
├── BogHttpException                 the bank answered with an error (4xx, 5xx)
│   └── BogPaymentDeclinedException  a saved-card payment the bank refused outright; carries $responseCode
├── BogPaymentValidationException    a payment request outside the bank's documented limits; thrown before anything is sent
├── BogInvalidSignatureException     a callback's signature does not verify, or its body is not a JSON object
├── BogBonlineException              part of the hierarchy, not thrown by the SDK at present
├── BogIdException                   BOG-ID errors
└── BogOpenBankingException          Open Banking errors
```

`BogPaymentDeclinedException` is a `BogHttpException`: catch it first if you want to tell a decline from any other failed request. Business Online and Payments errors arrive as `BogHttpException`.

---

## Token management

The SDK fetches and caches an OAuth2 token for each API, and for each Business Online connection:

- **In the process**: a token is held only until it is due again: one fetched by the process until its cached lifetime
  runs out, one read from the shared cache for at most 30 seconds before the cache is asked again. A long-running
  worker does not keep a token past its expiry.
- **In the Laravel cache**: tokens are shared across requests through your cache store (`BOG_TOKEN_CACHE_STORE`).
- **Lifetime**: a token is cached for its `expires_in` less the safety margin (`BOG_TOKEN_CACHE_SAFETY_TTL`, 60
  seconds), never for under 30 seconds. An `expires_in` that is missing, not positive or above 86400 is not believed:
  the token is then taken to live 300 seconds. The bank describes `expires_in` as seconds, and the sample on its
  token pages is a timestamp in milliseconds.
- **On a 401** a new token is fetched and the request sent once more: Business Online, Payments and Open Banking.
  BOG-ID returns its own tokens to you and throws `BogIdException` on a 401.

---

## Apple Pay domain verification

To offer Apple Pay on your own page, place the domain association file on your site:

```bash
php artisan bog-sdk:publish-apple-domain-association
```

Bank of Georgia serves the file for its merchants at
`https://webstatic.bog.ge/apple-developer-merchantid-domain-association` and asks you to place it on your site
([the bank's Apple Pay guide](https://api.bog.ge/docs/en/payments/external-orders/external-applepay)). The command
downloads it and places it at `public/.well-known/apple-developer-merchantid-domain-association`; to use a local copy
instead, name it in `BOG_APPLE_PAY_DOMAIN_ASSOCIATION_PATH` (config key `bog-sdk.payments.apple_pay_domain_association_source`).
An empty answer, an HTML page or an error is never placed, and the command then exits 1. Then, as the bank asks, send
your domain and your API Public Key to ecommercemerchants@bog.ge.

---

## BOG-ID and Open Banking

Both clients are kept from 1.x **unchanged in 2.0** and are marked `@deprecated` in the code, because they do not match the bank's current documentation:

- **BOG-ID.** The bank's BOG-ID documentation, no longer published ([archived copy](https://web.archive.org/web/20260722234305/https://api.bog.ge/docs/en/bogid/userinfo)), uses the realm `bog-id` and returns customer data from `GET https://bogid.bog.ge/v1/customer-data`. This client uses the issuer you configure (by default the realm `bog`) and reads `/userinfo`.
- **Open Banking identity.** The bank documents no `/identity/v1/assurance` address; its identity assurance is an OpenID Connect redirect flow with mutual TLS ([docs](https://api.bog.ge/docs/en/obidentity/process)).

What they do, as they did in 1.x:

```php
use GiorgiGrdzelidze\BogSdk\BogId\Enums\BogIdClaim;

// 1. the address to send the user to
$url = Bog::bogId()->redirectUrl(
    scopes: [BogIdClaim::FPI->value, BogIdClaim::CI->value],
    redirectUri: 'https://your-app.com/auth/bog/callback',
    state: csrf_token(),
);

// 2. exchange the code for tokens, in the callback controller
$tokens = Bog::bogId()->exchangeCode($request->code, 'https://your-app.com/auth/bog/callback');
$tokens->accessToken;
$tokens->idToken;
$tokens->refreshToken;
$tokens->expiresIn;

// 3. the user's data
$user = Bog::bogId()->userinfo($tokens->accessToken);
$user->sub;
$user->name;
$user->email;
$user->phoneNumber;
$user->personalNumber;
```

`BogIdClaim` has the scopes `FPI`, `BPI`, `PI`, `DI`, `BI` and `CI`.

```php
use GiorgiGrdzelidze\BogSdk\OpenBanking\Identity\Dto\IdentityRequestDto;

$result = Bog::openBanking()->identity()->assure(new IdentityRequestDto(
    personalNumber: '01001012345',
    documentNumber: 'DOC123456',
    birthDate: '1990-01-01',
));

$result->verified;
$result->firstName;
$result->lastName;
$result->confidence;
```

---

## Architecture

```
src/
├── Auth/
│   ├── Dto/AccessToken.php          OAuth2 token
│   └── TokenManager.php             tokens per API and per connection, cached
├── BogId/                           BOG-ID client, kept from 1.x (see above)
├── Bonline/
│   ├── Dto/                         Balance, CardPayment, CrossRate, CurrencyRate, DailySummary, GlobalSummary,
│   │                                RateDetails, StatementPage, StatementSummary, TodayActivity, Transaction
│   ├── Endpoints/                   Accounts, Balance, CurrencyRates, Requisites, Statement, Summary, TodayActivities
│   ├── Support/Keys.php             reads an answer in either key case (internal)
│   ├── BonlineClient.php            the endpoints of one connection
│   ├── BonlineConnection.php        one company's connection: name, accounts, currencies
│   └── BonlineConnections.php       the default and the named connections, read from config or env
├── Console/
│   ├── InstallCommand.php           publishes the config file
│   └── PublishAppleDomainAssociationCommand.php
├── Contracts/
│   └── HttpClientContract.php       get, post, put, patch, delete, getRaw
├── Exceptions/                      see "Exception hierarchy"
├── Http/
│   └── HttpClient.php               token-aware HTTP client, one more try after a 401
├── OpenBanking/                     Open Banking identity client, kept from 1.x (see above)
├── Payments/
│   ├── Dto/                         the order request (CreateOrderRequest, BasketItem, Buyer, OrderConfig, SplitPayment)
│   │                                and the bank's answers (CreateOrderResponse, OrderDetails with its parts,
│   │                                OrderCallback, ActionReceived, ApplePayPayment)
│   ├── Endpoints/                   Orders, CardCharges, ApplePay
│   ├── Enums/                       response codes, statuses, methods and the other listed values
│   ├── Support/                     Read, Headers, Declined (internal)
│   └── PaymentsClient.php           the endpoints and callback verification
├── Support/
│   ├── BogPublicKeys.php            the bank's callback public keys, live and sandbox
│   ├── CurrencyCode.php             GEL, USD, EUR, GBP
│   └── SignatureVerifier.php        RSA SHA256 callback signature verification
├── BogClient.php                    bonline, bonlineConnections, payments, bogId, openBanking
├── BogSdkServiceProvider.php        auto-discovery, config, singletons
└── Facades/Bog.php
```

---

## Testing

The suite has **315 tests and 1905 assertions**.

CI runs it, with PHPStan and Pint, on Laravel 12 and on Laravel 13, each under PHP 8.3 and 8.4.

```bash
# tests
composer test

# PHPStan (level 6)
composer phpstan

# code style check
composer pint -- --test

# all three
composer ci
```

### Testing in your application

The SDK works with `Http::fake()`:

```php
use GiorgiGrdzelidze\BogSdk\BogClient;
use Illuminate\Support\Facades\Http;

// the SDK asks for a token only when credentials are set: set them before the SDK is first used in the test
config(['bog-sdk.bonline.client_id' => 'test-id', 'bog-sdk.bonline.client_secret' => 'test-secret']);

Http::fake([
    // the token address
    'account.bog.ge/*' => Http::response([
        'access_token' => 'test-token',
        'expires_in' => 3600,
        'token_type' => 'Bearer',
    ]),
    // the API
    'api.businessonline.ge/api/accounts/*/GEL' => Http::response([
        'AccountNumber' => 'GE00TEST',
        'Currency' => 'GEL',
        'AvailableBalance' => 1000.00,
        'CurrentBalance' => 1000.00,
        'BlockedAmount' => 0.0,
    ]),
]);

$balance = app(BogClient::class)->bonline()->balance()->get('GE00TEST', 'GEL');
assert($balance->availableBalance === 1000.00);
```

---

## Changelog

See [CHANGELOG.md](CHANGELOG.md) for release history and [UPGRADING.md](UPGRADING.md) for moving from 1.x to 2.0.

## License

MIT. See [LICENSE.md](LICENSE.md).
