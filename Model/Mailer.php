<?php
/**
 * SMCstylus_Rma – Request emails, sent from the order's store in its language.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-rma
 */

declare(strict_types=1);

namespace SMCstylus\Rma\Model;

use Magento\Backend\Model\UrlInterface as BackendUrl;
use Magento\Framework\App\Area;
use Magento\Framework\Mail\Template\TransportBuilder;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\Framework\Translate\Inline\StateInterface;
use Magento\Framework\Validator\EmailAddress;
use Magento\Store\Model\App\Emulation;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;
use SMCstylus\MainCore\Logger\LoggerManager;

/**
 * Nothing typed by the customer goes into a header: recipients are bare addresses, subjects come from the
 * templates. Every method returns whether a message left and never throws (it runs after the commit).
 */
class Mailer
{
    /** @var TransportBuilder */
    private TransportBuilder $transportBuilder;

    /** @var StateInterface */
    private StateInterface $inlineTranslation;

    /** @var StoreManagerInterface */
    private StoreManagerInterface $storeManager;

    /** @var TimezoneInterface */
    private TimezoneInterface $timezone;

    /** @var EmailAddress */
    private EmailAddress $emailValidator;

    /** @var BackendUrl */
    private BackendUrl $backendUrl;

    /** @var Config */
    private Config $config;

    /** @var StatusPresenter */
    private StatusPresenter $presenter;

    /** @var LoggerManager */
    private LoggerManager $loggerManager;

    /** @var Emulation */
    private Emulation $emulation;

    public function __construct(
        TransportBuilder $transportBuilder,
        StateInterface $inlineTranslation,
        StoreManagerInterface $storeManager,
        TimezoneInterface $timezone,
        EmailAddress $emailValidator,
        BackendUrl $backendUrl,
        Config $config,
        StatusPresenter $presenter,
        LoggerManager $loggerManager,
        Emulation $emulation
    ) {
        $this->transportBuilder = $transportBuilder;
        $this->inlineTranslation = $inlineTranslation;
        $this->storeManager = $storeManager;
        $this->timezone = $timezone;
        $this->emailValidator = $emailValidator;
        $this->backendUrl = $backendUrl;
        $this->config = $config;
        $this->presenter = $presenter;
        $this->loggerManager = $loggerManager;
        $this->emulation = $emulation;
    }

    /**
     * The acknowledgement on a durable medium: the stored statement, verbatim, and the time it was received.
     * Always sent, no setting turns it off.
     *
     * @param Request $request
     * @param string $viewUrl "view your request" link (ViewToken::link), empty = no link
     * @return bool
     */
    public function sendWithdrawalAck(Request $request, string $viewUrl = ''): bool
    {
        return $this->send('withdrawal_ack', $request, [(string)$request->getData('customer_email')], fn () => [
            'statement' => (string)$request->getData('statement_text'),
            'received_at' => $this->receivedAt($request),
            'view_url' => $viewUrl,
        ]);
    }

    /**
     * @param Request $request
     * @param string $viewUrl "view your request" link (ViewToken::link), empty = no link
     * @return bool
     */
    public function sendReturnCreated(Request $request, string $viewUrl = ''): bool
    {
        if (!$this->config->sendReturnCreated((int)$request->getData('store_id'))) {
            return false;
        }

        return $this->send('return_created', $request, [(string)$request->getData('customer_email')], fn () => [
            'items' => $this->itemLines($request),
            'comment' => (string)$request->getData('customer_comment'),
            'view_url' => $viewUrl,
        ]);
    }

    /**
     * @param Request $request
     * @return bool admin recipients are configured for the request's store (sendAdminNew has someone to write to)
     */
    public function wantsAdminNew(Request $request): bool
    {
        return $this->config->getAdminRecipients((int)$request->getData('store_id')) !== [];
    }

    /**
     * To the configured recipients only; none configured, nothing sent.
     */
    public function sendAdminNew(Request $request): bool
    {
        $to = $this->config->getAdminRecipients((int)$request->getData('store_id'));
        if ($to === []) {
            return false;
        }

        return $this->send('admin_new', $request, $to, fn () => [
            'type_label' => (string)($request->getType() === 'withdrawal' ? __('Withdrawal') : __('Return')),
            'customer_name' => (string)$request->getData('customer_name'),
            'customer_email' => (string)$request->getData('customer_email'),
            'items' => $this->itemLines($request),
            'comment' => (string)$request->getData('customer_comment'),
            'statement' => (string)$request->getData('statement_text'),
            'admin_url' => $this->adminUrl((int)$request->getRequestId()),
        ]);
    }

    /**
     * The caller decides whether this status notifies (Config::notifyOnStatus) or the admin asked for it.
     */
    public function sendStatusChanged(Request $request, string $comment): bool
    {
        return $this->send('status_changed', $request, [(string)$request->getData('customer_email')], function () use ($request, $comment) {
            return [
                'status_label' => $this->presenter->label($request->getStatus(), (int)$request->getData('store_id')),
                'comment' => $comment,
            ];
        });
    }

    /**
     * A new (not internal) message from the shop, to the customer.
     *
     * @param Request $request
     * @param string $message plain text
     * @param int $files number of attachments
     * @param string $viewUrl "view your request" link (ViewToken::link)
     * @return bool
     */
    public function sendNewMessageCustomer(Request $request, string $message, int $files, string $viewUrl): bool
    {
        return $this->send('new_message_customer', $request, [(string)$request->getData('customer_email')], fn () => [
            'message' => $message,
            'files' => $files > 0 ? (string)__('Attachments: %1', $files) : '',
            'view_url' => $viewUrl,
        ]);
    }

    /**
     * A new message from the customer, to the configured recipients (the caller throttles).
     *
     * @param Request $request
     * @param string $message plain text
     * @param int $files number of attachments
     * @return bool
     */
    public function sendNewMessageAdmin(Request $request, string $message, int $files): bool
    {
        $to = $this->config->getAdminRecipients((int)$request->getData('store_id'));
        if ($to === []) {
            return false;
        }

        return $this->send('new_message_admin', $request, $to, fn () => [
            'customer_name' => (string)$request->getData('customer_name'),
            'message' => $message,
            'files' => $files > 0 ? (string)__('Attachments: %1', $files) : '',
            'admin_url' => $this->adminUrl((int)$request->getRequestId()),
        ]);
    }

    /**
     * @param string $email template key
     * @param Request $request
     * @param string[] $to
     * @param callable $vars fn(): array, run in the order store's language (labels, dates)
     * @return bool
     */
    private function send(string $email, Request $request, array $to, callable $vars): bool
    {
        $storeId = (int)$request->getData('store_id');
        $logger = $this->loggerManager->getForModule('SMCstylus_Rma');
        $to = array_values(array_filter($to, fn ($a) => strlen($a) <= 255 && $this->emailValidator->isValid($a)));
        if ($to === []) {
            // no address in the log: the request number finds it
            $logger->warning('RMA email ' . $email . ' not sent: no valid recipient', ['request' => $request->getIncrement()]);
            return false;
        }
        try {
            // labels resolved in the store's language; stopped before sending, the template emulates on its own
            $this->emulation->startEnvironmentEmulation($storeId, Area::AREA_FRONTEND, true);
            try {
                $vars = $vars();
            } finally {
                $this->emulation->stopEnvironmentEmulation();
            }
        } catch (\Throwable $e) {
            $logger->error('RMA email ' . $email . ' not sent: ' . $e->getMessage(), ['request' => $request->getIncrement()]);
            return false;
        }
        $this->inlineTranslation->suspend();
        try {
            $builder = $this->transportBuilder
                ->setTemplateIdentifier($this->config->getEmailTemplate($email, $storeId))
                ->setTemplateOptions(['area' => Area::AREA_FRONTEND, 'store' => $storeId])
                ->setTemplateVars($vars + [
                    'increment' => $request->getIncrement(),
                    'order_increment' => (string)$request->getData('order_increment'),
                    'store' => $this->storeManager->getStore($storeId),
                ])
                ->setFromByScope($this->config->getEmailSender($storeId), $storeId);
            foreach ($to as $address) {
                $builder->addTo($address);
            }
            $builder->getTransport()->sendMessage();

            return true;
        } catch (\Throwable $e) {
            $logger->error('RMA email ' . $email . ' not sent: ' . $e->getMessage(), ['request' => $request->getIncrement()]);
            return false;
        } finally {
            $this->inlineTranslation->resume();
        }
    }

    /**
     * confirmed_at (UTC) in the store's timezone, with the offset so the moment is unambiguous.
     */
    private function receivedAt(Request $request): string
    {
        $tz = $this->timezone->getConfigTimezone(ScopeInterface::SCOPE_STORE, (int)$request->getData('store_id')) ?: 'UTC';
        $at = new \DateTimeImmutable((string)($request->getData('confirmed_at') ?: $request->getData('created_at') ?: 'now'),
            new \DateTimeZone('UTC'));

        return $at->setTimezone(new \DateTimeZone($tz))->format('Y-m-d H:i:s') . ' (UTC' . $at->setTimezone(new \DateTimeZone($tz))->format('P') . ')';
    }

    /**
     * One line per product: name (SKU) x qty, and the reason label when there is one (code when it was removed).
     */
    private function itemLines(Request $request): string
    {
        $reasons = $this->config->getList('reasons', (int)$request->getData('store_id'));
        $lines = [];
        foreach ($request->getItems() as $item) {
            $qty = rtrim(rtrim(number_format($item->getQtyRequested(), 4, '.', ''), '0'), '.');
            $line = $item->getData('name') . ' (' . $item->getData('sku') . ') x ' . $qty;
            $reason = (string)$item->getData('reason');
            $lines[] = $reason !== '' ? $line . ' - ' . ($reasons[$reason] ?? $reason) : $line;
        }

        return implode("\n", $lines);
    }

    /**
     * Without the secret key: a key is bound to the session that made it, useless to the recipient.
     */
    private function adminUrl(int $requestId): string
    {
        return $this->backendUrl->getUrl('smcrma/request/view', ['id' => $requestId, '_nosecret' => true]);
    }
}
