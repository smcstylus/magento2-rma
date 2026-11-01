<?php
/**
 * SMCstylus_Rma – Text of the withdrawal statement (model form, Annex I(B) of Directive 2011/83/EU).
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-rma
 */

declare(strict_types=1);

namespace SMCstylus\Rma\Model;

use Magento\Framework\App\Area;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Store\Model\App\Emulation;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;

/**
 * Rendered once, at confirmation, in the language of the order's store, then stored as it is: the
 * acknowledgement email and the admin show the stored text, never a new rendering.
 */
class Statement
{
    /** @var ScopeConfigInterface */
    private ScopeConfigInterface $scopeConfig;

    /** @var StoreManagerInterface */
    private StoreManagerInterface $storeManager;

    /** @var TimezoneInterface */
    private TimezoneInterface $timezone;

    /** @var Emulation */
    private Emulation $emulation;

    /** @var DeliveryDate */
    private DeliveryDate $deliveryDate;

    /** @var Config */
    private Config $config;

    public function __construct(
        ScopeConfigInterface $scopeConfig,
        StoreManagerInterface $storeManager,
        TimezoneInterface $timezone,
        Emulation $emulation,
        DeliveryDate $deliveryDate,
        Config $config
    ) {
        $this->scopeConfig = $scopeConfig;
        $this->storeManager = $storeManager;
        $this->timezone = $timezone;
        $this->emulation = $emulation;
        $this->deliveryDate = $deliveryDate;
        $this->config = $config;
    }

    /**
     * @param OrderInterface $order
     * @param EligibleItem[] $items the lines withdrawn, each with its full available qty
     * @param string $name consumer name as typed
     * @param string $email consumer email as typed
     * @return string plain text, one fact per line
     */
    public function render(OrderInterface $order, array $items, string $name, string $email): string
    {
        $storeId = (int)$order->getStoreId();
        $this->emulation->startEnvironmentEmulation($storeId, Area::AREA_FRONTEND, true);
        try {
            $lines = [(string)__('To: %1', $this->trader($storeId)), '',
                (string)__('I hereby give notice that I withdraw from my contract of sale of the following goods:')];
            foreach ($items as $item) {
                $lines[] = '- ' . __('%1 (SKU: %2), quantity: %3', $item->name, $item->sku, $this->qty($item->qtyAvailable));
            }
            $lines[] = '';
            $lines[] = (string)__('Order number: %1', $order->getIncrementId());
            $lines[] = (string)__('Ordered on: %1', $this->date(new \DateTimeImmutable((string)$order->getCreatedAt(), new \DateTimeZone('UTC')), $storeId));
            // the model form's "received on": only a real delivery entry, never an estimate (and none before shipping)
            $received = $this->deliveryDate->delivered($order);
            $received && $lines[] = (string)__('Received on: %1', $this->date($received, $storeId));
            $lines[] = (string)__('Consumer name: %1', self::oneLine($name));
            $lines[] = (string)__('Consumer email: %1', self::oneLine($email));
        } finally {
            $this->emulation->stopEnvironmentEmulation();
        }

        return implode("\n", $lines);
    }

    /**
     * Collapses whitespace and control characters, so typed text cannot add lines to the statement.
     *
     * @param string $text
     * @return string
     */
    public static function oneLine(string $text): string
    {
        return self::bmpOnly(trim((string)preg_replace('/[\s\x00-\x1F\x7F]+/u', ' ', $text)));
    }

    /**
     * Characters above U+FFFF (most emoji) replaced by U+FFFD: the utf8mb3 columns of Magento 2.4.6 would otherwise
     * cut the stored text at the first one, silently.
     * ponytail: drop this once the tables are utf8mb4.
     *
     * @param string $text valid UTF-8
     * @return string
     */
    public static function bmpOnly(string $text): string
    {
        return (string)preg_replace('/[\x{10000}-\x{10FFFF}]/u', "\u{FFFD}", $text);
    }

    /**
     * Store information name (or the store name), address and the sender email.
     *
     * @param int $storeId
     * @return string
     */
    private function trader(int $storeId): string
    {
        $get = fn (string $path) => trim((string)$this->scopeConfig->getValue($path, ScopeInterface::SCOPE_STORE, $storeId));
        $name = $get('general/store_information/name') ?: (string)$this->storeManager->getStore($storeId)->getFrontendName();
        $city = trim($get('general/store_information/postcode') . ' ' . $get('general/store_information/city'));
        $parts = [$name, $get('general/store_information/street_line1'), $get('general/store_information/street_line2'), $city,
            $get('general/store_information/country_id'),
            $get('trans_email/ident_' . $this->config->getEmailSender($storeId) . '/email')];

        return implode(', ', array_filter($parts, 'strlen'));
    }

    private function date(\DateTimeImmutable $utc, int $storeId): string
    {
        $tz = $this->timezone->getConfigTimezone(ScopeInterface::SCOPE_STORE, $storeId) ?: 'UTC';

        return $utc->setTimezone(new \DateTimeZone($tz))->format('Y-m-d');
    }

    private function qty(float $qty): string
    {
        return rtrim(rtrim(number_format($qty, 4, '.', ''), '0'), '.');
    }
}
