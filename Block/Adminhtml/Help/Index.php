<?php
/**
 * SMCstylus_Rma – Help page block.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-rma
 */

declare(strict_types=1);

namespace SMCstylus\Rma\Block\Adminhtml\Help;

use SMCstylus\MainCore\Block\Adminhtml\AbstractHelp;

class Index extends AbstractHelp
{
    /**
     * @inheritdoc
     */
    public function getModuleSystemName(): string
    {
        return 'SMCstylus_Rma';
    }

    /**
     * @inheritdoc
     */
    public function getIconClass(): string
    {
        return 'ri-arrow-go-back-line';
    }

    /**
     * @inheritdoc
     */
    public function getConfigUrl(): ?string
    {
        return $this->getUrl('adminhtml/system_config/edit', ['section' => 'smc_rma']);
    }

    /**
     * @inheritdoc
     */
    public function getAboutUrl(): ?string
    {
        return $this->getUrl('smcrma/about/index');
    }

    /**
     * @inheritdoc
     */
    public function getDocSections(): array
    {
        return [
            [
                'id' => 'overview',
                'title' => (string)__('1. Overview'),
                'blocks' => [
                    ['type' => 'p', 'text' => (string)__('Return Requests lets a customer, or a guest with the order details, withdraw from a purchase or ask for a return. Under Settings you choose which order statuses are eligible, the withdrawal and return periods, and the lists of reasons, conditions and resolutions.')],
                    ['type' => 'p', 'text' => (string)__('There are two kinds of request. A withdrawal is the legal right to cancel a distance purchase within 14 days of delivery: no reason, no photos, no account. A return is a return or a complaint (defect, wrong product, damage) with a reason, the item condition and the wanted resolution. Both are processed in the same grid.')],
                    ['type' => 'p', 'text' => (string)__('The menu is SMCstylus > Return Requests: Return Requests (the grid), Settings, Help and About. A "Returns" button on the admin order page lists the requests of that order.')],
                ],
            ],
            [
                'id' => 'eligibility',
                'title' => (string)__('2. Which orders and products can be requested'),
                'blocks' => [
                    ['type' => 'p', 'text' => (string)__('A return needs one of the Eligible Order Statuses (Settings > General). A withdrawal is possible in every order status except canceled and closed, from the order on, before shipping too: the law counts the right from the contract. The periods are counted from the delivery date, in the timezone of the order\'s store: the return period ends at the end of its last day, the withdrawal period 3 hours later (the stores run on Europe/Bucharest, customers in France or Germany are 1 or 2 hours behind). While nothing is shipped or delivered the withdrawal has no deadline yet.')],
                    ['type' => 'h3', 'text' => (string)__('The delivery date')],
                    ['type' => 'ol', 'items' => [
                        (string)__('The moment the order got the status "delivered" in its status history.'),
                        (string)__('Otherwise the date of the first shipment plus Delivery Fallback (days after shipment), 3 by default.'),
                        (string)__('Otherwise the order date.'),
                    ]],
                    ['type' => 'note', 'text' => (string)__('The "delivered" status is set when the order is marked delivered, usually later than the real delivery. The window is then a little longer than the law requires, never shorter.')],
                    ['type' => 'h3', 'text' => (string)__('The quantity of each product')],
                    ['type' => 'p', 'text' => (string)__('Return: available = shipped (at most ordered minus canceled), minus refunded, minus what is already in a request that is not rejected, canceled or resolved; products not shipped yet cannot be returned. Withdrawal: the same without the shipped limit (ordered minus canceled, minus refunded, minus requested). Simple products of configurables are listed with the parent name. Virtual and downloadable products are shown with the reason and cannot be selected.')],
                    ['type' => 'p', 'text' => (string)__('A product with "No right of withdrawal (made to measure or personalised)" = Yes (product attribute, default No) is left out of the withdrawal with the text "Made to order — no right of withdrawal". A return for a defect stays possible.')],
                ],
            ],
            [
                'id' => 'withdrawal',
                'title' => (string)__('3. Withdrawal: what the law asks and what the module does'),
                'blocks' => [
                    ['type' => 'p', 'text' => (string)__('Since 19 June 2026 a shop that sells online must offer a withdrawal function (Directive (EU) 2023/2673, new article 11a of Directive 2011/83/EU, transposed in each country). The module provides it:')],
                    ['type' => 'ul', 'items' => [
                        (string)__('A link "Withdraw from contract here" in the footer of every store view, translated: RO "Retrage-te din contract aici", FR "Renoncer au contrat ici", DE "Vertrag widerrufen", IT "Recedi dal contratto qui". It opens the order lookup, which works without an account because guests can order too.'),
                        (string)__('Step 1 shows the order, the products that can be withdrawn (all selected; the customer may untick some, at least one stays), the name and the email for the acknowledgement. No consent box is pre-ticked and nothing else is asked. "Back" on step 2 keeps what was typed and selected.'),
                        (string)__('Step 2 shows the statement exactly as it will be stored and the button "Confirm withdrawal" (RO "Confirmă retragerea", FR "Confirmer la rétractation", DE "Widerruf bestätigen", IT "Conferma recesso").'),
                        (string)__('On confirmation the statement text, the UTC time and a hash of the IP address are stored and cannot be changed. The acknowledgement email leaves at once, built from the stored text with the date and time of receipt. It cannot be turned off.'),
                        (string)__('The statement follows the model withdrawal form of Directive 2011/83/EU, Annex I(B), in the language of the order\'s store: trader, the products, order number, order date, the date received (only when the order has a real "delivered" status entry), the consumer name and email.'),
                        (string)__('Every email sent when a request is created leaves an internal history row ("Email sent" or "Email NOT sent"). When the last attempt failed, the request page shows a warning: check the email settings and contact the customer another way.'),
                        (string)__('Withdrawal requests cannot be deleted in the admin: they are legal evidence. Close them through the status.'),
                    ]],
                    ['type' => 'h3', 'text' => (string)__('Outside the module: checklist')],
                    ['type' => 'ul', 'items' => [
                        (string)__('Terms and conditions and the policy pages of each store view must mention the withdrawal function. Without that the withdrawal period is extended to 12 months and 14 days.'),
                        (string)__('Goods that cannot normally be returned by post (pallets, heavy goods): the pre-contract information must give the return cost or an estimate of it (article 6(1)(i)).'),
                        (string)__('The button texts per country follow the national laws as published in the press and by law firms. Check them in the official journals before going live; for Romania, OUG 18/2026 in Monitorul Oficial.'),
                        (string)__('Store information (Stores > Configuration > General > Store Information: name, address, country) is printed as the trader in the statement. Fill it for each store view.'),
                    ]],
                ],
            ],
            [
                'id' => 'returns',
                'title' => (string)__('4. Returns and the storefront'),
                'blocks' => [
                    ['type' => 'p', 'text' => (string)__('A return asks for products and quantities, a reason, the item condition and the wanted resolution per product, an optional comment (text only, at most 2,000 characters) and "I have read the return policy", which links to the Return Policy Page of the store view.')],
                    ['type' => 'ul', 'items' => [
                        (string)__('Header: "My Returns" (some themes show it in the account dropdown, for logged-in customers).'),
                        (string)__('Footer: "Return Requests" (My Returns for a customer, the order lookup for a guest) and the legal withdrawal link.'),
                        (string)__('Customer account: "My Returns" in the navigation, a "Create Return" button on the order page and a Returns column in My Orders.'),
                        (string)__('Request page: status, products, the history the customer may see and the admin comments. The customer can cancel while the request is pending.'),
                        (string)__('Product page and cart: "Withdrawal within 14 days of delivery · Return within 30 days" (Settings > General). The text is the same for every visitor, so the page stays in the full page cache. The account and lookup pages are never cached.'),
                    ]],
                    ['type' => 'h3', 'text' => (string)__('Footer links')],
                    ['type' => 'p', 'text' => (string)__('Some themes have no "footer_links" block; the module then prints its two footer links in one row at the end of the footer container. To place them in a footer menu instead, turn off "Add the return links to the footer automatically" (Settings > General) and add these two items to the CMS block of that menu (the labels are yours to write, in the language of the store view):')],
                    ['type' => 'code', 'text' => '<li><a href="{{store url="smcrma/guest/lookup"}}">Withdraw from contract here</a></li>' . "\n"
                        . '<li><a href="{{store url="smcrma/requests"}}">Return Requests</a></li>'],
                    ['type' => 'p', 'text' => (string)__('The legal link alone can also be printed with this directive, translated, and nothing when the module is disabled for the store view:')],
                    ['type' => 'code', 'text' => '{{block class="SMCstylus\\Rma\\Block\\WithdrawalLink"}}'],
                    ['type' => 'h3', 'text' => (string)__('Addresses in the language of the store view')],
                    ['type' => 'p', 'text' => (string)__('Settings > Storefront URLs holds the URL keys of the return pages for each store view: a base (e.g. "returns") and one key per page, so the withdrawal form is /returns/withdrawal in English and can be /retours/retractation in French. Every link the module prints, the {{store url="smcrma/..."}} links in CMS blocks and the links in the emails get the keys of their store view. A new language needs no code: set the keys on its store view. Form posts and downloads keep /smcrma/..., and the old /smcrma/... page addresses keep working.')],
                ],
            ],
            [
                'id' => 'guest',
                'title' => (string)__('5. Guest access and security'),
                'blocks' => [
                    ['type' => 'ul', 'items' => [
                        (string)__('The lookup asks for the order number, the email of the order (any letter case) and the billing postcode (spaces ignored) or the billing last name (accents and case ignored).'),
                        (string)__('A failed lookup always gives the same message, so nobody learns which field was wrong. Limits (Settings > Guest Access): 5 lookups per 15 minutes per visitor address and 10 per day per order number.'),
                        (string)__('A successful lookup opens only that order, for 30 minutes, in the visitor\'s session. Nobody is logged in.'),
                        (string)__('Guest emails carry a private link to the request, valid 180 days. Only a hash of the link is stored; the page shows that request only.'),
                        (string)__('Request numbers (RMA-000123) are only for display. The storefront never opens a request by its number alone.'),
                    ]],
                    ['type' => 'warn', 'text' => (string)__('The visitor address comes from Main Core VisitorIp, which trusts the Cloudflare header only when the request comes from Cloudflare. If the web server sees a proxy address for every visitor, all visitors share one lookup limit.')],
                ],
            ],
            [
                'id' => 'statuses',
                'title' => (string)__('6. Statuses and the grid'),
                'blocks' => [
                    ['type' => 'table', 'head' => [(string)__('Status'), (string)__('Meaning')], 'rows' => [
                        [(string)__('Pending'), (string)__('New request, not reviewed yet. Only now can the customer cancel it.')],
                        [(string)__('Approved'), (string)__('Accepted; the products may be sent back.')],
                        [(string)__('Received'), (string)__('The products are back.')],
                        [(string)__('Resolved'), (string)__('Refunded, exchanged or repaired. The quantities are free again for a new request.')],
                        [(string)__('Rejected'), (string)__('Refused.')],
                        [(string)__('Canceled'), (string)__('Canceled by the customer; it cannot be reopened.')],
                    ]],
                    ['type' => 'p', 'text' => (string)__('The codes are fixed. Settings > Statuses sets, per store view, the label customers see (empty uses the translated default), the badge colour and whether the customer gets an email when a request moves to that status (default: Approved, Resolved, Rejected).')],
                    ['type' => 'p', 'text' => (string)__('Each product of a request has its own status (Pending, Approved with the approved quantity, Received with the received quantity, Rejected), shown with the same labels as the request statuses. The admin chooses the request status; the page only warns when it does not match the products.')],
                    ['type' => 'p', 'text' => (string)__('Quick filters above the grid: Open (not archived), Pending, Archived (resolved, rejected, canceled) and All. A quick filter is combined with the Status column filter: Archived plus Status = Pending shows nothing.')],
                    ['type' => 'p', 'text' => (string)__('The request page shows the order, the products with requested, approved and received quantities, the customer comment, the stored statement of a withdrawal, a status change with a comment for the customer (optionally emailed), an internal note never shown to the customer, and the full history: who, what and when.')],
                    ['type' => 'warn', 'text' => (string)__('The CSV export of the grid contains text typed by customers. A value that starts with =, +, - or @ can be read as a formula by a spreadsheet: open the file as text, or do not enable macros and links.')],
                ],
            ],
            [
                'id' => 'emails',
                'title' => (string)__('7. Emails'),
                'blocks' => [
                    ['type' => 'p', 'text' => (string)__('Emails are sent from the order\'s store, in its language, with the sender chosen in Settings > Emails. Each template can be replaced by a copy made in Marketing > Email Templates.')],
                    ['type' => 'ul', 'items' => [
                        (string)__('Withdrawal acknowledgement, to the customer: always.'),
                        (string)__('Return created, to the customer: Email the Customer When a Return Is Created (default Yes).'),
                        (string)__('New request, to the Notification recipients (the orders team mailbox, e.g. orders@example.com): none by default, so nothing is sent until addresses are entered.'),
                        (string)__('Technical errors, to the Error alert recipients (the site administrator, not the orders team): a withdrawal acknowledgement or notification that could not be sent, or an unexpected error while a customer submitted a request. At most one email per kind per hour; empty = errors are only logged.'),
                        (string)__('Status changed, to the customer: for the statuses ticked in Settings > Statuses, or when the admin ticks "Notify the customer by email" with a comment.'),
                    ]],
                ],
            ],
            [
                'id' => 'messages',
                'title' => (string)__('8. Messages and attachments'),
                'blocks' => [
                    ['type' => 'p', 'text' => (string)__('Each request has a message thread between the customer and the shop. The customer (or the guest with the order session or the private link) writes on the request page; the admin answers on the request page. Messages are plain text, at most 4,000 characters.')],
                    ['type' => 'ul', 'items' => [
                        (string)__('Attachments: only JPG, JPEG, PNG and PDF are accepted, for customers and admins alike. The file type is checked on the content, not on the name; images are re-encoded and PDFs are stored as uploaded.'),
                        (string)__('Limits (Settings > Messages and Attachments): files and size per message (default 5 files, 5 MB each) and per request (default 30 files, 50 MB in total). A customer can post at most 10 messages per hour on one request.'),
                        (string)__('Files are stored in var/smcstylus/rma/ and are served only through the module, to the owner of the request and to admins with the Messages ACL. The folder must not be reachable from the web.'),
                        (string)__('Internal notes: an admin message with "Internal note" ticked is never shown to the customer and sends no email.'),
                        (string)__('Quick replies (Settings > Messages and Attachments, per store view): a code and a text; the select above the message box fills the box with the text, which the admin can edit before sending.'),
                        (string)__('An admin message sends an email to the customer with the link to the request. A customer message sends an email to the notification recipients, at most one every 10 minutes per request; the other messages are only in the thread.'),
                        (string)__('A canceled request does not accept customer messages; the admin can still write.'),
                    ]],
                ],
            ],
            [
                'id' => 'rules',
                'title' => (string)__('9. Return rules'),
                'blocks' => [
                    ['type' => 'p', 'text' => (string)__('Return Rules (SMCstylus > Return Rules) set different periods for different customers and, per wanted resolution, how many days are allowed. They apply to returns only: the withdrawal is never affected.')],
                    ['type' => 'ul', 'items' => [
                        (string)__('The first active rule that matches the order wins: rules are checked by priority (lowest number first), then by id. No matching rule means the general settings.'),
                        (string)__('Websites and customer groups: an empty list means all websites or all groups. A guest counts as the group "NOT LOGGED IN".'),
                        (string)__('Days per resolution: 0 days means the resolution is not offered; a resolution that is not listed uses the rule\'s default days; a default of 0 means no limit; with no default the general Return Period applies.'),
                        (string)__('If a rule offers no resolution at all, the order cannot be returned. The server refuses a resolution that is not offered or whose period is over.'),
                        (string)__('The return text on the product page and in the cart does not depend on rules: it uses the general Return Period setting.'),
                    ]],
                ],
            ],
            [
                'id' => 'shipping',
                'title' => (string)__('10. Tracking, return label and feedback'),
                'blocks' => [
                    ['type' => 'ul', 'items' => [
                        (string)__('Tracking numbers: when a request is approved, received or resolved, the customer or the admin adds a carrier (from the list in Settings > Shipping) and a number (letters, digits, spaces and hyphens, at most 64 characters). At most 10 per request. The customer can remove only their own numbers, and only while the request is approved; the admin can remove any. The first number added by the customer is noted in the history as "shipped".'),
                        (string)__('Return label: the admin can upload one PDF per request (a new upload replaces the old one) or delete it; the customer downloads it from the request page.'),
                        (string)__('Feedback: once a request is resolved the customer can give a rating from 1 to 5 and a comment (at most 1,000 characters), once. It shows on the request page and in the grid column Rating.'),
                        (string)__('No email is sent for tracking numbers, labels or ratings; they show on the request page and in the history.'),
                    ]],
                ],
            ],
            [
                'id' => 'adminCreate',
                'title' => (string)__('11. Creating a request from the admin, manager and credit memo'),
                'blocks' => [
                    ['type' => 'ul', 'items' => [
                        (string)__('"Create Return" on the admin order page (ACL "Create Return Requests from an Order") opens a form with the order lines. Leave the quantity empty for products that are not returned. The request is created as if the customer had made it, and the customer gets the "Return created" email when that setting is on.'),
                        (string)__('Override: the admin may create a return after the customer\'s period has ended. The quantity left is never exceeded. When a line is really past its period the history records, for the team only, an "administrator override" with the admin\'s name and the products.'),
                        (string)__('Manager: each request can have a manager, an active admin user, chosen on the request page. The grid has a Manager column and filter; a change is written in the history (internal).'),
                        (string)__('Credit memo: when a request is received or resolved and the order can still be credited, "Create credit memo" opens Magento\'s own credit memo form for the order (it needs the Magento credit memo permission). The quantities are not filled in.'),
                    ]],
                ],
            ],
            [
                'id' => 'captcha',
                'title' => (string)__('12. Captcha and permissions'),
                'blocks' => [
                    ['type' => 'p', 'text' => (string)__('Captcha on the guest lookup: with SMCstylus Google Captcha, add smcrma/guest/lookuppost to its custom URLs (Stores > Configuration > SMCstylus > Google Captcha). It then shows the widget and checks the token itself. Other captchas can listen to the event smcstylus_rma_guest_lookup_before and set blocked on the result.')],
                    ['type' => 'warn', 'text' => (string)__('New permissions (System > Permissions > User Roles > Role Resources, SMCstylus > Return Requests): Messages and Attachments, Return Rules and Create Return Requests from an Order. Administrators have them automatically; every custom role must be given the ones it needs, or its users will not see the Messages section, the Return Rules menu or the Create Return button.')],
                ],
            ],
        ];
    }
}
