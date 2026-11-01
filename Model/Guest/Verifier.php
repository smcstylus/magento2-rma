<?php
/**
 * SMCstylus_Rma – Guest lookup: order number + email + billing postcode or last name, with attempt limits.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-rma
 */

declare(strict_types=1);

namespace SMCstylus\Rma\Model\Guest;

use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Model\ResourceModel\Order\CollectionFactory as OrderCollectionFactory;
use SMCstylus\Rma\Model\Config;
use SMCstylus\Rma\Model\KeyedHash;

/**
 * All three proofs are required (none is skipped when empty). Works for customers' orders too: the law
 * cannot require a login. The caller shows one generic message for every refusal.
 */
class Verifier
{
    /** @var OrderCollectionFactory */
    private OrderCollectionFactory $orders;

    /** @var RateLimiter */
    private RateLimiter $limiter;

    /** @var Config */
    private Config $config;

    /** @var KeyedHash */
    private KeyedHash $keyedHash;

    public function __construct(
        OrderCollectionFactory $orders,
        RateLimiter $limiter,
        Config $config,
        KeyedHash $keyedHash
    ) {
        $this->orders = $orders;
        $this->limiter = $limiter;
        $this->config = $config;
        $this->keyedHash = $keyedHash;
    }

    /**
     * Every call counts against the IP (5 per 15 min); a failure counts against the order number (10 per day) only
     * when the email matched that order, so a stranger who only knows the number cannot lock its owner out.
     * Over either limit the answer is null even with correct data.
     *
     * @param string $increment order number as typed
     * @param string $email
     * @param string $postcodeOrLastname billing postcode or billing last name
     * @param string $ip visitor address, only its keyed hash is stored
     * @return OrderInterface|null
     */
    public function verify(string $increment, string $email, string $postcodeOrLastname, string $ip): ?OrderInterface
    {
        $increment = trim($increment);
        $ipKey = $this->keyedHash->hash($ip);
        $orderKey = $this->keyedHash->hash('order|' . mb_strtoupper($increment));
        if (!$this->limiter->hit($ipKey, $this->config->getGuestLimit('attempts_per_ip'),
                $this->config->getGuestLimit('attempts_window_minutes') * 60)
            || $this->limiter->isBlocked($orderKey, $this->config->getGuestLimit('attempts_per_order_day'), 86400)) {
            return null;
        }
        [$order, $emailMatched] = $this->match($increment, $email, $postcodeOrLastname);
        if ($order === null && $emailMatched) {
            $this->limiter->record($orderKey);
        }

        return $order;
    }

    /**
     * @param string $increment
     * @param string $email
     * @param string $proof
     * @return array{0: OrderInterface|null, 1: bool} the order, and whether the email matched an order of that number
     */
    private function match(string $increment, string $email, string $proof): array
    {
        $email = mb_strtolower(trim($email));
        $postcode = self::postcode($proof);
        $lastname = self::name($proof);
        if ($increment === '' || $email === '' || strlen($increment) > 50) {
            return [null, false];
        }
        $emailMatched = false;
        // the same number can exist in two stores; every candidate is checked
        foreach ($this->orders->create()->addFieldToFilter('increment_id', $increment)->setPageSize(10) as $order) {
            $billing = $order->getBillingAddress();
            if (!$billing || !hash_equals(mb_strtolower(trim((string)$order->getCustomerEmail())), $email)) {
                continue;
            }
            $emailMatched = true;
            $okPostcode = $postcode !== '' && hash_equals(self::postcode((string)$billing->getPostcode()), $postcode);
            $okName = $lastname !== '' && hash_equals(self::name((string)$billing->getLastname()), $lastname);
            if ($okPostcode || $okName) {
                return [$order, true];
            }
        }

        return [null, $emailMatched];
    }

    /**
     * Upper case, spaces and dashes removed: "75 001" = "75001", "sw1a-1aa" = "SW1A1AA".
     */
    public static function postcode(string $value): string
    {
        return (string)preg_replace('/[^A-Z0-9]/', '', mb_strtoupper(trim($value)));
    }

    /**
     * Lower case ASCII letters only: "Ștefănescu" = "stefanescu", "Le Blanc" = "leblanc".
     */
    public static function name(string $value): string
    {
        $t = \Transliterator::create('Any-Latin; Latin-ASCII; Lower()');
        $value = $t ? (string)$t->transliterate(trim($value)) : mb_strtolower(trim($value));

        return (string)preg_replace('/[^a-z0-9]/', '', $value);
    }
}
