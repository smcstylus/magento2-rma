<?php
/**
 * SMCstylus_Rma – History entry (read-only).
 *
 * @author    Mihai-Călin SIMION <smcstylus@gmail.com> | https://www.smcstylus.com
 * @copyright Copyright (c) 2026 Mihai-Călin SIMION
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-rma
 */

declare(strict_types=1);

namespace SMCstylus\Rma\Model;

use Magento\Framework\Model\AbstractModel;

/**
 * Read model: history rows are written only by HistoryLogger and never updated or deleted.
 */
class History extends AbstractModel
{
    protected function _construct()
    {
        $this->_init(ResourceModel\History::class);
    }
}
