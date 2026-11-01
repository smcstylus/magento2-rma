<?php
/**
 * SMCstylus_Rma – Withdrawal, two screens: GET = summary with name and email, POST = the statement and "Confirm withdrawal".
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-rma
 */

declare(strict_types=1);

namespace SMCstylus\Rma\Controller\Withdrawal;

use Magento\Framework\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Validator\EmailAddress;
use Magento\Store\Model\StoreManagerInterface;
use SMCstylus\Rma\Controller\AbstractAction;
use SMCstylus\Rma\Model\Access;
use SMCstylus\Rma\Model\Config;
use SMCstylus\Rma\Model\Statement;

/**
 * No reason is asked and no consent box is pre-ticked. Every withdrawable line starts selected (spec §4.1: by
 * default all of them); at least one must stay. The second screen shows the exact statement that will be stored
 * (Block\Storefront::statementText) for the selected lines and carries its sha256; Submit refuses a statement that
 * changed since. "Back" posts here with back=1 and keeps what was typed and selected.
 */
class Confirm extends AbstractAction implements HttpGetActionInterface, HttpPostActionInterface
{
    /** @var EmailAddress */
    private EmailAddress $emailValidator;

    public function __construct(
        Context $context,
        Access $access,
        Config $config,
        StoreManagerInterface $storeManager,
        EmailAddress $emailValidator
    ) {
        parent::__construct($context, $access, $config, $storeManager);
        $this->emailValidator = $emailValidator;
    }

    protected function run(): ResultInterface
    {
        $orderId = (int)$this->param('order_id');
        if (!$orderId && !$this->access->guestOrderId()) {
            $this->context->getMessageManager()->addNoticeMessage(__('Please enter your order details.'));
            return $this->redirect('smcrma/guest/lookup');
        }
        $order = $this->access->order($orderId ?: null);
        if (!$order) {
            return $this->notFound();
        }
        $data = ['order' => $order, 'step' => 'details'];
        if ($this->context->getRequest()->isPost()) {
            $name = Statement::oneLine($this->param('name'));
            $email = $this->param('email');
            $lines = $this->ids('lines');
            $data += ['name' => $name, 'email' => $email, 'lines' => $lines];
            if ($this->context->getRequest()->getParam('back')) {
                return $this->page((string)__('Withdrawal from the contract'), $data);
            }
            if ($name === '' || mb_strlen($name) > 255) {
                $this->context->getMessageManager()->addErrorMessage(__('Please enter your name.'));
            } elseif (strlen($email) > 255 || !$this->emailValidator->isValid($email)) {
                $this->context->getMessageManager()->addErrorMessage(__('Please enter a valid email address.'));
            } elseif ($lines === []) {
                $this->context->getMessageManager()->addErrorMessage(__('Please select at least one product.'));
            } else {
                $data['step'] = 'statement';
            }
        }

        return $this->page((string)__('Withdrawal from the contract'), $data);
    }
}
