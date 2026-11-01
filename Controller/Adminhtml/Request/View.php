<?php
/**
 * SMCstylus_Rma – Admin: one return request.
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
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Registry;
use Magento\Framework\View\Result\PageFactory;
use SMCstylus\Rma\Model\RequestRepository;

class View extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'SMCstylus_Rma::requests';

    /** @var PageFactory */
    private PageFactory $resultPageFactory;

    /** @var RequestRepository */
    private RequestRepository $repository;

    /** @var Registry */
    private Registry $registry;

    public function __construct(Context $context, PageFactory $resultPageFactory, RequestRepository $repository, Registry $registry)
    {
        parent::__construct($context);
        $this->resultPageFactory = $resultPageFactory;
        $this->repository = $repository;
        $this->registry = $registry;
    }

    /**
     * The "Open the request" link of the admin email has no secret key (a key is bound to the session that made
     * it), so a GET skips the key check; this page only reads, the ACL above still applies. POST keeps the check.
     *
     * @return bool
     */
    public function _processUrlKeys()
    {
        return $this->getRequest()->isPost() ? parent::_processUrlKeys() : true;
    }

    /**
     * @inheritdoc
     */
    public function execute()
    {
        try {
            $request = $this->repository->get((int)$this->getRequest()->getParam('id'));
        } catch (NoSuchEntityException $e) {
            $this->messageManager->addErrorMessage(__('This return request no longer exists.'));

            return $this->resultRedirect();
        }
        $this->registry->register('smc_rma_request', $request);
        $page = $this->resultPageFactory->create();
        $page->setActiveMenu('SMCstylus_Rma::requests');
        $page->getConfig()->getTitle()->prepend($request->getIncrement());

        return $page;
    }

    private function resultRedirect()
    {
        return $this->resultRedirectFactory->create()->setPath('*/*/index');
    }
}
