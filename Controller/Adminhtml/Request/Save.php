<?php
/**
 * SMCstylus_Rma – Admin: save status, quantities, comment and note.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-rma
 */

declare(strict_types=1);

namespace SMCstylus\Rma\Controller\Adminhtml\Request;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Backend\Model\Auth\Session;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use SMCstylus\Rma\Model\Admin\Updater;
use SMCstylus\Rma\Model\RequestRepository;

class Save extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'SMCstylus_Rma::requests_edit';

    /** @var RequestRepository */
    private RequestRepository $repository;

    /** @var Updater */
    private Updater $updater;

    /** @var Session */
    private Session $session;

    public function __construct(Context $context, RequestRepository $repository, Updater $updater, Session $session)
    {
        parent::__construct($context);
        $this->repository = $repository;
        $this->updater = $updater;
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
            $this->updater->apply($request, (array)$this->getRequest()->getPostValue(), $this->session->getUser());
            $this->messageManager->addSuccessMessage(__('Request %1 saved.', $request->getIncrement()));
            foreach ($this->updater->warnings($this->repository->get($id)) as $warning) {
                $this->messageManager->addWarningMessage($warning);
            }
        } catch (NoSuchEntityException $e) {
            $this->messageManager->addErrorMessage(__('This return request no longer exists.'));

            return $redirect->setPath('*/*/index');
        } catch (LocalizedException $e) {
            $this->messageManager->addErrorMessage($e->getMessage());
        }

        return $redirect->setPath('*/*/view', ['id' => $id]);
    }
}
