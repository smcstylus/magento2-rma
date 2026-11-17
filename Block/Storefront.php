<?php
/**
 * SMCstylus_Rma – Data for the storefront pages (list, order choices, withdrawal, request, guest lookup).
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-rma
 */

declare(strict_types=1);

namespace SMCstylus\Rma\Block;

use Magento\Cms\Helper\Page as CmsPage;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Element\Template\Context;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Model\ResourceModel\Order\CollectionFactory as OrderCollectionFactory;
use SMCstylus\Rma\Model\Access;
use SMCstylus\Rma\Model\Config;
use SMCstylus\Rma\Model\Eligibility;
use SMCstylus\Rma\Model\EligibleItem;
use SMCstylus\Rma\Model\File\Validator;
use SMCstylus\Rma\Model\Messages;
use SMCstylus\Rma\Model\Request;
use SMCstylus\Rma\Model\Shipping;
use SMCstylus\Rma\Model\RequestRepository;
use SMCstylus\Rma\Model\ResourceModel\Request\CollectionFactory as RequestCollectionFactory;
use SMCstylus\Rma\Model\Statement;
use SMCstylus\Rma\Model\StatusPresenter;

/**
 * The controller puts what the page is about in the block data: "order", "rma" (a request), "token", "step",
 * "name", "email". Every page using this block is non-cacheable (layout).
 */
class Storefront extends Template
{
    /** @var Access */
    private Access $access;

    /** @var Config */
    private Config $config;

    /** @var Eligibility */
    private Eligibility $eligibility;

    /** @var RequestRepository */
    private RequestRepository $requests;

    /** @var RequestCollectionFactory */
    private RequestCollectionFactory $requestCollection;

    /** @var OrderCollectionFactory */
    private OrderCollectionFactory $orderCollection;

    /** @var Statement */
    private Statement $statement;

    /** @var StatusPresenter */
    private StatusPresenter $presenter;

    /** @var CmsPage */
    private CmsPage $cmsPage;

    /** @var ResourceConnection */
    private ResourceConnection $resource;

    /** @var Json */
    private Json $json;

    /** @var Messages */
    private Messages $messages;

    /** @var Shipping */
    private Shipping $shipping;

    /** @var array<string,EligibleItem[]> */
    private array $rows = [];

    private ?array $customerRequestItems = null;

    public function __construct(
        Context $context,
        Access $access,
        Config $config,
        Eligibility $eligibility,
        RequestRepository $requests,
        RequestCollectionFactory $requestCollection,
        OrderCollectionFactory $orderCollection,
        Statement $statement,
        StatusPresenter $presenter,
        CmsPage $cmsPage,
        ResourceConnection $resource,
        Json $json,
        Messages $messages,
        Shipping $shipping,
        array $data = []
    ) {
        parent::__construct($context, $data);
        $this->access = $access;
        $this->config = $config;
        $this->eligibility = $eligibility;
        $this->requests = $requests;
        $this->requestCollection = $requestCollection;
        $this->orderCollection = $orderCollection;
        $this->statement = $statement;
        $this->presenter = $presenter;
        $this->cmsPage = $cmsPage;
        $this->resource = $resource;
        $this->json = $json;
        $this->messages = $messages;
        $this->shipping = $shipping;
    }

    public function getOrder(): ?OrderInterface
    {
        $order = $this->getData('order');

        return $order instanceof OrderInterface ? $order : null;
    }

    public function getRma(): ?Request
    {
        $r = $this->getData('rma');

        return $r instanceof Request ? $r : null;
    }

    /**
     * Whether the page is the logged-in owner's (account links) rather than a guest's.
     */
    public function isOwner(): bool
    {
        $customerId = $this->access->customerId();
        $subject = $this->getRma() ?? $this->getOrder();

        return $customerId !== null && $subject && (int)$subject->getData('customer_id') === $customerId;
    }

    // ---- account list ----

    /**
     * @return Request[] the logged-in customer's requests, newest first
     */
    public function customerRequests(): array
    {
        if ($this->customerRequestItems !== null) {
            return $this->customerRequestItems;
        }
        $customerId = $this->access->customerId();
        if ($customerId === null) {
            return [];
        }

        $collection = $this->requestCollection->create()->addFieldToFilter('customer_id', $customerId)
            ->setOrder('request_id', 'DESC');
        $pager = $this->getLayout()->createBlock(\Magento\Theme\Block\Html\Pager::class)
            ->setAvailableLimit([10 => 10, 20 => 20, 50 => 50])->setShowPerPage(true)
            ->setCollection($collection);
        $this->setChild('requests_pager', $pager);
        return $this->customerRequestItems = array_values($collection->getItems());
    }

    /**
     * @return OrderInterface[] the customer's orders open to a request, newest first: every status but canceled/closed,
     *                          since a withdrawal runs from the contract (the order page shows what each one allows)
     */
    public function customerOrders(): array
    {
        $customerId = $this->access->customerId();
        if ($customerId === null) {
            return [];
        }

        return array_values($this->orderCollection->create()->addFieldToFilter('customer_id', $customerId)
            ->addFieldToFilter('status', ['nin' => Eligibility::CLOSED_STATUSES])
            ->addFieldToFilter('state', ['nin' => Eligibility::CLOSED_STATUSES])->setOrder('entity_id', 'DESC')->setPageSize(50)->getItems());
    }

    // ---- order page ----

    /**
     * @param string $type withdrawal|return
     * @return EligibleItem[]
     */
    public function rows(string $type): array
    {
        $order = $this->getOrder();
        if (!$order) {
            return [];
        }

        return $this->rows[$type] ??= $this->eligibility->forOrder($order, $type);
    }

    /**
     * @param string $type
     * @return EligibleItem[] the lines that can be requested now
     */
    public function openRows(string $type): array
    {
        return array_values(array_filter($this->rows($type), fn (EligibleItem $r) => $r->blockedReason === null && $r->qtyAvailable > 0));
    }

    /**
     * @return Request[] requests already made for this order, oldest first
     */
    public function orderRequests(): array
    {
        $order = $this->getOrder();

        return $order ? $this->requests->getByOrder((int)$order->getEntityId()) : [];
    }

    /**
     * @param string $kind reasons|conditions|resolutions
     * @return array<string,string>
     */
    public function options(string $kind): array
    {
        $order = $this->getOrder();

        return !$order ? [] : ($kind === 'resolutions' ? $this->eligibility->resolutions($order)
            : $this->config->getList($kind, (int)$order->getStoreId()));
    }

    public function policyUrl(): string
    {
        $order = $this->getOrder();
        $id = $order ? $this->config->getPolicyPageId((int)$order->getStoreId()) : null;

        return $id ? (string)$this->cmsPage->getPageUrl($id) : '';
    }

    public function blockedLabel(?string $reason): string
    {
        $labels = [
            'not_shipped' => __('Not shipped yet'),
            'refunded' => __('Already refunded'),
            'already_requested' => __('Already in a request'),
            'expired' => __('The period has ended'),
            'no_withdrawal_right' => __('Made to order — no right of withdrawal'),
            'virtual' => __('Not a physical product'),
            'no_resolution' => __('Returns are not available for your account'),
        ];

        return (string)($labels[$reason] ?? '');
    }

    /**
     * @return string the order id for forms and links when the visitor is the logged-in owner, '' for a guest
     */
    public function orderParam(): string
    {
        return $this->isOwner() && $this->getOrder() ? (string)$this->getOrder()->getEntityId() : '';
    }

    public function withdrawalUrl(): string
    {
        $id = $this->orderParam();

        return $this->getUrl('smcrma/withdrawal/confirm', $id !== '' ? ['_query' => ['order_id' => $id]] : []);
    }

    // ---- withdrawal ----

    public function getStep(): string
    {
        return $this->getData('step') === 'statement' && $this->selectedLines() !== [] ? 'statement' : 'details';
    }

    /**
     * @return EligibleItem[] the withdrawable lines the visitor selected; all of them until a selection was posted
     */
    public function selectedLines(): array
    {
        $open = $this->openRows('withdrawal');
        if (!$this->hasData('lines')) {
            return $open;
        }
        $ids = array_map('intval', (array)$this->getData('lines'));

        return array_values(array_filter($open, fn (EligibleItem $r) => in_array($r->orderItemId, $ids, true)));
    }

    public function isSelected(EligibleItem $row): bool
    {
        return in_array($row, $this->selectedLines(), true);
    }

    public function defaultName(): string
    {
        if ($this->hasData('name')) {
            return (string)$this->getData('name');
        }
        $order = $this->getOrder();
        $billing = $order ? $order->getBillingAddress() : null;

        return $billing ? Statement::oneLine($billing->getFirstname() . ' ' . $billing->getLastname()) : '';
    }

    public function defaultEmail(): string
    {
        return $this->hasData('email') ? (string)$this->getData('email') : (string)($this->getOrder()?->getCustomerEmail() ?? '');
    }

    /**
     * Exactly what WithdrawalSubmitter will store: the selected lines, each at its full quantity, the name on one
     * line, the email trimmed.
     */
    public function statementText(): string
    {
        $order = $this->getOrder();
        $lines = $this->selectedLines();
        if (!$order || $lines === []) {
            return '';
        }

        return $this->statement->render($order, $lines, Statement::oneLine($this->defaultName()), trim($this->defaultEmail()));
    }

    // ---- request page ----

    public function statusLabel(string $status): string
    {
        return $this->presenter->label($status, (int)$this->_storeManager->getStore()->getId());
    }

    public function typeLabel(string $type): string
    {
        return (string)($type === 'withdrawal' ? __('Withdrawal') : __('Return'));
    }

    /**
     * Label of a stored code in the request's store, the code itself when the label was removed.
     */
    public function codeLabel(string $kind, ?string $code, int $storeId): string
    {
        if ($code === null || $code === '') {
            return '';
        }

        return $this->config->getList($kind, $storeId)[$code] ?? $code;
    }

    /**
     * @return array<int,array{created_at: string, event: string, comment: string}> customer-visible history
     */
    public function history(): array
    {
        $r = $this->getRma();
        if (!$r) {
            return [];
        }
        $db = $this->resource->getConnection();
        $out = [];
        foreach ($db->fetchAll($db->select()->from($this->resource->getTableName('smcstylus_rma_history'), ['created_at', 'event', 'data'])
            ->where('request_id = ?', (int)$r->getRequestId())->where('visible_to_customer = 1')->order('history_id ASC')) as $row) {
            try {
                $data = $row['data'] ? (array)$this->json->unserialize((string)$row['data']) : [];
            } catch (\InvalidArgumentException $e) {
                $data = [];
            }
            $event = match ((string)$row['event']) {
                'created' => (string)__('Request created'),
                'canceled' => (string)__('Canceled'),
                'tracking_added' => (string)__('Tracking number added: %1', trim($this->carrierLabel((string)($data['carrier'] ?? '')) . ' ' . (string)($data['number'] ?? ''))),
                'tracking_removed' => (string)__('Tracking number removed: %1', trim($this->carrierLabel((string)($data['carrier'] ?? '')) . ' ' . (string)($data['number'] ?? ''))),
                'shipped_by_customer' => (string)__('Shipped by you'),
                'label_uploaded' => (string)__('Return label available'),
                'rated' => (string)__('Rating: %1 / 5', (int)($data['rating'] ?? 0)),
                default => isset($data['to']) && is_string($data['to']) ? (string)__('Status: %1', $this->statusLabel($data['to'])) : '',
            };
            $comment = isset($data['comment']) && is_string($data['comment']) ? $data['comment'] : '';
            if ($event !== '' || $comment !== '') {
                $out[] = ['created_at' => (string)$row['created_at'], 'event' => $event, 'comment' => $comment];
            }
        }

        return $out;
    }

    /**
     * @return array<int,array{tracking_id: int, carrier_code: string, number: string, added_by: string, actor_key: string, created_at: string}>
     */
    public function trackingRows(): array
    {
        $r = $this->getRma();

        return $r ? $this->shipping->rows((int)$r->getRequestId()) : [];
    }

    /**
     * @return array<string,string> code => label of the carriers of the request's store view
     */
    public function carriers(): array
    {
        $r = $this->getRma();

        return $r ? $this->config->getCarriers((int)$r->getData('store_id')) : [];
    }

    public function carrierLabel(string $code): string
    {
        return $this->carriers()[$code] ?? $code;
    }

    public function canAddTracking(): bool
    {
        $r = $this->getRma();

        return $r && in_array($r->getStatus(), Shipping::OPEN_STATUSES, true) && $this->carriers() !== [];
    }

    public function canRemoveTracking(array $row): bool
    {
        $r = $this->getRma();

        return $r && $r->getStatus() === 'approved' && ($row['actor_key'] ?? '') !== '' && $row['actor_key'] === $this->access->actorKey($r);
    }

    public function labelUrl(): ?string
    {
        $r = $this->getRma();

        return $r && $this->shipping->label($r) ? $this->getUrl('smcrma/file/label', ['_query' => ['id' => $r->getIncrement()]]) : null;
    }

    public function canRate(): bool
    {
        $r = $this->getRma();

        return $r && $r->getStatus() === 'resolved' && $r->getData('rating') === null;
    }

    /**
     * @return array the request's messages without the internal ones (Messages::thread)
     */
    public function thread(): array
    {
        $r = $this->getRma();

        return $r ? $this->messages->thread((int)$r->getRequestId(), false) : [];
    }

    public function downloadUrl(int $fileId): string
    {
        return $this->getUrl('smcrma/file/download', ['_query' => ['id' => $fileId]]);
    }

    /**
     * @return string the file input's accept list
     */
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
     * Link to a request for whoever is looking: the account page for its owner, else the guest page.
     */
    public function requestUrl(Request $request): string
    {
        $customerId = $this->access->customerId();
        $path = $customerId !== null && (int)$request->getData('customer_id') === $customerId ? 'smcrma/account/view' : 'smcrma/request/view';

        return $this->getUrl($path, ['_query' => ['id' => $request->getIncrement()]]);
    }

    /**
     * @return string the key of the form shown again after a failure (pressing again stays one request), else a fresh one
     */
    public function newKey(): string
    {
        $key = (string)$this->getData('key');

        return preg_match('/^[A-Za-z0-9_-]{8,64}$/', $key) ? $key : bin2hex(random_bytes(16));
    }

    public function qty(float $qty): string
    {
        return rtrim(rtrim(number_format($qty, 4, '.', ''), '0'), '.');
    }
}
