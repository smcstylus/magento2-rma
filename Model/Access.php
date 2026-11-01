<?php
/**
 * SMCstylus_Rma – Who may see which order or request on the storefront.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-rma
 */

declare(strict_types=1);

namespace SMCstylus\Rma\Model;

use Magento\Customer\Model\Session;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Model\OrderFactory;

/**
 * Three ways in, nothing else: the logged-in owner (order.customer_id), the order verified by the guest lookup
 * (kept in the session for 30 minutes, only its id), or a view token from the email, exchanged at once for a
 * 30-minute session grant on that one request (grantByToken). Every miss is null and the controller answers 404,
 * so a stranger cannot tell "exists" from "not yours".
 */
class Access
{
    public const GUEST_TTL = 1800;
    private const KEY_ORDER = 'smc_rma_guest_order_id';
    private const KEY_EXPIRES = 'smc_rma_guest_expires';
    private const KEY_GRANT = 'smc_rma_token_request_id';
    private const KEY_GRANT_EXPIRES = 'smc_rma_token_expires';
    private const KEY_ACTOR = 'smc_rma_actor';

    /** @var Session */
    private Session $session;

    /** @var OrderFactory */
    private OrderFactory $orderFactory;

    /** @var RequestRepository */
    private RequestRepository $requests;

    /** @var ViewToken */
    private ViewToken $viewToken;

    public function __construct(Session $session, OrderFactory $orderFactory, RequestRepository $requests, ViewToken $viewToken)
    {
        $this->session = $session;
        $this->orderFactory = $orderFactory;
        $this->requests = $requests;
        $this->viewToken = $viewToken;
    }

    /**
     * @return int|null logged-in customer
     */
    public function customerId(): ?int
    {
        return $this->session->isLoggedIn() ? (int)$this->session->getCustomerId() : null;
    }

    /**
     * @param string $url page to open after the login
     * @return void
     */
    public function returnAfterLogin(string $url): void
    {
        $this->session->setBeforeAuthUrl($url);
    }

    /**
     * @return int|null the order the guest lookup verified, while it is valid
     */
    public function guestOrderId(): ?int
    {
        $id = (int)$this->session->getData(self::KEY_ORDER);
        if ($id > 0 && (int)$this->session->getData(self::KEY_EXPIRES) > time()) {
            return $id;
        }

        return null;
    }

    /**
     * Replaces any earlier verified order: one order at a time.
     *
     * @param int $orderId
     * @return void
     */
    public function rememberGuestOrder(int $orderId): void
    {
        $this->session->regenerateId();
        $this->session->setData(self::KEY_ORDER, $orderId);
        $this->session->setData(self::KEY_EXPIRES, time() + self::GUEST_TTL);
    }

    /**
     * The order the visitor may act on: $orderId owned by the logged-in customer, else the guest-verified order
     * (when $orderId is empty or the same).
     *
     * @param int|null $orderId from the URL or form
     * @return OrderInterface|null
     */
    public function order(?int $orderId): ?OrderInterface
    {
        $guest = $this->guestOrderId();
        $customer = $this->customerId();
        $id = $orderId ?: $guest;
        if (!$id) {
            return null;
        }
        $order = $this->orderFactory->create()->load($id);
        if (!$order->getId()) {
            return null;
        }
        $own = $customer !== null && (int)$order->getCustomerId() === $customer;

        return $own || $id === $guest ? $order : null;
    }

    /**
     * @param string $increment public request number
     * @return Request|null the request when the logged-in customer owns it, it belongs to the guest-verified order
     *                      or a view token granted it to this session
     */
    public function request(string $increment): ?Request
    {
        if (!preg_match('/^RMA-\d{6,}$/', $increment)) {
            return null;
        }
        try {
            $request = $this->requests->getByIncrement($increment);
        } catch (NoSuchEntityException $e) {
            return null;
        }

        return $this->owns($request) ? $request : null;
    }

    /**
     * A valid view token is exchanged for a 30-minute session grant on that one request, so the token leaves the
     * address bar (and the access logs of every later page) at once.
     *
     * @param string $token
     * @return Request|null the request, now granted to this session
     */
    public function grantByToken(string $token): ?Request
    {
        $request = $this->viewToken->resolve($token);
        if ($request) {
            $this->session->regenerateId(); // a new id for the session that now holds a grant (no fixation)
            $this->session->setData(self::KEY_GRANT, (int)$request->getRequestId());
            $this->session->setData(self::KEY_GRANT_EXPIRES, time() + self::GUEST_TTL);
        }

        return $request;
    }

    /**
     * @param Request $request
     * @return bool
     */
    public function owns(Request $request): bool
    {
        $customer = $this->customerId();
        if ($customer !== null && (int)$request->getData('customer_id') === $customer) {
            return true;
        }
        $guest = $this->guestOrderId();
        if ($guest !== null && $request->getOrderId() === $guest) {
            return true;
        }

        return (int)$this->session->getData(self::KEY_GRANT) === (int)$request->getRequestId()
            && (int)$this->session->getData(self::KEY_GRANT_EXPIRES) > time();
    }

    /**
     * Who adds a tracking number, so only that visitor removes it: "c:<customer id>" for the owner, else "g:" and
     * the SHA-256 of a random marker kept in this session (a guest-order or view-token visitor; it survives the
     * session id changes, it ends with the session).
     *
     * @param Request $request
     * @param bool $create make the marker when missing (adding); reading never writes the session
     * @return string '' = no marker in this session
     */
    public function actorKey(Request $request, bool $create = false): string
    {
        $customer = $this->customerId();
        if ($customer !== null && (int)$request->getData('customer_id') === $customer) {
            return 'c:' . $customer;
        }
        $marker = (string)$this->session->getData(self::KEY_ACTOR);
        if ($marker === '' && $create) {
            $marker = bin2hex(random_bytes(16));
            $this->session->setData(self::KEY_ACTOR, $marker);
        }

        return $marker === '' ? '' : 'g:' . hash('sha256', $marker);
    }
}
