# Changelog

All notable changes to the Qasimha PrestaShop module are documented here. The format follows
Keep a Changelog; the project uses semantic versioning.

## [Unreleased]

## [0.1.0] - 2026-09-26

### Added

- Payment module `qasimha` for PrestaShop 8.0+ / PHP 8.1+: "Qasimha — pay in instalments" as a
  payment option, with sandbox/production environments, secret keys encrypted at rest, a
  publishable key for the widget, per-environment webhook secrets, an order amount range, widget
  switches, a debug log, a Test-connection button and a Register-webhook button that creates the
  endpoint through the API and stores its secret.
- Order state "Qasimha — awaiting checkout"; `PS_OS_PAYMENT`, `PS_OS_CANCELED`, `PS_OS_ERROR` and
  `PS_OS_REFUND` reused; tables `qasimha_order` and `qasimha_webhook_event`.
- Validation controller: the PrestaShop order is created in the awaiting state, the checkout
  session is built from it with both basket identities kept to the halala, and the shopper is sent
  to the hosted checkout; existing session on a duplicate reference, one neutral line on a decline.
- Return and cancel controllers that read the Qasimha order back and mark the PrestaShop order paid
  only on `Confirmed` with a matching reference and total; the cart is restored when the shopper
  cancels or is declined.
- Webhook controller with signature verification for both header formats, event-id
  de-duplication, order re-read, refund notes, void/expiry cancellation, JSON answers.
- Fulfilment when the order is shipped (idempotent), refund through Qasimha when a credit slip is
  added with the API message shown verbatim on refusal, cancellation of an open checkout when the
  order is cancelled in the back office.
- Bundled instalment widget on product, cart and checkout pages; Qasimha card on the order page.
- English and Arabic translations (legacy arrays and XLIFF).
