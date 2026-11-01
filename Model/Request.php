<?php
/**
 * SMCstylus_Rma – Request model.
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
use SMCstylus\Rma\Api\Data\RequestInterface;

class Request extends AbstractModel implements RequestInterface
{
    protected function _construct()
    {
        $this->_init(ResourceModel\Request::class);
    }

    public function getRequestId(): ?int
    {
        return $this->getId() === null ? null : (int)$this->getId();
    }

    public function getIncrement(): string
    {
        return (string)$this->getData(self::INCREMENT);
    }

    public function getType(): string
    {
        return (string)$this->getData(self::TYPE);
    }

    public function getOrderId(): ?int
    {
        $id = $this->getData(self::ORDER_ID);

        return $id === null ? null : (int)$id;
    }

    public function getStatus(): string
    {
        return (string)$this->getData(self::STATUS);
    }

    /**
     * @return ItemInterface[]
     */
    public function getItems(): array
    {
        return (array)($this->getData('items') ?? []);
    }
}
