<div align="center">

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="media/readme/logo-light.svg">
  <img src="media/readme/logo.svg" alt="SMCstylus" width="72">
</picture>

# RMA

**Return requests and the EU online withdrawal function for Magento 2: a "withdraw from contract here" link and confirmation for customers and guests, returns and complaints from the account, admin processing with statuses, history and emails.**

[![Magento](https://img.shields.io/badge/Magento-2.4.6%20–%202.4.6--p15%20tested-EE672F?logo=magento&logoColor=white)](#requirements)
[![PHP](https://img.shields.io/badge/PHP-8.1%20–%208.4-777BB4?logo=php&logoColor=white)](#requirements)
[![License: MIT](https://img.shields.io/badge/License-MIT-2ea44f)](LICENSE)
![Languages](https://img.shields.io/badge/i18n-en%20·%20ro%20·%20fr%20·%20de%20·%20it-0a7bbb)

[What it does](#what-it-does) · [Requirements](#requirements) · [Install](#install) · [Features](#features) · [Configuration](#configuration)

<a href="media/readme/return-form.png"><img src="media/readme/return-form.png" alt="The return and withdrawal page of an order in the customer account" width="621"></a>

<sub>An order in the customer account: withdrawal from the contract above, return or complaint below.</sub>

</div>

---

## Why

Since 19 June 2026 every shop that sells online in the EU must offer a withdrawal function (Directive (EU) 2023/2673, article 11a of Directive 2011/83/EU): a clearly labelled link, a separate confirmation without extra steps, and an acknowledgement on a durable medium with the content of the statement and the time it was received. Guests must be able to use it too. RMA provides that function next to an ordinary return and complaint flow, and keeps every withdrawal as unchangeable evidence.

## What it does

| | |
| --- | --- |
| **Withdrawal function** | "Withdraw from contract here" in the footer of every store view, a summary, then "Confirm withdrawal". The statement follows the EU model withdrawal form, is stored exactly as shown with the UTC time, and the acknowledgement email is built from the stored text. |
| **Returns and complaints** | Products and quantities, reason, item condition, wanted resolution, comment and the return policy consent, from the account or as a guest. |
| **Guest access** | Order number, email and billing postcode or last name, limited attempts, one generic error, a 30-minute order session and a private 180-day link in the emails. |
| **Admin** | A grid with quick filters and CSV export, a request page with quantities, item statuses, comments for the customer, internal notes and the full history, and a Returns button on the order. |
| **Eligibility** | Order statuses, delivery date, withdrawal and return periods in the store timezone, available quantity, and a product attribute for made-to-measure goods. |

## Requirements

- Magento Open Source / Adobe Commerce 2.4.6 or later (tested up to 2.4.6-p15)
- PHP 8.1 – 8.4 (tested on 8.1)
- [SMCstylus_MainCore](https://github.com/smcstylus/magento2-main-core) 1.30.5 or later
- Magento's sales, customer, catalog, CMS and email modules, which ship with Magento
- No other module is required.

## Install

```bash
composer require smcstylus/module-rma
bin/magento module:enable SMCstylus_Rma
bin/magento setup:upgrade
bin/magento setup:di:compile   # production mode
bin/magento setup:static-content:deploy <your locales>   # production mode
bin/magento cache:flush
```

Then, in **Stores → Configuration → SMCstylus → Return Requests**:

1. General: the order statuses that mean "delivered", the periods, and the Return Policy Page of each store view.
2. Emails: the admin recipients (none by default).
   Messages and Attachments: make sure PHP `upload_max_filesize` and `post_max_size` are at least the per-file limit (default 5 MB).
3. Fill **General → Store Information** for every store view: it is printed as the trader in the withdrawal statement.
4. Mention the withdrawal function in the terms and conditions of every store view.
5. If the theme has no `footer_links` block, the links are printed at the end of the footer; to place the legal link in a footer column, see [Storefront](#storefront).

Update: `composer update smcstylus/module-rma`, then `setup:upgrade`, `setup:di:compile`, `cache:flush`. After 1.1.0, give the new ACL resources (Messages and Attachments, Return Rules, Create Return Requests from an Order) to every custom admin role.

## Features

### Withdrawal

The footer link (translated: RO "Retrage-te din contract aici", FR "Renoncer au contrat ici", DE "Vertrag widerrufen", IT "Recedi dal contratto qui") opens the order lookup, which works for guests and customers alike; customers can also start from their order. Step 1 shows the order, the products, the name and the email for the acknowledgement, with nothing pre-ticked. Step 2 shows the statement exactly as it will be stored and the button "Confirm withdrawal" (RO "Confirmă retragerea", FR "Confirmer la rétractation", DE "Widerruf bestätigen", IT "Conferma recesso").

On confirmation the statement, the UTC time and a hash of the IP address are stored. The acknowledgement email leaves at once and cannot be turned off. A double click creates one request and one email. Withdrawal requests cannot be deleted in the admin.

### Returns

<a href="media/readme/my-returns.png"><img src="media/readme/my-returns.png" alt="My Returns in the customer account" width="621"></a>

<sub>My Returns: a new request for an order, and the list of requests with their status.</sub>

A return asks, per product, for the quantity, a reason, the item condition and the wanted resolution, plus an optional comment (text only, at most 2,000 characters) and the return policy consent. The request page shows the status, the products, the history visible to the customer and the comments of the shop; the customer can cancel while it is pending.

### Guest access

<a href="media/readme/order-lookup.png"><img src="media/readme/order-lookup.png" alt="The order lookup for guests" width="921"></a>

<sub>The order lookup: order number, email and billing postcode or last name.</sub>

The email is compared without letter case, the postcode without spaces and the last name without accents. A failed lookup always gives the same message. Limits: 5 lookups per 15 minutes per visitor address and 10 per day per order number. A successful lookup opens that order only, for 30 minutes; nobody is logged in. Request numbers (`RMA-000123`) never open a request on their own.

**Captcha.** The lookup form posts to `smcrma/guest/lookuppost`. If you use SMCstylus Google Captcha, add that path (`smcrma/guest/lookuppost`) to its "custom URLs": it then shows the widget and checks the token itself, and this module needs nothing else. Any other captcha can listen to the event `smcstylus_rma_guest_lookup_before` (data: `request`, `result`); setting `blocked` (and optionally `message`) on the `result` object stops the lookup before it is tried or counted. With no listener nothing changes.

### Storefront

- Header "My Returns", footer "Return Requests" and the legal withdrawal link.
- Page addresses in the language of each store view (Settings > Storefront URLs), also in the email links; a new language needs only its keys in the settings.
- Customer account: "My Returns", a "Create Return" button on the order page, a Returns column in My Orders.
- Product page and cart: "Withdrawal within 14 days of delivery · Return within 30 days" (the same for every visitor, so the page stays cacheable). Account and lookup pages are never cached.

To show the legal link inside a CMS block (a footer column, for example):

```
{{block class="SMCstylus\Rma\Block\WithdrawalLink"}}
```

### Admin

The Return Requests grid has filters, quick filters (Open, Pending, Archived, All) and the native CSV export; there is no delete. The request page shows the order, the products with requested, approved and received quantities and their own status, the customer comment, the stored statement, the status change with a comment for the customer (optionally emailed), an internal note and the full history. A Returns button on the admin order page lists the requests of that order, and a "Create Return" button (ACL "Create Return Requests from an Order") opens a form with the order lines: the admin may create a return after the customer's period has ended (the history notes it as an administrator override, with the admin's name), but never above the quantity left. Each request can have a manager (an active admin user; a grid column and filter, and the change is in the history). Once a request is received or resolved and the order can still be credited, "Create credit memo" opens Magento's own credit memo form for the order; the quantities are not filled in (that would need an override of the core).

### Messages and attachments

Every request has a message thread between the customer (or guest) and the shop, on the request page. Attachments are JPG, JPEG, PNG and PDF only, checked on their content; images are re-encoded. Limits per message and per request are set in Settings. Files live in `var/smcstylus/rma/` and are served only through the module to the owner of the request and to admins. Admins can write internal notes (never shown to the customer), pick quick replies defined per store view, and a customer message emails the team at most once every 10 minutes per request.

### Return rules

Return Rules give different periods to different websites and customer groups, and a number of days per wanted resolution (0 days = not offered, missing = the rule default, rule default 0 = no limit, empty website or group list = all). The first active rule by priority applies; the withdrawal is never affected, and the product and cart text uses the general setting.

### Tracking, return label and feedback

When a request is approved, received or resolved, customer and admin can add tracking numbers with a carrier from a configurable list. The admin can upload a PDF return label for the customer to download. After a request is resolved the customer can rate it from 1 to 5 with a comment; the rating is a grid column.

### Emails

Withdrawal acknowledgement (always), return created (setting), new request to the admin recipients (none by default), and status changed (per status, or when the admin asks). They are sent from the order's store in its language; each template can be replaced in Marketing → Email Templates. Customer data never goes into an email header.

## Configuration

Stores → Configuration → SMCstylus → Return Requests.

| Setting | Default |
| --- | --- |
| Enable Return Requests | Yes |
| Eligible Order Statuses | complete, delivered, first_reminder, review_request |
| Withdrawal Period / Return Period (days) | 14 (never lower) / 30 (0 = no limit) |
| Delivery Fallback (days after shipment) | 3 |
| Return information on product page / in cart | Yes / Yes |
| Return Policy Page (per store view) | none |
| Storefront URLs: base and one key per page (per store view) | returns · my-returns · new · view · guest · order · request · withdrawal |
| Reasons, Conditions, Resolutions | 8 / 3 / 3 rows, translated |
| Statuses: label per store view, colour, email | default labels; emails on Approved, Resolved, Rejected |
| Notification recipients (team that handles orders) | empty (nothing sent) |
| Email the Customer When a Return Is Created | Yes |
| Order Lookups per IP / window / per order per day | 5 / 15 minutes / 10 |
| View Link Validity (days) | 180 |
| Messages: files per message / MB per file / files per request / MB per request | 5 / 5 / 30 / 50 |
| Messages: files per order / MB per order (all requests of the order, canceled ones included) | 100 / 150 |
| Quick replies, Carriers (per store view) | none / one default carrier |

The visitor address comes from Main Core `VisitorIp`, which trusts the Cloudflare header only for requests from Cloudflare. Behind another proxy, configure the web server's real IP, or every visitor shares one lookup limit.

## Uninstall

```bash
bin/magento module:disable SMCstylus_Rma
composer remove smcstylus/module-rma
bin/magento setup:upgrade
```

Left behind: the tables `smcstylus_rma_request`, `smcstylus_rma_request_item`, `smcstylus_rma_history`, `smcstylus_rma_view_token`, `smcstylus_rma_attempt`, `smcstylus_rma_message`, `smcstylus_rma_file`, `smcstylus_rma_rule` and `smcstylus_rma_tracking`, the uploaded files in `var/smcstylus/rma/`, the settings under `smc_rma/*`, and the product attribute `smc_rma_no_withdrawal`. Keep the withdrawal requests as long as the law requires before dropping them.

## Where things are

- **SMCstylus → Return Requests** — Return Requests, Settings, Help, About
- **Stores → Configuration → SMCstylus → Return Requests**
- Storefront pages: `/<base>/<page key>` from Settings > Storefront URLs, in the language of each store view (default `/returns/guest`, `/returns/withdrawal`, …); `/smcrma/...` keeps working
- Log: `var/log/smcstylus_rma.log`
- Cron: `smcstylus_rma_cleanup` at 03:17 (old lookup attempts, expired view links)

## Links

- Repository: <https://github.com/smcstylus/magento2-rma>
- Changelog: [CHANGELOG.md](CHANGELOG.md)
- Issues: <https://github.com/smcstylus/magento2-rma/issues>
- Packagist: <https://packagist.org/packages/smcstylus/module-rma>

## License

MIT. See [LICENSE](LICENSE).

© Mihai-Călin SIMION · smcstylus@gmail.com · [www.smcstylus.com](https://www.smcstylus.com) · [github.com/smcstylus](https://github.com/smcstylus)
