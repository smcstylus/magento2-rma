<?php
/**
 * SMCstylus_Rma – The transaction both submitters share: lock the order, check the key, re-check, create.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-rma
 */

declare(strict_types=1);

namespace SMCstylus\Rma\Model\Submit;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\AlreadyExistsException;
use Magento\Framework\Exception\LocalizedException;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Model\OrderFactory;
use SMCstylus\Rma\Model\DeliveryDate;
use SMCstylus\Rma\Model\Eligibility;
use SMCstylus\Rma\Model\EligibleItem;
use SMCstylus\Rma\Model\HistoryLogger;
use SMCstylus\Rma\Model\Request;
use SMCstylus\Rma\Model\RequestRepository;

/**
 * Two submits of one order run one after the other (the order row is locked), so the second one sees the
 * first one's request: the same key returns it, another key gets only the quantity left.
 */
class Writer
{
    /** @var ResourceConnection */
    private ResourceConnection $resource;

    /** @var OrderFactory */
    private OrderFactory $orderFactory;

    /** @var Eligibility */
    private Eligibility $eligibility;

    /** @var DeliveryDate */
    private DeliveryDate $deliveryDate;

    /** @var RequestRepository */
    private RequestRepository $requests;

    /** @var HistoryLogger */
    private HistoryLogger $history;

    public function __construct(
        ResourceConnection $resource,
        OrderFactory $orderFactory,
        Eligibility $eligibility,
        DeliveryDate $deliveryDate,
        RequestRepository $requests,
        HistoryLogger $history
    ) {
        $this->resource = $resource;
        $this->orderFactory = $orderFactory;
        $this->eligibility = $eligibility;
        $this->deliveryDate = $deliveryDate;
        $this->requests = $requests;
        $this->history = $history;
    }

    /**
     * @param OrderInterface $order
     * @param string $type withdrawal|return
     * @param string $key idempotency key from the form
     * @param callable $build fn(OrderInterface $lockedOrder, array<int,EligibleItem> $eligible): array{0: array, 1: array[]}
     *                        returns [request columns, item rows]; throws LocalizedException to refuse
     * @param string $actorType customer|guest
     * @param int|null $actorId
     * @param bool $ignoreWindow admin creation: lines past the time window stay eligible; an "admin_override" history row notes it
     * @param string|null $actorName shown in the history; defaults to the customer name
     * @return array{0: Request, 1: bool} the request and whether it was created now (false = the key existed)
     * @throws LocalizedException
     */
    public function write(OrderInterface $order, string $type, string $key, callable $build, string $actorType, ?int $actorId, bool $ignoreWindow = false, ?string $actorName = null): array
    {
        $orderId = (int)$order->getEntityId();
        if ($orderId <= 0) {
            throw new LocalizedException(__('This order cannot be found.'));
        }
        if (!preg_match('/^[A-Za-z0-9_-]{8,64}$/', $key)) {
            throw new LocalizedException(__('The form has expired. Please reload the page and try again.'));
        }
        $db = $this->resource->getConnection('sales');
        $db->beginTransaction();
        try {
            $db->fetchOne($db->select()->from($this->resource->getTableName('sales_order', 'sales'), 'entity_id')
                ->where('entity_id = ?', $orderId)->forUpdate(true));
            $existing = $this->existing($orderId, $key);
            if ($existing) {
                $db->commit();
                return [$existing, false];
            }
            // quantities read after the lock, not from the copy loaded before it
            $locked = $this->orderFactory->create()->load($orderId);
            if (!$locked->getId()) {
                throw new LocalizedException(__('This order cannot be found.'));
            }
            $eligible = [];
            foreach ($this->eligibility->forOrder($locked, $type, null, $ignoreWindow) as $row) {
                if ($row->blockedReason === null && $row->qtyAvailable > 0) {
                    $eligible[$row->orderItemId] = $row;
                }
            }
            [$data, $items] = $build($locked, $eligible);
            $request = $this->requests->create($data + [
                'type' => $type,
                'order_id' => $orderId,
                'order_increment' => (string)$locked->getIncrementId(),
                'store_id' => (int)$locked->getStoreId(),
                'customer_id' => $locked->getCustomerId() ? (int)$locked->getCustomerId() : null,
                'status' => 'pending',
                'delivered_at' => $this->deliveryDate->find($locked)?->format('Y-m-d H:i:s'), // null: withdrawn before shipping
                'idempotency_key' => $key,
            ], $items);
            $who = $actorName ?? (string)$request->getData('customer_name');
            $this->history->log($request, 'created', $actorType, $actorId, $who, ['type' => $type], true);
            if ($ignoreWindow) {
                // only when the window really was passed: a line past the overall period, or a chosen resolution whose own
                // period is over (what the customer's form would not offer); a plain on-time admin request is not an override
                $late = [];
                foreach ($this->eligibility->forOrder($locked, $type) as $row) {
                    $row->blockedReason === 'expired' && $late[$row->orderItemId] = $row->sku;
                }
                $offered = $this->eligibility->resolutions($locked);
                $skuOf = [];
                foreach ($locked->getItems() as $oi) {
                    $skuOf[(int)$oi->getItemId()] = (string)$oi->getSku();
                }
                $used = [];
                foreach ($items as $i) {
                    $id = (int)$i['order_item_id'];
                    $res = $i['resolution'] ?? null;
                    if (isset($late[$id]) || ($type === 'return' && $res !== null && !array_key_exists($res, $offered))) {
                        $used[$id] = $skuOf[$id] ?? ($late[$id] ?? '');
                    }
                }
                $used && $this->history->log($request, 'admin_override', $actorType, $actorId, $who, ['skus' => array_values($used)]);
            }
            $db->commit();

            return [$request, true];
        } catch (AlreadyExistsException $e) {
            // a rival with the same key won outside the lock (another connection); answer with its request
            $db->rollBack();
            $existing = $this->existing($orderId, $key);
            if ($existing) {
                return [$existing, false];
            }
            throw $e;
        } catch (\Throwable $e) {
            $db->rollBack();
            throw $e;
        }
    }

    /**
     * Internal history row "ack_sent" / "ack_failed" for an email sent after the request was created, so the admin
     * sees when the customer never got the acknowledgement.
     *
     * @param Request $request
     * @param string $email template key (withdrawal_ack, return_created, admin_new)
     * @param bool $sent what the Mailer returned
     * @return void
     */
    public function traceMail(Request $request, string $email, bool $sent): void
    {
        $this->history->log($request, $sent ? 'ack_sent' : 'ack_failed', 'system', null, 'system', ['email' => $email]);
    }

    /**
     * Sale price of an order line; a configurable child keeps its price on the parent line.
     *
     * @param OrderInterface $order
     * @param int $orderItemId
     * @return array{sku: string, name: string, price: float}
     */
    public static function snapshot(OrderInterface $order, int $orderItemId): array
    {
        foreach ($order->getItems() as $item) {
            if ((int)$item->getItemId() === $orderItemId) {
                $parent = $item->getParentItem();
                $price = $parent && $parent->getProductType() === 'configurable' ? $parent->getPrice() : $item->getPrice();

                return ['sku' => (string)$item->getSku(), 'name' => (string)$item->getName(), 'price' => (float)$price];
            }
        }
        throw new LocalizedException(__('This product is not part of the order.'));
    }

    /**
     * Locking read: sees a request another session committed after this transaction's snapshot.
     */
    private function existing(int $orderId, string $key): ?Request
    {
        $db = $this->resource->getConnection();
        $id = (int)$db->fetchOne($db->select()->from($this->resource->getTableName('smcstylus_rma_request'), 'request_id')
            ->where('order_id = ?', $orderId)->where('idempotency_key = ?', $key)->forUpdate(true));

        return $id > 0 ? $this->requests->get($id) : null;
    }
}
