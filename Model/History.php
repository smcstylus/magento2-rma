<?php
/**
 * SMCstylus_Rma – History entry (read-only).
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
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
