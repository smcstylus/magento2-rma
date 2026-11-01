<?php
/**
 * SMCstylus_Rma – Admin: return rule form data.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-rma
 */

declare(strict_types=1);

namespace SMCstylus\Rma\Block\Adminhtml\Rule;

use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use Magento\Customer\Model\ResourceModel\Group\CollectionFactory as GroupCollectionFactory;
use Magento\Framework\Serialize\Serializer\Json;
use SMCstylus\Rma\Model\Config;
use SMCstylus\Rma\Model\ResourceModel\Rule as RuleResource;
use SMCstylus\Rma\Model\Rule;
use SMCstylus\Rma\Model\RuleFactory;

class Edit extends Template
{
    /** @var RuleFactory */
    private RuleFactory $ruleFactory;

    /** @var RuleResource */
    private RuleResource $resource;

    /** @var Config */
    private Config $config;

    /** @var GroupCollectionFactory */
    private GroupCollectionFactory $groups;

    /** @var Json */
    private Json $json;

    /** @var Rule|null */
    private ?Rule $rule = null;

    public function __construct(
        Context $context,
        RuleFactory $ruleFactory,
        RuleResource $resource,
        Config $config,
        GroupCollectionFactory $groups,
        Json $json,
        array $data = []
    ) {
        parent::__construct($context, $data);
        $this->ruleFactory = $ruleFactory;
        $this->resource = $resource;
        $this->config = $config;
        $this->groups = $groups;
        $this->json = $json;
    }

    public function rule(): Rule
    {
        if ($this->rule === null) {
            $this->rule = $this->ruleFactory->create();
            $id = (int)$this->getRequest()->getParam('id');
            if ($id > 0) {
                $this->resource->load($this->rule, $id);
            }
            if (!$this->rule->getId()) {
                $this->rule->setData(['is_active' => 1, 'priority' => 10, 'website_ids' => '', 'group_ids' => '']);
            }
        }

        return $this->rule;
    }

    /**
     * @return array<string,string> id => name
     */
    public function websites(): array
    {
        $out = [];
        foreach ($this->_storeManager->getWebsites() as $website) {
            $out[(string)$website->getId()] = (string)$website->getName();
        }

        return $out;
    }

    /**
     * @return array<string,string> id => code, guests included (0)
     */
    public function groups(): array
    {
        $out = [];
        foreach ($this->groups->create() as $group) {
            $out[(string)$group->getId()] = (string)$group->getCode();
        }

        return $out;
    }

    /**
     * @return array<string,string> resolution code => label
     */
    public function resolutions(): array
    {
        return $this->config->getList('resolutions', 0);
    }

    /**
     * @return array<string,mixed> resolution code => days as stored
     */
    public function days(): array
    {
        try {
            return (array)$this->json->unserialize((string)$this->rule()->getData('days') ?: '[]');
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * @param string $field website_ids|group_ids
     * @return string[]
     */
    public function selected(string $field): array
    {
        return array_filter(array_map('trim', explode(',', (string)$this->rule()->getData($field))), 'strlen');
    }

    public function saveUrl(): string
    {
        return $this->getUrl('smcrma/rule/save');
    }

    public function deleteUrl(): string
    {
        return $this->getUrl('smcrma/rule/delete', ['id' => (int)$this->rule()->getId()]);
    }

    public function backUrl(): string
    {
        return $this->getUrl('smcrma/rule/index');
    }
}
