<?php
/**
 * SMCstylus_Rma – Request resource model.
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

class Request extends AbstractDb
{
    protected function _construct()
    {
        $this->_init('smcstylus_rma_request', 'request_id');
    }

    protected function _beforeSave(AbstractModel $object)
    {
        // the database owns both timestamps
        $object->unsetData('created_at')->unsetData('updated_at');

        return parent::_beforeSave($object);
    }
}
