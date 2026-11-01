<?php
/**
 * SMCstylus_Rma – Customer adds a tracking number to a request (POST + form key, ownership first).
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-rma
 */

declare(strict_types=1);

namespace SMCstylus\Rma\Controller\Tracking;

use Magento\Framework\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Model\StoreManagerInterface;
use SMCstylus\Rma\Controller\AbstractAction;
use SMCstylus\Rma\Model\Access;
use SMCstylus\Rma\Model\Config;
use SMCstylus\Rma\Model\Shipping;

class Add extends AbstractAction implements HttpPostActionInterface
{
    /** @var Shipping */
    private Shipping $shipping;

    public function __construct(Context $context, Access $access, Config $config, StoreManagerInterface $storeManager, Shipping $shipping)
    {
        parent::__construct($context, $access, $config, $storeManager);
        $this->shipping = $shipping;
    }

    protected function run(): ResultInterface
    {
        $request = $this->access->request($this->param('id'));
        if (!$request) {
            return $this->notFound();
        }
        try {
            [$type, $id, $name] = $this->actor($request);
            $this->shipping->add($request, $this->param('carrier'), $this->param('number'), $type, $id, $name, $this->access->actorKey($request, true));
            $this->context->getMessageManager()->addSuccessMessage(__('The tracking number has been added.'));
        } catch (LocalizedException $e) {
            $this->context->getMessageManager()->addErrorMessage($e->getMessage());
        }

        return $this->backTo($request);
    }
}
