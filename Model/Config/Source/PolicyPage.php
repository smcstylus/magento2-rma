<?php
/**
 * SMCstylus_Rma – CMS pages source for the return policy (page id, empty = none).
 *
 * @author    Mihai-Călin SIMION <smcstylus@gmail.com> | https://www.smcstylus.com
 * @copyright Copyright (c) 2026 Mihai-Călin SIMION
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-rma
 */

declare(strict_types=1);

namespace SMCstylus\Rma\Model\Config\Source;

use Magento\Cms\Model\ResourceModel\Page\CollectionFactory;
use Magento\Framework\Data\OptionSourceInterface;

class PolicyPage implements OptionSourceInterface
{
    /** @var CollectionFactory */
    private CollectionFactory $pages;

    public function __construct(CollectionFactory $pages)
    {
        $this->pages = $pages;
    }

    /**
     * @inheritdoc
     */
    public function toOptionArray(): array
    {
        $out = [['value' => '', 'label' => __('-- None --')]];
        foreach ($this->pages->create()->setOrder('title', 'ASC') as $page) {
            $out[] = ['value' => (string)$page->getId(), 'label' => (string)$page->getTitle() . ' (' . $page->getIdentifier() . ')'];
        }

        return $out;
    }
}
