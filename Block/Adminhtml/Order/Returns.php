<?php
/**
 * SMCstylus_Rma – Return requests of an order, admin order page.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-rma
 */

declare(strict_types=1);

namespace SMCstylus\Rma\Block\Adminhtml\Order;

use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use SMCstylus\Rma\Model\ResourceModel\Request\CollectionFactory;
use SMCstylus\Rma\Model\StatusPresenter;

class Returns extends Template
{
    /** @var CollectionFactory */
    private CollectionFactory $requests;

    /** @var StatusPresenter */
    private StatusPresenter $presenter;

    public function __construct(Context $context, CollectionFactory $requests, StatusPresenter $presenter, array $data = [])
    {
        parent::__construct($context, $data);
        $this->requests = $requests;
        $this->presenter = $presenter;
    }

    public function canView(): bool
    {
        return $this->_authorization->isAllowed('SMCstylus_Rma::requests');
    }

    public function statusLabel(string $code, int $storeId): string
    {
        return $this->presenter->label($code, $storeId);
    }

    public function statusStyle(string $code, int $storeId): string
    {
        return $this->presenter->style($code, $storeId);
    }

    /**
     * @return \SMCstylus\Rma\Model\Request[] newest first; none when the admin may not view requests
     */
    public function requests(): array
    {
        $orderId = (int)$this->getRequest()->getParam('order_id');
        if (!$orderId || !$this->canView()) {
            return [];
        }

        return $this->requests->create()->addFieldToFilter('order_id', $orderId)->setOrder('request_id', 'DESC')->getItems();
    }
}
