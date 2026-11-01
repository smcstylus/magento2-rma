<?php
/**
 * SMCstylus_Rma – Cart line note with the return period.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-rma
 */

declare(strict_types=1);

namespace SMCstylus\Rma\Plugin\Cart;

use Magento\Catalog\Model\ResourceModel\Product as ProductResource;
use Magento\Checkout\Block\Cart\Item\Renderer;
use SMCstylus\Rma\Model\Config;
use SMCstylus\Rma\Model\ReturnInfo;

/**
 * Cart page only: the minicart builds its lines from Magento\Checkout\CustomerData\DefaultItem, not from this
 * renderer, so its JS template is untouched.
 */
class ItemReturnInfo
{
    /** @var Config */
    private Config $config;

    /** @var ReturnInfo */
    private ReturnInfo $info;

    /** @var ProductResource */
    private ProductResource $productResource;

    public function __construct(Config $config, ReturnInfo $info, ProductResource $productResource)
    {
        $this->config = $config;
        $this->info = $info;
        $this->productResource = $productResource;
    }

    /**
     * @param Renderer $subject
     * @param array $result
     * @return array
     */
    public function afterGetOptionList(Renderer $subject, $result)
    {
        $item = $subject->getItem();
        $storeId = (int)$item->getStoreId();
        if (!$this->config->showInCart($storeId)) {
            return $result;
        }
        // loaded product data first, one raw read per product only when the attribute was not loaded; stop at the first flag
        $flag = false;
        foreach (array_merge([$item], $item->getChildren()) as $line) {
            $product = $line->getProduct();
            $value = $product->getData('smc_rma_no_withdrawal');
            $value = $value ?? $this->productResource->getAttributeRawValue((int)$line->getProductId(), 'smc_rma_no_withdrawal', $storeId);
            if ((int)$value === 1) {
                $flag = true;
                break;
            }
        }
        $result = is_array($result) ? $result : [];
        $result[] = ['label' => (string)__('Returns'), 'value' => $this->info->text($flag, $storeId)];

        return $result;
    }
}
