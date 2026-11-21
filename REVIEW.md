# Marketplace review checklist

How the module meets the PrestaShop Addons validator and module guidelines, item by item, with
the evidence a reviewer can reproduce. The security requirements every Qasimha package meets are
in `../../SECURITY.md`.

## PrestaShop Addons validator

| Requirement | How it is met |
|---|---|
| `index.php` in every directory | Every shipped directory carries the standard redirecting `index.php`; the release build (README, "Install") also drops one into every `vendor/` directory (verified: no directory in the zip lacks one). |
| License header on every PHP file, AFL-3.0 | Every `.php` and `.tpl` file starts with the Qasimha AFL-3.0 notice; `LICENSE` is the AFL-3.0 text; `composer.json` says `AFL-3.0`; README explains the choice. The bundled SDK (`vendor/qasimha/php-sdk`) is MIT, which is compatible. |
| `config.xml`, `logo.png`, `qasimha.php` with `Qasimha extends PaymentModule` | Present; `ps_versions_compliancy` 8.0.0 → current; `need_instance` 0; `is_configurable` 1; `limited_countries` sa. |
| `if (!defined('_PS_VERSION_')) { exit; }` | On `qasimha.php` and every front controller. This and the standard `index.php` boilerplate are the only `exit` calls; the rest of the module redirects with `Tools::redirect()`/`redirectWithNotifications()` and answers the webhook through `ajaxRender()`. |
| No `die`/`exit`, no `echo` | See above. The webhook answer goes through `Controller::ajaxRender()`; templates render through `$this->fetch()` / `setTemplate()`. |
| `Tools::getValue`, never raw superglobals | Every request value is read with `Tools::getValue()` / `Tools::isSubmit()`. The one exception is the webhook header collection (`getallheaders()`, with a filtered `$_SERVER` fallback for servers without it), which reads `X-Qasimha-*` headers only. The raw body is read with `Tools::file_get_contents('php://input')`. |
| `pSQL` / `bqSQL` / `(int)` on every query | `src/Platform/DbOrderStore.php`, `DbEventLedger.php`, `Installer.php`: string values through `pSQL()`, ids through `(int)`, tables through `_DB_PREFIX_` constants, `Db::insert()`/`update()`/`getRow()`/`getValue()`. `CREATE TABLE IF NOT EXISTS`, `DROP TABLE IF EXISTS`. |
| No external scripts, no remote code | The widget bundle is shipped in `views/js/qasimha-widget.js` and registered with `registerJavascript()` (local). Nothing is loaded from a remote host; the only outbound traffic is the SDK's API calls and the widget's plans lookup. |
| CSRF tokens | Checkout POST: `Tools::getToken(false)` as a hidden input on the `PaymentOption`, compared with `hash_equals()` in the validation controller. Configuration page: reachable only with the back-office token, and every action re-checks `Tools::getAdminTokenLite('AdminModules')`. Return routes are `GET`s that only select an order and ask the API. The webhook route is machine-to-machine, exempt by design and protected by the HMAC signature plus the event ledger. |
| `Module::isEnabled` / active checks | `hookPaymentOptions` and every front controller check `$this->active` (`$module->active`); the validation controller also requires the module in `Module::getPaymentModules()` and `isAvailableForCart()` (currency, amount range, keys). |
| Smarty escaping | Every `{$var}` in `views/templates/**` carries `|escape:'htmlall':'UTF-8'`; there is no `nofilter`. Strings use `{l s=… d='Modules.Qasimha.*'}`. |
| Translations | New-system domains `Modules.Qasimha.Admin` / `Modules.Qasimha.Shop` with `translations/en-US/*.xlf` and `translations/ar-SA/*.xlf` (94 strings), plus the legacy `translations/en.php` / `ar.php` arrays. `isUsingNewTranslationSystem()` returns true. |
| Hooks registered at install, unregistered at uninstall | `Installer::install()` registers the eight hooks; `parent::uninstall()` unregisters them; tables dropped, configuration keys deleted, the module's order state soft-deleted. |
| Order state created by the module | "Qasimha — awaiting checkout" (`module_name = qasimha`, not logable, not paid, unremovable); `PS_OS_PAYMENT`, `PS_OS_CANCELED`, `PS_OS_ERROR`, `PS_OS_REFUND` reused. |
| Composer autoloader bundled | `vendor/autoload.php` is required from `qasimha.php` when present; the module warns and refuses to install without it. PSR-4 `Qasimha\PrestaShop\` under `src/`. |
| No obfuscated code | Readable PHP throughout; the widget bundle is minified for size (source in `../../widget`), not obfuscated. |
| Prefixes | Module `qasimha`; configuration `QASIMHA_*`; tables `qasimha_order`, `qasimha_webhook_event`; JS handle `modules-qasimha-widget`; JS global `qasimhaWidgetConfig`; query parameters `qasimha_*`; Smarty variables `qasimha_*`. |

## Security review (SECURITY.md §1–§5)

| Item | Where |
|---|---|
| Secret keys held only in the platform's protected settings, encrypted | `SecretStore` (libsodium secretbox under a key derived from `_COOKIE_KEY_`, AES-256-GCM fallback); `AdminForm::save()` encrypts before `Configuration::updateValue()`. Ciphertexts are versioned (`$qs1$`, `$qo1$`); plaintext never decrypts as a key. |
| No consumer PII beyond the Qasimha order id and reference | `qasimha_order` holds `id_order`, `id_cart`, `qasimha_order_id`, `reference`, `token`, `environment`, `status`, `fulfilled`, `created`. |
| Keys never in logs or on screen | `SecretStore::mask()` on the settings page; `Logger::redact()` strips anything shaped like `sk_`/`pk_`/`whsec_` before the sink; the SDK's callback fields carry no key (`ClientFactoryTest`). |
| CSRF | Checkout token, admin token, read-only return routes, signed webhook (table above). |
| Webhook signature | Constant-time compare, 300 s tolerance, both header formats, rotated secrets, both environments' secrets tried (`WebhookProcessorTest` with the shared `contract/fixtures/webhook-signature.json` vectors). |
| TLS only, no hostnames | The SDK picks the host by key prefix; there is no hostname and no "disable SSL verification" option in the module. The configuration page warns when `PS_SSL_ENABLED` is off. |
| Widget | Bundled, loaded with the publishable key only; strict amount attribute (`Widget::amount()`); renders nothing when the API gives nothing. |
| Payment confirmation is server-side | Return routes and webhook both re-read the order with `orders()->get()` and apply one rule (`OrderOutcomeRule`): `Confirmed` + matching `orderReferenceId` + matching `totalAmount` to the halala. |
| Idempotency | Webhooks de-duplicate on the event id; `markPaid` is a single conditional `UPDATE` (paid once whichever route wins); fulfilment runs once (`fulfilled`); the SDK sends an `Idempotency-Key` on every POST. |
| Amounts | No amount is printed with currency text by the module; back-office notes use the shop's price formatter; the widget renders the riyal symbol to the left of every number on the storefront. |

## Code style

- `src/` (core and platform adapters), `controllers/front/` and `tests/` are PSR-12 clean (PHPCS,
  `phpcs.xml.dist`). Two documented exclusions for the front controllers: `PSR1.Files.SideEffects`
  and `PSR1.Classes.ClassDeclaration.MissingNamespace`, because PrestaShop loads them by file as
  global classes guarded by `_PS_VERSION_`. Line length is not enforced on test fixtures.
- `qasimha.php` follows PrestaShop's own conventions (global class, `$this->l`-style helpers,
  `HelperForm`) and is linted only.
- The PrestaShop php-cs-fixer configuration (`prestashop/php-dev-tools` v5 ships a php-cs-fixer
  config and a phpstan config, not a phpcs ruleset) was run in dry-run mode: 20 of 36 files would be
  touched, all by style rules that differ from PSR-12 — `global_namespace_import` /
  `no_unused_imports` (PrestaShop prefers `\Db` to `use Db;`), `blank_line_after_opening_tag`
  (no blank line between `<?php` and the licence block), `phpdoc_separation`,
  `blank_line_after_namespace`, one `trailing_comma_in_multiline`, one `increment_style`. No
  functional finding. The two genuinely unused imports it reported were removed.

## Evidence

| Check | Result |
|---|---|
| PHPUnit 10 (`composer test`, PHP 8.5 in `composer:2`) | `OK (112 tests, 385 assertions)` |
| PHPCS (`composer cs`, PSR-12 on `src`, `controllers/front`, `tests`) | 46 files, 0 errors, 0 warnings |
| `php -l` on every PHP file | 57 files, no syntax errors |
| php-cs-fixer, PrestaShop config, dry run | 20 of 36 files, style rules only (see above) |
| Release zip (README, "Install") | `qasimha.zip` with the module folder at the top level, production `vendor/` only (`psr/*`, `qasimha/php-sdk`), `index.php` in every directory |
| Hostnames and amounts | No hostname other than the two API hosts; no currency code or word next to an amount |

## Pending

- **Not yet installed on a PrestaShop store.** The front controllers, hooks, `HelperForm` page,
  order-state creation and the Smarty templates follow the PrestaShop 8 API documentation and the
  reference payment modules, and are lint-checked only. Before submission, run the module on a
  disposable store (a `dev/docker-compose.yml` with the `prestashop/prestashop:8` image and a
  MySQL service is the intended setup), install it from the zip, and run the end-to-end checkout
  against the sandbox with a sandbox key.
- Record the screenshot set here: configuration page, product widget, checkout payment option,
  hosted checkout, order-confirmation page, order page with the Qasimha card and private notes,
  credit slip with the API refusal message.
- Provide the Addons listing assets (icon, cover image, screenshots) and the third-party service
  disclosure text with the terms-of-service and privacy-policy links.
