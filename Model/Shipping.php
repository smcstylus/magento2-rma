<?php
/**
 * SMCstylus_Rma – Return shipping: tracking numbers and the return label.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-rma
 */

declare(strict_types=1);

namespace SMCstylus\Rma\Model;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\LocalizedException;
use SMCstylus\Rma\Model\File\Storage;
use SMCstylus\Rma\Model\File\Validator;

/**
 * The caller has already checked who may act on the request (Access on the storefront, the ACL in the admin).
 * The status is read again under a row lock inside every write, so a status change at the same moment cannot slip
 * a tracking number past a rejection. Statuses never change here: only the history records what happened.
 */
class Shipping
{
    /** statuses that accept tracking numbers: approved or later, never rejected or canceled */
    public const OPEN_STATUSES = ['approved', 'received', 'resolved'];
    public const MAX_ROWS = 10;
    public const MAX_NUMBER = 64;

    /** @var ResourceConnection */
    private ResourceConnection $resource;

    /** @var HistoryLogger */
    private HistoryLogger $history;

    /** @var Config */
    private Config $config;

    /** @var Validator */
    private Validator $validator;

    /** @var Storage */
    private Storage $storage;

    public function __construct(ResourceConnection $resource, HistoryLogger $history, Config $config, Validator $validator, Storage $storage)
    {
        $this->resource = $resource;
        $this->history = $history;
        $this->config = $config;
        $this->validator = $validator;
        $this->storage = $storage;
    }

    /**
     * @param int $requestId
     * @return array<int,array{tracking_id: int, carrier_code: string, number: string, added_by: string, actor_key: string, created_at: string}>
     */
    public function rows(int $requestId): array
    {
        $db = $this->resource->getConnection();

        return array_map(static fn (array $r) => ['tracking_id' => (int)$r['tracking_id'], 'carrier_code' => (string)$r['carrier_code'],
            'number' => (string)$r['number'], 'added_by' => (string)$r['added_by'], 'actor_key' => (string)$r['actor_key'],
            'created_at' => (string)$r['created_at']],
            $db->fetchAll($db->select()->from($this->resource->getTableName('smcstylus_rma_tracking'))
                ->where('request_id = ?', $requestId)->order('tracking_id ASC')));
    }

    /**
     * @param string $number as typed
     * @return string trimmed
     * @throws LocalizedException
     */
    public static function cleanNumber(string $number): string
    {
        $number = trim($number);
        if ($number === '' || strlen($number) > self::MAX_NUMBER || !preg_match('/^[A-Za-z0-9 -]+$/', $number)) {
            throw new LocalizedException(__('Enter a tracking number of up to %1 characters: letters, digits, spaces and hyphens.', self::MAX_NUMBER));
        }

        return $number;
    }

    /**
     * @param Request $request
     * @param string $carrier code from the settings
     * @param string $number
     * @param string $actorType customer|guest|admin
     * @param int|null $actorId
     * @param string $actorName
     * @param string $actorKey Access::actorKey() of a customer or guest; ignored for an admin
     * @return void
     * @throws LocalizedException
     */
    public function add(Request $request, string $carrier, string $number, string $actorType, ?int $actorId, string $actorName, string $actorKey = ''): void
    {
        $number = self::cleanNumber($number);
        if (!isset($this->config->getCarriers((int)$request->getData('store_id'))[$carrier])) {
            throw new LocalizedException(__('Choose a carrier from the list.'));
        }
        $table = $this->resource->getTableName('smcstylus_rma_tracking');
        $db = $this->resource->getConnection();
        $own = $db->getTransactionLevel() === 0;
        $own && $db->beginTransaction();
        try {
            $this->lockedStatus($request, self::OPEN_STATUSES, __('A tracking number can be added once the request is approved.'));
            $rows = $this->rows((int)$request->getRequestId());
            if (count($rows) >= self::MAX_ROWS) {
                throw new LocalizedException(__('A request can have at most %1 tracking numbers.', self::MAX_ROWS));
            }
            foreach ($rows as $row) {
                if ($row['carrier_code'] === $carrier && $row['number'] === $number) {
                    throw new LocalizedException(__('This tracking number is already on the request.'));
                }
            }
            $db->insert($table, ['request_id' => $request->getRequestId(), 'carrier_code' => $carrier, 'number' => $number,
                'added_by' => $actorType, 'actor_key' => $actorType === 'admin' || $actorKey === '' ? null : $actorKey]);
            $this->history->log($request, 'tracking_added', $actorType, $actorId, $actorName, ['carrier' => $carrier, 'number' => $number], true);
            $first = $actorType !== 'admin' && !array_filter($rows, static fn (array $r) => $r['added_by'] !== 'admin');
            $first && $this->history->log($request, 'shipped_by_customer', $actorType, $actorId, $actorName, [], true);
            $own && $db->commit();
        } catch (\Throwable $e) {
            $own && $db->rollBack();
            throw $e;
        }
    }

    /**
     * A customer or guest removes only the numbers they added themselves (same Access::actorKey()), and only while
     * the request is approved; an admin any.
     *
     * @param Request $request
     * @param int $trackingId
     * @param string $actorType customer|guest|admin
     * @param int|null $actorId
     * @param string $actorName
     * @param string $actorKey Access::actorKey(); ignored for an admin
     * @return void
     * @throws LocalizedException
     */
    public function remove(Request $request, int $trackingId, string $actorType, ?int $actorId, string $actorName, string $actorKey = ''): void
    {
        $admin = $actorType === 'admin';
        $table = $this->resource->getTableName('smcstylus_rma_tracking');
        $db = $this->resource->getConnection();
        $own = $db->getTransactionLevel() === 0;
        $own && $db->beginTransaction();
        try {
            $this->lockedStatus($request, $admin ? [] : ['approved'], __('A tracking number can be removed only while the request is approved.'));
            $row = $db->fetchRow($db->select()->from($table)->where('request_id = ?', $request->getRequestId())->where('tracking_id = ?', $trackingId));
            if (!$row || (!$admin && ($actorKey === '' || !hash_equals((string)$row['actor_key'], $actorKey)))) {
                throw new LocalizedException(__('This tracking number cannot be removed.'));
            }
            $db->delete($table, ['tracking_id = ?' => $trackingId]);
            $this->history->log($request, 'tracking_removed', $actorType, $actorId, $actorName,
                ['carrier' => (string)$row['carrier_code'], 'number' => (string)$row['number']], true);
            $own && $db->commit();
        } catch (\Throwable $e) {
            $own && $db->rollBack();
            throw $e;
        }
    }

    /**
     * Replaces the return label: one PDF, same checks as an attachment; the old file is deleted after the swap.
     *
     * @param Request $request
     * @param array $uploads Validator::fromRequest()
     * @param int|null $adminId
     * @param string $adminName
     * @return void
     * @throws LocalizedException
     */
    public function uploadLabel(Request $request, array $uploads, ?int $adminId, string $adminName): void
    {
        if (count($uploads) !== 1) {
            throw new LocalizedException(__('Choose one PDF file.'));
        }
        $file = $this->validator->check($uploads, ['pdf'])[0];
        $rel = $this->storage->put((int)$request->getRequestId(), 'pdf', $file['content']);
        $table = $this->resource->getTableName('smcstylus_rma_request');
        $db = $this->resource->getConnection();
        $own = $db->getTransactionLevel() === 0;
        $own && $db->beginTransaction();
        try {
            $old = (string)$db->fetchOne($db->select()->from($table, 'label_path')->where('request_id = ?', $request->getRequestId())->forUpdate(true));
            $db->update($table, ['label_path' => $rel, 'label_name' => $file['name'], 'updated_at' => new \Zend_Db_Expr('NOW()')],
                ['request_id = ?' => $request->getRequestId()]);
            $this->history->log($request, 'label_uploaded', 'admin', $adminId, $adminName, ['name' => $file['name']], true);
            $own && $db->commit();
        } catch (\Throwable $e) {
            $own && $db->rollBack();
            $this->storage->delete($rel);
            throw $e instanceof LocalizedException ? $e : new LocalizedException(__('The file could not be saved. Please try again later.'), $e);
        }
        $request->setData('label_path', $rel);
        $request->setData('label_name', $file['name']);
        $old !== '' && $this->storage->delete($old);
    }

    /**
     * Removes the return label: columns cleared under the row lock, then the file is deleted. Inside a caller's
     * transaction the file is deleted before that caller commits (a later rollback restores the columns, not the file).
     *
     * @param Request $request
     * @param int|null $adminId
     * @param string $adminName
     * @return void
     * @throws LocalizedException when there is no label
     */
    public function deleteLabel(Request $request, ?int $adminId, string $adminName): void
    {
        $table = $this->resource->getTableName('smcstylus_rma_request');
        $db = $this->resource->getConnection();
        $own = $db->getTransactionLevel() === 0;
        $own && $db->beginTransaction();
        try {
            $row = $db->fetchRow($db->select()->from($table, ['label_path', 'label_name'])
                ->where('request_id = ?', $request->getRequestId())->forUpdate(true));
            if (!$row || (string)$row['label_path'] === '') {
                throw new LocalizedException(__('This request has no return label.'));
            }
            $db->update($table, ['label_path' => null, 'label_name' => null, 'updated_at' => new \Zend_Db_Expr('NOW()')],
                ['request_id = ?' => $request->getRequestId()]);
            $this->history->log($request, 'label_deleted', 'admin', $adminId, $adminName, ['name' => (string)$row['label_name']], false);
            $own && $db->commit();
        } catch (\Throwable $e) {
            $own && $db->rollBack();
            throw $e;
        }
        $request->setData('label_path', null);
        $request->setData('label_name', null);
        $this->storage->delete((string)$row['label_path']);
    }

    /**
     * @param Request $request
     * @return array{path: string, original_name: string}|null Messages::respond() input
     */
    public function label(Request $request): ?array
    {
        $path = (string)$request->getData('label_path');

        return $path === '' ? null : ['path' => $path, 'original_name' => (string)$request->getData('label_name') ?: 'return-label.pdf'];
    }

    /**
     * Locks the request row and checks its current status.
     *
     * @param Request $request
     * @param string[] $allowed empty = any
     * @param \Magento\Framework\Phrase $message
     * @throws LocalizedException
     */
    private function lockedStatus(Request $request, array $allowed, $message): void
    {
        $db = $this->resource->getConnection();
        $status = (string)$db->fetchOne($db->select()->from($this->resource->getTableName('smcstylus_rma_request'), 'status')
            ->where('request_id = ?', $request->getRequestId())->forUpdate(true));
        if ($status === '' || ($allowed && !in_array($status, $allowed, true))) {
            throw new LocalizedException($message);
        }
    }
}
