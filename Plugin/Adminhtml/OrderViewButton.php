<?php
/**
 * SMCstylus_Rma – "Returns" button on the admin order toolbar.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-rma
 */

declare(strict_types=1);

namespace SMCstylus\Rma\Plugin\Adminhtml;

use Magento\Backend\Block\Widget\Button\ButtonList;
use Magento\Backend\Block\Widget\Button\Toolbar;
use Magento\Backend\Block\Widget\Context;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\View\Element\AbstractBlock;
use Magento\Sales\Block\Adminhtml\Order\View;

class OrderViewButton
{
    /** @var AuthorizationInterface */
    private AuthorizationInterface $authorization;

    public function __construct(AuthorizationInterface $authorization)
    {
        $this->authorization = $authorization;
    }

    /**
     * Buttons are pushed to the page toolbar when the order block is created, so this is the place to add one.
     * It jumps to the Returns list of the order page (a grid filter cannot be set from a URL).
     *
     * @param Toolbar $subject
     * @param AbstractBlock $context
     * @param ButtonList $buttonList
     * @return array
     */
    public function beforePushButtons(Toolbar $subject, AbstractBlock $context, ButtonList $buttonList): array
    {
        if ($context instanceof View && $this->authorization->isAllowed('SMCstylus_Rma::requests_create')) {
            $url = $context->getUrl('smcrma/request/new', ['order_id' => (int)$context->getOrderId()]);
            $buttonList->add('smc_rma_create', [
                'label' => __('Create Return'),
                'class' => 'action-default',
                'onclick' => "setLocation('" . $url . "')",
            ], 0, 55);
        }
        if ($context instanceof View && $this->authorization->isAllowed('SMCstylus_Rma::requests')) {
            $buttonList->add('smc_rma_returns', [
                'label' => __('Returns'),
                'class' => 'action-default',
                'onclick' => "window.location.hash='smc-rma-order-returns'",
            ], 0, 60);
        }

        return [$context, $buttonList];
    }
}
