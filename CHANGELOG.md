# Changelog

All notable changes to `laravel-bog-sdk` will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project adheres to [Semantic Versioning](https://semver.org/).

## [2.0.0] - Unreleased

The package now holds what Bank of Georgia documents today. Payments was rewritten from the bank's pages, what the bank no longer offers or the package could not match to its documentation was removed, and Business Online reads answers in either key case. How to move from 1.x, with code before and after, is in [UPGRADING.md](UPGRADING.md).

Checked against the bank's documentation and, for Payments, against its sandbox on 2026-12-18. There an order request was answered 201, also with only `callback_url` and `purchase_units`, with `save_card`, with manual capture and a ttl, with a split, and with a basket item that has no description and a quantity of 1.5. The unpaid order's payment details were read, both save-card calls were answered 202, a repeated `Idempotency-Key` returned the same order, and every refusal by the API itself came as `{"message": "..."}`. On orders paid there with the bank's test cards, a partial and a full refund, an approval of a part, a rejection, a payment and a charge by a saved card and its deletion were run, a repeated `Idempotency-Key` on a refund returned the same action, and seven callbacks were verified with the shipped sandbox key; the README lists what was seen. The new Business Online reads (`details()`, `crossRateV2()`, `summary()->forPeriod()`, `statement()->withRevaluation()`) were each run once against the live bank the same day: all four answered 200 with the keys the documentation's samples show, and a `take` of 2 came back with every record of the period.

### Removed
- **Breaking:** iPay: `Bog::ipay()`, every class under `IPay\`, `BogIPayException`, the `ipay` config block and the `BOG_IPAY_*` variables. The bank: "Ipay integration is no longer available" ([docs](https://api.bog.ge/docs/en/ipay/introduction)); orders go through Payments.
- **Breaking:** Installment: `Bog::installment()`, every class under `Installment\`, `Support\InstallmentRules`, `BogInstallmentException`, the `installment` config block and the `BOG_INSTALLMENT_*` variables. The bank marks every page of that API deprecated; an installment is a Payments method now, `bog_loan` or `bnpl` with `config.loan` (`OrderConfigDto::$loanType`, `$loanMonth`).
- **Breaking:** Billing: `Bog::billing()`, `BillingClient`, every class under `Billing\`, `BogBillingException`, the `billing` config block and the `BOG_BILLING_*` variables. The bank's Billing (Payment Gateway) is the bank calling the service provider's server; there is no bank API for a provider to call.
- **Breaking:** BOG-ID: `Bog::bogId()`, `BogIdClient`, every class under `BogId\` (`BogIdTokenDto`, `BogIdUserDto`, `BogIdClaim`), `BogIdException`, the `bog_id` config block and the `BOG_ID_*` variables. The bank no longer publishes its BOG-ID documentation, and the client did not match the last pages it published.
- **Breaking:** Open Banking: `Bog::openBanking()`, `OpenBankingClient`, `IdentityClient`, every class under `OpenBanking\` (`IdentityRequestDto`, `IdentityAssuranceDto`, the empty `Psd2Client`), `BogOpenBankingException`, the `open_banking` config block and the `BOG_OB_*` variables. The bank documents no `/identity/v1/assurance` address; its identity assurance is an OpenID Connect redirect flow with mutual TLS ([docs](https://api.bog.ge/docs/en/obidentity/process)), which the package does not implement.
- **Breaking:** the `httpFactory` parameter of `BogClient`'s constructor, which only `BogIdClient` used: it is `new BogClient(HttpClient $http, array $config)` now. Code that takes the client from the container or the facade is not affected.
- **Breaking:** Business Online: `Bonline\Dto\AccountDto` and `Bonline\Dto\SummaryDto` (the summary is a `StatementSummaryDto` now), and `Bonline\Enums\BonlineResultCode`, whose codes were not the bank's.
- **Breaking:** `payments()->splitPayment()`, `SplitPaymentEndpoint` and `SplitAccountDto`: the bank has no split endpoint. A split is part of the order request: `OrderConfigDto::$splitPayments` with `SplitPaymentDto`.
- **Breaking:** `payments()->googlePay()` and `GooglePayEndpoint`: the Google Pay token goes in the order request, `OrderConfigDto::$googlePayToken` with `$googlePayExternal`.
- **Breaking:** `cardCharges()->charge()` and `cardCharges()->subscription()`: replaced by `orders()->createWithSavedCard()` and `cardCharges()->chargeAutomatically()`, the two calls the bank documents.
- **Breaking:** `applePay()->complete()`: replaced by `applePay()->accept()`.
- **Breaking:** `BogPaymentResponseCode` (deprecated since 1.2.0): use `PaymentResponseCode` and `ActionResponseCode`.
- **Breaking:** `BogPaymentException`. It was never thrown; its two children stay, each with a new parent.
- **Breaking:** `CreateOrderRequestDto::$saveCardToDate`: the bank documents no such field.
- **Breaking:** `OrderDetailsDto::$totalAmount`, `$rrn` and `$cardMask` (now `$payerIdentifier`). The names the bank does not document are no longer read: a top-level `body` wrapper, `id`, `purchase_units.total_amount`, `purchase_units.currency`, `payment_detail.payment_method`, `card_mask`, `request_rrn`, `rrn`.
- **Breaking:** the flat properties of `OrderCallbackDto` and its `responseCode()`: `statusKey`, `externalOrderId`, `totalAmount`, `currency`, `requestAmount`, `transferAmount`, `code`, `codeDescription`, `rejectReason`, `transactionId`, `authCode`, `cardType`, `paymentOption`, `capture`, `actions`. They are on `$callback->order`.

### Changed
- **Breaking:** `CreateOrderRequestDto`: the constructor's parameters are in a new order, `(callbackUrl, totalAmount, basket, externalOrderId, currency, successUrl, failUrl, paymentMethods, ttl, buyer, capture, saveCard, config, deliveryAmount, totalDiscountAmount, applicationType)`, and only the first three are required. Calls with named arguments keep working; positional ones do not.
- **Breaking:** `payment_method` is no longer `['card']` unless asked for. Left empty it is not sent, and the bank then offers every method the business has activated. For cards only, pass `paymentMethods: ['card']`.
- **Breaking:** `ttl` and `capture` are not sent unless given, where 1.x always sent `15` and `automatic`. On the sandbox an order created without them was captured automatically and expired 15 minutes after it was created. `externalOrderId` and `currency` are optional too and left out when null.
- **Breaking:** `saveCard` is a `SaveCardType` (`RECURRENT` or `SUBSCRIPTION`) or null, sent as the bank's `save_card` string; a bool is a `TypeError`.
- **Breaking:** an order request is checked when it is built: `new CreateOrderRequestDto(...)` throws `BogPaymentValidationException` for a callback address that is not https, an empty basket, a basket entry that is not a `BasketItemDto`, a ttl outside 2 to 1440, a capture that is not `automatic` or `manual`, or an empty payment method. `BasketItemDto` throws for an empty product id or a quantity below 1, `SplitPaymentDto` and `OrderConfigDto` for a split outside the bank's limits. Nothing is sent.
- **Breaking:** `CreateOrderRequestDto::toArray()` lists its keys in another order (`redirect_urls` and `buyer` now come before `payment_method`, `ttl` and `capture`) and leaves out what was not given. `config` takes an `OrderConfigDto` or an array.
- **Breaking:** `BasketItemDto`: `description` is nullable and left out of the request when null or empty (it was sent as `""`); `quantity` is `int|float`, and `fromArray()` keeps a fraction also when the quantity is written as text (`"1.500"`). Nine optional fields of the bank's basket item were added after `unitPrice`.
- **Breaking:** `orders()->refund()`, `cancel()` and `confirm()` return an `ActionReceivedDto` where they returned an array. It reads like the array in `$answer['action_id']`, `foreach`, `count()`, `json_encode()` and `collect()`; it is not one to `is_array()`, an `(array)` cast, the `array_*` functions, `empty()`, `==` or an `array` type hint. `->rawData` and `->toArray()` are the array.
- **Breaking:** `cardCharges()->deleteCard()` returns nothing where it returned an array, and takes an optional `idempotencyKey`.
- **Breaking:** `OrderDetailsDto`: `actions` is a list of `OrderActionDto`, not of arrays; the constructor's parameters are in a new order, so build one with `fromArray()` or named arguments.
- **Breaking:** `OrderCallbackDto` is `id`, `rawData`, `event`, `zonedRequestTime` and `order`, an `OrderDetailsDto` of the callback's `body`. A callback without a `body` names no order (`id === ''`): the top level is no longer read as the order.
- **Breaking:** `verifyCallback()` refuses a correctly signed body that is a JSON list, an empty one included, as it refuses any body that is not a JSON object; the message of that `BogInvalidSignatureException` is now "Callback body is not a JSON object." for every such body, text that is not JSON among them.
- **Breaking:** `BogPaymentDeclinedException` extends `BogHttpException` and is built from one: `new BogPaymentDeclinedException(BogHttpException $answer, PaymentResponseCode $responseCode)`. `$responseCode` is a `PaymentResponseCode` where it was a string, and `$responseDescription` is gone (`$e->responseCode->description()`, `$e->bogMessage`). It is thrown now, by `orders()->createWithSavedCard()` and `cardCharges()->chargeAutomatically()` alone, when the bank answers 400 with the wording of one of its decline codes.
- **Breaking:** `BogPaymentValidationException` extends `BogSdkException` directly and has the plain exception constructor; its `$responseCode` and `$responseDescription` are gone. It is thrown now, before anything is sent.
- **Breaking:** `orders()->create()` throws `BogPaymentValidationException` for a `language` other than `ka` or `en` and a `theme` other than `light` or `dark`; 1.x sent any string. Both also take the `Language` and `Theme` enums.
- **Breaking:** `HttpClientContract::post()`, `put()`, `patch()` and `delete()` take a fourth parameter, `array $headers = []`. An implementation of your own must add it.
- **Breaking:** the Apple Pay file's path moved from `bog-sdk.open_banking.apple_pay_domain_association_source` to `bog-sdk.payments.apple_pay_domain_association_source`; the variable is still `BOG_APPLE_PAY_DOMAIN_ASSOCIATION_PATH`. A config file published by 1.4 (old key, in the `open_banking` block it still holds) or earlier (no key) still works.
- **Breaking:** `summary()->get()` and `summary()->forPeriod()` return a `StatementSummaryDto` (`->globalSummary`, `->dailySummaries`) where they returned an array; `toArray()` gives the PascalCase shape 1.x returned, whichever case the bank answered in.
- **Breaking:** `summary()->forPeriod()` asks the address the bank documents, `api/v2/statement/summary/{account}/{currency}/{start}/{end}`, where it asked `api/statement/v2/summary/...`. Run once against the live bank on 2026-12-18.
- **Breaking:** `CurrencyRateDto` is `currency`, `buy` and `sell`: `buyRate` and `sellRate` were renamed, `fromCurrency`, `toCurrency`, `nbgRate`, `date` and `rawData` are gone, and `toArray()` gives `Currency`, `Buy`, `Sell`. Only the `Buy` and `Sell` the bank documents are read.
- **Breaking:** `CreateOrderResponseDto::toArray()` has `status` and `accept_url` besides its three keys, so a comparison with the 1.x array no longer holds.
- Token lifetime: an `expires_in` that is missing, not positive or above 86400 is not believed, and the token is cached for 300 seconds less the safety margin (240 by default, never under 30). The bank describes `expires_in` as seconds and prints a millisecond timestamp as its sample; its sandbox sent 300. A missing `expires_in` used to give 30 seconds.
- Business Online answers are read in PascalCase and in camelCase, the case of the bank's `api/v2` samples: statements, pages, today's activities, balances, summaries and rates. Where an answer holds a key in both cases, the PascalCase value is taken unless it is null. Statement, today's activities and balance requests are sent as before, and a PascalCase answer gives what 1.4.0 gave.
- `TodayActivityDto::toArray()` gives the record with PascalCase keys whichever case it came in, the keys inside `Sender` and `Beneficiary` too; `rawData` is the record as received.
- `BogHttpException` is no longer `final`.

### Added
- `orders()->createWithSavedCard()`: an order the customer pays by a card saved earlier, `POST /ecommerce/orders/{parent_order_id}`.
- `cardCharges()->saveCardForRecurring()` and `saveCardForAutomatic()` (`PUT /orders/{order_id}/cards` and `/subscriptions`), and `cardCharges()->chargeAutomatically()` (`POST /ecommerce/orders/{parent_order_id}/subscribe`).
- `applePay()->accept()`: `POST /ecommerce/orders/{order_id}/payment` with the `apple_pay_token`, answered as an `ApplePayPaymentDto`.
- `OrderConfigDto` for the order request's `config`: loan, campaign, Google Pay, Apple Pay, account tag, split payments, and `extra` for anything else; `SplitPaymentDto` for one part of a split.
- `CreateOrderRequestDto::$applicationType`, and on `BasketItemDto` `unitDiscountPrice`, `vat`, `vatPercent`, `totalPrice`, `image`, `packageCode`, `tin`, `pinfl` and `productDiscountId`.
- The whole of the bank's payment details on `OrderDetailsDto`: `statusValue`, `industry`, `zonedCreateDate`, `zonedExpireDate`, `lang`, `client` (`OrderClientDto`), `buyer` (`OrderBuyerDto`), `purchaseUnits` (`PurchaseUnitsDto` with `PurchaseItemDto`), `redirectLinks` (`RedirectLinksDto`), `paymentDetail` (`PaymentDetailDto`), `discount` (`OrderDiscountDto`), `split` (`OrderSplitDto`) and `actions` (`OrderActionDto`). Text values stay the bank's strings; `status()`, `captureMethod()`, `language()`, `rejection()` and `responseCode()` give the enum case, or null for a value the bank does not list.
- `CreateOrderResponseDto::$status`, `$orderDetails`, `$applePayResult`, `$acceptUrl` and `$rawData`, for Google Pay and Apple Pay from the business's own page.
- `ActionReceivedDto` with `key`, `message`, `actionId` and `rawData`; it is `ArrayAccess` (read only), `IteratorAggregate`, `Countable`, `JsonSerializable` and Laravel's `Arrayable` over the bank's answer.
- Enums: `ActionStatus`, `ActionType`, `ApplicationType`, `CampaignCard`, `CampaignType`, `CardType`, `Language`, `PaymentOption`, `RejectReason`, `RequestChannel`, `SaveCardType`, `SplitStatus`, `Theme`.
- `PaymentResponseCode::fromDescription()`: the code whose English or Georgian wording is exactly the text given.
- `idempotencyKey` on every call whose page documents the header: the saved-card calls, the automatic charge, `deleteCard()` and `applePay()->accept()`, besides the four that had it.
- `BogHttpException::$bogMessage` (the `message` of the bank's JSON error body), `$retryAfter` (the seconds of a 429's `Retry-After`, given as a count or as an HTTP date; anything else is null) and `$correlationId` (the `x-correlationid` header).
- Business Online, from the bank's documentation, each run once against the live bank on 2026-12-18: `currencyRates()->details()` (`RateDetailsDto`), `currencyRates()->crossRateV2()` (`CrossRateDto`) and `statement()->withRevaluation()`.
- `StatementSummaryDto`, `GlobalSummaryDto` and `DailySummaryDto`; a number or date the answer does not hold is null, not 0.
- `TodayActivityDto::$entryCommentEn`.
- CI runs the suite, PHPStan and Pint on Laravel 12 and on Laravel 13, each under PHP 8.3 and 8.4; `orchestra/testbench` `^11.0` is allowed beside `^10.0` for development. Until now Laravel 13 was allowed and never tested.

### Fixed
- The saved-card, split, Apple Pay and Google Pay calls of 1.x went to addresses the bank does not have; the calls that replace them are the documented ones.
- `save_card` was sent as `true`, with a `save_card_to_date` the bank does not document; it is the bank's `recurrent` or `subscription` now.

### Upgrading
- See [UPGRADING.md](UPGRADING.md): every break above with code before and after, and what to check in queues, caches and a published config file.

## [1.4.0] - 2026-12-16

### Added
- **Several Business Online companies**: `Bog::bonline('name')` reads with the login of a named connection, as many as an application needs, configured from `BOG_BONLINE_CONNECTIONS` and `BOG_BONLINE_{NAME}_*` or under `bonline.connections` in a published config. Each connection's token is fetched with its own credentials and cached under its own key, which carries a digest of the login, so a name pointed at another login never reuses the old token. A connection's credentials, accounts, default account and currencies are its own and never taken from the default connection; its default currency and its two addresses are, when it does not set them. `Bog::bonlineConnections()` lists the connections with their accounts and currencies, and `BonlineClient::connection()` tells which one a client reads with.
- `BogConfigurationException` for a connection name that is not configured or not valid, and for a token domain such as `payments@name`. A connection without credentials throws `BogAuthenticationException` naming the variables to set, before anything is sent.
- `php artisan bog-sdk:install` publishes the config file, says when one published before was kept, and asks a person who typed it at a terminal whether they would like to star the repository (default no; a yes prints its address and opens it in the browser). Nothing is asked with `--no-interaction` or `--no-star`, from `Artisan::call()` or `Artisan::queue()`, or when stdin or stdout is not a terminal, as in a deploy, a CI run or output sent to a log.

### Fixed
- `BogIdClaim::BI` is the bank's "Birth info", not "Bank info".
- The README states the bank's rate limits, and each part's status against the bank's documentation.
- **Tokens in long-running workers**: a token was held in the process for its whole life and never checked for expiry, so each expired token cost a queue or Octane worker a 401 before a new one was fetched, and Billing, which had no 401 handling, kept sending it. A token is now held only until it is due again.
- **Billing sent a failed request twice**: with the default `BOG_HTTP_RETRY_TIMES`, a Billing request answered with an error was sent again, `POST /payment` included, and Laravel's `RequestException` escaped. Now only a read that got no answer is sent again, and in a token mode a 401 is sent once more with a new token; errors arrive as `BogBillingException` or `BogHttpException`.
- **Apple Pay**: `bog-sdk:publish-apple-domain-association` published a placeholder shipped with the SDK and reported success. It now downloads the file Bank of Georgia serves for its merchants (`https://webstatic.bog.ge/apple-developer-merchantid-domain-association`), or copies a local one named by `BOG_APPLE_PAY_DOMAIN_ASSOCIATION_PATH`, and never places an empty answer, an HTML page or an error. The placeholder is gone.
- The README and the code's own examples no longer hold real business data: terminal ids, a shop's address, customers' masked cards and authorisation codes, account keys and the author's name are test values now.
- README statements that did not match the code: the exception catch-all, the token notes, the multi-account notes, the sandbox note, the Billing auth modes, undocumented and unread env variables, the callback example, the testing example, the architecture tree.
- The facade's notes gave `statement()->forPeriod()` its arguments in the wrong order; they now match the method, `($from, $to, $currency, $accountNumber)`.

### Deprecated
- Checked against Bank of Georgia's documentation, these do not match it and are to be replaced in 2.0: `payments()->cardCharges()->charge()` and `->subscription()` (`deleteCard()` matches), `payments()->splitPayment()`, `payments()->applePay()`, `payments()->googlePay()`, `bogId()` and `openBanking()->identity()`. `BonlineResultCode` lists codes that are not the bank's.
- `ipay()` and `installment()`, to be removed in 2.0: the bank no longer offers iPay and has deprecated the Installment API.
- `Bog::billing()` and `BillingClient`, to be removed in 2.0: Bank of Georgia's Billing (Payment Gateway) is the bank calling the service provider's server; the bank publishes no Billing API for a provider to call. Its `hmac-sha256` mode computes no signature.

### Upgrading
- Nothing changes for `Bog::bonline()` without a name: it reads with the default connection as before, and its token keeps its cache key `bog-sdk:token:bonline`. Endpoints and a `BonlineClient` built by hand keep working with the default login.
- A config file published from an earlier version has no `connections` key; the connections named in the environment are still read. To write connections out in that file, add `'connections' => \GiorgiGrdzelidze\BogSdk\Bonline\BonlineConnections::fromEnvironment(),` (or an array keyed by name) to its `bonline` block.
- A token domain containing `@` that is not `bonline@{name}`, or that names a connection not configured, now throws `BogConfigurationException` from `TokenManager::for()` instead of `BogAuthenticationException`; `forget()` still never throws.
- Billing errors used to escape as Laravel's `RequestException` (with the default `BOG_HTTP_RETRY_TIMES`); they now arrive as `BogBillingException` or `BogHttpException`. Code that caught `RequestException` around Billing should catch those.
- `bog-sdk:publish-apple-domain-association` now downloads from the bank and exits 1, placing nothing, when the download or the named file is not the domain association file; before, it placed the placeholder and exited 0. A deploy step that runs it needs network access to webstatic.bog.ge, or a local copy in `BOG_APPLE_PAY_DOMAIN_ASSOCIATION_PATH`.
- A config file published before 1.4.0 has no `apple_pay_domain_association_source` key; `BOG_APPLE_PAY_DOMAIN_ASSOCIATION_PATH` is still read.

## [1.3.0] - 2026-12-08

### Fixed
- **Callback signature key**: the file published by `vendor:publish --tag=bog-sdk-keys` was a placeholder, not the bank's public key, so `verifyCallback()` threw `BogConfigurationException` for every callback until the file was replaced by hand. The bank's public keys, as printed in its documentation, now ship inside the SDK and are used when no key file is configured.
- **Sandbox callbacks**: the bank's sandbox signs with a key of its own. The SDK now takes the sandbox key when the host of the Payments API in use contains `sandbox` (as `BOG_PAYMENTS_ENV=sandbox` sets it), the live key otherwise; before, one key path served both. The key goes by the host, not by the env word, so a sandbox-signed callback is never accepted where the live API is used.
- A directory or an unreadable file at the key path is reported as `BogConfigurationException`, not as a PHP error.
- `verifyCallback()`'s docblock named the header `X-Signature`; the bank sends `Callback-Signature`.

### Added
- `Support\BogPublicKeys` with the two keys.
- `SignatureVerifier::publicKeyPem()`: the key in use, the public part only.

### Changed
- `bog-sdk.payments.callback_public_key_path` has no default any more (`BOG_PAYMENTS_CALLBACK_KEY_PATH`, empty unless you set it). A key file of your own at a path you set is still used.
- The `bog-sdk-keys` publish tag is gone: there is nothing to publish. A deploy script that still calls it gets "No publishable resources" and goes on.
- `SignatureVerifier::__construct()` takes an optional key path and a sandbox flag.

### Upgrading
- Nothing to do if you never published the config file: the shipped key is used, and the placeholder an earlier version put in `storage/app/bog-sdk/` is ignored (you may delete it).
- If you published `config/bog-sdk.php` earlier, it still names the old default key path. With no file there, or with the placeholder there, the shipped key is used. Best remove the default from your copy: `'callback_public_key_path' => env('BOG_PAYMENTS_CALLBACK_KEY_PATH'),`.
- If you placed the bank's real key at the old default path by hand and did not publish the config file, that file is no longer read; the shipped key is the same one. To keep using a file of your own, point `BOG_PAYMENTS_CALLBACK_KEY_PATH` at it.

## [1.2.0] - 2026-12-08

Checked against the bank's Payments documentation (English and Georgian pages) and, for the three addresses, against the bank's sandbox: the old addresses answer `404 No service was found.`, the new ones answer from the service. Creating an order with delivery, discount, language, theme and an idempotency key was run on the sandbox as well (a repeated key returns the same order). A refund, an approval and a rejection of a paid sandbox order have not been run yet.

### Fixed
- **Refund**: `orders()->refund()` posted to `/services/orders/refund/{id}`, an address the Payments API does not have. It now posts to `/payment/refund/{order_id}`.
- **Pre-authorization**: `orders()->confirm()` and `orders()->cancel()` posted to `/services/orders/{id}/confirm` and `/services/orders/{id}/cancel`. They now post to `/payment/authorization/approve/{order_id}` and `/payment/authorization/cancel/{order_id}`. `cancel()` rejects a pre-authorization in full; it was never a way to cancel an ordinary order.
- **Empty request body**: a call without fields (a full refund, a full confirmation, a rejection without description) was sent with the JSON body `[]`, which the bank answers with `400 Error during request`. Every `POST`, `PUT` and `PATCH` without fields now sends `{}`; a `DELETE` without fields has no body, as before. Seen on the sandbox: on the same order `[]` gets `Error during request`, `{}` gets the order's own answer.
- `OrderStatus` lacked `refund_requested` and `PaymentMethod` lacked `bog_loan`, so `::from()` threw on values the bank sends. `PaymentMethod` also gains `gift_card`, which an order request may list.

### Added
- `idempotencyKey` on `orders()->create()`, `refund()`, `cancel()` and `confirm()`, sent as the `Idempotency-Key` header and kept on the retry after an expired token.
- `language` and `theme` on `orders()->create()` (`Accept-Language`, `Theme` headers).
- `description` on `orders()->cancel()` and `orders()->confirm()`.
- `CreateOrderRequestDto::$deliveryAmount` and `$totalDiscountAmount`, sent as `purchase_units.delivery.amount` and `purchase_units.total_discount_amount`.
- `HttpClient::post()`, `put()`, `patch()` and `delete()` take an optional array of request headers. `Authorization`, `Accept` and `Content-Type` stay the client's own and are ignored there. `HttpClientContract` is unchanged.
- An empty string given as `idempotencyKey`, `language` or `theme` is treated as not given.

- `PaymentResponseCode` (100–112, 122, 123, 199, 200) and `ActionResponseCode` (161–169, 179): the bank's response codes with its own wording in English and Georgian, `description('en'|'ka')`, `fromCode()` for a code as the bank sends it (a string of digits) and `PaymentResponseCode::isSuccessful()`.
- `OrderDetailsDto` and `OrderCallbackDto` expose `code`, `codeDescription`, `rejectReason`, `transactionId`, `authCode`, `cardType`, `paymentOption`, `capture` and `actions`, and `responseCode()` gives the code as a `PaymentResponseCode`.

### Upgrading
- An `OrderDetailsDto` or `OrderCallbackDto` serialized by an earlier version (in a queued job or a cache) does not have the new properties: reading one of them, or calling `responseCode()`, fails on such an object. Let queued jobs that carry these objects finish, or clear them, before upgrading.

### Deprecated
- `BogPaymentResponseCode`: its codes and names do not match the bank's list (107 is insufficient funds, not fraud; 112 a general error; 200 a successful pre-authorization). It is kept so existing code loads; use `PaymentResponseCode` and `ActionResponseCode`.

### Changed
- `orders()->cancel()`: the second argument is now `description`. `orders()->confirm()`: `description` comes after `amount`. Calls that passed only the order id, or the id and an amount, work as before.

## [1.1.0] - 2026-10-16

Verified against the live Bonline API (a full year's statement, today's activities and balances).

### Fixed
- **Statement paging**: `stream()` stopped after the first page because it compared against `Count` — the size of the current page (max 1000) — instead of `TotalCount`. It now follows `TotalCount` across pages (2,893 of 2,893 records for a year where it used to return 1,000) and still stops on an empty page.
- **`statement()->page()`**: Bonline answers later pages with the same `{Id, Count, TotalCount, Records}` envelope as the first one; `page()` treated the envelope as a list of records. It now reads `Records` (a bare list is still accepted).
- **Balance**: `balance()->get()` called `/accounts/{account}/{currency}/{0|1}`, which Bonline rejects with HTTP 400. It now calls `/accounts/{account}/{currency}` and sends `initStatementBalance` as a query parameter. `BalanceDto` maps the real response — `AccountKey`, `AvailableBalance`, `CurrentBalance`, `StatementBalance` — takes the account and currency from the request and derives `blockedAmount` when Bonline omits it.
- **Today's activities**: the feed uses its own field names (`Credit`, `Debit`, `Nomination`, `PostDate`, …), so mapping it onto `TransactionDto` produced empty amounts. `todayActivities()->get()` now returns `TodayActivityDto[]`. If you read `entryAmountCredit` etc. from it before, switch to `credit` / `debit` / `nomination` (those values were always empty).

### Added
- `CardPaymentDto::fromText()` parses POS terminal card payments (purchase time, gross amount, commission, net amount, terminal, card, auth code, deposit id, merchant, address); `TransactionDto::cardPayment()` and `TodayActivityDto::cardPayment()` expose it, including older statements that keep the narrative in `EntryComment`.
- `TodayActivityDto` with `isCredit()`, `cardPayment()` and the raw record.
- `BalanceDto::$accountKey` and `BalanceDto::$statementBalance`.

## [1.0.3] - 2026-06-22

### Fixed
- **Buyer fields**: `BuyerDto` now sends/reads `masked_email` and `masked_phone` (the field names BOG actually uses) instead of `email`/`phone_number`, which BOG silently ignored — so buyer contact details now reach the payment page.

## [1.0.2] - 2026-06-22

### Fixed
- **Non-idempotent retry**: transport-level retry on `ConnectionException` is now limited to idempotent `GET` requests. A `POST`/`PUT`/`PATCH`/`DELETE` (create order, refund) may already have reached BOG before the connection dropped, so it is no longer re-sent — preventing duplicate orders and double refunds on a slow response.
- **Callback parsing robustness**: `OrderCallbackDto` and `OrderDetailsDto` guard `order_status` with `is_array` before indexing `['key']`, so an unexpected payload shape no longer throws a `TypeError`.
- **Token cache store**: `BOG_TOKEN_CACHE_STORE` is now honoured — the `TokenManager` resolves the configured cache store instead of always using the default.

## [1.0.1] - 2026-06-22

### Fixed
- **Payments callback parsing**: `OrderCallbackDto` now unwraps the top-level `body` key that BOG wraps the order payload in, and reads the correct field names (`order_id`, `order_status.key`, `purchase_units.request_amount`/`transfer_amount`, `currency_code`). Previously every verified callback returned an empty DTO.
- **Order details parsing**: `OrderDetailsDto` (`GET /receipt/{order_id}`) now maps the real response fields — `order_id`, `currency_code`, `request_amount`/`transfer_amount`, `payment_detail.transfer_method.key`, `payer_identifier`, `request_rrn`.
- **HTTP retry**: transport retries are now limited to connection failures, so non-idempotent payment POSTs are never silently re-sent on a 4xx/5xx response.
- **README**: corrected the callback signature header to `Callback-Signature` (was `X-Signature`).

### Added
- `OrderCallbackDto` exposes `event`, `zonedRequestTime`, `requestAmount`, `transferAmount`.
- `OrderDetailsDto` exposes `requestAmount`, `transferAmount`, `refundAmount`.
- `BOG_PAYMENTS_ENV=sandbox` switches the Payments API and token hosts to the `*-sandbox.bog.ge` endpoints automatically; explicit `BOG_PAYMENTS_BASE_URL`/`BOG_PAYMENTS_TOKEN_URL` still override.
- README sandbox section with host table and test cards.

## [1.0.0] - 2026-04-22

### Added
- **Business Online (Bonline)**: Balance, Statement (with auto-pagination), Today Activities, Summary, Accounts, Currency Rates, Requisites
- **Payments v1**: Orders (create, get, refund, cancel, confirm), Saved Card Charges, Subscription Charges, Split Payments, Apple Pay, Google Pay
- **iPay (legacy)**: Orders, Refunds, Subscriptions, Pre-auth
- **Installment**: Calculator, Checkout, Order Details, JS Config helper, Validation rules
- **Billing**: Payments, Status, Cancel, Payment Info (OAuth2/Basic/API Key/HMAC auth)
- **BOG-ID**: OpenID Connect redirect, code exchange, userinfo
- **Open Banking**: Identity Assurance
- **Infrastructure**: OAuth2 TokenManager with per-domain caching, HttpClient with 401 auto-retry, RSA SHA256 signature verification, 14 typed exceptions, 8 enums, 31 DTOs
- **Testing**: 110 tests, 315 assertions
- **Multi-account**: Support for multiple IBAN accounts via `BOG_BONLINE_ACCOUNTS`
- **Multi-currency**: Support for multiple currencies via `BOG_BONLINE_CURRENCIES`
- **CI**: GitHub Actions with PHP 8.3/8.4 matrix, PHPStan level 6, Pint code style
