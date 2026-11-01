<?php
/**
 * SMCstylus_Rma – Finds the return rule of an order.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-rma
 */

declare(strict_types=1);

namespace SMCstylus\Rma\Model;

use Magento\Framework\Serialize\Serializer\Json;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Store\Model\StoreManagerInterface;
use SMCstylus\Rma\Model\ResourceModel\Rule\CollectionFactory;

/**
 * The first active rule (lowest priority number, then lowest id) whose websites and customer groups contain the
 * order's website and customer group; an empty list matches all. Guests are group 0.
 * The active rules are read once per PHP request and the answer is kept per website and group; reset() forgets both.
 */
class RuleMatcher
{
    /** @var CollectionFactory */
    private CollectionFactory $collection;

    /** @var StoreManagerInterface */
    private StoreManagerInterface $storeManager;

    /** @var Json */
    private Json $json;

    /** @var \SMCstylus\Rma\Model\Rule[]|null active rules in match order */
    private ?array $rules = null;

    /** @var array<string,array|null> "website|group" => find() answer */
    private array $found = [];

    public function __construct(CollectionFactory $collection, StoreManagerInterface $storeManager, Json $json)
    {
        $this->collection = $collection;
        $this->storeManager = $storeManager;
        $this->json = $json;
    }

    /**
     * @param OrderInterface $order
     * @return array{default_days: ?int, days: array<string,int>}|null
     */
    public function find(OrderInterface $order): ?array
    {
        try {
            $website = (string)$this->storeManager->getStore((int)$order->getStoreId())->getWebsiteId();
        } catch (\Throwable $e) {
            return null; // store deleted: the general setting applies
        }
        $group = (string)(int)$order->getCustomerGroupId();
        $key = $website . '|' . $group;
        if (!array_key_exists($key, $this->found)) {
            $this->found[$key] = $this->match($website, $group);
        }

        return $this->found[$key];
    }

    /**
     * Forgets the loaded rules (after rules were changed in the same PHP request).
     *
     * @return void
     */
    public function reset(): void
    {
        $this->rules = null;
        $this->found = [];
    }

    private function match(string $website, string $group): ?array
    {
        $this->rules ??= array_values($this->collection->create()->addFieldToFilter('is_active', 1)
            ->setOrder('priority', 'ASC')->setOrder('rule_id', 'ASC')->getItems());
        foreach ($this->rules as $rule) {
            if ($this->in($rule->getData('website_ids'), $website) && $this->in($rule->getData('group_ids'), $group)) {
                try {
                    $days = $this->json->unserialize((string)$rule->getData('days') ?: '[]');
                } catch (\Throwable $e) {
                    $days = [];
                }
                $default = $rule->getData('default_days');

                return ['default_days' => $default === null || $default === '' ? null : (int)$default,
                    'days' => is_array($days) ? $days : []];
            }
        }

        return null;
    }

    private function in($csv, string $id): bool
    {
        $list = array_filter(array_map('trim', explode(',', (string)$csv)), 'strlen');

        return $list === [] || in_array($id, $list, true);
    }
}
