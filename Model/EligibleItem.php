<?php
/**
 * SMCstylus_Rma – One order line as offered for withdrawal or return.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-rma
 */

declare(strict_types=1);

namespace SMCstylus\Rma\Model;

class EligibleItem
{
    /**
     * @param int $orderItemId the simple (child) order line
     * @param string|null $parentName configurable parent name, for display
     * @param string $sku
     * @param string $name
     * @param float $qtyAvailable 0 when blocked
     * @param string|null $blockedReason not_shipped|refunded|already_requested|expired|no_withdrawal_right|virtual
     */
    public function __construct(
        public readonly int $orderItemId,
        public readonly ?string $parentName,
        public readonly string $sku,
        public readonly string $name,
        public readonly float $qtyAvailable,
        public readonly ?string $blockedReason = null
    ) {
    }
}
