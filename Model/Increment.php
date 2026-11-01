<?php
/**
 * SMCstylus_Rma – Public request number.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-rma
 */

declare(strict_types=1);

namespace SMCstylus\Rma\Model;

use Magento\Framework\App\ResourceConnection;

/**
 * RMA-000001, taken from the one-row sequence smcstylus_rma_sequence. Only that row is locked (until the caller's
 * transaction ends), never the request rows. Display only; the unique key stays the safety net, callers retry on a duplicate.
 */
class Increment
{
    private const PREFIX = 'RMA-';
    private const NAME = 'request';

    /** @var ResourceConnection */
    private ResourceConnection $resource;

    public function __construct(ResourceConnection $resource)
    {
        $this->resource = $resource;
    }

    /**
     * @return string
     */
    public function next(): string
    {
        $db = $this->resource->getConnection();
        $bump = fn (): int => $db->update($this->resource->getTableName('smcstylus_rma_sequence'),
            ['value' => new \Zend_Db_Expr('LAST_INSERT_ID(value + 1)')], ['name = ?' => self::NAME]);
        // no row (table emptied by hand): seed it from the requests, never trust a stale LAST_INSERT_ID()
        if ($bump() === 0) {
            $this->seed();
            $bump();
        }

        return self::PREFIX . str_pad((string)$db->fetchOne('SELECT LAST_INSERT_ID()'), 6, '0', STR_PAD_LEFT);
    }

    /**
     * Moves the sequence to the highest existing request number (never backwards). Used by the data patch and by
     * RequestRepository::create() after an increment collision. The MAX() is a plain read: inside a caller's transaction
     * (REPEATABLE READ snapshot) it can be low; the unique key and the retry absorb that.
     *
     * @return void
     */
    public function seed(): void
    {
        $db = $this->resource->getConnection();
        $max = (int)$db->fetchOne(
            'SELECT MAX(CAST(SUBSTRING(increment, ' . (strlen(self::PREFIX) + 1) . ') AS UNSIGNED)) FROM '
            . $this->resource->getTableName('smcstylus_rma_request') . " WHERE increment LIKE '" . self::PREFIX . "%'"
        );
        $db->insertOnDuplicate($this->resource->getTableName('smcstylus_rma_sequence'), ['name' => self::NAME, 'value' => $max],
            ['value' => new \Zend_Db_Expr('GREATEST(value, VALUES(value))')]);
    }
}
