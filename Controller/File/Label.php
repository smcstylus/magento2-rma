<?php
/**
 * SMCstylus_Rma – The return label PDF, to the owner of the request.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-rma
 */

declare(strict_types=1);

namespace SMCstylus\Rma\Controller\File;

use Magento\Framework\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Model\StoreManagerInterface;
use SMCstylus\Rma\Controller\AbstractAction;
use SMCstylus\Rma\Model\Access;
use SMCstylus\Rma\Model\Config;
use SMCstylus\Rma\Model\Messages;
use SMCstylus\Rma\Model\Shipping;

class Label extends AbstractAction implements HttpGetActionInterface
{
    /** @var Messages */
    private Messages $messages;

    /** @var Shipping */
    private Shipping $shipping;

    public function __construct(Context $context, Access $access, Config $config, StoreManagerInterface $storeManager, Messages $messages, Shipping $shipping)
    {
        parent::__construct($context, $access, $config, $storeManager);
        $this->messages = $messages;
        $this->shipping = $shipping;
    }

    protected function run(): ResultInterface
    {
        $request = $this->access->request($this->param('id'));
        $label = $request ? $this->shipping->label($request) : null;
        if (!$label) {
            return $this->notFound();
        }
        try {
            return $this->messages->respond($this->context->getResultFactory()->create(ResultFactory::TYPE_RAW), $label);
        } catch (LocalizedException $e) {
            return $this->notFound();
        }
    }
}
