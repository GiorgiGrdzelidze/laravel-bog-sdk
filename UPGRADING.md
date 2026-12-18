# Upgrading from 1.x to 2.0

2.0 holds what Bank of Georgia documents today. Five products are gone: iPay, Installment and Billing, which the bank no longer offers to call, and the BOG-ID and Open Banking clients, which do not match what the bank documents; Payments was rewritten from the bank's pages, and a few Business Online values changed their type. Business Online statements, today's activities and balances are asked for and read as before; if those are all you use, sections 1, 2 and 9 are the ones to read.

Requirements are unchanged: PHP 8.3 or newer, Laravel 12 or 13.

```bash
composer require giorgigrdzelidze/laravel-bog-sdk:^2.0
```

Contents:

1. [Before you deploy](#1-before-you-deploy)
2. [Removed products](#2-removed-products)
3. [Creating an order](#3-creating-an-order)
4. [Refund, reject, approve](#4-refund-reject-approve)
5. [Saved cards](#5-saved-cards)
6. [Split, Google Pay, Apple Pay](#6-split-google-pay-apple-pay)
7. [Payment details and callbacks](#7-payment-details-and-callbacks)
8. [Exceptions](#8-exceptions)
9. [Business Online](#9-business-online)
10. [Configuration, tokens and the HTTP client](#10-configuration-tokens-and-the-http-client)

## 1. Before you deploy

**Objects serialized by 1.x.** A DTO of this package that 1.x put in a queued job, a cache or a session does not unserialize into its 2.0 shape: `CreateOrderRequestDto`, `CreateOrderResponseDto`, `BasketItemDto`, `OrderDetailsDto`, `OrderCallbackDto`, `CurrencyRateDto` and `TodayActivityDto` all changed their properties, and the removed classes no longer exist. Let queued jobs that carry these objects finish, and clear cached ones, before the new code runs. Arrays (`->toArray()`, `->rawData`) are not affected.

**A published config file.** `config/bog-sdk.php` published by 1.x keeps working. Its `ipay`, `installment`, `billing` and `bog_id` blocks are read by nothing and may be deleted, with their `BOG_IPAY_*`, `BOG_INSTALLMENT_*`, `BOG_BILLING_*`, `BOG_ID_*` and `BOG_OB_*` variables. Of the `open_banking` block one key is still read: a file published by 1.4 holds `apple_pay_domain_association_source` there. Move it to `payments` first, then delete that block too; see section 10.

## 2. Removed products

| 1.x | What the bank offers instead |
|---|---|
| `Bog::ipay()`, `IPay\*`, `BogIPayException` | Nothing under that name: "Ipay integration is no longer available". Orders go through Payments: `Bog::payments()->orders()`. |
| `Bog::installment()`, `Installment\*`, `Support\InstallmentRules`, `BogInstallmentException` | The bank marks the Installment API deprecated. An installment is a Payments method: `paymentMethods: ['bog_loan']` or `['bnpl']` with `config: new OrderConfigDto(loanType: ..., loanMonth: ...)`. The Installment calculator has no counterpart in this package. |
| `Bog::billing()`, `Billing\*`, `BogBillingException` | Nothing to call. The bank's Billing (Payment Gateway) is the bank calling the service provider's server, so the provider's side is a set of routes in your application, described in the bank's [Payment Gateway documentation](https://api.bog.ge/docs/en/paymentgateway/introduction). |
| `Bonline\Enums\BonlineResultCode` | Nothing: its codes were not the bank's. |
| `Payments\Enums\BogPaymentResponseCode` | `Payments\Enums\PaymentResponseCode` for a payment's code and `Payments\Enums\ActionResponseCode` for an action's: the removed enum's meanings were not the bank's. |
| `Bonline\Dto\AccountDto`, `Bonline\Dto\SummaryDto` | `SummaryDto` is replaced by `StatementSummaryDto` (section 9). No call of the package returned an `AccountDto`. |

### BOG-ID and Open Banking

| 1.x | What to do |
|---|---|
| `Bog::bogId()`, `BogId\*` (`BogIdClient`, `BogIdTokenDto`, `BogIdUserDto`, `BogIdClaim`), `BogIdException` | Nothing replaces it in this package. The bank no longer publishes its BOG-ID documentation ([archived copy](https://web.archive.org/web/20260722234305/https://api.bog.ge/docs/en/bogid/userinfo)), and the 1.x client did not match those pages: they use the realm `bog-id` and return customer data from `GET https://bogid.bog.ge/v1/customer-data`, where the client read `/userinfo` of the issuer you configured (by default the realm `bog`). Ask the bank for its current BOG-ID guide. |
| `Bog::openBanking()`, `OpenBanking\*` (`OpenBankingClient`, `IdentityClient`, `IdentityRequestDto`, `IdentityAssuranceDto`, `Psd2Client`), `BogOpenBankingException` | Nothing replaces it in this package. The call 1.x made, `POST /identity/v1/assurance` with a client-credentials token, is not an address the bank documents. The bank's identity assurance is an OpenID Connect redirect flow with mutual TLS, described in its [Open Banking identity documentation](https://api.bog.ge/docs/en/obidentity/process). |

If your application calls either of them, stay on 1.x (`composer require giorgigrdzelidze/laravel-bog-sdk:^1.4`) until it has a client of its own: 1.x and 2.0 cannot be installed side by side. The `bog_id` and `open_banking` config blocks and the `BOG_ID_*` and `BOG_OB_*` variables are read by nothing in 2.0, except the Apple Pay key described in section 10.

`new BogClient(...)` takes two arguments now, `(HttpClient $http, array $config)`: the `httpFactory` argument was used by BOG-ID alone. Nothing changes if you take the client from the container or through the `Bog` facade.

## 3. Creating an order

### The constructor

The parameters of `CreateOrderRequestDto` are in a new order and only three are required. Calls with named arguments keep working; a positional call fails with a `TypeError`.

```php
// 1.x
new CreateOrderRequestDto(
    'https://shop.example/bog/callback', 'ORDER-001', 'GEL', 49.99, $basket,
);

// 2.0
new CreateOrderRequestDto(
    callbackUrl: 'https://shop.example/bog/callback',
    totalAmount: 49.99,
    basket: $basket,
    externalOrderId: 'ORDER-001',
    currency: 'GEL',
);
```

The full list, in order: `callbackUrl`, `totalAmount`, `basket`, `externalOrderId`, `currency`, `successUrl`, `failUrl`, `paymentMethods`, `ttl`, `buyer`, `capture`, `saveCard`, `config`, `deliveryAmount`, `totalDiscountAmount`, `applicationType`.

### **`payment_method` no longer defaults to `['card']`**

1.x sent `"payment_method": ["card"]` unless you said otherwise. 2.0 sends no `payment_method` unless you give one, and the bank then offers the customer every method the business has activated. If your checkout is meant for cards only, say so:

```php
// 1.x: cards only, by default
new CreateOrderRequestDto(callbackUrl: $url, externalOrderId: $id, currency: 'GEL', totalAmount: 49.99, basket: $basket);

// 2.0: the same request
new CreateOrderRequestDto(callbackUrl: $url, totalAmount: 49.99, basket: $basket, externalOrderId: $id, currency: 'GEL', paymentMethods: ['card']);
```

### **`capture` and `ttl` are no longer sent unless given**

1.x always sent `"capture": "automatic"` and `"ttl": 15`. 2.0 leaves both out unless you pass them, so the bank's own defaults apply. On the bank's sandbox (2026-12-18) an order created without them came back with `capture` `automatic` and an expiry 15 minutes after its creation; the bank's documentation states the 15 minutes and states no default for `capture`. To keep sending what 1.x sent:

```php
new CreateOrderRequestDto(
    callbackUrl: $url,
    totalAmount: 49.99,
    basket: $basket,
    ttl: 15,
    capture: 'automatic', // or CaptureMethod::AUTOMATIC
);
```

A test of your own that asserts `capture` or `ttl` in the request body needs the argument, or needs the assertion dropped.

### Saving the card

```php
// 1.x
new CreateOrderRequestDto(/* ... */ saveCard: true, saveCardToDate: '12/28');

// 2.0
use GiorgiGrdzelidze\BogSdk\Payments\Enums\SaveCardType;

new CreateOrderRequestDto(/* ... */ saveCard: SaveCardType::RECURRENT);    // later payments the customer starts
new CreateOrderRequestDto(/* ... */ saveCard: SaveCardType::SUBSCRIPTION); // automatic charges
```

`saveCard: true` or `false` is a `TypeError`; leave the argument out for no saving. `saveCardToDate` is gone: the bank documents no such field. On the sandbox this field alone, as `recurrent`, did not save the card on the one order tried; see [the save-card calls](#asking-the-bank-to-save-the-card) below.

### Requests are checked when they are built

`new CreateOrderRequestDto(...)`, `new BasketItemDto(...)`, `new SplitPaymentDto(...)` and `new OrderConfigDto(...)` throw `BogPaymentValidationException` themselves, before `create()` is reached. A `try` around `create()` alone no longer covers them:

```php
// 1.x habit: the request is built outside the try
$request = new CreateOrderRequestDto(/* ... */);
try {
    $order = Bog::payments()->orders()->create($request);
} catch (BogSdkException $e) {
    // ...
}

// 2.0: build it inside
try {
    $request = new CreateOrderRequestDto(/* ... */);
    $order = Bog::payments()->orders()->create($request);
} catch (BogPaymentValidationException $e) {
    // the request breaks a limit the bank documents; nothing was sent
} catch (BogSdkException $e) {
    // ...
}
```

What is refused:

- `CreateOrderRequestDto`: a `callbackUrl` that does not start with `https://`, an empty basket, a basket entry that is not a `BasketItemDto`, a `ttl` outside 2 to 1440, a `capture` other than `automatic` or `manual` (in lower case), a payment method that is neither a `PaymentMethod` nor a non-empty string.
- `BasketItemDto`: an empty product id, a quantity below 1.
- `SplitPaymentDto`: an empty IBAN, both or neither of amount and percent, a percent outside 1 to 100.
- `OrderConfigDto`: more than 10 split parts, a part that is not a `SplitPaymentDto`.
- `orders()->create()` and `createWithSavedCard()`: a `language` other than `ka` or `en`, a `theme` other than `light` or `dark`. 1.x sent any string.

Payment method names and currency codes are not checked: a string the SDK does not know is sent as given.

### Reading a request back

Properties you did not set now read back as null or empty, where 1.x gave its defaults:

| Property | 1.x | 2.0 |
|---|---|---|
| `$request->paymentMethods` | `['card']` | `[]` |
| `$request->ttl` | `15` | `null` |
| `$request->capture` | `'automatic'` | `null` |
| `$request->saveCard` | `false` | `null` |
| `$request->externalOrderId`, `$request->currency` | always a string | `null` when not given |

`toArray()` leaves out what was not given, and its keys are in another order: `callback_url`, `external_order_id`, `purchase_units`, `redirect_urls`, `buyer`, `payment_method`, `ttl`, `capture`, `save_card`, `application_type`, `config`. In 1.x `payment_method`, `ttl` and `capture` came before `redirect_urls` and `buyer`. Compare decoded arrays, not JSON text, if a test of yours pins the request.

The answer to a created order reads back with two more keys: `CreateOrderResponseDto::toArray()` gives `status` and `accept_url` besides `id`, `redirect_url` and `details_url`, so a test that compares it with the 1.x array needs them.

### Basket items

```php
// 1.x
new BasketItemDto(string $productId, string $description, int $quantity, float $unitPrice);

// 2.0
new BasketItemDto(string $productId, ?string $description, int|float $quantity, float $unitPrice, /* nine optional fields */);
```

Existing calls keep working. A null or empty description is left out of the request, where 1.x sent `"description": ""`.

## 4. Refund, reject, approve

`orders()->refund()`, `cancel()` and `confirm()` return an `ActionReceivedDto` where 1.x returned an array.

```php
$answer = Bog::payments()->orders()->refund($orderId, 10.00);

// these work as they did
$answer['action_id'];
$answer['action_id'] ?? null;
isset($answer['action_id']);          // false for a null value, as with the array
foreach ($answer as $key => $value) {}
count($answer);
json_encode($answer);                 // the bank's JSON
collect($answer)->get('action_id');

// new
$answer->actionId;
$answer->key;      // "request_received"
$answer->message;
```

What still differs from an array, and what to write instead:

| 1.x code | In 2.0 | Write |
|---|---|---|
| `is_array($answer)` | `false` | `$answer instanceof ActionReceivedDto` |
| `(array) $answer` | the object's properties (`key`, `message`, `actionId`, `rawData`), not the bank's keys | `$answer->toArray()` |
| `array_key_exists('action_id', $answer)`, `array_keys($answer)`, `array_merge($answer, ...)`, any `array_*` function | `TypeError` | pass `$answer->toArray()` |
| `empty($answer)` | always `false` | `count($answer) === 0` |
| `$answer == ['key' => ...]`, `$answer === [...]` | `false` | compare `$answer->toArray()` |
| `function handle(array $answer)` | `TypeError` | type it `ActionReceivedDto`, or pass `$answer->toArray()` |
| `$answer['x'] = 1`, `unset($answer['x'])` | `LogicException` | change a copy: `$data = $answer->toArray()` |

## 5. Saved cards

### Paying by a saved card, the customer present

```php
// 1.x: an address the bank does not have
Bog::payments()->cardCharges()->charge($parentOrderId, 25.00, 'GEL', 'ORDER-002');

// 2.0: an order request sent to the order the card was saved on
$order = Bog::payments()->orders()->createWithSavedCard($parentOrderId, new CreateOrderRequestDto(
    callbackUrl: 'https://shop.example/bog/callback',
    totalAmount: 25.00,
    basket: [new BasketItemDto('SKU-002', 'Product name', 1, 25.00)],
    externalOrderId: 'ORDER-002',
));

return redirect($order->redirectUrl); // the customer confirms on the bank's page, without typing the card
```

### Charging a saved card without the customer

```php
// 1.x
Bog::payments()->cardCharges()->subscription($parentOrderId, 9.99, 'GEL', 'SUB-001');

// 2.0
$charge = Bog::payments()->cardCharges()->chargeAutomatically(
    $parentOrderId,
    callbackUrl: 'https://shop.example/bog/callback',
    externalOrderId: 'SUB-001',
);
```

There is no amount and no currency: the bank takes them, with the basket and the buyer, from the parent order. The answer has an `id` and a `detailsUrl`, and no `redirectUrl`. An answer is not yet a payment: on the sandbox a charge the bank then refused was still answered 201, so read the order's details or wait for its callback.

### Asking the bank to save the card

New in 2.0, called after the order request and before the customer is sent to the payment page:

```php
Bog::payments()->cardCharges()->saveCardForRecurring($order->id); // PUT /orders/{order_id}/cards
Bog::payments()->cardCharges()->saveCardForAutomatic($order->id); // PUT /orders/{order_id}/subscriptions
```

The bank's documentation does not say how these calls relate to `save_card` in the order request. On the sandbox a call alone saved the card, and `save_card` `recurrent` alone, on the one order tried, did not; both together were not tried.

### Deleting a saved card

```php
// 1.x
$answer = Bog::payments()->cardCharges()->deleteCard($parentOrderId); // array

// 2.0
Bog::payments()->cardCharges()->deleteCard($parentOrderId);           // void
```

The bank documents a 202 with no body, and its sandbox sent only a note that the request was received, so there is nothing to return. A failure still throws `BogHttpException`. Code that read the returned array must stop doing so.

## 6. Split, Google Pay, Apple Pay

### Split payments

```php
// 1.x: an address the bank does not have
Bog::payments()->splitPayment()->create($orderId, [
    new SplitAccountDto('GE00BG0000000000000001', 30.00),
]);

// 2.0: part of the order request
use GiorgiGrdzelidze\BogSdk\Payments\Dto\OrderConfigDto;
use GiorgiGrdzelidze\BogSdk\Payments\Dto\SplitPaymentDto;

new CreateOrderRequestDto(
    callbackUrl: $url,
    totalAmount: 100.00,
    basket: $basket,
    config: new OrderConfigDto(splitPayments: [
        new SplitPaymentDto('GE00BG0000000000000001', amount: 30.00),
        new SplitPaymentDto('GE00BG0000000000000002', percent: 10),
    ]),
);
```

### Google Pay from your own page

```php
// 1.x
Bog::payments()->googlePay()->complete($googlePayTokenData);

// 2.0: the token goes in the order request
$order = Bog::payments()->orders()->create(new CreateOrderRequestDto(
    callbackUrl: $url,
    totalAmount: 49.99,
    basket: $basket,
    paymentMethods: ['google_pay'],
    config: new OrderConfigDto(googlePayToken: $tokenFromGooglePay, googlePayExternal: true),
));

$order->status;       // the order's status
$order->orderDetails; // ?OrderDetailsDto, when the payment ended without 3DS
$order->redirectUrl;  // the 3DS page, when 3DS is needed
```

### Apple Pay from your own page

```php
// 1.x
Bog::payments()->applePay()->complete($applePayTokenData);

// 2.0
$payment = Bog::payments()->applePay()->accept($orderId, $applePayToken); // ApplePayPaymentDto
$payment->status;
$payment->orderDetails;
```

The order is created first, with `paymentMethods: ['apple_pay']`, `config: new OrderConfigDto(applePayExternal: true)` and `applicationType: ApplicationType::WEB` or `ApplicationType::MOBILE`.

## 7. Payment details and callbacks

### `OrderDetailsDto`

| 1.x | 2.0 |
|---|---|
| `$details->totalAmount` | `$details->transferAmount` (the amount processed), `$details->requestAmount`, `$details->refundAmount` |
| `$details->cardMask` | `$details->payerIdentifier` |
| `$details->rrn` | gone: the bank documents no such field. `$details->rawData` holds whatever it sent |
| `$details->actions[0]['code']` | `$details->actions[0]->code` (an `OrderActionDto`), or `$details->actions[0]->rawData['code']` |

Names the bank does not document are no longer read as a fallback: a top-level `body` wrapper, `id` for the order's id, `purchase_units.total_amount`, `purchase_units.currency`, `payment_detail.payment_method`, `card_mask`, `request_rrn`, `rrn`. The constructor's parameters are in a new order: build one with `OrderDetailsDto::fromArray()` or named arguments.

Unchanged: `id`, `statusKey`, `externalOrderId`, `currency`, `paymentMethod`, `requestAmount`, `transferAmount`, `refundAmount`, `code`, `codeDescription`, `rejectReason`, `transactionId`, `authCode`, `cardType`, `paymentOption`, `capture`, `rawData`, `responseCode()`.

### `OrderCallbackDto`: the flat properties moved to `->order`

```php
$callback = Bog::payments()->verifyCallback($request->getContent(), (string) $request->header('Callback-Signature'));

// 1.x
$callback->statusKey;
$callback->externalOrderId;
$callback->totalAmount;
$callback->transferAmount;
$callback->code;
$callback->responseCode();
$callback->actions;

// 2.0
$callback->order->statusKey;
$callback->order->externalOrderId;
$callback->order->transferAmount;
$callback->order->code;
$callback->order->responseCode();
$callback->order->actions;
```

`$callback->id`, `$callback->event`, `$callback->zonedRequestTime` and `$callback->rawData` are where they were; `$callback->rawData['body']` is still the order as the bank sent it. `$callback->order` is a whole `OrderDetailsDto`, so `payerIdentifier`, `refundAmount` and the rest are there too.

The constructor is now `new OrderCallbackDto(string $id, array $rawData, ?string $event, ?string $zonedRequestTime, OrderDetailsDto $order)`; a test that built one positionally the 1.x way gets a `TypeError`. `OrderCallbackDto::fromArray($decodedCallback)` builds one from the bank's own shape.

### A callback without `body` names no order

1.x read the order from the top level of the callback when there was no `body`. 2.0 reads it from `body` alone: for a callback without one, `$callback->id` is `''` and `$callback->order` is empty. A handler should treat an empty id as a callback it cannot act on:

```php
if ($callback->id === '') {
    return response()->noContent(); // nothing to look up
}
```

A correctly signed body that is not a JSON object at all (a list, even an empty one, a string, a number, or text that is not JSON) throws `BogInvalidSignatureException`, with the message "Callback body is not a JSON object." (1.x said "Callback body is not valid JSON." and took a list for an empty callback.)

## 8. Exceptions

```
BogSdkException
├── BogHttpException
│   └── BogPaymentDeclinedException
├── BogPaymentValidationException
└── ...
```

`BogPaymentException` is gone; nothing threw it. Catch `BogHttpException` or `BogSdkException` where you caught it.

`BogIdException` and `BogOpenBankingException` are gone with their clients (section 2).

### `BogPaymentDeclinedException`

It extends `BogHttpException` now, so a `catch (BogHttpException $e)` written for 1.x catches it too. Put its own `catch` first if you want to tell a decline apart.

```php
// 1.x: never thrown
// $e->responseCode         ?string
// $e->responseDescription  ?string

// 2.0
try {
    $charge = Bog::payments()->cardCharges()->chargeAutomatically($parentOrderId);
} catch (BogPaymentDeclinedException $e) {
    $e->responseCode;                // PaymentResponseCode, e.g. PaymentResponseCode::CARD_EXPIRED
    $e->responseCode->value;         // 105
    $e->responseCode->description(); // was $e->responseDescription
    $e->bogMessage;                  // the bank's own words
    $e->status;                      // 400
}
```

`$responseCode` is a `PaymentResponseCode` enum where it was a string, and `$responseDescription` is gone. The constructor is `new BogPaymentDeclinedException(BogHttpException $answer, PaymentResponseCode $responseCode)`. It is thrown by `orders()->createWithSavedCard()` and `cardCharges()->chargeAutomatically()` only, and only for a 400 whose message is, word for word, the bank's wording of one of its decline codes. Any other failure of those calls stays a `BogHttpException`.

### `BogPaymentValidationException`

It extends `BogSdkException` directly: it is not an HTTP error and a `catch (BogHttpException $e)` does not catch it. Its constructor is the plain exception one, `new BogPaymentValidationException(string $message)`; `$responseCode` and `$responseDescription` are gone. It is thrown before anything is sent (section 3).

### `BogHttpException`

Nothing to change. It gained `$bogMessage`, `$retryAfter` and `$correlationId`, added as constructor parameters after `$previous`, and is no longer `final`.

## 9. Business Online

### Currency rates

```php
$rate = Bog::bonline()->currencyRates()->commercial('USD');

// 1.x
$rate->buyRate;
$rate->sellRate;
$rate->fromCurrency;

// 2.0
$rate->buy;
$rate->sell;
$rate->currency;
```

The constructor is now `new CurrencyRateDto(string $currency, float $buy, float $sell)`, so a 1.x positional call with seven arguments is a `TypeError`. `toCurrency`, `nbgRate`, `date` and `rawData` are gone, and `toArray()` gives `['Currency' => ..., 'Buy' => ..., 'Sell' => ...]` where it gave the raw answer. `CurrencyRateDto::fromArray(array $data, string $currency = '')` takes the currency as its second argument.

### Statement summary

```php
$summary = Bog::bonline()->summary()->forPeriod($iban, 'GEL', '2026-01-01', '2026-01-31');

// 1.x: an array
$summary['GlobalSummary']['CreditSum'];
$summary['DailySummaries'][0]['Balance'];

// 2.0: a StatementSummaryDto
$summary->globalSummary->creditSum;
$summary->dailySummaries[0]->balance;
$summary->toArray()['GlobalSummary']['CreditSum']; // the 1.x shape, PascalCase keys
```

`summary()->get()` returns the same type. A number or a date the answer does not hold is null.

`summary()->forPeriod()` also asks another address: `api/v2/statement/summary/{account}/{currency}/{start}/{end}`, the one the bank documents, where 1.x asked `api/statement/v2/summary/...`. The live bank answered it on 2026-12-18 with the keys of the documentation's sample. A test of yours that fakes the old address must fake the new one.

### Unchanged

`statement()->forPeriod()`, `page()`, `stream()`, `todayActivities()->get()` and `balance()->get()` send the requests they sent in 1.4 and give the same properties and the same `toArray()` for the answers the bank sends today. `TodayActivityDto` has one more property, `entryCommentEn`, and its `toArray()` always has PascalCase keys.

## 10. Configuration, tokens and the HTTP client

### The Apple Pay file's config key moved

`bog-sdk.open_banking.apple_pay_domain_association_source` is now `bog-sdk.payments.apple_pay_domain_association_source`. The variable is still `BOG_APPLE_PAY_DOMAIN_ASSOCIATION_PATH`. A config file published by 1.4 (the old key) or earlier (no key) keeps working without a change. If you read the key in your own code, read the new one. To move it in a published file:

```php
'payments' => [
    // ...
    'apple_pay_domain_association_source' => env('BOG_APPLE_PAY_DOMAIN_ASSOCIATION_PATH'),
],
```

### Token lifetime

A token is cached for its `expires_in` less the safety margin (`BOG_TOKEN_CACHE_SAFETY_TTL`, 60 seconds), never for under 30 seconds. In 2.0 an `expires_in` that is missing, not positive or above 86400 is not believed, and the token is taken to live 300 seconds, so it is cached for 240 with the default margin. In 1.x a missing `expires_in` gave 30 seconds, and a very large one was believed. Nothing to change in your code.

### `HttpClientContract`

```php
// 1.x
public function post(string $domain, string $url, array $body = []): array;

// 2.0
public function post(string $domain, string $url, array $body = [], array $headers = []): array;
```

The same for `put()`, `patch()` and `delete()`. A class of your own that implements the contract must add the parameter; calls are not affected.
