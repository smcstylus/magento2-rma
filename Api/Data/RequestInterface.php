<?php
/**
 * SMCstylus_Rma – Request data contract.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-rma
 */

declare(strict_types=1);

namespace SMCstylus\Rma\Api\Data;

interface RequestInterface
{
    public const TYPES = ['withdrawal', 'return'];
    public const STATUSES = ['pending', 'approved', 'received', 'resolved', 'rejected', 'canceled'];

    public const ID = 'request_id';
    public const INCREMENT = 'increment';
    public const TYPE = 'type';
    public const ORDER_ID = 'order_id';
    public const STATUS = 'status';

    /**
     * @return int|null
     */
    public function getRequestId(): ?int;

    /**
     * @return string
     */
    public function getIncrement(): string;

    /**
     * @return string withdrawal|return
     */
    public function getType(): string;

    /**
     * @return int|null null once the order is deleted
     */
    public function getOrderId(): ?int;

    /**
     * @return string
     */
    public function getStatus(): string;

    /**
     * @return \SMCstylus\Rma\Api\Data\ItemInterface[]
     */
    public function getItems(): array;
}
