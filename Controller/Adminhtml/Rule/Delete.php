<?php
/**
 * SMCstylus_Rma – Admin: delete a return rule.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-rma
 */

declare(strict_types=1);

namespace SMCstylus\Rma\Controller\Adminhtml\Rule;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use SMCstylus\Rma\Model\ResourceModel\Rule as RuleResource;
use SMCstylus\Rma\Model\RuleFactory;

class Delete extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'SMCstylus_Rma::rules';

    /** @var RuleFactory */
    private RuleFactory $ruleFactory;

    /** @var RuleResource */
    private RuleResource $resource;

    public function __construct(Context $context, RuleFactory $ruleFactory, RuleResource $resource)
    {
        parent::__construct($context);
        $this->ruleFactory = $ruleFactory;
        $this->resource = $resource;
    }

    /**
     * @inheritdoc
     */
    public function execute()
    {
        $rule = $this->ruleFactory->create();
        $this->resource->load($rule, (int)$this->getRequest()->getParam('id'));
        if ($rule->getId()) {
            $this->resource->delete($rule);
            $this->messageManager->addSuccessMessage(__('Rule deleted.'));
        } else {
            $this->messageManager->addErrorMessage(__('This return rule no longer exists.'));
        }

        return $this->resultRedirectFactory->create()->setPath('*/*/index');
    }
}
