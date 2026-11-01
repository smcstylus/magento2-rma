<?php
/**
 * SMCstylus_Rma – Customer rates a resolved request, once (POST + form key, ownership first).
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-rma
 */

declare(strict_types=1);

namespace SMCstylus\Rma\Controller\Feedback;

use Magento\Framework\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Model\StoreManagerInterface;
use SMCstylus\Rma\Controller\AbstractAction;
use SMCstylus\Rma\Model\Access;
use SMCstylus\Rma\Model\Config;
use SMCstylus\Rma\Model\Feedback;

class Post extends AbstractAction implements HttpPostActionInterface
{
    /** @var Feedback */
    private Feedback $feedback;

    public function __construct(Context $context, Access $access, Config $config, StoreManagerInterface $storeManager, Feedback $feedback)
    {
        parent::__construct($context, $access, $config, $storeManager);
        $this->feedback = $feedback;
    }

    protected function run(): ResultInterface
    {
        $request = $this->access->request($this->param('id'));
        if (!$request) {
            return $this->notFound();
        }
        $comment = $this->context->getRequest()->getParam('comment');
        try {
            $this->feedback->rate($request, $this->param('rating'), is_string($comment) ? $comment : '', ...$this->actor($request));
            $this->context->getMessageManager()->addSuccessMessage(__('Thank you for your feedback.'));
        } catch (LocalizedException $e) {
            $this->context->getMessageManager()->addErrorMessage($e->getMessage());
        }

        return $this->backTo($request);
    }
}
