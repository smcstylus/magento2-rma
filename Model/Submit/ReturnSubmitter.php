<?php
/**
 * SMCstylus_Rma – Return or complaint request from the storefront.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-rma
 */

declare(strict_types=1);

namespace SMCstylus\Rma\Model\Submit;

use Magento\Framework\Exception\LocalizedException;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\User\Model\User;
use SMCstylus\Rma\Model\Config;
use SMCstylus\Rma\Model\Eligibility;
use SMCstylus\Rma\Model\Mailer;
use SMCstylus\Rma\Model\Request;
use SMCstylus\Rma\Model\Statement;
use SMCstylus\Rma\Model\ViewToken;

class ReturnSubmitter
{
    public const COMMENT_MAX = 2000;

    /** @var Writer */
    private Writer $writer;

    /** @var Mailer */
    private Mailer $mailer;

    /** @var Config */
    private Config $config;

    /** @var ViewToken */
    private ViewToken $viewToken;

    /** @var AfterCommit */
    private AfterCommit $afterCommit;

    /** @var Eligibility */
    private Eligibility $eligibility;

    /** @var bool the last submit() could not send a customer email that was due (see mailFailed) */
    private bool $mailFailed = false;

    /**
     * @return bool true when the customer email due after the last submit() could not be sent
     */
    public function mailFailed(): bool
    {
        return $this->mailFailed;
    }

    public function __construct(Writer $writer, Mailer $mailer, Config $config, ViewToken $viewToken, AfterCommit $afterCommit, Eligibility $eligibility)
    {
        $this->eligibility = $eligibility;
        $this->writer = $writer;
        $this->mailer = $mailer;
        $this->config = $config;
        $this->viewToken = $viewToken;
        $this->afterCommit = $afterCommit;
    }

    /**
     * Only server-side order data is stored (posted sku/price are ignored). A quantity above what is left
     * is refused, never lowered. The same key again returns the first request and sends nothing.
     *
     * @param OrderInterface $order
     * @param array<int,array{qty: float|int|string, reason?: string, condition?: string, resolution?: string}> $items
     *        keyed by order item id
     * @param string $comment plain text, tags removed, cut to 2000 characters
     * @param bool $policyAccepted the "I have read the return policy" box
     * @param string $idempotencyKey from the form
     * @param int|null $customerId logged-in customer, null for a guest session; must own the order
     * @param bool $adminOverride admin creation: the time window is not checked (quantities and every other rule are); needs $admin
     * @param User|null $admin the admin creating the request: history actor, and no new-request notice to the admins
     * @return Request
     * @throws LocalizedException
     */
    public function submit(
        OrderInterface $order,
        array $items,
        string $comment,
        bool $policyAccepted,
        string $idempotencyKey,
        ?int $customerId,
        bool $adminOverride = false,
        ?User $admin = null
    ): Request {
        if ($adminOverride && (!$admin || !(int)$admin->getId())) {
            throw new LocalizedException(__('Only an administrator can create a request after the return period.'));
        }
        $storeId = (int)$order->getStoreId();
        if (!$this->config->isEnabled($storeId)) {
            throw new LocalizedException(__('Returns are not available for this order.'));
        }
        if ($customerId !== null && (int)$order->getCustomerId() !== $customerId) {
            throw new LocalizedException(__('This order cannot be found.'));
        }
        if (!$policyAccepted) {
            throw new LocalizedException(__('Please confirm that you have read the return policy.'));
        }
        $wanted = $this->validateLines($order, $items, $storeId, $adminOverride);
        $comment = self::plainText($comment);

        $build = function (OrderInterface $locked, array $eligible) use ($wanted, $comment): array {
            $rows = [];
            foreach ($wanted as $id => $line) {
                if (!isset($eligible[$id])) {
                    throw new LocalizedException(__('Some of the selected products can no longer be returned. Please reload the page.'));
                }
                if ($line['qty'] > $eligible[$id]->qtyAvailable) {
                    throw new LocalizedException(__('You can return at most %1 of "%2".',
                        $eligible[$id]->qtyAvailable, $eligible[$id]->name));
                }
                $rows[] = Writer::snapshot($locked, $id) + [
                    'order_item_id' => $id,
                    'qty_requested' => $line['qty'],
                    'reason' => $line['reason'],
                    'item_condition' => $line['condition'],
                    'resolution' => $line['resolution'],
                ];
            }
            $name = trim($locked->getCustomerFirstname() . ' ' . $locked->getCustomerLastname());
            if ($name === '' && $locked->getBillingAddress()) {
                $name = trim($locked->getBillingAddress()->getFirstname() . ' ' . $locked->getBillingAddress()->getLastname());
            }

            return [[
                'customer_email' => (string)$locked->getCustomerEmail(),
                'customer_name' => $name,
                'customer_comment' => $comment !== '' ? $comment : null,
            ], $rows];
        };
        if ($admin) {
            [$request, $created] = $this->writer->write($order, 'return', $idempotencyKey, $build, 'admin', (int)$admin->getId(),
                $adminOverride, trim($admin->getName()) ?: (string)$admin->getUserName());
        } else {
            [$request, $created] = $this->writer->write($order, 'return', $idempotencyKey, $build,
                $customerId !== null ? 'customer' : 'guest', $customerId);
        }
        $this->mailFailed = false;
        if ($created) {
            // no token is issued when the email is off: an unsent link would only sit in the table
            if ($this->config->sendReturnCreated((int)$order->getStoreId())) {
                $this->mailFailed = !$this->afterCommit->run($request, 'return_created',
                    fn () => $this->mailer->sendReturnCreated($request, $this->viewToken->link($request)));
            }
            // the admins are told about customer requests, not about the one an admin just made
            $admin || $this->afterCommit->run($request, 'admin_new', fn () => $this->mailer->wantsAdminNew($request)
                ? $this->mailer->sendAdminNew($request) : null);
        }

        return $request;
    }

    /**
     * Tags removed, control characters (except line breaks and tabs) dropped, at most COMMENT_MAX characters.
     * Format characters such as the zero-width joiner stay; characters above U+FFFF become U+FFFD (Statement::bmpOnly).
     *
     * @param string $text
     * @return string
     * @throws LocalizedException when the text is not valid UTF-8
     */
    public static function plainText(string $text): string
    {
        if (!mb_check_encoding($text, 'UTF-8')) {
            throw new LocalizedException(__('The comment contains invalid characters.'));
        }
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = (string)preg_replace('/[^\P{Cc}\n\t]+/u', '', str_replace("\r\n", "\n", $text));
        $text = Statement::bmpOnly($text);

        return mb_substr(trim($text), 0, self::COMMENT_MAX);
    }

    /**
     * Quantity and list codes, checked before any lock is taken. A list that is empty in the settings is not asked.
     * A fractional quantity only for a line sold in decimal quantities.
     *
     * @param OrderInterface $order
     * @param array $items
     * @param int $storeId
     * @param bool $ignoreWindow
     * @return array<int,array{qty: float, reason: ?string, condition: ?string, resolution: ?string}>
     * @throws LocalizedException
     */
    private function validateLines(OrderInterface $order, array $items, int $storeId, bool $ignoreWindow = false): array
    {
        $decimal = [];
        foreach ($order->getItems() as $orderItem) {
            $decimal[(int)$orderItem->getItemId()] = (bool)$orderItem->getIsQtyDecimal();
        }
        $lists = [];
        foreach (['reason' => 'reasons', 'condition' => 'conditions', 'resolution' => 'resolutions'] as $field => $kind) {
            // the return rules take resolutions away (0 days, or their own period is over)
            $lists[$field] = $field === 'resolution' ? $this->eligibility->resolutions($order, null, $ignoreWindow) : $this->config->getList($kind, $storeId);
        }
        $messages = [
            'reason' => __('Please choose a valid reason.'),
            'condition' => __('Please choose a valid item condition.'),
            'resolution' => __('Please choose a valid resolution.'),
        ];
        $out = [];
        foreach ($items as $id => $line) {
            $qty = is_array($line) ? ($line['qty'] ?? null) : null;
            if ((int)$id <= 0 || !is_numeric($qty) || (float)$qty <= 0) {
                throw new LocalizedException(__('Please enter a valid quantity.'));
            }
            if ((float)$qty != floor((float)$qty) && empty($decimal[(int)$id])) {
                throw new LocalizedException(__('Please enter a whole quantity.'));
            }
            $row = ['qty' => (float)$qty];
            foreach ($lists as $field => $codes) {
                $code = $line[$field] ?? null;
                if ($codes === [] && !($field === 'resolution' && $this->config->getList('resolutions', $storeId) !== [])) {
                    $row[$field] = null;
                } elseif (!is_string($code) || !array_key_exists($code, $codes)) {
                    throw new LocalizedException($messages[$field]);
                } else {
                    $row[$field] = $code;
                }
            }
            $out[(int)$id] = $row;
        }
        if ($out === []) {
            throw new LocalizedException(__('Please select at least one product.'));
        }

        return $out;
    }
}
