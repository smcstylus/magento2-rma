<?php
/**
 * SMCstylus_Rma – Admin: new or existing return rule form.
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
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\View\Result\PageFactory;
use SMCstylus\Rma\Model\ResourceModel\Rule as RuleResource;

class Edit extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'SMCstylus_Rma::rules';

    /** @var PageFactory */
    private PageFactory $resultPageFactory;

    /** @var RuleResource */
    private RuleResource $ruleResource;

    public function __construct(Context $context, PageFactory $resultPageFactory, RuleResource $ruleResource)
    {
        parent::__construct($context);
        $this->resultPageFactory = $resultPageFactory;
        $this->ruleResource = $ruleResource;
    }

    /**
     * @inheritdoc
     */
    public function execute()
    {
        $id = (int)$this->getRequest()->getParam('id');
        $db = $this->ruleResource->getConnection();
        if ($this->getRequest()->getParam('id') !== null
            && !$db->fetchOne($db->select()->from($this->ruleResource->getMainTable(), 'rule_id')->where('rule_id = ?', $id))) {
            $this->messageManager->addErrorMessage(__('This return rule no longer exists.'));

            return $this->resultRedirectFactory->create()->setPath('*/*/index');
        }
        $page = $this->resultPageFactory->create();
        $page->setActiveMenu('SMCstylus_Rma::rules');
        $page->getConfig()->getTitle()->prepend($this->getRequest()->getParam('id') ? __('Edit Return Rule') : __('New Return Rule'));

        return $page;
    }
}
