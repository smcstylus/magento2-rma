<?php
/**
 * SMCstylus_Rma – Customer: one of their requests.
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

class View extends AbstractAction implements HttpGetActionInterface
{
    protected function run(): ResultInterface
    {
        if ($login = $this->requireLogin()) {
            return $login;
        }
        $request = $this->access->request($this->param('id'));
        if (!$request || (int)$request->getData('customer_id') !== $this->access->customerId()) {
            return $this->notFound();
        }

        return $this->page((string)__('Request %1', $request->getIncrement()), ['rma' => $request]);
    }
}
