<?php
/**
 * SMCstylus_Rma – Confirmed withdrawal from the contract (Art. 11a CRD): stores the statement, then acknowledges it.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-rma
 */

declare(strict_types=1);

namespace SMCstylus\Rma\Model\Submit;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Validator\EmailAddress;
use Magento\Sales\Api\Data\OrderInterface;
use SMCstylus\Rma\Model\Config;
use SMCstylus\Rma\Model\KeyedHash;
use SMCstylus\Rma\Model\Mailer;
use SMCstylus\Rma\Model\Request;
use SMCstylus\Rma\Model\Statement;
use SMCstylus\Rma\Model\ViewToken;

class WithdrawalSubmitter
{
    /** @var Writer */
    private Writer $writer;

    /** @var Statement */
    private Statement $statement;

    /** @var Mailer */
    private Mailer $mailer;

    /** @var Config */
    private Config $config;

    /** @var EmailAddress */
    private EmailAddress $emailValidator;

    /** @var KeyedHash */
    private KeyedHash $keyedHash;

    /** @var ViewToken */
    private ViewToken $viewToken;

    /** @var AfterCommit */
    private AfterCommit $afterCommit;

    /** @var bool the last submit() could not send a customer email that was due (see mailFailed) */
    private bool $mailFailed = false;

    /**
     * @return bool true when the customer email due after the last submit() could not be sent
     */
    public function mailFailed(): bool
    {
        return $this->mailFailed;
    }

    public function __construct(
        Writer $writer,
        Statement $statement,
        Mailer $mailer,
        Config $config,
        EmailAddress $emailValidator,
        KeyedHash $keyedHash,
        ViewToken $viewToken,
        AfterCommit $afterCommit
    ) {
        $this->writer = $writer;
        $this->statement = $statement;
        $this->mailer = $mailer;
        $this->config = $config;
        $this->emailValidator = $emailValidator;
        $this->keyedHash = $keyedHash;
        $this->viewToken = $viewToken;
        $this->afterCommit = $afterCommit;
    }

    /**
     * No reason is asked. Without a selection every withdrawable line is taken, each with its full quantity.
     * The same key again returns the first request and sends nothing.
     *
     * @param OrderInterface $order
     * @param int[] $orderItemIds selected lines, empty = all withdrawable
     * @param string $name
     * @param string $email address for the acknowledgement
     * @param string $idempotencyKey from the form
     * @param string $ip visitor address, only its keyed hash is stored
     * @param string|null $displayedHash sha256 of the statement the customer was shown (Statement::render on the
     *                                   summary page); a different statement now is refused, nothing is created
     * @return Request
     * @throws LocalizedException
     */
    public function submit(OrderInterface $order, array $orderItemIds, string $name, string $email, string $idempotencyKey, string $ip, ?string $displayedHash = null): Request
    {
        $name = Statement::oneLine($name);
        $email = trim($email);
        if ($name === '' || mb_strlen($name) > 255) {
            throw new LocalizedException(__('Please enter your name.'));
        }
        if (strlen($email) > 255 || !$this->emailValidator->isValid($email)) {
            throw new LocalizedException(__('Please enter a valid email address.'));
        }
        if (!$this->config->isEnabled((int)$order->getStoreId())) {
            throw new LocalizedException(__('Returns are not available for this order.'));
        }
        $wanted = array_values(array_unique(array_map('intval', $orderItemIds)));

        $build = function (OrderInterface $locked, array $eligible) use ($wanted, $name, $email, $ip, $displayedHash): array {
            if ($wanted !== [] && array_diff($wanted, array_keys($eligible)) !== []) {
                throw new LocalizedException(__('Some of the selected products can no longer be withdrawn. Please reload the page.'));
            }
            // in order-line order, whatever order the form posted them in: the same text the summary showed
            $lines = array_values($wanted === [] ? $eligible : array_intersect_key($eligible, array_flip($wanted)));
            if ($lines === []) {
                throw new LocalizedException(__('No product of this order can be withdrawn.'));
            }
            $items = [];
            foreach ($lines as $line) {
                $items[] = Writer::snapshot($locked, $line->orderItemId)
                    + ['order_item_id' => $line->orderItemId, 'qty_requested' => $line->qtyAvailable];
            }

            $text = $this->statement->render($locked, $lines, $name, $email);
            if ($displayedHash !== null && !hash_equals($displayedHash, hash('sha256', $text))) {
                throw new LocalizedException(__('The order data changed. Please review and confirm again.'));
            }

            return [[
                'customer_email' => $email,
                'customer_name' => $name,
                'statement_text' => $text,
                'confirmed_at' => gmdate('Y-m-d H:i:s'),
                'ip_hash' => $this->keyedHash->hash($ip),
            ], $items];
        };
        $customerId = $order->getCustomerId() ? (int)$order->getCustomerId() : null;
        [$request, $created] = $this->writer->write($order, 'withdrawal', $idempotencyKey, $build,
            $customerId ? 'customer' : 'guest', $customerId);
        $this->mailFailed = false;
        if ($created) {
            $this->mailFailed = !$this->afterCommit->run($request, 'withdrawal_ack',
                fn () => $this->mailer->sendWithdrawalAck($request, $this->viewToken->link($request)));
            $this->afterCommit->run($request, 'admin_new', fn () => $this->mailer->wantsAdminNew($request)
                ? $this->mailer->sendAdminNew($request) : null);
        }

        return $request;
    }
}
