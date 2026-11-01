<?php
/**
 * SMCstylus_Rma – Which order lines can be withdrawn or returned, and how many of each.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-rma
 */

declare(strict_types=1);

namespace SMCstylus\Rma\Model;

use Magento\Catalog\Model\ResourceModel\Product as ProductResource;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Api\Data\OrderItemInterface;
use Magento\Store\Model\ScopeInterface;

class Eligibility
{
    public const TYPES = ['withdrawal', 'return'];
    private const VIRTUAL_TYPES = ['virtual', 'downloadable'];
    // resolved frees its qty too: a returned unit is then counted once, through qty_refunded
    private const FREED_REQUEST_STATUSES = ['rejected', 'canceled', 'resolved'];
    // the only order statuses with no withdrawal (Directive 2011/83 art. 9: the right runs from the contract)
    public const CLOSED_STATUSES = ['canceled', 'closed'];
    // Stores run on Europe/Bucharest while customers sit in WET/CET (1-2 h behind): 3 h more keeps their whole
    // last day inside the period. Withdrawal only; the return period ends at midnight store time.
    private const WITHDRAWAL_GRACE = '+3 hours';

    /** @var Config */
    private Config $config;

    /** @var DeliveryDate */
    private DeliveryDate $deliveryDate;

    /** @var RequestRepository */
    private RequestRepository $requests;

    /** @var TimezoneInterface */
    private TimezoneInterface $timezone;

    /** @var ProductResource */
    private ProductResource $productResource;

    /** @var RuleMatcher */
    private RuleMatcher $rules;

    public function __construct(
        Config $config,
        DeliveryDate $deliveryDate,
        RequestRepository $requests,
        TimezoneInterface $timezone,
        ProductResource $productResource,
        RuleMatcher $rules
    ) {
        $this->rules = $rules;
        $this->config = $config;
        $this->deliveryDate = $deliveryDate;
        $this->requests = $requests;
        $this->timezone = $timezone;
        $this->productResource = $productResource;
    }

    /**
     * One row per simple order line (configurable children carry the parent name). Blocked rows have qtyAvailable 0
     * and a reason. Empty when the order status does not allow the type: a return needs one of the configured
     * statuses; a withdrawal is open in any status but canceled/closed, unshipped lines included (from the contract).
     * Withdrawal qty = ordered - canceled - refunded - requested; return qty also stops at the shipped qty.
     *
     * @param OrderInterface $order
     * @param string $type withdrawal|return
     * @param \DateTimeImmutable|null $now defaults to the current time
     * @param bool $ignoreWindow admin creation only: the time window is not checked, every other rule and all quantities are
     * @return EligibleItem[]
     */
    public function forOrder(OrderInterface $order, string $type, ?\DateTimeImmutable $now = null, bool $ignoreWindow = false): array
    {
        if (!in_array($type, self::TYPES, true)) {
            throw new \InvalidArgumentException('Unknown request type: ' . $type);
        }
        $withdrawal = $type === 'withdrawal';
        if ($withdrawal ? array_intersect([(string)$order->getStatus(), (string)$order->getState()], self::CLOSED_STATUSES) !== []
            : !in_array((string)$order->getStatus(), $this->config->getEligibleStatuses(), true)) {
            return [];
        }
        $storeId = (int)$order->getStoreId();
        $deadline = $this->deadline($order, $type);
        $noResolution = !$withdrawal && $this->returnDays($order) === null;
        $expired = !$ignoreWindow && $deadline !== null && ($now ?? new \DateTimeImmutable('now')) > $deadline;
        $requested = $this->requestedQty((int)$order->getEntityId());

        $out = [];
        foreach ($order->getItems() as $item) {
            if ($item->getChildrenItems() || $item->getProductType() === 'configurable') {
                continue; // the parent row; its children are listed
            }
            $parent = $item->getParentItem();
            // configurable children keep shipped/canceled/refunded on the parent line
            $qtySource = $parent && $parent->getProductType() === 'configurable' ? $parent : $item;
            $base = (float)$qtySource->getQtyOrdered() - (float)$qtySource->getQtyCanceled();
            $base = $withdrawal ? $base : min((float)$qtySource->getQtyShipped(), $base);
            $refunded = (float)$qtySource->getQtyRefunded();
            $available = $base - $refunded - ($requested[(int)$item->getItemId()] ?? 0.0);

            $reason = null;
            if ($item->getIsVirtual() || in_array($item->getProductType(), self::VIRTUAL_TYPES, true)) {
                $reason = 'virtual';
            } elseif (!$withdrawal && (float)$qtySource->getQtyShipped() <= 0) {
                $reason = 'not_shipped';
            } elseif ($withdrawal && $this->noWithdrawal($item, $storeId)) {
                $reason = 'no_withdrawal_right';
            } elseif ($noResolution) {
                $reason = 'no_resolution';
            } elseif ($expired) {
                $reason = 'expired';
            } elseif ($refunded > 0 && $base - $refunded <= 0) {
                $reason = 'refunded';
            } elseif ($available <= 0) {
                $reason = 'already_requested';
            }

            $out[] = new EligibleItem(
                (int)$item->getItemId(),
                $parent ? (string)$parent->getName() : null,
                (string)$item->getSku(),
                (string)$item->getName(),
                $reason === null ? $available : 0.0,
                $reason
            );
        }

        return $out;
    }

    /**
     * End of the period: the last microsecond of the day "delivered + N days" in store time, plus WITHDRAWAL_GRACE
     * for a withdrawal; null = no limit (return days 0) or, for a withdrawal, nothing delivered yet (it runs from
     * the delivery, and is open until then).
     *
     * @param OrderInterface $order
     * @param string $type withdrawal|return
     * @param string|null $resolution return only: the period of this resolution; null = the longest allowed one
     * @return \DateTimeImmutable|null
     */
    public function deadline(OrderInterface $order, string $type, ?string $resolution = null): ?\DateTimeImmutable
    {
        if (!in_array($type, self::TYPES, true)) {
            throw new \InvalidArgumentException('Unknown request type: ' . $type);
        }
        $storeId = (int)$order->getStoreId();
        $days = $type === 'withdrawal' ? $this->config->getWithdrawalDays($storeId) : $this->returnDays($order, $resolution);
        if ($days === null || $days === 0) {
            return null;
        }
        $delivered = $type === 'withdrawal' ? $this->deliveryDate->find($order) : $this->deliveryDate->get($order);
        if ($delivered === null) {
            return null;
        }
        $tz = new \DateTimeZone($this->timezone->getConfigTimezone(ScopeInterface::SCOPE_STORE, $storeId) ?: 'UTC');
        $end = $delivered->setTimezone($tz)->modify("+$days days")->setTime(23, 59, 59, 999999);

        return $type === 'withdrawal' ? $end->modify(self::WITHDRAWAL_GRACE) : $end;
    }

    /**
     * Return days of one resolution for this order: 0 = no limit, null = not allowed. Return rules (matched on the
     * order's website and customer group) only touch this commercial period, never the legal withdrawal. In a rule
     * a resolution with 0 days is not allowed; a resolution it does not list gets the rule's default days, then the
     * general setting. Without a rule, or without a resolution code (null), the longest allowed period counts.
     *
     * @param OrderInterface $order
     * @param string|null $resolution
     * @return int|null
     */
    public function returnDays(OrderInterface $order, ?string $resolution = null): ?int
    {
        $storeId = (int)$order->getStoreId();
        $general = $this->config->getReturnDays($storeId);
        $rule = $this->rules->find($order);
        if ($rule === null) {
            return $general;
        }
        $fallback = $rule['default_days'] ?? $general;
        if ($resolution !== null) {
            return array_key_exists($resolution, $rule['days']) ? ((int)$rule['days'][$resolution] ?: null) : $fallback;
        }
        $codes = array_keys($this->config->getList('resolutions', $storeId)) ?: [''];
        $all = array_filter(array_map(fn (string $c) => $this->returnDays($order, $c), $codes), static fn ($d) => $d !== null);

        return $all === [] ? null : (in_array(0, $all, true) ? 0 : max($all));
    }

    /**
     * Resolutions the customer may pick now: allowed for the order's rule and not past their own period.
     *
     * @param OrderInterface $order
     * @param \DateTimeImmutable|null $now
     * @param bool $ignoreWindow admin creation only: a resolution past its own period is still listed
     * @return array<string,string> code => label
     */
    public function resolutions(OrderInterface $order, ?\DateTimeImmutable $now = null, bool $ignoreWindow = false): array
    {
        $out = [];
        foreach ($this->config->getList('resolutions', (int)$order->getStoreId()) as $code => $label) {
            $deadline = $this->deadline($order, 'return', (string)$code);
            if ($this->returnDays($order, (string)$code) !== null && ($ignoreWindow || $deadline === null || ($now ?? new \DateTimeImmutable('now')) <= $deadline)) {
                $out[$code] = $label;
            }
        }

        return $out;
    }

    /**
     * Qty per order line taken by live requests (not rejected/canceled/resolved), rejected lines left out.
     *
     * @param int $orderId
     * @return array<int,float>
     */
    private function requestedQty(int $orderId): array
    {
        $out = [];
        foreach ($orderId > 0 ? $this->requests->getByOrder($orderId) : [] as $request) {
            if (in_array($request->getStatus(), self::FREED_REQUEST_STATUSES, true)) {
                continue;
            }
            foreach ($request->getItems() as $ri) {
                if ($ri->getStatus() !== 'rejected') {
                    $id = (int)$ri->getData('order_item_id');
                    $out[$id] = ($out[$id] ?? 0.0) + (float)$ri->getData('qty_requested');
                }
            }
        }

        return $out;
    }

    /**
     * The flag on the simple product or on its configurable parent blocks the withdrawal.
     *
     * @param OrderItemInterface $item
     * @param int $storeId
     * @return bool
     */
    private function noWithdrawal(OrderItemInterface $item, int $storeId): bool
    {
        foreach ([$item, $item->getParentItem()] as $line) {
            if ($line && $line->getProductId()
                && (int)$this->productResource->getAttributeRawValue((int)$line->getProductId(), 'smc_rma_no_withdrawal', $storeId) === 1) {
                return true;
            }
        }

        return false;
    }
}
