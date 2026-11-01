<?php
/**
 * SMCstylus_Rma – Product attribute: no withdrawal right.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-rma
 */

declare(strict_types=1);

namespace SMCstylus\Rma\Setup\Patch\Data;

use Magento\Catalog\Model\Product;
use Magento\Eav\Model\Entity\Attribute\Source\Boolean;
use Magento\Eav\Setup\EavSetup;
use Magento\Eav\Setup\EavSetupFactory;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;

class AddNoWithdrawalAttribute implements DataPatchInterface
{
    public const CODE = 'smc_rma_no_withdrawal';

    /** @var ModuleDataSetupInterface */
    private ModuleDataSetupInterface $setup;

    /** @var EavSetupFactory */
    private EavSetupFactory $eavSetupFactory;

    /**
     * @param ModuleDataSetupInterface $setup
     * @param EavSetupFactory $eavSetupFactory
     */
    public function __construct(ModuleDataSetupInterface $setup, EavSetupFactory $eavSetupFactory)
    {
        $this->setup = $setup;
        $this->eavSetupFactory = $eavSetupFactory;
    }

    /**
     * @inheritdoc
     */
    public function apply()
    {
        $this->setup->startSetup();
        /** @var EavSetup $eav */
        $eav = $this->eavSetupFactory->create(['setup' => $this->setup]);
        if (!$eav->getAttributeId(Product::ENTITY, self::CODE)) {
            $eav->addAttribute(Product::ENTITY, self::CODE, [
                'type' => 'int',
                'input' => 'boolean',
                'label' => 'No right of withdrawal (made to measure or personalised)',
                'source' => Boolean::class,
                'global' => \Magento\Eav\Model\Entity\Attribute\ScopedAttributeInterface::SCOPE_GLOBAL,
                'default' => '0',
                'required' => false,
                'user_defined' => true,
                'visible' => true,
                'visible_on_front' => false,
                'used_in_product_listing' => false,
                'searchable' => false,
                'filterable' => false,
                'comparable' => false,
                'group' => 'General',
                'sort_order' => 900,
            ]);
        }
        $this->setup->endSetup();

        return $this;
    }

    /**
     * @inheritdoc
     */
    public static function getDependencies(): array
    {
        return [];
    }

    /**
     * @inheritdoc
     */
    public function getAliases(): array
    {
        return [];
    }
}
