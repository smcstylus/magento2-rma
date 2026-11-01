<?php
/**
 * SMCstylus_Rma – Request item model.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-rma
 */

declare(strict_types=1);

namespace SMCstylus\Rma\Model;

use Magento\Framework\Model\AbstractModel;
use SMCstylus\Rma\Api\Data\ItemInterface;

class Item extends AbstractModel implements ItemInterface
{
    protected function _construct()
    {
        $this->_init(ResourceModel\Item::class);
    }

    public function getItemId(): ?int
    {
        return $this->getId() === null ? null : (int)$this->getId();
    }

    public function getOrderItemId(): int
    {
        return (int)$this->getData('order_item_id');
    }

    public function getQtyRequested(): float
    {
        return (float)$this->getData('qty_requested');
    }

    public function getStatus(): string
    {
        return (string)$this->getData('status');
    }
}
