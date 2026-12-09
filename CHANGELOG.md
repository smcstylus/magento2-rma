# Changelog

All notable changes to this project are documented in this file.

The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

## [1.3.1] - 2026-12-09

### Changed

- Author identity and contact details (name Mihai-Călin SIMION, smcstylus@gmail.com, www.smcstylus.com); single author.

## [1.3.0] - 2026-11-17

### Added

- Customer return requests use native server pagination (10/20/50 per page), retaining owner filtering and newest-first order instead of truncating to 200 requests.

## [1.2.1] - 2026-11-14

### Fixed

- Requires SMCstylus_MainCore 1.30.5 or later. Since 1.2.0 every admin page of the module (Return Requests, Return Rules, Settings, Help, About) has a tab bar with the entries of its menu, shown only for the pages the admin role may open; it is a MainCore block, so with an older MainCore those pages failed to load.

## [1.2.0] - 2026-11-14

### Added

- Settings > Storefront URLs (store view): the return pages get addresses in the language of the store view, a base plus one key per page (default `/returns`, `/returns/guest`, `/returns/withdrawal`, …). Every link the module prints, `{{store url="smcrma/..."}}` links in CMS content and the email links use the keys of their store view; a new language needs only its keys. Form posts and downloads keep `/smcrma/...`, and the old `/smcrma/...` page addresses keep working.

## [1.1.3] - 2026-11-02

### Fixed

- Admin request page: the quick-reply script no longer breaks when the shop minifies HTML (production mode), which stopped the page from loading.

## [1.1.2] - 2026-11-02

### Added

- Settings > General > "Add the return links to the footer automatically" (store view, default Yes). Turn it off when the links sit in a footer menu (CMS block); the header and account links stay.

### Changed

- Help, layout comments and translations are theme-neutral; Help shows the HTML for both footer links in a CMS footer menu.

## [1.1.1] - 2026-11-01

First public release, under the MIT licence. Needs SMCstylus Main Core 1.20.1 or later.

### Added

- The EU online withdrawal function (Directive (EU) 2023/2673): a "Withdraw from contract here" link in the footer of every store view, a summary step and "Confirm withdrawal", for customers and guests. The statement follows the EU model withdrawal form, is stored as shown with the UTC time, and the acknowledgement email is always sent and built from the stored text.
- Return and complaint requests from the customer account or as a guest: products and quantities, reason, item condition, wanted resolution, comment and return policy consent.
- Guest access by order number, email and billing postcode or last name, with attempt limits, one generic error, a 30-minute order session and a private 180-day link in the emails.
- Eligibility by order status, delivery date, withdrawal and return periods in the store timezone, available quantity, and a product attribute for made-to-measure goods.
- Admin: Return Requests grid with quick filters and CSV export, a request page with quantities, item statuses, comments for the customer, internal notes and the full history, a manager per request, a Returns button and "Create Return" on the order page, and a link to Magento's credit memo form.
- Messages with attachments (JPG, JPEG, PNG, PDF; checked on content, images re-encoded) between the customer and the shop, internal notes and quick replies.
- Return Rules: periods per website and customer group, and days per wanted resolution.
- Tracking numbers with a configurable carrier list, a PDF return label uploaded (and deleted) by the admin, and a 1 to 5 rating after a request is resolved.
- Emails: withdrawal acknowledgement, return created, new request for the team, status changed, new message, and error alerts for the site administrator.
- Event `smcstylus_rma_guest_lookup_before` for captchas; works with SMCstylus Google Captcha custom URLs.
- Daily cron cleanup, Help and About pages in the admin, translations en, ro, fr, de, it.
