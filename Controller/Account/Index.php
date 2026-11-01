<?php
/**
 * SMCstylus_Rma – Customer: my return requests.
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

class Index extends AbstractAction implements HttpGetActionInterface
{
    protected function run(): ResultInterface
    {
        return $this->requireLogin() ?? $this->page((string)__('My Returns'), ['customer_id' => $this->access->customerId()]);
    }
}
