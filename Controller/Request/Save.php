<?php
/**
 * SMCstylus_Rma – Return request submit (customer owner or guest-verified order).
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-rma
 */

declare(strict_types=1);

namespace SMCstylus\Rma\Controller\Request;

use Magento\Framework\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Model\StoreManagerInterface;
use SMCstylus\MainCore\Logger\LoggerManager;
use SMCstylus\Rma\Controller\AbstractAction;
use SMCstylus\Rma\Model\Access;
use SMCstylus\Rma\Model\Config;
use SMCstylus\Rma\Model\ErrorAlert;
use SMCstylus\Rma\Model\Submit\ReturnSubmitter;

class Save extends AbstractAction implements HttpPostActionInterface
{
    /** @var ReturnSubmitter */
    private ReturnSubmitter $submitter;

    /** @var LoggerManager */
    private LoggerManager $loggerManager;

    /** @var ErrorAlert */
    private ErrorAlert $errorAlert;

    public function __construct(
        Context $context,
        Access $access,
        Config $config,
        StoreManagerInterface $storeManager,
        ReturnSubmitter $submitter,
        LoggerManager $loggerManager,
        ErrorAlert $errorAlert
    ) {
        parent::__construct($context, $access, $config, $storeManager);
        $this->submitter = $submitter;
        $this->loggerManager = $loggerManager;
        $this->errorAlert = $errorAlert;
    }

    protected function run(): ResultInterface
    {
        $orderId = (int)$this->param('order_id');
        if (!$orderId && !$this->access->guestOrderId()) {
            // the 30-minute guest session ran out: back to the lookup, not a 404 (the visitor did nothing wrong)
            $this->context->getMessageManager()->addNoticeMessage(__('Your session has expired. Please enter your order details again.'));
            return $this->redirect('smcrma/guest/lookup');
        }
        $order = $this->access->order($orderId ?: null);
        if (!$order) {
            return $this->notFound();
        }
        $customerId = $this->access->customerId();
        $owner = $customerId !== null && (int)$order->getCustomerId() === $customerId;
        $items = [];
        $posted = $this->context->getRequest()->getParam('items');
        foreach (is_array($posted) ? $posted : [] as $id => $line) {
            if (is_array($line) && !empty($line['selected'])) {
                $items[(int)$id] = $line;
            }
        }
        try {
            $request = $this->submitter->submit($order, $items, $this->param('comment'),
                (bool)$this->context->getRequest()->getParam('policy'), $this->param('key'), $owner ? $customerId : null);
        } catch (\Throwable $e) {
            if ($e instanceof LocalizedException) {
                $this->context->getMessageManager()->addErrorMessage($e->getMessage());
            } else {
                // logged with the order number only; the visitor gets a generic message and the form again
                $this->loggerManager->getForModule('SMCstylus_Rma')->error('RMA return submit failed: ' . $e->getMessage(),
                    ['order' => $order->getIncrementId(), 'exception' => $e]);
                $this->errorAlert->notify('submit_error', get_class($e) . ': ' . $e->getMessage(), ['order' => (string)$order->getIncrementId()]);
                $this->context->getMessageManager()->addErrorMessage(__('Something went wrong, please try again.'));
            }
            return $owner ? $this->redirect('smcrma/account/create', ['order_id' => $order->getEntityId()])
                : $this->redirect('smcrma/guest/create');
        }
        $this->context->getMessageManager()->addSuccessMessage($this->submitter->mailFailed()
            ? __('Your return request %1 has been registered, but we could not send you the confirmation email. We will contact you.', $request->getIncrement())
            : __('Your return request %1 has been received.', $request->getIncrement()));

        return $this->redirect($owner ? 'smcrma/account/view' : 'smcrma/request/view', ['id' => $request->getIncrement()]);
    }
}
