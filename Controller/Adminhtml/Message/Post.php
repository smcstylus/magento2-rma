<?php
/**
 * SMCstylus_Rma – Admin: post a message (to the customer or internal) on a request.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-rma
 */

declare(strict_types=1);

namespace SMCstylus\Rma\Controller\Adminhtml\Message;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Backend\Model\Auth\Session;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use SMCstylus\Rma\Model\File\Validator;
use SMCstylus\Rma\Model\Messages;
use SMCstylus\Rma\Model\RequestRepository;

class Post extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'SMCstylus_Rma::messages';

    /** @var RequestRepository */
    private RequestRepository $repository;

    /** @var Messages */
    private Messages $messages;

    /** @var Session */
    private Session $session;

    public function __construct(Context $context, RequestRepository $repository, Messages $messages, Session $session)
    {
        parent::__construct($context);
        $this->repository = $repository;
        $this->messages = $messages;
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
            $request = $this->repository->get($id);
            $admin = $this->session->getUser();
            $internal = (bool)$this->getRequest()->getParam('is_internal');
            $body = $this->getRequest()->getParam('body');
            $this->messages->post($request, 'admin', (int)$admin->getId() ?: null, trim((string)$admin->getName()) ?: (string)$admin->getUserName(),
                is_string($body) ? $body : '', Validator::fromRequest($this->getRequest()->getFiles('files')), $internal);
            $this->messageManager->addSuccessMessage($internal ? __('Internal note added.') : __('Message sent to the customer.'));
        } catch (NoSuchEntityException $e) {
            $this->messageManager->addErrorMessage(__('This return request no longer exists.'));

            return $redirect->setPath('*/request/index');
        } catch (LocalizedException $e) {
            $this->messageManager->addErrorMessage($e->getMessage());
        }

        return $redirect->setPath('*/request/view', ['id' => $id, '_fragment' => 'smc-rma-messages']);
    }
}
