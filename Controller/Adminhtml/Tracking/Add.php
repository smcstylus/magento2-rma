<?php
/**
 * SMCstylus_Rma – Admin adds a tracking number to a request.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-rma
 */

declare(strict_types=1);

namespace SMCstylus\Rma\Controller\Adminhtml\Tracking;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Backend\Model\Auth\Session;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use SMCstylus\Rma\Model\RequestRepository;
use SMCstylus\Rma\Model\Shipping;

class Add extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'SMCstylus_Rma::requests_edit';

    /** @var RequestRepository */
    private RequestRepository $repository;

    /** @var Shipping */
    private Shipping $shipping;

    /** @var Session */
    private Session $session;

    public function __construct(Context $context, RequestRepository $repository, Shipping $shipping, Session $session)
    {
        parent::__construct($context);
        $this->repository = $repository;
        $this->shipping = $shipping;
        $this->session = $session;
    }

    /**
     * @inheritdoc
     */
    public function execute()
    {
        $redirect = $this->resultRedirectFactory->create();
        $id = (int)$this->getRequest()->getParam('id');
        try {
            $admin = $this->session->getUser();
            $this->shipping->add($this->repository->get($id), (string)$this->getRequest()->getParam('carrier'), (string)$this->getRequest()->getParam('number'),
                'admin', (int)$admin->getId() ?: null, trim((string)$admin->getName()) ?: (string)$admin->getUserName());
            $this->messageManager->addSuccessMessage(__('The tracking number has been added.'));
        } catch (NoSuchEntityException $e) {
            $this->messageManager->addErrorMessage(__('This return request no longer exists.'));
            return $redirect->setPath('*/request/index');
        } catch (LocalizedException $e) {
            $this->messageManager->addErrorMessage($e->getMessage());
        }

        return $redirect->setPath('*/request/view', ['id' => $id, '_fragment' => 'smc-rma-shipping']);
    }
}
