<?php
/**
 * SMCstylus_Rma – What runs after a request is committed: view link, email, trace, error alert. Never throws.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-rma
 */

declare(strict_types=1);

namespace SMCstylus\Rma\Model\Submit;

use SMCstylus\MainCore\Logger\LoggerManager;
use SMCstylus\Rma\Model\ErrorAlert;
use SMCstylus\Rma\Model\Request;

class AfterCommit
{
    /** @var Writer */
    private Writer $writer;

    /** @var LoggerManager */
    private LoggerManager $loggerManager;

    /** @var ErrorAlert */
    private ErrorAlert $errorAlert;

    public function __construct(Writer $writer, LoggerManager $loggerManager, ErrorAlert $errorAlert)
    {
        $this->writer = $writer;
        $this->loggerManager = $loggerManager;
        $this->errorAlert = $errorAlert;
    }

    /**
     * Runs one post-commit step (link, send). The request is already stored, so nothing may escape: a failure is
     * logged and alerted. The result depends only on the send; a failing trace is logged and does not change it.
     *
     * @param Request $request
     * @param string $email withdrawal_ack|return_created|admin_new|new_message_customer|new_message_admin
     * @param callable $send returns whether the mail went out, null when none was due
     * @return bool false when the email due could not be sent
     */
    public function run(Request $request, string $email, callable $send): bool
    {
        try {
            $sent = $send();
        } catch (\Throwable $e) {
            $this->loggerManager->getForModule('SMCstylus_Rma')->error('RMA ' . $email . ' after commit failed: ' . $e->getMessage(),
                ['request' => $request->getData('increment'), 'exception' => $e]);
            $this->trace($request, $email, false);
            $this->alert($request, $email, 'failed: ' . get_class($e) . ': ' . $e->getMessage());

            return false;
        }
        if ($sent === null) {
            return true; // nothing was due
        }
        $this->trace($request, $email, (bool)$sent);
        $sent || $this->alert($request, $email, 'was not sent');

        return (bool)$sent;
    }

    private function trace(Request $request, string $email, bool $sent): void
    {
        try {
            $this->writer->traceMail($request, $email, $sent);
        } catch (\Throwable $e) {
            $this->loggerManager->getForModule('SMCstylus_Rma')->error('RMA ' . $email . ' history entry failed: ' . $e->getMessage(),
                ['request' => $request->getData('increment'), 'exception' => $e]);
        }
    }

    private function alert(Request $request, string $email, string $what): void
    {
        $kind = ['withdrawal_ack' => 'withdrawal_ack_failed', 'return_created' => 'customer_mail_failed',
            'new_message_customer' => 'customer_mail_failed'][$email] ?? 'notify_failed';
        $legal = $email === 'withdrawal_ack' ? ' The withdrawal acknowledgement is a legal obligation (Directive 2023/2673): contact the customer.' : '';
        $this->errorAlert->notify($kind, 'Email "' . $email . '" ' . $what . '.' . $legal,
            ['request' => (string)$request->getData('increment'), 'order' => (string)$request->getData('order_increment')]);
    }
}
