<?php
/**
 * SMCstylus_Rma – Delivery date of an order, the start of the withdrawal and return periods.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-rma
 */

declare(strict_types=1);

namespace SMCstylus\Rma\Model;

use Magento\Framework\App\ResourceConnection;
use Magento\Sales\Api\Data\OrderInterface;

class DeliveryDate
{
    /** @var ResourceConnection */
    private ResourceConnection $resource;

    /** @var Config */
    private Config $config;

    /**
     * @param ResourceConnection $resource
     * @param Config $config
     */
    public function __construct(ResourceConnection $resource, Config $config)
    {
        $this->resource = $resource;
        $this->config = $config;
    }

    /**
     * First of: the first "delivered" status-history entry; the first shipment + fallback days; the order date.
     * Magento stores all three in UTC.
     *
     * @param OrderInterface $order
     * @return \DateTimeImmutable in UTC
     */
    public function get(OrderInterface $order): \DateTimeImmutable
    {
        return $this->find($order) ?? new \DateTimeImmutable((string)$order->getCreatedAt(), new \DateTimeZone('UTC'));
    }

    /**
     * Like get(), but null while nothing has gone out: no "delivered" entry, no shipment and no shipped quantity.
     * A shipped quantity without a shipment record (imported orders) falls back to the order date.
     *
     * @param OrderInterface $order
     * @return \DateTimeImmutable|null in UTC
     */
    public function find(OrderInterface $order): ?\DateTimeImmutable
    {
        $delivered = $this->delivered($order);
        if ($delivered) {
            return $delivered;
        }
        $id = (int)$order->getEntityId();
        if ($id > 0) {
            $db = $this->resource->getConnection();
            $shipped = $db->fetchOne($db->select()
                ->from($this->resource->getTableName('sales_shipment'), ['MIN(created_at)'])
                ->where('order_id = ?', $id));
            if ($shipped) {
                return (new \DateTimeImmutable($shipped, new \DateTimeZone('UTC')))
                    ->modify('+' . $this->config->getDeliveryFallbackDays() . ' days');
            }
        }
        foreach ($order->getItems() as $item) {
            if ((float)$item->getQtyShipped() > 0) {
                return new \DateTimeImmutable((string)$order->getCreatedAt(), new \DateTimeZone('UTC'));
            }
        }

        return null;
    }

    /**
     * Only a real "delivered" status-history entry (the date the goods were received), no estimate.
     *
     * @param OrderInterface $order
     * @return \DateTimeImmutable|null in UTC
     */
    public function delivered(OrderInterface $order): ?\DateTimeImmutable
    {
        $id = (int)$order->getEntityId();
        if ($id <= 0) {
            return null;
        }
        $db = $this->resource->getConnection();
        $delivered = $db->fetchOne($db->select()
            ->from($this->resource->getTableName('sales_order_status_history'), ['MIN(created_at)'])
            ->where('parent_id = ?', $id)->where('status = ?', 'delivered'));

        return $delivered ? new \DateTimeImmutable($delivered, new \DateTimeZone('UTC')) : null;
    }
}
