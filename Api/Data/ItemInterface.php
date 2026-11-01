<?php
/**
 * SMCstylus_Rma – Request item data contract.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-rma
 */

declare(strict_types=1);

namespace SMCstylus\Rma\Api\Data;

interface ItemInterface
{
    public const STATUSES = ['pending', 'approved', 'received', 'rejected'];

    /**
     * @return int|null
     */
    public function getItemId(): ?int;

    /**
     * @return int
     */
    public function getOrderItemId(): int;

    /**
     * @return float
     */
    public function getQtyRequested(): float;

    /**
     * @return string
     */
    public function getStatus(): string;
}
