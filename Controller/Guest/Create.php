<?php
/**
 * SMCstylus_Rma – Guest: withdrawal and return choices for the verified order.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-rma
 */

declare(strict_types=1);

namespace SMCstylus\Rma\Controller\Guest;

use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\ResultInterface;
use SMCstylus\Rma\Controller\AbstractAction;

class Create extends AbstractAction implements HttpGetActionInterface
{
    protected function run(): ResultInterface
    {
        $order = $this->access->guestOrderId() ? $this->access->order(null) : null;
        if (!$order) {
            // session expired or never verified: back to the form, not a 404 (the visitor did nothing wrong)
            $this->context->getMessageManager()->addNoticeMessage(__('Please enter your order details.'));
            return $this->redirect('smcrma/guest/lookup');
        }

        return $this->page((string)__('Return or withdrawal for order #%1', $order->getIncrementId()), ['order' => $order]);
    }
}
