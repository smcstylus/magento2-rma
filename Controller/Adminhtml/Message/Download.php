<?php
/**
 * SMCstylus_Rma – Admin: one message attachment.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-rma
 */

declare(strict_types=1);

namespace SMCstylus\Rma\Controller\Adminhtml\Message;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\Exception\LocalizedException;
use SMCstylus\Rma\Model\Messages;

/**
 * The ACL (::messages) and the admin URL key guard it; internal files too, admins see everything.
 */
class Download extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'SMCstylus_Rma::messages';

    /** @var Messages */
    private Messages $messages;

    public function __construct(Context $context, Messages $messages)
    {
        parent::__construct($context);
        $this->messages = $messages;
    }

    /**
     * @inheritdoc
     */
    public function execute()
    {
        $file = $this->messages->file((int)$this->getRequest()->getParam('id'));
        try {
            if ($file) {
                return $this->messages->respond($this->resultFactory->create(ResultFactory::TYPE_RAW), $file);
            }
        } catch (LocalizedException $e) {
            // missing on disk: same answer as an unknown id
        }

        return $this->resultFactory->create(ResultFactory::TYPE_RAW)->setHttpResponseCode(404)->setContents('');
    }
}
