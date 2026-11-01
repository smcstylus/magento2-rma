<?php
/**
 * SMCstylus_Rma – View link for one request, sent by email (no login, no account access).
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-rma
 */

declare(strict_types=1);

namespace SMCstylus\Rma\Model;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Url;

/**
 * The token (32 hex) is stored only as its sha256 and expires; it opens that one request and nothing else.
 */
class ViewToken
{
    /** @var ResourceConnection */
    private ResourceConnection $resource;

    /** @var RequestRepository */
    private RequestRepository $requests;

    /** @var Config */
    private Config $config;

    /** @var Url frontend URLs even when called from the admin or the CLI */
    private Url $url;

    public function __construct(ResourceConnection $resource, RequestRepository $requests, Config $config, Url $url)
    {
        $this->resource = $resource;
        $this->requests = $requests;
        $this->config = $config;
        $this->url = $url;
    }

    /**
     * @param Request $request
     * @return string the token in clear, shown once (in the email)
     */
    public function issue(Request $request): string
    {
        $token = bin2hex(random_bytes(16));
        $db = $this->resource->getConnection();
        $db->insert($this->resource->getTableName('smcstylus_rma_view_token'), [
            'request_id' => (int)$request->getRequestId(),
            'token_hash' => hash('sha256', $token),
            // database clock, as in resolve()
            'expires_at' => new \Zend_Db_Expr('NOW() + INTERVAL ' . $this->config->getGuestLimit('view_token_days') . ' DAY'),
        ]);

        return $token;
    }

    /**
     * @param string $token
     * @return Request|null null when malformed, unknown or expired
     */
    public function resolve(string $token): ?Request
    {
        if (!preg_match('/^[0-9a-f]{32}$/', $token)) {
            return null;
        }
        $db = $this->resource->getConnection();
        // the lookup is by the hash (unique index); hash_equals re-checks the value that came back
        $row = $db->fetchRow($db->select()->from($this->resource->getTableName('smcstylus_rma_view_token'), ['request_id', 'token_hash'])
            ->where('token_hash = ?', hash('sha256', $token))->where('expires_at > NOW()'));
        if (!$row || !hash_equals((string)$row['token_hash'], hash('sha256', $token))) {
            return null;
        }
        try {
            return $this->requests->get((int)$row['request_id']);
        } catch (NoSuchEntityException $e) {
            return null;
        }
    }

    /**
     * The "view your request" link for emails: the account page for a customer's request, a new token link
     * for a guest's.
     *
     * @param Request $request
     * @return string
     */
    public function link(Request $request): string
    {
        $params = ['_scope' => (int)$request->getData('store_id'), '_nosid' => true];
        if ($request->getData('customer_id')) {
            return $this->url->getUrl('smcrma/account/view', $params + ['_query' => ['id' => $request->getIncrement()]]);
        }

        return $this->url->getUrl('smcrma/request/view', $params + ['_query' => ['token' => $this->issue($request)]]);
    }
}
