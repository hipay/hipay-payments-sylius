# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [1.3.0] - 2026-12-04

This release adds support for **Sylius 2.3** (Symfony 7.4, Doctrine DBAL 4)
while keeping Sylius 2.0 to 2.2 supported. It also completes the **3DS
browser data** sent to HiPay, renames Przelewy24 to **Blik/P24**, aligns the
**PostgreSQL schema** with what Sylius expects and reports the real plugin
version to HiPay. **Upgrading is required to run the plugin on Sylius 2.3,
and recommended for shops on PostgreSQL or offering Przelewy24.**

### Upgrade notes

- Run `bin/console doctrine:migrations:migrate` after upgrading. On
  PostgreSQL it converts the HiPay table ids to sequences (existing ids
  are kept); on every database it sets the `hipay_saved_card.authorized`
  default to `false`.
- On Sylius 2.3, use PHP 8.3 or later and Sylius 2.3.3 or later.
- To show `Blik/P24` at checkout, rename the Sylius payment method that
  uses the `przelewy24` payment product.

### Added

- **Sylius 2.3 support** (Symfony 7.4, Doctrine DBAL 4, Symfony UX Live
  Component 3), alongside Sylius 2.0 to 2.2. Sylius 2.3 requires PHP 8.3
  or later; use Sylius 2.3.3 or later, earlier 2.3 versions have security
  advisories.

### Changed

- **Przelewy24:** the checkout shows the new Blik/P24 logo and the admin
  names the payment product `Blik/P24`. The payment product code stays
  `przelewy24`. The name shown at checkout comes from the Sylius payment
  method: rename it to `Blik/P24` to match.

### Fixed

- **3DS browser data:** `browser_info` now carries `ipaddr` and
  `http_accept` (the request `Accept` header, `*/*` by default), even when
  the checkout JavaScript sends no browser data. The order request also
  sets the root `http_accept` and `device_channel` (browser).
- **PostgreSQL schema:** the ids of the HiPay tables now use the
  `<table>_id_seq` sequences expected by Sylius, instead of auto increment
  columns, so `doctrine:schema:validate` no longer reports the plugin
  tables. Run `doctrine:migrations:migrate` after upgrading: existing ids
  and sequences are kept.
- **Saved cards:** `hipay_saved_card.authorized` defaults to `false` in the
  database, like the Doctrine mapping, instead of `true`.
- **HiPay source:** `source.integration_version`, sent with the order and
  capture requests, now reports the installed plugin version read from
  Composer, instead of `1.0.0` for every release.

## [1.2.0] - 2026-11-26

This release improves the **basket sent to HiPay** for shops that combine
taxes, promotions and shipping fees, and adds full support for Sylius
**prices entered tax excluded**. Every basket line now carries tax included
amounts, the VAT rate configured in Sylius and the promotions applied, so
HiPay, Oney and Alma receive a basket that matches the order exactly. It
also makes the Oney Credit Long promotion code configurable from the Hosted
Page. **Upgrading is recommended for shops using tax excluded prices,
promotions, taxed shipping or Oney Credit Long on the Hosted Page.**

### Upgrade notes

- No database migration and no configuration change are needed.
- Only applications that redefine the
  `sylius_hipay_plugin.payment_order_request.processor.basket` service
  must update it (see *Changed* below).

### Fixed

- **Tax excluded prices:** when the Sylius tax rate is not included in
  prices, the basket discount now only carries promotions, as the HiPay API
  expects. Payment requests are no longer declined with *"The format of
  discount field is invalid"*.
- **Basket amounts:** `unit_price` and `discount` are sent including tax,
  so that `quantity x unit_price + discount = total_amount` holds on every
  line. A tax excluded promotion is converted to a tax included discount
  with a single rounding at the currency precision.
- **Unit price precision:** when a line total cannot be split evenly
  between units at the currency precision (e.g. 3 units worth 8.71), the
  product stays on a single line and `unit_price` carries one more decimal
  (2.903), in line with the other official HiPay modules. For large
  quantities, `unit_price` is rounded up and the remainder is added to the
  line discount, so the line total always matches the order.
- **Tax rate:** `tax_rate` is the rate configured in Sylius (20) rather
  than a rate derived from rounded amounts (19.83). A fully discounted item
  uses the rate of its tax category. An order without taxes (customer
  exemption, reverse charge) is sent with a `tax_rate` of 0 and the amount
  actually paid.
- **Shipping fees:** the fee line now carries the tax rate of the shipping
  method, and a shipping promotion is sent as a separate negative discount.
  Free shipping granted by a promotion appears as a fee line with a zero
  total.
- **Oney Credit Long on the Hosted Page:** the promotion code entered in
  the Oney Credit Long settings of the Hosted Page is now used for the
  payment request, so Oney Credit Long can be offered from the Hosted Page.

### Changed

- `BasketProcessorPayment` now takes an `OrderTaxRateProviderInterface`
  constructor argument. Applications overriding the
  `sylius_hipay_plugin.payment_order_request.processor.basket` service
  definition must pass `sylius_hipay_plugin.provider.order_tax_rate`.

## [1.1.1] - 2026-08-27

Security and reliability release for the HiPay payment integration. This
version hardens several internal components and fixes a couple of
reconciliation and webhook-processing issues. **Upgrading is recommended
for all installations.**

### Security

- Internal security hardening across webhook handling, saved-card tokens,
  payment-option handling and admin credential display.
- Improved input validation and general robustness against malformed
  requests on several endpoints.

### Fixed

- **Apple Pay:** payments are now reconciled against the correct account.
- **Webhook processing:** resolved an intermittent error that could
  interrupt asynchronous notification handling.

## [1.0.1] - 2026-05-05

Stability release covering integration regressions surfaced on Sylius 2.2,
fresh-install friction, and admin form crashes when used alongside other
payment plugins.

### Fixed

- Container compilation failure on the very first `composer require` —
  the bundle now self-registers the dedicated `hipay` Monolog channel via
  `prependExtensionConfig()`, so `cache:clear` does not blow up with
  *"non-existent service `monolog.logger.hipay`"* before the user has had
  a chance to import the plugin's config.
- Admin "create payment method" page crashing with *"A factory name is
  required."* (Sylius core) or *"Call to a member function
  `getFactoryName()` on null"* (sylius/paypal-plugin's
  `PaymentMethodTypeExtension`) when a brand-new HiPay payment method is
  rendered. The Live Component now ensures a `GatewayConfig` is attached
  with the factory name read from the resource, the dehydrated LiveProp,
  or the `factory` route attribute, before the form is built.
- Checkout select-payment page crashing with *"The 'channels' property on
  component HostedFieldsComponent is missing its property-type. Add the
  Doctrine\\ORM\\PersistentCollection type"* on Sylius 2.x. The
  `paymentMethod` and `payment` LiveProps are now serialized by ID and
  reloaded from the EntityManager on hydration, side-stepping the
  recursive entity-traversal performed by the LiveComponent default.
- Hosted Fields SDK no longer fails to mount with
  *"HIPAY_SELECTOR_MUST_BE_EMPTY"* and the misleading *"This payment
  method could not be loaded (timeout)"* banner on Sylius 2.2. The fix
  layers `data-live-ignore` on each placeholder template (card, PayPal,
  Apple Pay) so morphdom preserves the SDK iframes across LiveComponent
  re-renders, plus a synchronous `data-hipay-mounted` flag and a
  module-level `WeakMap` to share the live SDK instance across the
  multiple Stimulus controllers that Sylius 2.2's UX bump now spawns
  on re-render.
- Pay-button click no longer surfaces *"Cannot read properties of null
  (reading 'getPaymentData')"* when the click is routed to a sibling
  controller that did not own the SDK instance. `submitPayment()` now
  resolves the live instance lazily from the shared map.

### Changed

- npm package renamed from `@hipay/sylius-hipay-plugin` to
  `@hipay/hipay-payments-sylius` to match the published Composer name
  (`hipay/hipay-payments-sylius`). The previous name caused
  `yarn install` to silently fail to link the package, and Stimulus
  Bridge to error with *"file `@hipay/...package.json` could not be
  found"* during `yarn encore dev`.
- README chapter "Install front-end assets" rewritten to walk integrators
  through the actual flow: declaring the npm package as a `file:`
  devDependency in their `package.json`, running `yarn install`, then
  enabling the controllers in `assets/controllers.json` before the
  build. The previous wording skipped the devDependency step entirely.
- HiPay SDK ready timeout raised from 3 s to 30 s. Three seconds was
  shorter than the cold-start cost of `sdkjs.js` plus its sub-chunks
  plus the iframe negotiation with `*.hipay-tpp.com`, which surfaced
  false-negative "could not be loaded" errors even when the SDK
  finished loading correctly.

### Removed

- The misleading `php bin/console assets:install` step from the
  README installation guide. The plugin ships no files under
  `Resources/public/`, so the command is a strict no-op for it; an
  explicit note replaces it.
- `platform: linux/amd64` pin from the development `compose.yml`. Lets
  Docker pick the host architecture so Apple Silicon machines stop
  emulating x86_64 for the MySQL container.

## [1.0.0] - 2026-04-24

Initial public release of the HiPay payment plugin for Sylius 2.x.

### Added

#### Payment gateways and products

- HiPay **Hosted Fields** gateway for credit and debit cards (Visa, Mastercard, CB,
  American Express, Maestro, BCMC), implemented as a Symfony UX Live Component
  using the official HiPay JS SDK with SRI-aware Twig helpers and a dedicated
  Stimulus controller (`hipay-hosted-fields`).
- **Saved cards / one-click** payments via card tokenization, with a per-customer
  saved card store and a `HiPaySavedCard` entity managed through the
  Hosted Fields component.
- **Apple Pay** support, including Apple Pay domain verification and merchant
  capabilities configuration.
- **Bancontact** (BCMC) for the Belgian market.
- **iDEAL** for the Dutch market.
- **Multibanco** and **MB Way** for the Portuguese market, with a dedicated
  `hipay-multibanco` Stimulus controller.
- **PayPal** redirect flow.

#### Payment lifecycle

- Full integration with Sylius **PaymentRequest** pipeline through Messenger
  command handlers (`NewOrderRequest`, `TransactionInformationRequest`,
  state machine updates).
- 3DS challenge forwarding and post-payment redirects via a dedicated
  PaymentRequest HTTP response provider.
- **Manual capture** and **cancel** processors for authorized transactions.
- **Order lifecycle subscriber** that translates HiPay events into Sylius
  payment state machine transitions.
- Channel-aware **payment method resolver** that filters available HiPay
  products per channel and customer context.

#### Webhook processing (asynchronous)

- HMAC signature validation of HiPay server-to-server notifications via the
  Symfony Webhook component.
- Persistent **`hipay_pending_notification` buffer** so that the HTTP webhook
  endpoint always returns quickly and notifications are never lost when the
  checkout commit has not yet landed.
- **Priority-aware** notification ordering based on HiPay status code so that
  later events (e.g. capture) cannot overtake earlier ones (e.g. authorization)
  for the same transaction.
- **Symfony Scheduler worker** (`scheduler_hipay_notifications`) that drains
  the buffer in batches with `SKIP LOCKED` atomic claims, configurable tick
  interval, batch size, and maturity buffer.
- **Per-row retry with exponential backoff** (8 attempts by default), failure
  isolation so that one poisonous notification cannot block the queue, and
  stalled-claim recovery.
- Mapping of HiPay status codes to Sylius payment transitions and
  `PaymentRequest` actions, fully documented.

#### Refund

- Optional integration with **`sylius/refund-plugin`**: a refund issued from
  the Sylius admin triggers the HiPay refund API automatically on the
  `RefundPaymentGenerated` event, with response handling.

#### Sylius admin

- **HiPay Account** CRUD with per-account API credentials (username,
  password, passphrase), environment selection (Stage / Production), and
  per-account debug mode.
- Payment method configuration form rendered as a **Symfony UX Live
  Component**, with dynamic fields per gateway and per payment product.
- Currency and country **filtering** on gateway configuration to keep only
  combinations supported by HiPay.
- Admin menu entries and gateway configuration types for all supported
  payment products.

#### Fraud and compliance

- **Fraud suspicion** notification handler with a dedicated email manager
  for merchant alerts.
- **PII redaction** in logs through a dedicated `hipay` Monolog channel and a
  `redact-sensitive` integration that masks card data, holder names,
  passwords, and other sensitive fields.

#### Developer experience

- **Extensible payment product registry**: custom payment products can be
  added in a host application by registering a tagged service, without
  modifying the plugin (see `docs/add-payment-product.md`).
- **Domain events** for checkout, synchronous API calls, and the webhook
  lifecycle, allowing host applications to hook into HiPay flows without
  patching the plugin (see `docs/events.md`).
- Doctrine migrations for all plugin tables: `hipay_account`,
  `hipay_transaction`, `hipay_saved_card`, `hipay_pending_notification`.
- Symfony UX assets shipped through the package
  `@hipay/hipay-payments-sylius`, with two Stimulus controllers
  (`hipay-hosted-fields`, `hipay-multibanco`).
- Full **English translations** for the shop and the admin.
- **Configurable parameters** for the webhook worker (interval, batch size,
  max attempts, retry delays, maturity buffer, stalled claim timeout).
- **Continuous integration** matrix on GitHub Actions covering Composer
  validation, ECS, PHPStan, PHPMD, Symfony lint (PHP 8.2 / 8.3 / 8.4),
  PHPUnit (unit, integration, functional), and Behat.

#### Documentation

- `README.md` — installation and configuration in a Sylius application.
- `docs/payment-workflow.md` — end-to-end payment flow.
- `docs/add-payment-product.md` — extending the plugin with new payment
  products.
- `docs/hipay-status-mapping.md` — HiPay status codes mapped to Sylius
  transitions.
- `docs/events.md` — domain events reference with listener examples.
- `docs/webhook-async-processing.md` — Scheduler worker, pending
  notification buffer, retry strategy, tuning, failure recovery.
- `docs/refund-plugin.md` — Sylius Refund Plugin integration.
- `docs/logging.md` — `hipay` log channel and PII redaction.
- `docs/content-security-policy.md` — CSP directives required by the
  Hosted Fields and Apple Pay flows.
- `docs/troubleshooting.md` — common issues and fixes.

### Compatibility

| Sylius        | PHP            | Symfony |
|---------------|----------------|---------|
| 2.0, 2.1, 2.2 | 8.2, 8.3, 8.4  | 7.4     |
