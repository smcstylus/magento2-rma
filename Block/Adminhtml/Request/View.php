<?php
/**
 * SMCstylus_Rma – Admin request page block.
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
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Sales\Api\OrderRepositoryInterface;
use SMCstylus\Rma\Model\Admin\Updater;
use SMCstylus\Rma\Model\Config;
use SMCstylus\Rma\Model\File\Validator;
use SMCstylus\Rma\Model\Messages;
use SMCstylus\Rma\Model\Request;
use SMCstylus\Rma\Model\Shipping;
use SMCstylus\Rma\Model\StatusPresenter;
use SMCstylus\Rma\Model\ResourceModel\History\CollectionFactory as HistoryCollectionFactory;

class View extends Template
{
    /** @var Registry */
    private Registry $registry;

    /** @var Config */
    private Config $config;

    /** @var StatusPresenter */
    private StatusPresenter $presenter;

    /** @var HistoryCollectionFactory */
    private HistoryCollectionFactory $historyFactory;

    /** @var Json */
    private Json $json;

    /** @var Messages */
    private Messages $messages;

    /** @var Shipping */
    private Shipping $shipping;

    /** @var Updater */
    private Updater $updater;

    /** @var OrderRepositoryInterface */
    private OrderRepositoryInterface $orders;

    public function __construct(
        Context $context,
        Registry $registry,
        Config $config,
        StatusPresenter $presenter,
        HistoryCollectionFactory $historyFactory,
        Json $json,
        Messages $messages,
        Shipping $shipping,
        Updater $updater,
        OrderRepositoryInterface $orders,
        array $data = []
    ) {
        $this->updater = $updater;
        $this->orders = $orders;
        parent::__construct($context, $data);
        $this->registry = $registry;
        $this->config = $config;
        $this->presenter = $presenter;
        $this->historyFactory = $historyFactory;
        $this->json = $json;
        $this->messages = $messages;
        $this->shipping = $shipping;
    }

    /**
     * @return array<int,array{tracking_id: int, carrier_code: string, number: string, added_by: string, created_at: string}>
     */
    public function trackingRows(): array
    {
        return $this->shipping->rows((int)$this->getRma()->getRequestId());
    }

    /**
     * @return array<string,string> code => label
     */
    public function carriers(): array
    {
        return $this->config->getCarriers($this->storeId());
    }

    public function carrierLabel(string $code): string
    {
        return $this->carriers()[$code] ?? $code;
    }

    public function hasLabel(): bool
    {
        return $this->shipping->label($this->getRma()) !== null;
    }

    public function labelName(): string
    {
        return (string)($this->shipping->label($this->getRma())['original_name'] ?? '');
    }

    public function labelUrl(): string
    {
        return $this->getUrl('smcrma/label/download', ['id' => $this->getRma()->getRequestId()]);
    }

    public function labelUploadUrl(): string
    {
        return $this->getUrl('smcrma/label/upload', ['id' => $this->getRma()->getRequestId()]);
    }

    public function labelDeleteUrl(): string
    {
        return $this->getUrl('smcrma/label/delete', ['id' => $this->getRma()->getRequestId()]);
    }

    public function trackingUrl(string $action): string
    {
        return $this->getUrl('smcrma/tracking/' . $action, ['id' => $this->getRma()->getRequestId()]);
    }

    public function canMessage(): bool
    {
        return $this->_authorization->isAllowed('SMCstylus_Rma::messages');
    }

    /**
     * @return array every message, internal ones included (Messages::thread)
     */
    public function thread(): array
    {
        return $this->messages->thread((int)$this->getRma()->getRequestId(), true);
    }

    public function messageUrl(): string
    {
        return $this->getUrl('smcrma/message/post', ['id' => $this->getRma()->getRequestId()]);
    }

    public function downloadUrl(int $fileId): string
    {
        return $this->getUrl('smcrma/message/download', ['id' => $fileId]);
    }

    /**
     * @return array<string,string> code => text of the store view's quick replies
     */
    public function quickReplies(): array
    {
        return $this->config->getQuickReplies($this->storeId());
    }

    public function acceptTypes(): string
    {
        return implode(',', array_map(static fn (string $e) => '.' . $e, Validator::EXTENSIONS));
    }

    public function maxFiles(): int
    {
        return $this->config->getMaxFiles();
    }

    public function maxFileMb(): int
    {
        return intdiv($this->config->getMaxFileBytes(), 1048576);
    }

    /**
     * @return array<int,string> id => name of the admins that can take the request, plus its current manager
     */
    public function managers(): array
    {
        $out = $this->updater->managers();
        $current = (int)$this->getRma()->getData('manager_id');
        if ($current && !isset($out[$current])) {
            $out[$current] = (string)__('%1 (inactive)', $this->updater->userLabel($current));
        }

        return $out;
    }

    /**
     * "Create credit memo" is offered once the goods are back (received or resolved) and the order can still be
     * credited. It opens Magento's own form for the order: no quantities are filled in (that would need a core override).
     *
     * @return string the native credit memo URL, '' when not offered
     */
    public function creditMemoUrl(): string
    {
        $orderId = (int)$this->getRma()->getOrderId();
        if (!$orderId || !in_array($this->getRma()->getStatus(), ['received', 'resolved'], true)
            || !$this->_authorization->isAllowed('Magento_Sales::sales_creditmemo')) {
            return '';
        }
        try {
            $order = $this->orders->get($orderId);
        } catch (\Magento\Framework\Exception\NoSuchEntityException $e) {
            return '';
        }

        return $order->canCreditmemo() ? $this->getUrl('sales/order_creditmemo/new', ['order_id' => $orderId]) : '';
    }

    public function getRma(): Request
    {
        return $this->registry->registry('smc_rma_request');
    }

    public function canEdit(): bool
    {
        return $this->_authorization->isAllowed('SMCstylus_Rma::requests_edit');
    }

    public function saveUrl(): string
    {
        return $this->getUrl('smcrma/request/save', ['id' => $this->getRma()->getRequestId()]);
    }

    public function orderUrl(): ?string
    {
        $id = $this->getRma()->getOrderId();

        return $id ? $this->getUrl('sales/order/view', ['order_id' => $id]) : null;
    }

    /**
     * @return array<string,string> code => label in the request's store view
     */
    public function statusOptions(): array
    {
        $out = $this->presenter->all($this->storeId());
        if ($this->getRma()->getStatus() !== 'canceled') {
            unset($out['canceled']);
        }

        return $out;
    }

    public function statusLabel(string $code): string
    {
        return $this->presenter->label($code, $this->storeId());
    }

    /**
     * @param string $code
     * @return string validated "background:#rrggbb;color:#rrggbb"
     */
    public function statusStyle(string $code): string
    {
        return $this->presenter->style($code, $this->storeId());
    }

    private function storeId(): int
    {
        return (int)$this->getRma()->getData('store_id');
    }

    /**
     * @return string[]
     */
    public function itemStatusCodes(): array
    {
        return Updater::ITEM_STATUSES;
    }

    /**
     * Label from the store's lists, or the code itself when it was removed from the settings.
     *
     * @param string $kind reasons|conditions|resolutions
     * @param mixed $code
     * @return string
     */
    public function listLabel(string $kind, $code): string
    {
        $code = (string)$code;

        return $code === '' ? '' : ($this->config->getList($kind, (int)$this->getRma()->getData('store_id'))[$code] ?? $code);
    }

    /**
     * Every history row, oldest first, with the event described in words (all values are raw; the template escapes).
     *
     * @return array<int,array{created_at: string, who: string, what: string, comment: string, visible: bool}>
     */
    public function history(): array
    {
        $out = [];
        $rows = $this->historyFactory->create()->addFieldToFilter('request_id', (int)$this->getRma()->getRequestId())
            ->setOrder('history_id', 'ASC');
        foreach ($rows as $row) {
            try {
                $data = $row->getData('data') ? (array)$this->json->unserialize((string)$row->getData('data')) : [];
            } catch (\InvalidArgumentException $e) {
                $data = [];
            }
            $what = match ((string)$row->getData('event')) {
                'created' => (string)__('Request created'),
                'canceled' => (string)__('Canceled by the customer'),
                'status' => (string)__('Status: %1 → %2', $this->statusLabel((string)($data['from'] ?? '')), $this->statusLabel((string)($data['to'] ?? ''))),
                'comment' => (string)__('Comment for the customer'),
                'items' => (string)__('Products updated: %1', $this->itemsSummary((array)($data['changes'] ?? []))),
                'note' => (string)__('Internal note changed'),
                'manager' => (string)(($data['to'] ?? '') === '' ? __('Manager removed') : __('Manager: %1', (string)$data['to'])),
                'admin_override' => (string)__('Created by an administrator after the return period (%1)', implode(', ', (array)($data['skus'] ?? []))),
                'tracking_added' => (string)__('Tracking number added: %1', trim($this->carrierLabel((string)($data['carrier'] ?? '')) . ' ' . (string)($data['number'] ?? ''))),
                'tracking_removed' => (string)__('Tracking number removed: %1', trim($this->carrierLabel((string)($data['carrier'] ?? '')) . ' ' . (string)($data['number'] ?? ''))),
                'shipped_by_customer' => (string)__('Marked as shipped by the customer'),
                'label_uploaded' => (string)__('Return label uploaded: %1', (string)($data['name'] ?? '')),
                'label_deleted' => (string)__('Return label deleted: %1', (string)($data['name'] ?? '')),
                'rated' => (string)__('Rating: %1 / 5', (int)($data['rating'] ?? 0)),
                'ack_sent' => (string)__('Email sent: %1', $this->mailLabel((string)($data['email'] ?? ''))),
                'ack_failed' => (string)__('Email NOT sent: %1', $this->mailLabel((string)($data['email'] ?? ''))),
                default => (string)$row->getData('event'),
            };
            $out[] = [
                'created_at' => (string)$row->getData('created_at'),
                'who' => (string)$row->getData('actor_name') . ' (' . $row->getData('actor_type') . ')',
                'what' => $what,
                'comment' => is_string($data['comment'] ?? null) ? $data['comment'] : '',
                'visible' => (bool)$row->getData('visible_to_customer'),
            ];
        }

        return $out;
    }

    /**
     * @return string[] the emails whose last attempt failed (ack_failed after any ack_sent of the same email), as labels
     */
    public function failedMails(): array
    {
        $last = [];
        $rows = $this->historyFactory->create()->addFieldToFilter('request_id', (int)$this->getRma()->getRequestId())
            ->addFieldToFilter('event', ['in' => ['ack_sent', 'ack_failed']])->setOrder('history_id', 'ASC');
        foreach ($rows as $row) {
            try {
                $email = (string)($this->json->unserialize((string)$row->getData('data'))['email'] ?? '');
            } catch (\InvalidArgumentException $e) {
                $email = '';
            }
            $last[$email] = (string)$row->getData('event');
        }

        return array_map([$this, 'mailLabel'], array_keys(array_filter($last, fn ($e) => $e === 'ack_failed')));
    }

    private function mailLabel(string $email): string
    {
        return (string)match ($email) {
            'withdrawal_ack' => __('withdrawal acknowledgement to the customer'),
            'return_created' => __('return confirmation to the customer'),
            'admin_new' => __('new request notice to the admins'),
            'new_message_customer' => __('new message notice to the customer'),
            'new_message_admin' => __('new message notice to the admins'),
            default => $email,
        };
    }

    private function itemsSummary(array $changes): string
    {
        $parts = [];
        foreach ($changes as $itemId => $fields) {
            foreach ((array)$fields as $field => $pair) {
                $parts[] = '#' . $itemId . ' ' . $field . ' ' . implode(' → ', array_map('strval', (array)$pair));
            }
        }

        return implode('; ', $parts);
    }
}
