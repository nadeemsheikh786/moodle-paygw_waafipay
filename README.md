# WaafiPay payment gateway for Moodle (`paygw_waafipay`)

A Moodle payment gateway plugin for [WaafiPay](https://docs.waafipay.com/), the payment platform behind
mobile wallets such as EVC Plus, ZAAD and SAHAL in Somalia and East Africa.

It plugs into the Moodle **Payments subsystem**, so it works with every feature that charges money,
for example **Enrolment on payment** (`enrol_fee`).

Author: **Nadeem Sheikh**. License: GPL v3 or later.

> Status: beta. Tested with PHPUnit against Moodle 4.5 LTS on PostgreSQL. Not yet tested against
> the live WaafiPay sandbox, because that needs merchant credentials.

## Features

- **2 checkout modes** (chosen per payment account):
  - **Hosted Payment Page** (`HPP_PURCHASE`): the student goes to the WaafiPay page and comes back.
  - **Direct wallet push** (`API_PURCHASE`): the student approves a prompt on the phone and stays in Moodle.
- **Server-side price.** The amount comes from the payable item plus the gateway surcharge, never from the browser.
- **Verified completion.** The return page does not trust the redirect. It asks WaafiPay for the real
  status with `HPP_GETTRANINFO` and checks amount and currency before it delivers the order.
- **Signed webhooks.** `webhook.php` checks the `X-Webhook-Signature` HMAC-SHA256 over
  `timestamp.event_id.raw_body`, rejects old timestamps, and answers the unsigned `webhook.test` ping.
- **Exactly-once delivery.** The direct call, the browser return and the webhook can race.
  Completion runs under a Moodle lock and inside a DB transaction, and it is idempotent.
- **Privacy API** provider, a scheduled task that deletes old unfinished orders, and no wallet numbers stored.

## How it works

```
Student ── Pay ──> gateways_modal.js ── AJAX ──> paygw_waafipay_start_payment
                                                   │ create order (referenceid)
                         ┌─────────────────────────┴──────────────────────┐
                    mode = hpp                                       mode = direct
             HPP_PURCHASE -> hppUrl                          API_PURCHASE (waits for phone)
             browser -> WaafiPay page                          APPROVED -> complete_order()
             browser -> return.php?ref=...
             HPP_GETTRANINFO -> complete_order()
                                   ^
             WaafiPay ── webhook.php (HMAC) ──┘  (backup path, for example when the tab closes)
```

## Installation

1. Copy this folder to `payment/gateway/waafipay` (Moodle 4.5) or `public/payment/gateway/waafipay` (Moodle 5.1+).
2. Go to *Site administration > Notifications* to install.
3. Enable the gateway in *Site administration > Plugins > Payment gateways > Manage payment gateways*.
4. In *Site administration > Payments > Payment accounts*, add WaafiPay to an account and enter
   your Merchant UID and either the Store ID and HPP key (hosted page) or the API user ID and API key (direct).
5. Optional but recommended: register the webhook URL shown in the plugin settings with
   `WEBHOOK_REGISTER` (event type `authorization`) and paste the returned secret into the account.

## Development

```bash
# From the Moodle root
php admin/tool/phpunit/cli/init.php
vendor/bin/phpunit --testsuite paygw_waafipay_testsuite
npx grunt amd --root=payment/gateway/waafipay
```

The test suite has 34 tests (client, signature, webhook handler, orders, enrolment, external function).
CI runs `moodle-plugin-ci` on GitHub Actions (code checker, PHPDoc, mustache, grunt, PHPUnit).

## Known limits

- Currency is USD only, because WaafiPay merchant accounts settle in USD.
- Refunds (`HPP_REFUNDPURCHASE`) are not in the Moodle payment API, so they are not built in yet.
- The WaafiPay docs do not define the HPP redirect parameters, so the plugin ignores them and
  always confirms with `HPP_GETTRANINFO`.

## Related projects

- `waafipay-php`: framework-free PHP SDK for the same API.
- `waafipay-python`: Python SDK for the same API.
