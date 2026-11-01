<?php
/**
 * SMCstylus_Rma – Footer "Return Requests": the customer list when logged in, the guest lookup otherwise.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-rma
 */

declare(strict_types=1);

namespace SMCstylus\Rma\Controller\Requests;

use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\ResultInterface;
use SMCstylus\Rma\Controller\AbstractAction;

/**
 * The footer is cached for everyone, so the link is the same for all; the choice is made here.
 */
class Index extends AbstractAction implements HttpGetActionInterface
{
    protected function run(): ResultInterface
    {
        return $this->redirect($this->access->customerId() !== null ? 'smcrma/account/index' : 'smcrma/guest/lookup');
    }
}
