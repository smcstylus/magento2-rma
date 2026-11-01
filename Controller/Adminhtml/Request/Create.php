<?php
/**
 * SMCstylus_Rma – Admin: create a return request from an order (the time window can be passed, quantities cannot).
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
use Magento\Sales\Api\OrderRepositoryInterface;
use SMCstylus\Rma\Model\Submit\ReturnSubmitter;

class Create extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'SMCstylus_Rma::requests_create';

    /** @var OrderRepositoryInterface */
    private OrderRepositoryInterface $orders;

    /** @var ReturnSubmitter */
    private ReturnSubmitter $submitter;

    /** @var Session */
    private Session $session;

    public function __construct(Context $context, OrderRepositoryInterface $orders, ReturnSubmitter $submitter, Session $session)
    {
        parent::__construct($context);
        $this->orders = $orders;
        $this->submitter = $submitter;
        $this->session = $session;
    }

    /**
     * @inheritdoc
     */
    public function execute()
    {
        $redirect = $this->resultRedirectFactory->create();
        $orderId = (int)$this->getRequest()->getParam('order_id');
        try {
            $order = $this->orders->get($orderId);
            $items = [];
            foreach ((array)$this->getRequest()->getParam('items', []) as $id => $line) {
                // a line left empty is a line not returned
                if (is_array($line) && trim((string)($line['qty'] ?? '')) !== '') {
                    $items[(int)$id] = $line;
                }
            }
            $request = $this->submitter->submit($order, $items, (string)$this->getRequest()->getParam('comment'), true,
                (string)$this->getRequest()->getParam('key'), null, true, $this->session->getUser());
            $this->messageManager->addSuccessMessage(__('Request %1 created.', $request->getIncrement()));
            $this->submitter->mailFailed() && $this->messageManager->addWarningMessage(
                __('The confirmation email to the customer could not be sent. Check the email settings and contact the customer.'));

            return $redirect->setPath('*/*/view', ['id' => $request->getRequestId()]);
        } catch (NoSuchEntityException $e) {
            $this->messageManager->addErrorMessage(__('The order of this return no longer exists.'));

            return $redirect->setPath('sales/order/index');
        } catch (LocalizedException $e) {
            $this->messageManager->addErrorMessage($e->getMessage());
        }

        return $redirect->setPath('*/*/new', ['order_id' => $orderId]);
    }
}
