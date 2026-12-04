# Sylius HiPay Plugin

[![PHP](https://img.shields.io/badge/php-%5E8.2-8892BF)](https://www.php.net/)
[![Sylius](https://img.shields.io/badge/Sylius-~2.0-blue)](https://sylius.com/)
[![GitHub license](https://img.shields.io/badge/license-Apache%202-blue.svg)](LICENSE.md)

**HiPay** integration for **Sylius 2.x**: **Hosted Fields** checkout (Symfony UX **Live Component** + HiPay JS SDK) or **Hosted Page** checkout (redirect to a HiPay-hosted payment page), **Sylius Payment Request** pipeline, **Order API** built through configurable **processors**, **signed webhooks** (Symfony Webhook), and optional **Refund Plugin** integration.

Composer package: [`hipay/hipay-payments-sylius`](https://packagist.org/packages/hipay/hipay-payments-sylius)

## Compatibility

| Sylius Version | PHP Version  | Symfony Version |
|----------------|--------------|-----------------|
| 2.0, 2.1, 2.2  | 8.2 - 8.3 - 8.4 | 7.4          |
| 2.3            | 8.3 - 8.4       | 7.4          |

> On Sylius 2.3, use 2.3.3 or later: earlier 2.3 versions have security advisories.

> Node.js 22.x (see `.nvmrc`) is required only to build Stimulus / Encore assets in the **test application**, not in your Sylius application itself.

## Installation in a Sylius application

### 1. Install the package

```bash
composer require hipay/hipay-payments-sylius
```

### 2. Register the bundle

If not picked up automatically, add it to `config/bundles.php`:

```php
<?php

return [
    // ...
    HiPay\SyliusHiPayPlugin\SyliusHiPayPlugin::class => ['all' => true],
];
```

### 3. Import the plugin configuration

Create `config/packages/hipay_payment_plugin.yaml`:

```yaml
imports:
    - { resource: "@SyliusHiPayPlugin/config/config.yaml" }
```

### 4. Import the routes

Create `config/routes/hipay_payment_plugin.yaml`:

```yaml
sylius_hipay_plugin_webhook:
    path: /payment/hipay/notify
    controller: 'webhook.controller::handle'
    methods: ['POST']
    defaults:
        type: 'hipay'

sylius_hipay_plugin_admin_payment_capture:
    path: /%sylius_admin.path_name%/orders/{orderId}/payments/{id}/hipay-capture
    controller: 'sylius_hipay_plugin.controller.admin.capture_payment'
    methods: ['POST']

sylius_hipay_plugin_shop_cancel_payment:
    path: /order/{tokenValue}/hipay-cancel
    controller: 'sylius_hipay_plugin.controller.shop.cancel_payment'
    methods: ['GET']

sylius_hipay_plugin_awaiting_payment:
    path: /{_locale}/order/awaiting-payment/{tokenValue}
    controller: 'sylius_hipay_plugin.controller.shop.awaiting_payment::index'
    methods: ['GET']
    requirements:
        _locale: ^[A-Za-z]{2,4}(_([A-Za-z]{4}|[0-9]{3}))?(_([A-Za-z]{2}|[0-9]{3}))?$

sylius_hipay_plugin_awaiting_payment_status:
    path: /{_locale}/order/awaiting-payment/{tokenValue}/status
    controller: 'sylius_hipay_plugin.controller.shop.awaiting_payment::status'
    methods: ['GET']
    requirements:
        _locale: ^[A-Za-z]{2,4}(_([A-Za-z]{4}|[0-9]{3}))?(_([A-Za-z]{2}|[0-9]{3}))?$
```

Edit `config/routes/sylius_resource.yaml` and add `prefix` part:

```yaml
sylius_hipay_resource_routes:
resource: "sylius.symfony.routing.loader.resource"
type: service
prefix: '/%sylius_admin.path_name%'
```

### 5. Run database migrations

The plugin ships Doctrine migrations for its own tables (`hipay_account`, `hipay_transaction`, `hipay_saved_card`, `hipay_pending_notification`):

```bash
php bin/console doctrine:migrations:migrate
```

Run this command again after each plugin upgrade. On PostgreSQL, version 1.3.0 converts the HiPay table ids to the sequences Sylius expects; existing ids are kept.

The defaults (30s tick, 180s buffer, 50 rows per batch, 8 retries with exponential backoff) work out of the box. You may override them in your application by redefining the relevant plugin parameters — see [docs/webhook-async-processing.md](docs/webhook-async-processing.md).

### 6. Install front-end assets

The plugin's Stimulus controllers (`hipay-hosted-fields`, `hipay-multibanco`, and for the admin HiPay gateway form `hipay-admin-apple-pay-gateway`) are shipped as an npm package located inside the Composer vendor directory.

Add the package to your application's `package.json` (Symfony Flex usually adds it automatically when you `composer require` the plugin):

```json
{
    "dependencies": {
        "@hipay/hipay-payments-sylius": "file:vendor/hipay/hipay-payments-sylius/assets"
    }
}
```

Install JavaScript dependencies (only if you use Webpack Encore, not needed for Asset Mapper):

```bash
yarn install
# or: npm install
```

Enable the controllers in `assets/controllers.json` (Symfony Flex usually adds it automatically when you `composer require` the plugin):

```json
{
    "controllers": {
        "@hipay/hipay-payments-sylius": {
            "hipay-hosted-fields": {
                "enabled": true,
                "fetch": "eager"
            },
            "hipay-multibanco": {
                "enabled": true,
                "fetch": "eager"
            },
            "hipay-admin-apple-pay-gateway": {
                "enabled": true,
                "fetch": "lazy"
            }
        }
    }
}
```

Admin-only builds can alternatively point `enableStimulusBridge` at `vendor/hipay/hipay-payments-sylius/assets/admin/controllers.json`, which declares only `hipay-admin-apple-pay-gateway`. Your application's admin JavaScript entry should call `startStimulusApp()` from `@symfony/stimulus-bridge` (see the plugin file `assets/admin/entrypoint.js`).

Rebuild your front-end assets:

```bash
# Webpack Encore
yarn encore dev
# or: npm install

# or AssetMapper
php bin/console importmap:install
```

### 7. Generate the payment key

This key is used to encrypt sensitive data in database.

```bash
php bin/console sylius:payment:generate-key
```

### 8. Run the HiPay webhook worker

HiPay notifications are buffered in `hipay_pending_notification` and applied by a Symfony Scheduler worker. Run one instance per application environment (systemd unit, Supervisor, container, etc.):

```bash
php bin/console messenger:consume scheduler_hipay_notifications --time-limit=3600 --memory-limit=128M
```

### 9. Configure a HiPay gateway

In the Sylius admin panel:

1. In the left sidebar, go to **HiPay → Accesses** and create a new account
   with your HiPay API credentials (username, password, passphrase, public
   credentials, environment, debug mode).
2. Go to **Configuration → Payment Methods → New** and pick a HiPay gateway:
   **`HiPay Hosted Fields`** (payment fields embedded in checkout) or
   **`HiPay Hosted Page`** (redirect to a HiPay-hosted payment page).
3. In the gateway configuration form, link the account you created in step 1.
   For **Hosted Fields**, choose a single payment product. For **Hosted Page**,
   configure the hosted page settings (theme, time limit, …) and enable the
   products to display. Only one Hosted Page gateway is allowed per channel.

The same account can be linked to several HiPay payment methods (cards,
Apple Pay, Bancontact, iDEAL, Multibanco, MB Way, Alma, Bizum,
Bancomat Pay, Blik/P24, Oney, PayPal). Create
additional accounts under **HiPay → Accesses** if you need to separate
test from production credentials, or to use distinct merchant accounts
per channel.

For architecture details and customization, start with **[docs/payment-workflow.md](docs/payment-workflow.md)** and **[docs/add-payment-product.md](docs/add-payment-product.md)**.

## Documentation

| Document | Description |
|----------|-------------|
| [Payment workflow](docs/payment-workflow.md) | End-to-end flow: checkout, Live Component, Payment Request, processors, redirects, webhooks, payment product handlers. |
| [Add a payment product](docs/add-payment-product.md) | Extending the plugin: handlers, DI tags, processors, builders, Twig hooks, optional admin forms. |
| [HiPay status mapping](docs/hipay-status-mapping.md) | HiPay notification status codes → Sylius payment transitions and PaymentRequest actions. |
| [Domain events](docs/events.md) | Class-based events for checkout, API calls, and webhooks — with listener examples. |
| [Webhook asynchronous processing](docs/webhook-async-processing.md) | Symfony Scheduler worker, `hipay_pending_notification` buffer, priority ordering, retry strategy, tuning parameters, failure recovery. |
| [Refund Plugin integration](docs/refund-plugin.md) | Automatic HiPay API refund via `sylius/refund-plugin`. |
| [Logging and PII redaction](docs/logging.md) | Dedicated `hipay` log channel, redacted fields, per-account debug mode. |
| [Content Security Policy](docs/content-security-policy.md) | CSP directives to whitelist when your application enforces a Content Security Policy. |
| [Troubleshooting](docs/troubleshooting.md) | Common issues: webhooks, Hosted Fields, Apple Pay, payment transitions, refunds. |

Official HiPay documentation (notifications, transaction status, Hosted Fields) is linked from these pages where relevant.

## Features

- **Shop**: two checkout modes — `hipay_hosted_fields` (Live Component `hipay_hosted_fields`, Stimulus `hipay-hosted-fields`, HiPay SDK loaded with SRI-aware Twig helpers) and `hipay_hosted_page` (redirect to a HiPay-hosted payment page, one gateway per channel).
- **Payment Request**: Messenger handlers (`NewOrderRequest`, `TransactionInformationRequest`), HTTP response provider for 3DS forwarding and post-payment redirects.
- **Order request**: `PaymentOrderRequestBuilder` + tagged **processors** per payment product (card pipeline included; extensible).
- **Webhooks**: HMAC-validated payloads, `NotificationProcessor`, mapping via `HiPayStatus` to Sylius state machine.
- **Admin**: HiPay **Account** CRUD, gateway configuration types, admin Live Component for payment method forms.
- **Apple Pay**: multi-browser support — not limited to Safari.
- **Mobile awaiting page**: for app-based payment methods (Bizum, MB Way, Bancomat Pay), a dedicated waiting page polls the payment status while the customer confirms in their banking app.
- **Manual capture**: on-demand capture mode — the payment is only authorized at checkout and can be captured later from the admin order view.
- **Multi-currency**: payments are processed in the order currency across multiple Sylius channels (e.g. EUR, USD, PLN).
- **Extensions**: Dedicated Symfony event classes for checkout, synchronous API handling, and webhook lifecycle — see [events.md](docs/events.md).
- **Refund Plugin**: Automatic integration with `sylius/refund-plugin` — HiPay refund API called on `RefundPaymentGenerated` — see [refund-plugin.md](docs/refund-plugin.md).

### Supported payment products

| Product | Code | Availability |
|---------|------|-------------|
| Card (Visa, Mastercard, CB, Amex, Maestro, BCMC) | `card` | All |
| PayPal | `paypal` | All |
| Apple Pay | `apple-pay` | All |
| iDEAL | `ideal` | NL |
| Bancontact | `bancontact` | BE |
| Multibanco | `multibanco` | PT |
| MB Way | `mbway` | PT |
| Alma 3x | `alma-3x` | FR |
| Alma 4x | `alma-4x` | FR |
| Bizum | `bizum` | ES |
| Bancomat Pay | `bancomatpay` | IT |
| Blik/P24 | `przelewy24` | PL |

Additional products can be added without modifying the plugin — see [docs/add-payment-product.md](docs/add-payment-product.md).

## Developing this repository

The Sylius **test application** used for development and CI lives under `tests/TestApplication/`.

### Prerequisites

- [Symfony CLI](https://symfony.com/download)
- PHP **8.2+** (see `.php-version` if present)
- **Node.js** & **Yarn** (Node **22.x** per `.nvmrc`)
- **Docker** (optional; used by `.symfony.local.yaml` for database services)

Verify your environment:

```bash
make check
```

### Bootstrap

Copy environment files for the test application (e.g. from `.env` / `.env.local` examples) under `tests/TestApplication/`, then:

```bash
make install
```

This typically runs prerequisite checks, `composer install`, starts the Symfony server (and Docker services when configured), creates the database, runs migrations, loads fixtures, and builds front-end assets. See the [Makefile](Makefile) for the exact sequence.

The fixtures set up three stores (one Sylius channel per currency) to test multi-currency payments:

| Store | Currency |
|-------|----------|
| https://store-eur.wip/ | EUR |
| https://store-pln.wip/ | PLN |
| https://store-usd.wip/ | USD |

Useful commands:

```bash
make up          # Start Symfony server
make stop        # Stop Symfony server
make cc          # Clear Symfony cache
make clean       # Drop DB, stop server, remove vendor/ node_modules/ var/ (destructive)
make test.all    # ECS, PHPStan, PHPMD, PHPUnit, Behat, YAML/Twig/container linters
```

Individual test targets: `make test.phpunit.unit`, `make test.phpunit.integration`, `make test.phpunit.functional`, `make test.behat`, `make test.phpstan`, `make test.ecs`, etc.

### Local HTTPS and webhooks

For HiPay server-to-server notifications during local development, you need a **public HTTPS URL** (e.g. a tunneling tool). Configure the tunnel and set any required tokens in your `.env` files for the test application.

For **Xdebug**, use your platform’s PHP extension packages and start PHP with `XDEBUG_MODE=debug` when needed (see Symfony and PHP documentation).

## Source layout

```
src/
├── Client/                 # HiPay SDK client resolution per Account
├── Command/                # Payment Request bus commands
├── CommandHandler/         # New order, transaction info, state machine updates
├── CommandProvider/        # Maps gateway actions to Messenger commands
├── Entity/                 # Account, Transaction, SavedCard
├── Event/                  # Domain events (checkout, API, webhook)
├── EventListener/          # Admin menu, workflow decorators
├── EventSubscriber/        # Order lifecycle, webhook-driven behaviour
├── Factory/                # Saved cards, etc.
├── Fixture/                # Sample Account fixtures
├── Form/                   # Admin Account and gateway / product configuration
├── Logging/                # Dedicated HiPay log channel
├── Mailer/                 # Fraud suspicion notifications
├── Migrations/             # Doctrine migrations
├── OrderPay/Provider/      # PaymentRequest HTTP response (redirects)
├── Payment/                # HiPay status mapping, Sylius transitions
├── PaymentOrderRequest/    # Context factory, builders, processors
├── PaymentProduct/         # Product handlers + registry (card, extensible)
├── Processor/              # Cancel, manual capture, notification side effects
├── Provider/               # Account, transaction, payment request, products
├── RefundPlugin/           # Optional Sylius Refund Plugin integration
├── Resolver/               # Channel-based payment method filtering
├── ThreeDS/                # 3DS mode value object
├── Twig/                   # Live Components, HiPay Twig extension
├── Validator/              # Webhook HMAC validation
└── Webhook/                # Request parser, consumer, NotificationProcessor
```

## Quality

The project uses **ECS** (coding standard), **PHPStan**, **PHPMD**, **PHPUnit**, and **Behat**. Run `make test.all` before opening a pull request.

## License

Apache License — see [LICENSE](LICENSE.md).
