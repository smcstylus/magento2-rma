<?php
/**
 * SMCstylus_Rma – Attempt counter for the guest lookup (rows in smcstylus_rma_attempt, cleaned by cron).
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-rma
 */

declare(strict_types=1);

namespace SMCstylus\Rma\Model\Guest;

use Magento\Framework\App\ResourceConnection;

/**
 * Keys are hashes (never an IP or an order number in clear). Windows are measured with the database clock,
 * the same clock that fills created_at, so the session timezone does not matter.
 */
class RateLimiter
{
    /** @var ResourceConnection */
    private ResourceConnection $resource;

    public function __construct(ResourceConnection $resource)
    {
        $this->resource = $resource;
    }

    /**
     * Counts this attempt unless the key is already at the limit; a refused attempt is not stored.
     *
     * @param string $key hash
     * @param int $max attempts allowed in the window
     * @param int $windowSec
     * @return bool false = over the limit, refuse
     */
    public function hit(string $key, int $max, int $windowSec): bool
    {
        if ($this->isBlocked($key, $max, $windowSec)) {
            return false;
        }
        $this->record($key);

        return true;
    }

    /**
     * @param string $key
     * @param int $max
     * @param int $windowSec
     * @return bool true when $max attempts or more were stored in the window
     */
    public function isBlocked(string $key, int $max, int $windowSec): bool
    {
        $db = $this->resource->getConnection();
        $count = (int)$db->fetchOne($db->select()
            ->from($this->resource->getTableName('smcstylus_rma_attempt'), 'COUNT(*)')
            ->where('attempt_key = ?', $key)
            ->where('created_at > NOW() - INTERVAL ? SECOND', $windowSec));

        return $count >= $max;
    }

    /**
     * @param string $key
     * @return void
     */
    public function record(string $key): void
    {
        $this->resource->getConnection()->insert($this->resource->getTableName('smcstylus_rma_attempt'), ['attempt_key' => $key]);
    }
}
