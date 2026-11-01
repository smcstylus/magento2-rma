<?php
/**
 * SMCstylus_Rma – Admin downloads the return label.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-rma
 */

declare(strict_types=1);

namespace SMCstylus\Rma\Controller\Adminhtml\Label;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use SMCstylus\Rma\Model\Messages;
use SMCstylus\Rma\Model\RequestRepository;
use SMCstylus\Rma\Model\Shipping;

class Download extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'SMCstylus_Rma::requests';

    /** @var RequestRepository */
    private RequestRepository $repository;

    /** @var Messages */
    private Messages $messages;

    /** @var Shipping */
    private Shipping $shipping;

    public function __construct(Context $context, RequestRepository $repository, Messages $messages, Shipping $shipping)
    {
        parent::__construct($context);
        $this->repository = $repository;
        $this->messages = $messages;
        $this->shipping = $shipping;
    }

    /**
     * @inheritdoc
     */
    public function execute()
    {
        try {
            $label = $this->shipping->label($this->repository->get((int)$this->getRequest()->getParam('id')));
            if ($label) {
                return $this->messages->respond($this->resultFactory->create(ResultFactory::TYPE_RAW), $label);
            }
        } catch (NoSuchEntityException|LocalizedException $e) {
            // unknown request or missing file: same answer
        }

        return $this->resultFactory->create(ResultFactory::TYPE_RAW)->setHttpResponseCode(404)->setContents('');
    }
}
