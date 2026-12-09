<?php
/**
 * SMCstylus_Rma – Request statuses source.
 *
 * @author    Mihai-Călin SIMION <smcstylus@gmail.com> | https://www.smcstylus.com
 * @copyright Copyright (c) 2026 Mihai-Călin SIMION
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-rma
 */

declare(strict_types=1);

namespace SMCstylus\Rma\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

class Status implements OptionSourceInterface
{
    /**
     * @inheritdoc
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => 'pending', 'label' => __('Pending')],
            ['value' => 'approved', 'label' => __('Approved')],
            ['value' => 'received', 'label' => __('Received')],
            ['value' => 'resolved', 'label' => __('Resolved')],
            ['value' => 'rejected', 'label' => __('Rejected')],
            ['value' => 'canceled', 'label' => __('Canceled')],
        ];
    }
}
