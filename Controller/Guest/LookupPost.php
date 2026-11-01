<?php
/**
 * SMCstylus_Rma – Guest lookup check: puts only the verified order id in the session, for 30 minutes.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-rma
 */

declare(strict_types=1);

namespace SMCstylus\Rma\Controller\Guest;

use Magento\Framework\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\DataObject;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Event\ManagerInterface as EventManager;
use Magento\Store\Model\StoreManagerInterface;
use SMCstylus\Rma\Controller\AbstractAction;
use SMCstylus\Rma\Model\Access;
use SMCstylus\Rma\Model\Config;
use SMCstylus\Rma\Model\KeyedHash;
use SMCstylus\Rma\Model\Guest\Verifier;

/**
 * One message for every refusal (wrong data or too many attempts): it never says which field was wrong.
 */
class LookupPost extends AbstractAction implements HttpPostActionInterface
{
    /** @var Verifier */
    private Verifier $verifier;

    /** @var KeyedHash */
    private KeyedHash $keyedHash;

    /** @var EventManager */
    private EventManager $events;

    public function __construct(
        Context $context,
        Access $access,
        Config $config,
        StoreManagerInterface $storeManager,
        Verifier $verifier,
        KeyedHash $keyedHash,
        EventManager $events
    ) {
        $this->events = $events;
        parent::__construct($context, $access, $config, $storeManager);
        $this->verifier = $verifier;
        $this->keyedHash = $keyedHash;
    }

    protected function run(): ResultInterface
    {
        // Hook for a captcha: an observer sets "blocked" (and may set "message") on the result. The generic failure
        // message is used otherwise, and the lookup is not even tried, so a bot does not use up the attempt limits.
        $check = new DataObject(['blocked' => false, 'message' => null]);
        $this->events->dispatch('smcstylus_rma_guest_lookup_before', ['request' => $this->context->getRequest(), 'result' => $check]);
        if ($check->getData('blocked')) {
            $this->context->getMessageManager()->addErrorMessage($check->getData('message') ?: __('Verification failed. Please try again.'));
            return $this->redirect('smcrma/guest/lookup');
        }
        $order = $this->verifier->verify($this->param('order'), $this->param('email'), $this->param('proof'), $this->keyedHash->visitorIp());
        if (!$order) {
            $this->context->getMessageManager()->addErrorMessage(
                __('We could not find an order with these details. Please check them, or try again later.'));
            return $this->redirect('smcrma/guest/lookup');
        }
        $this->access->rememberGuestOrder((int)$order->getEntityId());

        return $this->redirect('smcrma/guest/create');
    }
}
