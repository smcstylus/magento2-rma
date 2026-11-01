<?php
/**
 * SMCstylus_Rma – "Confirm withdrawal": stores the statement shown on the summary and sends the acknowledgement.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-rma
 */

declare(strict_types=1);

namespace SMCstylus\Rma\Controller\Withdrawal;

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
use SMCstylus\Rma\Model\KeyedHash;
use SMCstylus\Rma\Model\Statement;
use SMCstylus\Rma\Model\Submit\WithdrawalSubmitter;

/**
 * A double click sends the same idempotency key: one request, one email. When the order changed since the
 * summary (another request, a refund), the refreshed statement is shown again with the error. Any other failure
 * is logged and shows the same page with a generic message; it keeps the key, so pressing again is safe.
 */
class Submit extends AbstractAction implements HttpPostActionInterface
{
    /** @var WithdrawalSubmitter */
    private WithdrawalSubmitter $submitter;

    /** @var KeyedHash */
    private KeyedHash $keyedHash;

    /** @var LoggerManager */
    private LoggerManager $loggerManager;

    /** @var ErrorAlert */
    private ErrorAlert $errorAlert;

    public function __construct(
        Context $context,
        Access $access,
        Config $config,
        StoreManagerInterface $storeManager,
        WithdrawalSubmitter $submitter,
        KeyedHash $keyedHash,
        LoggerManager $loggerManager,
        ErrorAlert $errorAlert
    ) {
        parent::__construct($context, $access, $config, $storeManager);
        $this->submitter = $submitter;
        $this->keyedHash = $keyedHash;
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
        $name = $this->param('name');
        $email = $this->param('email');
        $lines = $this->ids('lines');
        $again = fn () => $this->page((string)__('Withdrawal from the contract'), ['order' => $order, 'step' => 'statement',
            'name' => Statement::oneLine($name), 'email' => $email, 'lines' => $lines, 'key' => $this->param('key')],
            'smcrma_withdrawal_confirm');
        try {
            if ($lines === []) {
                throw new LocalizedException(__('Please select at least one product.'));
            }
            $request = $this->submitter->submit($order, $lines, $name, $email, $this->param('key'), $this->keyedHash->visitorIp(),
                $this->param('statement_hash'));
        } catch (LocalizedException $e) {
            $this->context->getMessageManager()->addErrorMessage($e->getMessage());
            return $again();
        } catch (\Throwable $e) {
            $this->loggerManager->getForModule('SMCstylus_Rma')->error('RMA withdrawal submit failed: ' . $e->getMessage(),
                ['order' => $order->getIncrementId(), 'exception' => $e]);
            $this->errorAlert->notify('submit_error', get_class($e) . ': ' . $e->getMessage(), ['order' => (string)$order->getIncrementId()]);
            $this->context->getMessageManager()->addErrorMessage(__('Something went wrong, please try again.'));
            return $again();
        }
        // the typed address is not echoed: messages are rendered as limited HTML
        $this->context->getMessageManager()->addSuccessMessage($this->submitter->mailFailed()
            ? __('Your withdrawal %1 has been registered, but we could not send you the confirmation email. We will contact you.', $request->getIncrement())
            : __('Your withdrawal %1 has been received. We have sent you the acknowledgement by email.', $request->getIncrement()));
        $customerId = $this->access->customerId();
        $owner = $customerId !== null && (int)$request->getData('customer_id') === $customerId;

        return $this->redirect($owner ? 'smcrma/account/view' : 'smcrma/request/view', ['id' => $request->getIncrement()]);
    }
}
