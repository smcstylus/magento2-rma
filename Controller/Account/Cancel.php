<?php
/**
 * SMCstylus_Rma – Cancel a pending request (owner, guest-verified order or view token).
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-rma
 */

declare(strict_types=1);

namespace SMCstylus\Rma\Controller\Account;

use Magento\Framework\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Controller\ResultInterface;
use Magento\Store\Model\StoreManagerInterface;
use SMCstylus\Rma\Controller\AbstractAction;
use SMCstylus\Rma\Model\Access;
use SMCstylus\Rma\Model\Config;
use SMCstylus\Rma\Model\HistoryLogger;

/**
 * POST with form key only (a GET is a 404). Only "pending" can be canceled, once. Access as for viewing: owner,
 * guest-verified order or the session grant of a view token (never a posted token).
 */
class Cancel extends AbstractAction implements HttpPostActionInterface
{
    /** @var ResourceConnection */
    private ResourceConnection $resource;

    /** @var HistoryLogger */
    private HistoryLogger $history;

    public function __construct(
        Context $context,
        Access $access,
        Config $config,
        StoreManagerInterface $storeManager,
        ResourceConnection $resource,
        HistoryLogger $history
    ) {
        parent::__construct($context, $access, $config, $storeManager);
        $this->resource = $resource;
        $this->history = $history;
    }

    protected function run(): ResultInterface
    {
        $request = $this->access->request($this->param('id'));
        if (!$request) {
            return $this->notFound();
        }
        $owner = $this->access->customerId() !== null && (int)$request->getData('customer_id') === $this->access->customerId();
        $back = [$owner ? 'smcrma/account/view' : 'smcrma/request/view', ['id' => $request->getIncrement()]];
        // one conditional update: an admin who approves at the same moment wins or loses cleanly, never both
        $done = $request->getStatus() === 'pending' && $this->resource->getConnection()->update(
            $this->resource->getTableName('smcstylus_rma_request'),
            ['status' => 'canceled'],
            ['request_id = ?' => (int)$request->getRequestId(), 'status = ?' => 'pending']
        ) === 1;
        if (!$done) {
            $this->context->getMessageManager()->addErrorMessage(__('Only a pending request can be canceled.'));
            return $this->redirect(...$back);
        }
        $customerId = $this->access->customerId();
        $this->history->log($request, 'canceled', $customerId !== null ? 'customer' : 'guest', $customerId,
            (string)$request->getData('customer_name'), ['from' => 'pending', 'to' => 'canceled'], true);
        $this->context->getMessageManager()->addSuccessMessage(__('Your request %1 has been canceled.', $request->getIncrement()));

        return $this->redirect(...$back);
    }
}
