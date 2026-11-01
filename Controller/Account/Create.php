<?php
/**
 * SMCstylus_Rma – Customer: withdrawal and return choices for one of their orders.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-rma
 */

declare(strict_types=1);

namespace SMCstylus\Rma\Controller\Account;

use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\ResultInterface;
use SMCstylus\Rma\Controller\AbstractAction;

class Create extends AbstractAction implements HttpGetActionInterface
{
    protected function run(): ResultInterface
    {
        if ($login = $this->requireLogin()) {
            return $login;
        }
        $order = $this->access->order((int)$this->param('order_id'));
        // another customer's order, or one the guest lookup verified: only the owner's orders here
        if (!$order || (int)$order->getCustomerId() !== $this->access->customerId()) {
            return $this->notFound();
        }

        return $this->page((string)__('Return or withdrawal for order #%1', $order->getIncrementId()), ['order' => $order]);
    }
}
