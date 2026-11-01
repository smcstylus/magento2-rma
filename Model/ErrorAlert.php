<?php
/**
 * SMCstylus_Rma – Emails the site administrator about technical errors, at most one per kind per hour.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-rma
 */

declare(strict_types=1);

namespace SMCstylus\Rma\Model;

use Magento\Framework\App\CacheInterface;
use Magento\Store\Model\StoreManagerInterface;
use SMCstylus\MainCore\Logger\LoggerManager;
use SMCstylus\MainCore\Model\Mail\AlertMailer;

class ErrorAlert
{
    public const TEMPLATE = 'smcrma_error_alert';
    private const THROTTLE_SECONDS = 3600;

    /** @var AlertMailer */
    private AlertMailer $mailer;

    /** @var Config */
    private Config $config;

    /** @var CacheInterface */
    private CacheInterface $cache;

    /** @var StoreManagerInterface */
    private StoreManagerInterface $storeManager;

    /** @var LoggerManager */
    private LoggerManager $loggerManager;

    public function __construct(
        AlertMailer $mailer,
        Config $config,
        CacheInterface $cache,
        StoreManagerInterface $storeManager,
        LoggerManager $loggerManager
    ) {
        $this->mailer = $mailer;
        $this->config = $config;
        $this->cache = $cache;
        $this->storeManager = $storeManager;
        $this->loggerManager = $loggerManager;
    }

    /**
     * Never throws. Nothing is sent without recipients; the same kind is mailed at most once an hour.
     *
     * @param string $kind short code, e.g. withdrawal_ack_failed
     * @param string $message what failed (no personal data, no stack trace)
     * @param array{request?: string, order?: string} $context request and order numbers
     * @return bool true when an email was handed to the transport
     */
    public function notify(string $kind, string $message, array $context = []): bool
    {
        try {
            $to = $this->config->getErrorRecipients();
            if ($to === []) {
                return false;
            }
            $key = 'smc_rma_alert_' . md5($kind);
            if ($this->cache->load($key) !== false) {
                return false;
            }
            $this->cache->save((string)time(), $key, ['smc_rma_alert'], self::THROTTLE_SECONDS);

            $sent = $this->mailer->send(self::TEMPLATE, $to, [
                'kind' => $kind,
                // an exception message can carry the customer's address: only the log keeps it
                'message' => mb_substr((string)preg_replace('/[^\s<>"\',;:()]+@[^\s<>"\',;:()]+/u', '[email removed]', $message), 0, 1000),
                'request' => (string)($context['request'] ?? ''),
                'order' => (string)($context['order'] ?? ''),
                'store' => (string)$this->storeManager->getStore()->getName(),
                'time' => gmdate('Y-m-d H:i:s'),
            ]);
            $sent || $this->cache->remove($key); // a failed send must not silence the next alert

            return $sent;
        } catch (\Throwable $e) {
            $this->loggerManager->getForModule('SMCstylus_Rma')->error('RMA error alert failed: ' . $e->getMessage());

            return false;
        }
    }
}
