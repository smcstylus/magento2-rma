<?php
/**
 * SMCstylus_Rma – Admin: save a return rule.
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
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Serialize\Serializer\Json;
use SMCstylus\Rma\Model\Config;
use SMCstylus\Rma\Model\ResourceModel\Rule as RuleResource;
use SMCstylus\Rma\Model\RuleFactory;

class Save extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'SMCstylus_Rma::rules';

    /** @var RuleFactory */
    private RuleFactory $ruleFactory;

    /** @var RuleResource */
    private RuleResource $resource;

    /** @var Config */
    private Config $config;

    /** @var Json */
    private Json $json;

    public function __construct(Context $context, RuleFactory $ruleFactory, RuleResource $resource, Config $config, Json $json)
    {
        parent::__construct($context);
        $this->ruleFactory = $ruleFactory;
        $this->resource = $resource;
        $this->config = $config;
        $this->json = $json;
    }

    /**
     * @inheritdoc
     */
    public function execute()
    {
        $redirect = $this->resultRedirectFactory->create();
        $post = (array)$this->getRequest()->getPostValue();
        $id = (int)($post['rule_id'] ?? 0);
        try {
            $name = trim(strip_tags((string)($post['name'] ?? '')));
            if ($name === '') {
                throw new LocalizedException(__('Please enter a name.'));
            }
            $codes = array_keys($this->config->getList('resolutions', 0));
            $days = [];
            foreach ((array)($post['days'] ?? []) as $code => $value) {
                if (in_array((string)$code, $codes, true) && trim((string)$value) !== '') {
                    $days[(string)$code] = $this->whole($value);
                }
            }
            $default = trim((string)($post['default_days'] ?? ''));
            $rule = $this->ruleFactory->create();
            if ($id > 0) {
                $this->resource->load($rule, $id);
                if (!$rule->getId()) {
                    throw new LocalizedException(__('This return rule no longer exists.'));
                }
            }
            $rule->addData([
                'name' => mb_substr($name, 0, 255),
                'is_active' => empty($post['is_active']) ? 0 : 1,
                'priority' => (int)($post['priority'] ?? 10),
                'website_ids' => $this->ids($post['website_ids'] ?? []),
                'group_ids' => $this->ids($post['group_ids'] ?? []),
                'default_days' => $default === '' ? null : $this->whole($default),
                'days' => $this->json->serialize($days),
            ]);
            $this->resource->save($rule);
            $this->messageManager->addSuccessMessage(__('Rule "%1" saved.', $rule->getData('name')));

            return $redirect->setPath('*/*/index');
        } catch (LocalizedException $e) {
            $this->messageManager->addErrorMessage($e->getMessage());
        } catch (\Throwable $e) {
            $this->messageManager->addErrorMessage(__('The rule could not be saved.'));
        }

        return $redirect->setPath('*/*/edit', $id > 0 ? ['id' => $id] : []);
    }

    private function whole($value): int
    {
        if (!is_numeric($value) || (float)$value < 0 || (float)$value != floor((float)$value) || (float)$value > 3650) {
            throw new LocalizedException(__('Days must be a whole number from 0 to 3650.'));
        }

        return (int)$value;
    }

    private function ids($raw): string
    {
        return implode(',', array_unique(array_map('intval', array_filter((array)$raw, 'is_numeric'))));
    }
}
