<?php
/**
 * SMCstylus_Rma – Storefront: one attachment of a request the visitor may see.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-rma
 */

declare(strict_types=1);

namespace SMCstylus\Rma\Controller\File;

use Magento\Framework\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Store\Model\StoreManagerInterface;
use SMCstylus\Rma\Controller\AbstractAction;
use SMCstylus\Rma\Model\Access;
use SMCstylus\Rma\Model\Config;
use SMCstylus\Rma\Model\Messages;
use SMCstylus\Rma\Model\RequestRepository;

/**
 * The file id alone grants nothing: its request must pass Access::owns (owner, guest-verified order or view-token
 * grant) and its message must not be internal. Every miss is a 404.
 */
class Download extends AbstractAction implements HttpGetActionInterface
{
    /** @var Messages */
    private Messages $messages;

    /** @var RequestRepository */
    private RequestRepository $requests;

    public function __construct(
        Context $context,
        Access $access,
        Config $config,
        StoreManagerInterface $storeManager,
        Messages $messages,
        RequestRepository $requests
    ) {
        parent::__construct($context, $access, $config, $storeManager);
        $this->messages = $messages;
        $this->requests = $requests;
    }

    protected function run(): ResultInterface
    {
        $file = $this->messages->file((int)$this->param('id'));
        if (!$file || $file['is_internal']) {
            return $this->notFound();
        }
        try {
            if (!$this->access->owns($this->requests->get($file['request_id']))) {
                return $this->notFound();
            }

            return $this->messages->respond($this->context->getResultFactory()->create(ResultFactory::TYPE_RAW), $file);
        } catch (NoSuchEntityException|LocalizedException $e) {
            return $this->notFound();
        }
    }
}
