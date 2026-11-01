<?php
/**
 * SMCstylus_Rma – History resource model (read-only).
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-rma
 */

declare(strict_types=1);

namespace SMCstylus\Rma\Model\ResourceModel;

use Magento\Framework\Model\AbstractModel;
use Magento\Framework\Model\ResourceModel\Db\AbstractDb;

class History extends AbstractDb
{
    protected function _construct()
    {
        $this->_init('smcstylus_rma_history', 'history_id');
    }

    public function save(AbstractModel $object)
    {
        throw new \LogicException('The history is append-only, write it with HistoryLogger.');
    }

    public function delete(AbstractModel $object)
    {
        throw new \LogicException('The history is append-only.');
    }
}
