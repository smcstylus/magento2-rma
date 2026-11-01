<?php
/**
 * SMCstylus_Rma – Request repository.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-rma
 */

declare(strict_types=1);

namespace SMCstylus\Rma\Model;

use Magento\Framework\DB\Adapter\DuplicateException;
use Magento\Framework\Exception\AlreadyExistsException;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use SMCstylus\Rma\Model\ResourceModel\Item\CollectionFactory as ItemCollectionFactory;
use SMCstylus\Rma\Model\ResourceModel\Request as RequestResource;
use SMCstylus\Rma\Model\ResourceModel\Request\CollectionFactory as RequestCollectionFactory;

class RequestRepository
{
    private const INCREMENT_RETRIES = 5;
    private const INCREMENT_KEY = 'REQUEST_INCREMENT';

    /** @var RequestFactory */
    private RequestFactory $requestFactory;

    /** @var ItemFactory */
    private ItemFactory $itemFactory;

    /** @var RequestResource */
    private RequestResource $resource;

    /** @var RequestCollectionFactory */
    private RequestCollectionFactory $requests;

    /** @var ItemCollectionFactory */
    private ItemCollectionFactory $items;

    /** @var Increment */
    private Increment $increment;

    public function __construct(
        RequestFactory $requestFactory,
        ItemFactory $itemFactory,
        RequestResource $resource,
        RequestCollectionFactory $requests,
        ItemCollectionFactory $items,
        Increment $increment
    ) {
        $this->requestFactory = $requestFactory;
        $this->itemFactory = $itemFactory;
        $this->resource = $resource;
        $this->requests = $requests;
        $this->items = $items;
        $this->increment = $increment;
    }

    /**
     * @param int $id
     * @return Request
     * @throws NoSuchEntityException
     */
    public function get(int $id): Request
    {
        $request = $this->requestFactory->create();
        $this->resource->load($request, $id);
        if (!$request->getId()) {
            throw new NoSuchEntityException(__('Return request not found.'));
        }

        return $this->withItems($request);
    }

    /**
     * @param string $increment
     * @return Request
     * @throws NoSuchEntityException
     */
    public function getByIncrement(string $increment): Request
    {
        $request = $this->requestFactory->create();
        $this->resource->load($request, $increment, 'increment');
        if (!$request->getId()) {
            throw new NoSuchEntityException(__('Return request not found.'));
        }

        return $this->withItems($request);
    }

    /**
     * @param int $orderId
     * @return Request[] oldest first
     */
    public function getByOrder(int $orderId): array
    {
        $out = [];
        foreach ($this->requests->create()->addFieldToFilter('order_id', $orderId)->setOrder('request_id', 'ASC') as $r) {
            $out[] = $this->withItems($r);
        }

        return $out;
    }

    /**
     * Saves the request and any of its items that are loaded (admin edits quantities and statuses).
     *
     * @param Request $request
     * @return Request
     */
    public function save(Request $request): Request
    {
        $this->resource->beginTransaction();
        try {
            $this->resource->save($request);
            foreach ($request->getItems() as $item) {
                $item->setData('request_id', $request->getId());
                $item->getResource()->save($item);
            }
            $this->resource->commit();
        } catch (\Throwable $e) {
            $this->resource->rollBack();
            throw $e;
        }

        return $request;
    }

    /**
     * Creates a request with its items in one transaction. Joins a transaction the caller already opened on the
     * same connection (the adapter counts nesting). The increment is taken here and retried on a collision.
     *
     * @param array $data request columns; "increment" is ignored
     * @param array[] $items item columns: order_item_id, sku, name, price, qty_requested, reason, item_condition, resolution
     * @return Request
     * @throws AlreadyExistsException when the idempotency key already exists for the order
     * @throws LocalizedException when 5 increments in a row collided
     */
    public function create(array $data, array $items): Request
    {
        // The adapter poisons an outer transaction when a nested level rolls back, so inside a caller's
        // transaction nothing is opened here: a failure throws and the caller decides (a duplicate key writes nothing).
        $own = $this->resource->getConnection()->getTransactionLevel() === 0;
        $own && $this->resource->beginTransaction();
        try {
            $db = $this->resource->getConnection();
            $row = array_intersect_key($data, $db->describeTable($this->resource->getMainTable()));
            unset($row['request_id'], $row['created_at'], $row['updated_at']);
            for ($try = 1;; $try++) {
                $row['increment'] = $this->increment->next();
                try {
                    // plain insert: a failed statement must not roll the caller's transaction back
                    $db->insert($this->resource->getMainTable(), $row);
                    break;
                } catch (DuplicateException $e) {
                    // only a collision on the increment key is retried; any other key is the caller's answer
                    if (!str_contains($e->getMessage(), self::INCREMENT_KEY)) {
                        throw new AlreadyExistsException(__('This request already exists.'), $e);
                    }
                    if ($try >= self::INCREMENT_RETRIES) {
                        throw new LocalizedException(__('Could not allocate a request number, try again.'), $e);
                    }
                    // a sequence behind the requests (e.g. after a rollback to 1.1.0 and a new upgrade) jumps past them once
                    $try === 1 && $this->increment->seed();
                }
            }
            $request = $this->requestFactory->create();
            $this->resource->load($request, (int)$db->lastInsertId($this->resource->getMainTable()));
            $objects = [];
            $itemCols = $db->describeTable($this->resource->getTable('smcstylus_rma_request_item'));
            unset($itemCols['item_id'], $itemCols['request_id']);
            foreach ($items as $itemRow) {
                $item = $this->itemFactory->create();
                $item->setData(array_intersect_key($itemRow, $itemCols) + ['status' => 'pending']);
                $item->setData('request_id', $request->getId());
                $item->getResource()->save($item);
                $objects[] = $item;
            }
            $request->setData('items', $objects);
            $own && $this->resource->commit();
        } catch (\Throwable $e) {
            $own && $this->resource->rollBack();
            throw $e;
        }

        return $request;
    }

    private function withItems(Request $request): Request
    {
        $request->setData('items', $this->items->create()
            ->addFieldToFilter('request_id', (int)$request->getId())->setOrder('item_id', 'ASC')->getItems());

        return $request;
    }
}
