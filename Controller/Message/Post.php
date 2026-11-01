<?php
/**
 * SMCstylus_Rma – Storefront: post a message (with attachments) on a request.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-rma
 */

declare(strict_types=1);

namespace SMCstylus\Rma\Controller\Message;

use Magento\Framework\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Model\StoreManagerInterface;
use SMCstylus\Rma\Controller\AbstractAction;
use SMCstylus\Rma\Model\Access;
use SMCstylus\Rma\Model\Config;
use SMCstylus\Rma\Model\File\Validator;
use SMCstylus\Rma\Model\Messages;

/**
 * POST with form key only (a GET is a 404), for the owner, the guest-verified order or a view-token grant, as
 * Cancel. The files are accepted only here, together with the message: there is no separate upload.
 */
class Post extends AbstractAction implements HttpPostActionInterface
{
    /** @var Messages */
    private Messages $messages;

    public function __construct(Context $context, Access $access, Config $config, StoreManagerInterface $storeManager, Messages $messages)
    {
        parent::__construct($context, $access, $config, $storeManager);
        $this->messages = $messages;
    }

    protected function run(): ResultInterface
    {
        $request = $this->access->request($this->param('id'));
        if (!$request) {
            return $this->notFound();
        }
        [$type, $id, $name] = $this->actor($request);
        $body = $this->context->getRequest()->getParam('body');
        try {
            $this->messages->post($request, $type, $id, $name, is_string($body) ? $body : '',
                Validator::fromRequest($this->context->getRequest()->getFiles('files')));
            $this->context->getMessageManager()->addSuccessMessage(__('Your message has been sent.'));
        } catch (LocalizedException $e) {
            $this->context->getMessageManager()->addErrorMessage($e->getMessage());
        }

        return $this->backTo($request);
    }
}
