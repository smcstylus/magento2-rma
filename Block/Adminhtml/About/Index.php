<?php
/**
 * SMCstylus_Rma – About page block.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-rma
 */

declare(strict_types=1);

namespace SMCstylus\Rma\Block\Adminhtml\About;

use SMCstylus\MainCore\Block\Adminhtml\AbstractAbout;

class Index extends AbstractAbout
{
    /**
     * @inheritdoc
     */
    public function getModuleSystemName(): string
    {
        return 'SMCstylus_Rma';
    }

    /**
     * @inheritdoc
     */
    public function getIconClass(): string
    {
        return 'ri-arrow-go-back-line';
    }

    /**
     * @inheritdoc
     */
    public function getHelpUrl(): ?string
    {
        return $this->getUrl('smcrma/help/index');
    }

    /**
     * @inheritdoc
     */
    public function getConfigUrl(): ?string
    {
        return $this->getUrl('adminhtml/system_config/edit', ['section' => 'smc_rma']);
    }

    /**
     * @inheritdoc
     */
    public function getCapabilityGroups(): array
    {
        return [
            [
                'label' => (string)__('What it does'),
                'items' => [
                    ['icon' => 'ri-arrow-go-back-line', 'title' => (string)__('Withdrawal and returns'), 'text' => (string)__('Customers and guests can withdraw from a purchase or ask for a return from the order, with the legal withdrawal period and a return period you set.')],
                    ['icon' => 'ri-shield-check-line', 'title' => (string)__('Safe guest access'), 'text' => (string)__('A guest proves the order with its number, email and postcode or last name, with limited attempts and a private link that expires.')],
                    ['icon' => 'ri-history-line', 'title' => (string)__('Statuses and history'), 'text' => (string)__('Each request follows fixed statuses and keeps a history of what happened and who did it.')],
                ],
            ],
        ];
    }
}
