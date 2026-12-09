<?php
/**
 * SMCstylus_Rma – Request collection.
 *
 * @author    Mihai-Călin SIMION <smcstylus@gmail.com> | https://www.smcstylus.com
 * @copyright Copyright (c) 2026 Mihai-Călin SIMION
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-rma
 */

declare(strict_types=1);

namespace SMCstylus\Rma\Model\ResourceModel\Request;

use Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection;

class Collection extends AbstractCollection
{
    protected function _construct()
    {
        $this->_init(\SMCstylus\Rma\Model\Request::class, \SMCstylus\Rma\Model\ResourceModel\Request::class);
    }
}
