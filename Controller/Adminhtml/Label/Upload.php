<?php
/**
 * SMCstylus_Rma – Admin uploads the return label (one PDF, replaces the previous one).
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
use Magento\Backend\Model\Auth\Session;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use SMCstylus\Rma\Model\File\Validator;
use SMCstylus\Rma\Model\RequestRepository;
use SMCstylus\Rma\Model\Shipping;

class Upload extends Action implements HttpPostActionInterface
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
            $this->shipping->uploadLabel($this->repository->get($id), Validator::fromRequest($this->getRequest()->getFiles('label')),
                (int)$admin->getId() ?: null, trim((string)$admin->getName()) ?: (string)$admin->getUserName());
            $this->messageManager->addSuccessMessage(__('The return label has been uploaded.'));
        } catch (NoSuchEntityException $e) {
            $this->messageManager->addErrorMessage(__('This return request no longer exists.'));
            return $redirect->setPath('*/request/index');
        } catch (LocalizedException $e) {
            $this->messageManager->addErrorMessage($e->getMessage());
        }

        return $redirect->setPath('*/request/view', ['id' => $id, '_fragment' => 'smc-rma-shipping']);
    }
}
