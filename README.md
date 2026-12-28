# Qasimha for PrestaShop 8

New to Qasimha? Start with [Getting started](../../docs/getting-started.md). [Installation](../../docs/installation.md)
compares every package, and [Configuration](../../docs/configuration.md) explains keys and environments.

Accept Qasimha — pay in instalments — on a PrestaShop 8 store. The module uses the Qasimha PHP SDK
(`qasimha/sdk`) for every API call, stores the merchant's secret keys encrypted in the
`configuration` table, and does nothing in the shopper's browser except load the bundled
instalment widget with the publishable key.

- Module name `qasimha` · class `Qasimha extends PaymentModule` · tab *Payment*
- Requires PrestaShop 8.0+, PHP 8.1+, the shop currency set to the Saudi riyal, HTTPS enabled
- License: AFL-3.0 (see [License](#license))

## Minimum setup

These four steps are all that is **Required** to take a first payment in the sandbox. The level
of every other setting is in the settings table below; the labels (Required, Conditional,
Recommended, Optional) are defined in [Integration requirements](../../docs/integration-requirements.md).

1. PrestaShop 8.0 or later, shop currency `SAR` (allowed for the module), SSL enabled.
2. Create a secret key (`sk_test_…`) with the `orders:write` scope in the sandbox Merchant Portal,
   **Settings → API Keys**.
3. [Install](#install) the module.
4. In **Modules → Module Manager → Qasimha → Configure**, paste the key into *Sandbox secret key*,
   switch *Enable Qasimha* on and save. *Environment* is already *Sandbox*.

| You can skip this for a first payment | Required |
|---|---|
| Register the webhook and save the webhook secret | **Recommended**: do it before go-live. Without it, an order whose shopper closes the browser before returning stays in *Qasimha — awaiting checkout* |
| The `webhooks:manage` scope on the secret key | **Conditional**: required only if you use the *Register webhook* button |
| Publishable key | **Conditional**: required only if you show the instalment widget |
| Amount limits, widget switches, debug log, *Test connection* | **Optional** |

## Install

The module is **not yet on PrestaShop Addons**, and there is no prebuilt release zip. Build the zip
from your copy of this repository, then upload it.

### 1. Build the installable zip

The quickest way is the script, which also works in a clone of this repository on its own:

```sh
git clone https://dev.azure.com/SmartAppHolding/Qasimha/_git/sparkhorizon.qasimha.php-sdk ../sparkhorizon.qasimha.php-sdk
sh bin/build-zip.sh
```

It takes the PHP SDK from the clone next to this one, or from the folder in `QASIMHA_PHP_SDK_DIR`,
and writes `build/qasimha-<version>.zip`. To build by hand instead:

You need Composer 2 (or Docker) and `zip`. Run Composer inside `plugins/prestashop` of a complete
copy of this repository: `composer.json` takes the SDK from `../../sdks/php` (a path repository),
so `composer install` fails if the module folder is copied out on its own. Composer copies the SDK
into `vendor/`, so the zip is self-contained.

```sh
cd plugins/prestashop
composer install --no-dev --optimize-autoloader
# without local PHP/Composer:
# docker run --rm -v "$PWD/../..":/work -w /work/plugins/prestashop composer:2 \
#   composer install --no-dev --optimize-autoloader

STAGE="$(mktemp -d)"
mkdir "$STAGE/qasimha"
cp -R qasimha.php index.php config.xml logo.png composer.json LICENSE CHANGELOG.md \
   controllers src views translations vendor "$STAGE/qasimha/"
# PrestaShop expects an index.php in every directory, vendor/ included
find "$STAGE/qasimha" -type d | while read -r d; do
  [ -f "$d/index.php" ] || cp index.php "$d/index.php"
done
(cd "$STAGE" && zip -qr qasimha.zip qasimha)
echo "$STAGE/qasimha.zip"
```

The zip must contain the folder `qasimha/` at its top level (`qasimha/qasimha.php`).

### 2. Install in PrestaShop

1. *Modules → Module Manager → Upload a module*, drop `qasimha.zip`.
2. Install it when asked (or find *Qasimha* in Module Manager and press *Install*). The module
   refuses to install without its `vendor/` directory.
3. Press *Configure* and fill in the settings below.

## Configure

Settings are in **Modules → Module Manager → Qasimha → Configure**.

| Setting | Required | Default | Notes |
|---|---|---|---|
| Enable Qasimha | **Required** | No | The payment option is offered only when this is on and a secret key is saved for the selected environment. |
| Environment | **Required** (default *Sandbox*) | Sandbox | *Sandbox* or *Production*. Selects which secret key and webhook secret below are used. Change it only to go live. |
| Sandbox secret key | **Conditional**: required when *Environment* is *Sandbox* | Empty | `sk_test_…`, scope `orders:write`. Stored encrypted with a key derived from the shop's `_COOKIE_KEY_`; shown masked (`sk_test_…AbCd`). Leave the field blank to keep the saved key. |
| Production secret key | **Conditional**: required when *Environment* is *Production* | Empty | `sk_live_…`. Same handling. |
| Sandbox / Production webhook secret | **Recommended** for the selected *Environment* | Empty | `whsec_…` of the endpoint registered for that environment. Filled in for you when you use *Register webhook*. With no webhook secret saved, payments still work; webhook deliveries are answered `401`. |
| Publishable key | **Conditional**: required when you show the instalment widget | Empty | `pk_test_…` or `pk_live_…`; must belong to the selected environment. Used only by the on-site widget. |
| Webhook URL | Read-only, nothing to enter | The shop's webhook URL | The URL to register with Qasimha (see below). |
| Minimum / Maximum order amount | **Optional** | Empty (no limit) | Hide the payment option outside the range. Blank means no limit. |
| Show the instalment widget on product pages / on the cart page | **Optional** | Yes | Under the product price and under the cart. Needs the publishable key. |
| Debug log | **Optional** | No | Adds info lines to *Advanced Parameters → Logs* (object `Qasimha`). Errors and warnings are always logged; keys and customer data never. |
| *Test connection* (button) | **Optional** | — | Calls the API with the saved key of the selected environment. |
| *Register webhook* (button) | **Optional**: one of the two ways to set up the webhook | — | Creates the webhook endpoint for the selected environment through the API, or rotates the secret of the endpoint it created earlier, and saves the secret encrypted. Needs a secret key with the `webhooks:manage` scope. |

The page warns when the shop currency is not the riyal, when the module is enabled without a key,
when a saved key can no longer be decrypted (the cookie key changed), when the publishable key
belongs to the other environment, when no webhook secret is saved, and when SSL is off.

### Environments and keys

The module has no host setting. The SDK picks the API host from the key prefix:

| Keys | Environment | API host |
|---|---|---|
| `sk_test_…` / `pk_test_…` | Sandbox (no real money) | `https://api-uat.qasimha.com` |
| `sk_live_…` / `pk_live_…` | Production | `https://api.qasimha.com` |

Get the keys in the Qasimha Merchant Portal for that environment: **Settings → API Keys** (create
a *secret* key with the `orders:write` scope, and a *publishable* key if you show the widget; a new
key is shown once). To use *Register webhook*, give
the secret key the *Manage webhooks* (`webhooks:manage`) scope. See
[Configuration](../../docs/configuration.md) for the portal of each environment.

### Webhook

**Recommended.** Payments work without it; it confirms an order when the shopper closes the browser
before returning.

Either press *Register webhook* (needs the `webhooks:manage` scope), or register the read-only
*Webhook URL* yourself in the Merchant Portal, **Settings → Webhooks**, and paste the signing
secret (`whsec_…`, shown once) into the webhook secret field of that environment. The URL is
`https://<your-shop>/module/qasimha/webhook` with friendly URLs (a language prefix may be added);
always copy it from the configuration page.

### Return URLs

Nothing to configure. For each payment the module sends Qasimha its own return URLs, the
`return` and `cancel` front controllers of the module (`/module/qasimha/return`,
`/module/qasimha/cancel` with friendly URLs) with the order, a one-time token and the outcome. The
shop must have SSL enabled; the API refuses `http` return URLs except on `localhost`.

### Switching to production

Steps are **Required** unless marked.

1. In the production Merchant Portal create an `sk_live_` secret key (and a `pk_live_` publishable
   key if you show the widget).
2. Enter them in *Production secret key* and *Publishable key*.
3. Set *Environment* to *Production* and save.
4. (Recommended) Press *Register webhook*, or register the webhook URL in the production Merchant Portal and
   paste its secret into *Production webhook secret*.
5. Press *Test connection*. Check that the page shows no warnings (currency, SSL, keys).
6. (Recommended) Place one small real order, ship it, refund it with a credit slip, and check the order messages.

## Order states

| State | When |
|---|---|
| Qasimha — awaiting checkout (created by the module, not logable, not paid) | The order exists and the shopper is on the hosted checkout. |
| Payment accepted (`PS_OS_PAYMENT`) | The Qasimha order is `Confirmed` with a matching reference and total. The payment record carries the Qasimha order id as its transaction id. |
| Canceled (`PS_OS_CANCELED`) | The shopper cancelled or was declined, or Qasimha voided/cancelled/expired the order. A private note says which. |
| Payment error (`PS_OS_ERROR`) | The session could not be created (API error, request refused locally). The shopper gets the cart back. |
| Refunded (`PS_OS_REFUND`) | Qasimha reports the order fully reversed. |

## How it works

1. **Place order.** The `validation` controller checks the checkout token (`Tools::getToken`),
   that the module is active and authorised, that the cart is valid and in riyals within the
   amount range, then calls `validateOrder()` with the awaiting state. It builds the
   `CreateSessionRequest` from the validated order (see [Basket mapping](#basket-mapping)), calls
   `checkout()->createSession()`, stores the Qasimha order id in `qasimha_order`, writes a private
   note, and redirects the shopper to `paymentUrl`.
   - `DuplicateOrderReferenceException` → the shopper is sent to the existing `paymentUrl`.
   - `OrderDeclinedException` → the order goes to *Canceled* with a private note, the cart is
     restored, and the shopper sees one neutral line — the same line for every decline, never a
     reason.
   - Anything else → *Payment error*, a note with the error code and request id, the cart
     restored, and a "payment not completed" notice.
   - A cart that already has an order (browser back button) is sent to its open checkout when
     the Qasimha order is still `AwaitingCheckout`.
2. **Return.** The hosted checkout sends the shopper to `module/qasimha/return` (success and
   failure) or `module/qasimha/cancel` with the module's own parameters (`qasimha_order`,
   `qasimha_token`, `qasimha_outcome`). The controller compares the token with the one stored on
   the order (constant time), reads the order back with `orders()->get()`, and marks it paid only
   when the Qasimha order is `Confirmed`, its `orderReferenceId` equals the PrestaShop order
   reference, and its `totalAmount` equals `total_paid_tax_incl` to the halala. Then it redirects
   to the order-confirmation page. Otherwise: cancel → cart restored, order cancelled, notice;
   `Declined` → the neutral line; `Expired`/`Cancelled`/`Voided` → cart restored, "not completed";
   still open → a "Payment not completed" page with a "Return to Qasimha" link. Nothing changes
   on the strength of URL parameters alone.
3. **Webhook.** `module/qasimha/webhook` reads the raw body, verifies the signature with
   `webhooks()->constructEvent()` (both the `sha256=` and the `t=,v1=` formats, the selected
   environment's secret first, then the other one), de-duplicates on the event id
   (`qasimha_webhook_event`, kept a month), finds the order by Qasimha order id or reference,
   reads it back from the API, and applies the same rule. `order.reversed`/`refunded` adds a note
   and, when fully reversed, moves the order to *Refunded*; `order.voided` cancels;
   `order.cancelled`/`expired` cancel an unpaid order; `order.declined` cancels an unpaid order
   without a reason. Answers `200` (received), `400` (bad body), `401` (bad signature or no
   secret) or `503` (API unreachable — please retry) as JSON. The route has no CSRF token by
   design (machine to machine). A shop in maintenance mode answers with the maintenance page;
   the platform retries.
4. **Fulfilment.** When the order moves to a state flagged *shipped* or *delivered*,
   `orders()->fulfill()` is called with the order total. The `fulfilled` column makes it run once;
   a failure is noted and tried again on the next such state change.
5. **Refund.** When a credit slip is added (standard or partial refund), the module calls
   `orders()->refund()` with the slip amount (products + shipping, tax included). The API answers
   first; a refusal such as `AMOUNT_EXCEEDED` is shown verbatim as a back-office error and noted
   on the order — PrestaShop keeps the credit slip, so the merchant must void it or refund from
   the Merchant Portal. PrestaShop 8 creates the slip before firing `actionOrderSlipAdd`, which
   is why the refund cannot be vetoed.
6. **Cancel.** Moving an unpaid order to *Canceled* in the back office calls `orders()->cancel()`
   when the Qasimha order is still `AwaitingCheckout`.

Each step writes a private message on the order (the order's customer thread, private flag) with
the Qasimha order id, the reference and the API request id, plus a line in the shop log attached
to the order. The order page also shows a Qasimha card (order id, reference, environment, status).

## Basket mapping

The API enforces two identities to the halala:

```
item.totalAmount == quantity × unitPrice − item.discountAmount
totalAmount      == Σ item.totalAmount + taxAmount + shippingAmount − discountAmount
```

`SessionRequestBuilder` keeps both exact whatever PrestaShop rounded:

- Lines carry VAT-inclusive prices, as PrestaShop displays them in Saudi Arabia
  (`order_detail.total_price_tax_incl`). `unitPrice` is the line total ÷ quantity rounded **up**
  to the halala; the rounding residual goes into the line's `discountAmount`, so
  `3 × 33.34 − 0.02 = 100.00`. Each line's `taxAmount` reports its VAT share.
- `shippingAmount` and `discountAmount` are the order's tax-inclusive shipping and cart-rule
  totals; gift wrapping becomes a digital line.
- The order-level `taxAmount` is therefore normally `0.00`. PrestaShop rounds per line, so the
  difference between `total_paid_tax_incl` and Σ lines + shipping − discounts is absorbed: a
  positive residual becomes `taxAmount`, a negative one is added to `discountAmount`. The request
  always reconciles with the amount the shopper pays, which is the amount the return route and the
  webhook compare against.
- The SDK validates the request client-side and names the failing field; the module writes those
  field names (never values) to a private note.

Consumer: customer name and email, the delivery address phone (Saudi mobiles normalised to
`+9665…`). Shipping and billing addresses from the order's delivery and invoice addresses.
`riskAssessment` carries only `orderIsDigital`, `isExistingCustomer` and `totalOrderCount`.

## Order reference

`orderReferenceId` is the PrestaShop order reference (`XKBKNABJK`), generated by `validateOrder()`
and unique per attempt, so a shopper who retries never hits `DUPLICATE_ORDER_REFERENCE`. A cart
split over several carriers gives several orders with one reference; they form one Qasimha order
and are moved together. The reference is what the return route and the webhook compare.

## Widget

`views/js/qasimha-widget.js` is the `@qasimha/widget` bundle, shipped inside the module because
PrestaShop Addons does not allow remote scripts. It is registered on product, cart and checkout
pages with

```js
var qasimhaWidgetConfig = { publicKey: "pk_…", lang: "ar" | "en", country: "SA" };
```

The amount attribute is the displayed price (`price_amount` on the product page, the cart total
on the cart page). The widget fetches the plans from the API and renders the riyal symbol to the
left of every number; the module never computes an instalment and never prints an amount with
currency text. Back-office notes format amounts with the shop's own price formatter. To refresh
the bundle: `npm run build` in `../../widget` and copy `dist/qasimha-widget.js`.

## Security

- CSRF: the checkout POST carries `Tools::getToken(false)`; the configuration page requires the
  admin token; the return routes are `GET`s that only select an order and ask the API; the
  webhook route is exempt and protected by the HMAC signature (constant-time compare, 5-minute
  tolerance, rotated secrets).
- Secrets: encrypted at rest, masked on screen, never logged (the logger redacts anything shaped
  like a key). The webhook secret and the API key never leave the server.
- Database: `pSQL()`/`(int)` on every value, `bqSQL` where identifiers are dynamic; tables are
  created with `IF NOT EXISTS`.
- Output: every Smarty variable is escaped; the widget markup is static.
- PCI DSS: no card data touches the store; the merchant stays in SAQ-A scope.
- Hostnames: none in the module. The SDK chooses `api.qasimha.com` or
  `api-uat.qasimha.com` from the key prefix.

Report vulnerabilities privately to Qasimha Integration Support (customercare@qasimha.com, see `../../SECURITY.md`); do
not open a public issue.

## Development

PHP and Composer are not required locally; run them in Docker from `plugins/prestashop`. The mount
is the repository root so the SDK path repository (`../../sdks/php`) resolves.

```sh
docker run --rm -v "$PWD/../..":/work -w /work/plugins/prestashop composer:2 composer install
docker run --rm -v "$PWD/../..":/work -w /work/plugins/prestashop composer:2 composer test   # PHPUnit 10
docker run --rm -v "$PWD/../..":/work -w /work/plugins/prestashop composer:2 composer cs     # PHPCS PSR-12
```

The framework-independent classes under `src/` (`SessionRequestBuilder`, `OrderOutcomeRule`,
`WebhookProcessor`, `Fulfilment`, `ReturnUrlBuilder`, `ReturnParams`, `SecretStore`, `Settings`,
`Logger`, `ClientFactory`, `Widget`) are unit-tested without PrestaShop: the tests script the SDK's
transport (`tests/Support/FakeTransport.php`) and replace the two store interfaces with in-memory
fakes. `src/Platform/` holds the thin adapters (`Db`, `Order`, `OrderHistory`, `HelperForm`,
`Link`, `PrestaShopLogger`) and is linted only; the front controllers and `qasimha.php` are the
glue.

Translations: the module uses the PrestaShop 8 domains `Modules.Qasimha.Admin` and
`Modules.Qasimha.Shop` (`translations/en-US`, `translations/ar-SA` XLIFF) and also ships the
legacy `translations/en.php` / `ar.php` arrays.

## License

PrestaShop Addons requires modules to be published under the Academic Free License 3.0, so
**this module** is released under AFL-3.0 (`LICENSE`). That choice is specific to the module; the
SDKs and the widget keep their own MIT license, and the MIT-licensed copy of the SDK inside
`vendor/` is compatible with it.
