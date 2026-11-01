<?php
/**
 * SMCstylus_Rma – Return information block of the product page.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-rma
 */

declare(strict_types=1);

namespace SMCstylus\Rma\Block\Product;

use SMCstylus\Rma\Model\Config;
use SMCstylus\Rma\Model\ReturnInfo as ReturnText;

/**
 * Identical for every visitor (no customer data, no session), so the page stays cacheable.
 */
class ReturnInfo extends \Magento\Framework\View\Element\Template
{
    /** @var Config */
    private Config $config;

    /** @var ReturnText */
    private ReturnText $text;

    /** @var \Magento\Framework\Registry */
    private \Magento\Framework\Registry $registry;

    public function __construct(
        \Magento\Framework\View\Element\Template\Context $context,
        Config $config,
        ReturnText $text,
        \Magento\Framework\Registry $registry,
        array $data = []
    ) {
        parent::__construct($context, $data);
        $this->config = $config;
        $this->text = $text;
        $this->registry = $registry;
    }

    /**
     * @return string empty when switched off or no product
     */
    public function getInfoText(): string
    {
        $storeId = (int)$this->_storeManager->getStore()->getId();
        $product = $this->registry->registry('current_product');
        if (!$product || !$this->config->showOnProduct($storeId)) {
            return '';
        }

        return $this->text->text((int)$product->getData('smc_rma_no_withdrawal') === 1, $storeId);
    }
}
