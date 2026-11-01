<?php
/**
 * SMCstylus_Rma – Settings reader.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-rma
 */

declare(strict_types=1);

namespace SMCstylus\Rma\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Serialize\SerializerInterface;
use Magento\Store\Model\ScopeInterface;

class Config
{
    private const PREFIX = 'smc_rma/';
    public const MIN_WITHDRAWAL_DAYS = 14;
    public const STATUSES = ['pending', 'approved', 'received', 'resolved', 'rejected', 'canceled'];
    public const LIST_KINDS = ['reasons', 'conditions', 'resolutions'];

    /** @var ScopeConfigInterface */
    private ScopeConfigInterface $scopeConfig;

    /** @var SerializerInterface */
    private SerializerInterface $serializer;

    /**
     * @param ScopeConfigInterface $scopeConfig
     * @param SerializerInterface $serializer
     */
    public function __construct(ScopeConfigInterface $scopeConfig, SerializerInterface $serializer)
    {
        $this->scopeConfig = $scopeConfig;
        $this->serializer = $serializer;
    }

    /**
     * @param int|null $storeId
     * @return bool
     */
    public function isEnabled(?int $storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag(self::PREFIX . 'general/enabled', ScopeInterface::SCOPE_STORE, $storeId);
    }

    /**
     * Automatic footer row ("Return Requests" + the withdrawal link); off when the links sit in a CMS footer menu.
     *
     * @param int|null $storeId
     * @return bool
     */
    public function showFooterLinks(?int $storeId = null): bool
    {
        return $this->isEnabled($storeId)
            && $this->scopeConfig->isSetFlag(self::PREFIX . 'general/footer_links', ScopeInterface::SCOPE_STORE, $storeId);
    }

    /**
     * Order statuses that may be withdrawn or returned.
     *
     * @return string[]
     */
    public function getEligibleStatuses(): array
    {
        return $this->csv($this->value('general/eligible_statuses'));
    }

    /**
     * Withdrawal period in days, never below the legal 14.
     *
     * @param int $storeId
     * @return int
     */
    public function getWithdrawalDays(int $storeId): int
    {
        return max(self::MIN_WITHDRAWAL_DAYS, (int)$this->value('general/withdrawal_days', $storeId));
    }

    /**
     * Return period in days, 0 = no limit.
     *
     * @param int $storeId
     * @return int
     */
    public function getReturnDays(int $storeId): int
    {
        return max(0, (int)$this->value('general/return_days', $storeId));
    }

    /**
     * @param int $storeId
     * @return bool
     */
    public function showOnProduct(int $storeId): bool
    {
        return $this->isEnabled($storeId)
            && $this->scopeConfig->isSetFlag(self::PREFIX . 'general/show_on_product', ScopeInterface::SCOPE_STORE, $storeId);
    }

    /**
     * @param int $storeId
     * @return bool
     */
    public function showInCart(int $storeId): bool
    {
        return $this->isEnabled($storeId)
            && $this->scopeConfig->isSetFlag(self::PREFIX . 'general/show_in_cart', ScopeInterface::SCOPE_STORE, $storeId);
    }

    /**
     * Days after the first shipment when the order has no delivery date.
     *
     * @return int
     */
    public function getDeliveryFallbackDays(): int
    {
        return max(0, (int)$this->value('general/delivery_fallback_days'));
    }

    /**
     * Code => label of reasons, conditions or resolutions; labels are translated when they match a shipped phrase.
     *
     * @param string $kind reasons|conditions|resolutions
     * @param int $storeId
     * @return array<string,string>
     */
    public function getList(string $kind, int $storeId): array
    {
        if (!in_array($kind, self::LIST_KINDS, true)) {
            throw new \InvalidArgumentException('Unknown list: ' . $kind);
        }

        return array_map(static fn (string $label) => (string)__($label), $this->codeRows('lists/' . $kind, $storeId));
    }

    /**
     * Ready-made admin replies: code => text, as typed in the settings (not translated).
     *
     * @param int $storeId
     * @return array<string,string>
     */
    public function getQuickReplies(int $storeId): array
    {
        return $this->codeRows('messages/quick_replies', $storeId);
    }

    /**
     * Carriers for the tracking number of a return: code => label, as typed in the settings.
     *
     * @param int $storeId
     * @return array<string,string>
     */
    public function getCarriers(int $storeId): array
    {
        return array_map(static fn (string $label) => (string)__($label), $this->codeRows('shipping/carriers', $storeId));
    }

    /**
     * @return int files allowed on one message, 1 to 10
     */
    public function getMaxFiles(): int
    {
        return min(10, max(1, (int)$this->value('messages/max_files')));
    }

    /**
     * @return int bytes allowed per file, 1 to 20 MB
     */
    public function getMaxFileBytes(): int
    {
        return min(20, max(1, (int)$this->value('messages/max_size_mb'))) * 1048576;
    }

    /**
     * @return int files kept on one request (all messages), 1 to 200
     */
    public function getMaxRequestFiles(): int
    {
        return min(200, max(1, (int)$this->value('messages/max_request_files')));
    }

    /**
     * @return int bytes kept on one request (all messages), 1 to 500 MB
     */
    public function getMaxRequestBytes(): int
    {
        return min(500, max(1, (int)$this->value('messages/max_request_mb'))) * 1048576;
    }

    /**
     * @return int files kept on all requests of one order together (canceled ones too), 1 to 1000
     */
    public function getMaxOrderFiles(): int
    {
        return min(1000, max(1, (int)$this->value('messages/max_order_files')));
    }

    /**
     * @return int bytes kept on all requests of one order together (canceled ones too), 1 to 2000 MB
     */
    public function getMaxOrderBytes(): int
    {
        return min(2000, max(1, (int)$this->value('messages/max_order_mb'))) * 1048576;
    }

    /**
     * @param string $path dynamic rows field (code, label)
     * @param int $storeId
     * @return array<string,string> code => label, incomplete rows skipped
     */
    private function codeRows(string $path, int $storeId): array
    {
        $raw = (string)$this->value($path, $storeId);
        try {
            $rows = $raw === '' ? [] : $this->serializer->unserialize($raw);
        } catch (\InvalidArgumentException $e) {
            $rows = [];
        }
        $out = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            if (is_array($row) && is_string($row['code'] ?? null) && is_string($row['label'] ?? null)
                && $row['code'] !== '' && $row['label'] !== '') {
                $out[$row['code']] = $row['label'];
            }
        }

        return $out;
    }

    /**
     * @param int $storeId
     * @return string[] valid email addresses
     */
    public function getAdminRecipients(int $storeId): array
    {
        $list = preg_split('/[\s,;]+/', (string)$this->value('email/admin_recipients', $storeId), -1, PREG_SPLIT_NO_EMPTY);

        return array_values(array_filter($list ?: [], static fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL) !== false));
    }

    /**
     * Technical error alerts go to the site administrator; default scope only.
     *
     * @return string[] valid email addresses
     */
    public function getErrorRecipients(): array
    {
        $list = preg_split('/[\s,;]+/', (string)$this->value('email/error_recipients', 0), -1, PREG_SPLIT_NO_EMPTY);

        return array_values(array_filter($list ?: [], static fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL) !== false));
    }

    /**
     * @param int $storeId
     * @return int|null
     */
    public function getPolicyPageId(int $storeId): ?int
    {
        $id = (int)$this->value('general/policy_page', $storeId);

        return $id > 0 ? $id : null;
    }

    /**
     * Per status: label ('' = default), colour (#rrggbb as stored, validate before use) and notify flag.
     *
     * @param int $storeId
     * @return array<string,array{label:string,colour:string,notify:int}>
     */
    public function getStatusRows(int $storeId): array
    {
        $raw = (string)$this->value('statuses/rows', $storeId);
        try {
            $rows = $raw === '' ? [] : $this->serializer->unserialize($raw);
        } catch (\InvalidArgumentException $e) {
            $rows = [];
        }
        $out = [];
        foreach (self::STATUSES as $code) {
            $r = is_array($rows) && is_array($rows[$code] ?? null) ? $rows[$code] : [];
            $out[$code] = [
                'label' => is_string($r['label'] ?? null) ? $r['label'] : '',
                'colour' => is_string($r['colour'] ?? null) ? $r['colour'] : '',
                'notify' => empty($r['notify']) ? 0 : 1,
            ];
        }

        return $out;
    }

    /**
     * @param string $status
     * @param int $storeId
     * @return bool whether a move to this status emails the customer
     */
    public function notifyOnStatus(string $status, int $storeId): bool
    {
        return (bool)($this->getStatusRows($storeId)[$status]['notify'] ?? 0);
    }

    /**
     * Whether the customer gets an email when a return request is created (the withdrawal email always goes).
     *
     * @param int $storeId
     * @return bool
     */
    public function sendReturnCreated(int $storeId): bool
    {
        return $this->scopeConfig->isSetFlag(self::PREFIX . 'email/return_created', ScopeInterface::SCOPE_STORE, $storeId);
    }

    /**
     * @param int $storeId
     * @return string sender identity code (general, sales, support...)
     */
    public function getEmailSender(int $storeId): string
    {
        return (string)$this->value('email/sender', $storeId) ?: 'general';
    }

    /**
     * @param string $email withdrawal_ack|return_created|admin_new|status_changed|new_message_customer|new_message_admin
     * @param int $storeId
     * @return string email template id or code
     */
    public function getEmailTemplate(string $email, int $storeId): string
    {
        return (string)$this->value('email/' . $email . '_template', $storeId) ?: 'smc_rma_email_' . $email . '_template';
    }

    /**
     * Guest lookup limits and view link lifetime (default scope only).
     *
     * @param string $field attempts_per_ip|attempts_window_minutes|attempts_per_order_day|view_token_days
     * @return int at least 1
     */
    public function getGuestLimit(string $field): int
    {
        return max(1, (int)$this->value('guest/' . $field));
    }

    /**
     * @param string $path
     * @param int|null $storeId
     * @return mixed
     */
    private function value(string $path, ?int $storeId = null)
    {
        return $this->scopeConfig->getValue(self::PREFIX . $path, ScopeInterface::SCOPE_STORE, $storeId);
    }

    /**
     * @param mixed $raw
     * @return string[]
     */
    private function csv($raw): array
    {
        return array_values(array_filter(array_map('trim', explode(',', (string)$raw)), 'strlen'));
    }
}
