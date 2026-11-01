<?php
/**
 * SMCstylus_Rma – Admin: form to create a return request from an order.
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
use Magento\Sales\Api\OrderRepositoryInterface;

class NewAction extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'SMCstylus_Rma::requests_create';

    /** @var PageFactory */
    private PageFactory $resultPageFactory;

    /** @var OrderRepositoryInterface */
    private OrderRepositoryInterface $orders;

    /** @var Registry */
    private Registry $registry;

    public function __construct(Context $context, PageFactory $resultPageFactory, OrderRepositoryInterface $orders, Registry $registry)
    {
        parent::__construct($context);
        $this->resultPageFactory = $resultPageFactory;
        $this->orders = $orders;
        $this->registry = $registry;
    }

    /**
     * @inheritdoc
     */
    public function execute()
    {
        try {
            $order = $this->orders->get((int)$this->getRequest()->getParam('order_id'));
        } catch (NoSuchEntityException $e) {
            $this->messageManager->addErrorMessage(__('The order of this return no longer exists.'));

            return $this->resultRedirectFactory->create()->setPath('sales/order/index');
        }
        $this->registry->register('smc_rma_new_order', $order);
        $page = $this->resultPageFactory->create();
        $page->setActiveMenu('SMCstylus_Rma::requests');
        $page->getConfig()->getTitle()->prepend(__('Create Return'));

        return $page;
    }
}
