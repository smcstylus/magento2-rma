<?php
/**
 * SMCstylus_Rma – Daily cleanup of guest lookup attempts and expired view links.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-rma
 */

declare(strict_types=1);

namespace SMCstylus\Rma\Cron;

use Magento\Framework\App\ResourceConnection;

class Cleanup
{
    /** @var ResourceConnection */
    private ResourceConnection $resource;

    public function __construct(ResourceConnection $resource)
    {
        $this->resource = $resource;
    }

    /**
     * Deletes attempts older than one day and view tokens past expires_at (database clock, like the writers).
     *
     * @return int rows deleted
     */
    public function execute(): int
    {
        $db = $this->resource->getConnection();

        return (int)$db->delete($this->resource->getTableName('smcstylus_rma_attempt'), 'created_at < (NOW() - INTERVAL 1 DAY)')
            + (int)$db->delete($this->resource->getTableName('smcstylus_rma_view_token'), 'expires_at < NOW()');
    }
}
