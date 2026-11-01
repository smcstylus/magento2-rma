<?php
/**
 * SMCstylus_Rma – Admin "Create Return" form block.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-rma
 */

declare(strict_types=1);

namespace SMCstylus\Rma\Block\Adminhtml\Request;

use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use Magento\Framework\Registry;
use Magento\Sales\Api\Data\OrderInterface;
use SMCstylus\Rma\Model\Config;
use SMCstylus\Rma\Model\Eligibility;
use SMCstylus\Rma\Model\EligibleItem;

class Create extends Template
{
    /** @var Registry */
    private Registry $registry;

    /** @var Eligibility */
    private Eligibility $eligibility;

    /** @var Config */
    private Config $config;

    public function __construct(Context $context, Registry $registry, Eligibility $eligibility, Config $config, array $data = [])
    {
        parent::__construct($context, $data);
        $this->registry = $registry;
        $this->eligibility = $eligibility;
        $this->config = $config;
    }

    public function getOrder(): OrderInterface
    {
        return $this->registry->registry('smc_rma_new_order');
    }

    /**
     * Every line of the order with its quantity left; the time window is not applied (the admin may pass it).
     *
     * @return EligibleItem[]
     */
    public function rows(): array
    {
        return $this->eligibility->forOrder($this->getOrder(), 'return', null, true);
    }

    /**
     * @return array<string,string> code => label, per list kind (reasons|conditions|resolutions)
     */
    public function options(string $kind): array
    {
        return $kind === 'resolutions' ? $this->eligibility->resolutions($this->getOrder(), null, true)
            : $this->config->getList($kind, (int)$this->getOrder()->getStoreId());
    }

    /**
     * @return \DateTimeImmutable|null when the customer's return period ended, null while it runs (or has no end)
     */
    public function endedOn(): ?\DateTimeImmutable
    {
        $end = $this->eligibility->deadline($this->getOrder(), 'return');

        return $end !== null && $end < new \DateTimeImmutable('now') ? $end : null;
    }

    public function formatEnd(\DateTimeImmutable $end): string
    {
        return $this->formatDate($end->format('Y-m-d H:i:s'), \IntlDateFormatter::MEDIUM);
    }

    public function blockedLabel(?string $reason): string
    {
        return (string)(match ($reason) {
            'not_shipped' => __('Not shipped yet'),
            'refunded' => __('Already refunded'),
            'already_requested' => __('Already in a request'),
            'virtual' => __('Not a physical product'),
            'no_resolution' => __('No resolution is allowed by the return rules'),
            default => '',
        });
    }

    public function qty(float $qty): string
    {
        return (string)(float)round($qty, 4);
    }

    public function newKey(): string
    {
        return bin2hex(random_bytes(16));
    }

    public function postUrl(): string
    {
        return $this->getUrl('smcrma/request/create', ['order_id' => $this->getOrder()->getEntityId()]);
    }

    public function orderUrl(): string
    {
        return $this->getUrl('sales/order/view', ['order_id' => $this->getOrder()->getEntityId()]);
    }
}
