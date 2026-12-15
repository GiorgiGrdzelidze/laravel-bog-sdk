# Changelog

All notable changes to `laravel-bog-sdk` will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project adheres to [Semantic Versioning](https://semver.org/).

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
