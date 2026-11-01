<?php
/**
 * SMCstylus_Rma – "Create Return" on the customer's order page and in the My Orders grid.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-rma
 */

declare(strict_types=1);

namespace SMCstylus\Rma\Block\Order;

use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Element\Template\Context;
use Magento\Sales\Api\Data\OrderInterface;
use SMCstylus\Rma\Model\Config;
use SMCstylus\Rma\Model\Eligibility;

/**
 * The order comes from the grid row (History\Container::setOrder) or from the page's buttons block.
 * Both pages are customer pages, never cached.
 */
class Link extends Template
{
    /** @var Config */
    private Config $config;

    /** @var Eligibility */
    private Eligibility $eligibility;

    public function __construct(Context $context, Config $config, Eligibility $eligibility, array $data = [])
    {
        parent::__construct($context, $data);
        $this->config = $config;
        $this->eligibility = $eligibility;
    }

    /**
     * @return string the order's return/withdrawal page, '' when nothing of the order can be requested
     */
    public function createUrl(): string
    {
        $order = $this->getData('order');
        if (!$order instanceof OrderInterface) {
            $parent = $this->getParentBlock();
            $order = $parent && method_exists($parent, 'getOrder') ? $parent->getOrder() : null;
        }
        if (!$order instanceof OrderInterface || !$this->config->isEnabled((int)$this->_storeManager->getStore()->getId())) {
            return '';
        }
        foreach (['return', 'withdrawal'] as $type) {
            foreach ($this->eligibility->forOrder($order, $type) as $row) {
                if ($row->blockedReason === null && $row->qtyAvailable > 0) {
                    return $this->getUrl('smcrma/account/create', ['_query' => ['order_id' => (int)$order->getEntityId()]]);
                }
            }
        }

        return '';
    }
}
