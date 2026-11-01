<?php
/**
 * SMCstylus_Rma – Applies an admin edit to a return request.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-rma
 */

declare(strict_types=1);

namespace SMCstylus\Rma\Model\Admin;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\LocalizedException;
use Magento\User\Model\ResourceModel\User\CollectionFactory as UserCollectionFactory;
use Magento\User\Model\User;
use SMCstylus\Rma\Model\HistoryLogger;
use SMCstylus\Rma\Model\Mailer;
use SMCstylus\Rma\Model\Request;
use SMCstylus\Rma\Model\RequestRepository;
use SMCstylus\Rma\Model\Config;

class Updater
{
    public const STATUSES = ['pending', 'approved', 'received', 'resolved', 'rejected', 'canceled'];
    public const ITEM_STATUSES = ['pending', 'approved', 'received', 'rejected'];
    public const MAX_TEXT = 2000;
    private const EPSILON = 0.00005;

    /** @var RequestRepository */
    private RequestRepository $repository;

    /** @var HistoryLogger */
    private HistoryLogger $history;

    /** @var Mailer */
    private Mailer $mailer;

    /** @var Config */
    private Config $config;

    /** @var ResourceConnection */
    private ResourceConnection $resource;

    /** @var UserCollectionFactory */
    private UserCollectionFactory $users;

    public function __construct(
        RequestRepository $repository,
        HistoryLogger $history,
        Mailer $mailer,
        Config $config,
        ResourceConnection $resource,
        UserCollectionFactory $users
    ) {
        $this->users = $users;
        $this->repository = $repository;
        $this->history = $history;
        $this->mailer = $mailer;
        $this->config = $config;
        $this->resource = $resource;
    }

    /**
     * Validates everything first (nothing is written on an error), then saves, logs one history row per change and
     * sends the status email when the setting or the admin's checkbox asks for it.
     *
     * Post keys: status, comment (for the customer), notify (checkbox), admin_note (internal),
     * items[item_id][qty_approved|qty_received|status], manager_id (only when present: '' = nobody).
     *
     * @param Request $request loaded with its items
     * @param array $post
     * @param User $admin
     * @return void
     * @throws LocalizedException
     */
    public function apply(Request $request, array $post, User $admin): void
    {
        $status = (string)($post['status'] ?? $request->getStatus());
        // canceled belongs to the customer (from pending); an admin closes a request with rejected
        if (!in_array($status, self::STATUSES, true) || ($status === 'canceled' && $request->getStatus() !== 'canceled')) {
            throw new LocalizedException(__('Unknown request status.'));
        }
        $comment = trim((string)($post['comment'] ?? ''));
        $note = array_key_exists('admin_note', $post) ? trim((string)$post['admin_note']) : (string)$request->getData('admin_note');
        if (mb_strlen($comment) > self::MAX_TEXT || mb_strlen($note) > self::MAX_TEXT) {
            throw new LocalizedException(__('A comment can have at most %1 characters.', self::MAX_TEXT));
        }
        $itemChanges = $this->itemChanges($request, (array)($post['items'] ?? []));
        $notify = !empty($post['notify']);
        $manager = array_key_exists('manager_id', $post) ? $this->managerId($post['manager_id'], $request) : false;

        $db = $this->resource->getConnection();
        $own = $db->getTransactionLevel() === 0;
        $own && $db->beginTransaction();
        try {
            // lock the row: a customer cancel at the same moment is a conditional UPDATE and waits for this
            $from = (string)$db->fetchOne($db->select()->from($this->resource->getTableName('smcstylus_rma_request'), 'status')
                ->where('request_id = ?', (int)$request->getRequestId())->forUpdate(true));
            if ($from === 'canceled' && $status !== 'canceled') {
                throw new LocalizedException(__('The customer canceled this request; it cannot be reopened.'));
            }
            if ($status === 'canceled' && $from !== 'canceled') {
                throw new LocalizedException(__('Unknown request status.'));
            }
            // re-read inside the lock: a concurrent edit is merged, not overwritten with the stale form values
            $request->setData($this->repository->get((int)$request->getRequestId())->getData());
            $itemChanges = $this->itemChanges($request, (array)($post['items'] ?? []));
            $statusChanged = $from !== $status;
            $noteChanged = $note !== (string)$request->getData('admin_note');
            $oldManager = $request->getData('manager_id') ? (int)$request->getData('manager_id') : null;
            $managerChanged = $manager !== false && $manager !== $oldManager;
            if ($statusChanged || $noteChanged || $itemChanges || $managerChanged) {
                $managerChanged && $request->setData('manager_id', $manager);
                $request->setData('status', $status);
                $request->setData('admin_note', $note === '' ? null : $note);
                foreach ($request->getItems() as $item) {
                    foreach ($itemChanges[(int)$item->getId()] ?? [] as $field => $pair) {
                        $item->setData($field, $pair[1]);
                    }
                }
                $this->repository->save($request);
            }
            $name = trim($admin->getName()) ?: (string)$admin->getUserName();
            $adminId = (int)$admin->getId() ?: null;
            if ($statusChanged) {
                $this->history->log($request, 'status', 'admin', $adminId, $name,
                    ['from' => $from, 'to' => $status] + ($comment !== '' ? ['comment' => $comment] : []), true);
            } elseif ($comment !== '') {
                $this->history->log($request, 'comment', 'admin', $adminId, $name, ['comment' => $comment], true);
            }
            if ($itemChanges) {
                $this->history->log($request, 'items', 'admin', $adminId, $name, ['changes' => $itemChanges]);
            }
            if ($noteChanged) {
                $this->history->log($request, 'note', 'admin', $adminId, $name);
            }
            if ($managerChanged) {
                $this->history->log($request, 'manager', 'admin', $adminId, $name,
                    ['from' => $this->userName($oldManager), 'to' => $this->userName($manager)]);
            }
            $own && $db->commit();
        } catch (\Throwable $e) {
            $own && $db->rollBack();
            throw $e;
        }
        $storeId = (int)$request->getData('store_id');
        if (($statusChanged && $this->config->notifyOnStatus($status, $storeId)) || ($comment !== '' && $notify)) {
            $this->mailer->sendStatusChanged($request, $comment);
        }
    }

    /**
     * Admin users that can be put in charge of a request.
     *
     * @return array<int,string> user id => name (user name), active users only
     */
    public function managers(): array
    {
        $out = [];
        foreach ($this->users->create()->addFieldToFilter('is_active', 1)->setOrder('firstname', 'ASC') as $user) {
            $out[(int)$user->getId()] = $this->label($user);
        }

        return $out;
    }

    /**
     * @param mixed $value posted manager id, '' or 0 for nobody
     * @param Request $request
     * @return int|null|false the id to store; the current manager is accepted as is (even if deactivated since)
     * @throws LocalizedException for a user that does not exist or is not active
     */
    private function managerId($value, Request $request): int|null|false
    {
        if ($value === '' || $value === null || $value === '0' || $value === 0) {
            return null;
        }
        $id = is_numeric($value) ? (int)$value : 0;
        if ($id > 0 && ($id === (int)$request->getData('manager_id') || isset($this->managers()[$id]))) {
            return $id;
        }
        throw new LocalizedException(__('Please choose a valid manager.'));
    }

    public function userLabel(int $id): string
    {
        return $this->userName($id);
    }

    private function userName(?int $id): string
    {
        if (!$id) {
            return '';
        }
        $user = $this->users->create()->addFieldToFilter('main_table.user_id', $id)->getFirstItem();

        return $user->getId() ? $this->label($user) : '#' . $id;
    }

    private function label($user): string
    {
        return trim($user->getFirstname() . ' ' . $user->getLastname()) ?: (string)$user->getUsername();
    }

    /**
     * Soft hints when the request status does not match its products (never blocks a save).
     *
     * @param Request $request
     * @return string[]
     */
    public function warnings(Request $request): array
    {
        $has = static fn (string ...$s): bool => (bool)array_filter($request->getItems(), static fn ($i) => in_array($i->getStatus(), $s, true));
        $status = $request->getStatus();
        if ($status === 'approved' && !$has('approved', 'received')) {
            return [(string)__('The request is approved but no product is approved.')];
        }
        if (in_array($status, ['received', 'resolved'], true) && !$has('received')) {
            return [(string)__('The request is %1 but no product is marked received.', $status === 'received' ? __('received') : __('resolved'))];
        }
        if ($status === 'rejected' && $has('approved', 'received')) {
            return [(string)__('The request is rejected but some products are approved or received.')];
        }

        return [];
    }

    /**
     * @param Request $request
     * @param array $posted item_id => [qty_approved, qty_received, status]
     * @return array<int,array<string,array{0:mixed,1:mixed}>> item_id => field => [old, new], changed fields only
     * @throws LocalizedException
     */
    private function itemChanges(Request $request, array $posted): array
    {
        $byId = [];
        foreach ($request->getItems() as $item) {
            $byId[(int)$item->getId()] = $item;
        }
        $changes = [];
        foreach ($posted as $id => $row) {
            if (!isset($byId[(int)$id]) || !is_array($row)) {
                throw new LocalizedException(__('A product does not belong to this request.'));
            }
            $item = $byId[(int)$id];
            $new = [
                'qty_approved' => $this->qty($row['qty_approved'] ?? $item->getData('qty_approved')),
                'qty_received' => $this->qty($row['qty_received'] ?? $item->getData('qty_received')),
                'status' => (string)($row['status'] ?? $item->getStatus()),
            ];
            if (!in_array($new['status'], self::ITEM_STATUSES, true)) {
                throw new LocalizedException(__('Unknown product status.'));
            }
            if ($new['qty_approved'] > (float)$item->getData('qty_requested') + self::EPSILON) {
                throw new LocalizedException(__('Approved quantity for "%1" is higher than the requested one.', $item->getData('name')));
            }
            if ($new['qty_received'] > $new['qty_approved'] + self::EPSILON) {
                throw new LocalizedException(__('Received quantity for "%1" is higher than the approved one.', $item->getData('name')));
            }
            foreach ($new as $field => $value) {
                $old = $field === 'status' ? $item->getStatus() : (float)$item->getData($field);
                if ($field === 'status' ? $old !== $value : abs($old - $value) > self::EPSILON) {
                    $changes[(int)$id][$field] = [$old, $value];
                }
            }
        }

        return $changes;
    }

    /**
     * @param mixed $value
     * @return float
     * @throws LocalizedException
     */
    private function qty($value): float
    {
        if (!is_numeric($value) || (float)$value < 0 || (float)$value > 99999999) {
            throw new LocalizedException(__('Quantities must be numbers, zero or more.'));
        }

        return round((float)$value, 4);
    }
}
