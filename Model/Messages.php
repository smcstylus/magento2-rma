<?php
/**
 * SMCstylus_Rma – The message thread of a request: post (with attachments), read, serve a file.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-rma
 */

declare(strict_types=1);

namespace SMCstylus\Rma\Model;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Controller\Result\Raw;
use Magento\Framework\Exception\LocalizedException;
use SMCstylus\Rma\Model\File\Storage;
use SMCstylus\Rma\Model\File\Validator;
use SMCstylus\Rma\Model\Guest\RateLimiter;
use SMCstylus\Rma\Model\Submit\AfterCommit;

/**
 * The caller has already checked who may write on the request (Access on the storefront, the ACL in the admin).
 * A post locks the requests of the order (only the request itself once the order is deleted and order_id is NULL),
 * refuses cheaply first (canceled, hourly count, caps estimated from the upload sizes), only then decodes the files; rows are written after the files, and any failure rolls back and
 * removes the files written by this post. Internal messages exist only for admins: never on the storefront, never mailed.
 */
class Messages
{
    public const MAX_BODY = 4000;
    public const THROTTLE_SECONDS = 600;
    /** customer/guest messages per request per hour */
    public const POSTS_PER_HOUR = 10;
    /** the download's own policy; the site policy is not rendered over it (Plugin\SkipSiteCsp) */
    public const DOWNLOAD_CSP = "default-src 'none'";

    /** @var ResourceConnection */
    private ResourceConnection $resource;

    /** @var Validator */
    private Validator $validator;

    /** @var Storage */
    private Storage $storage;

    /** @var Mailer */
    private Mailer $mailer;

    /** @var AfterCommit */
    private AfterCommit $afterCommit;

    /** @var ViewToken */
    private ViewToken $viewToken;

    /** @var Config */
    private Config $config;

    /** @var RateLimiter */
    private RateLimiter $limiter;

    /** @var KeyedHash */
    private KeyedHash $keyedHash;

    public function __construct(
        ResourceConnection $resource,
        Validator $validator,
        Storage $storage,
        Mailer $mailer,
        AfterCommit $afterCommit,
        ViewToken $viewToken,
        Config $config,
        RateLimiter $limiter,
        KeyedHash $keyedHash
    ) {
        $this->resource = $resource;
        $this->validator = $validator;
        $this->storage = $storage;
        $this->mailer = $mailer;
        $this->afterCommit = $afterCommit;
        $this->viewToken = $viewToken;
        $this->config = $config;
        $this->limiter = $limiter;
        $this->keyedHash = $keyedHash;
    }

    /**
     * @param Request $request
     * @param string $authorType customer|guest|admin
     * @param int|null $authorId
     * @param string $authorName
     * @param string $body plain text
     * @param array $uploads Validator::fromRequest()
     * @param bool $internal admin only
     * @return int message id
     * @throws LocalizedException nothing was stored
     */
    public function post(Request $request, string $authorType, ?int $authorId, string $authorName, string $body, array $uploads, bool $internal = false): int
    {
        $internal = $internal && $authorType === 'admin';
        $customer = $authorType !== 'admin';
        $body = self::cleanBody($body);
        if ($body === '' && $uploads === []) {
            throw new LocalizedException(__('Write a message or attach a file.'));
        }
        $requestId = (int)$request->getRequestId();
        // NULL once the order is deleted (the request stays as evidence): it is then its own "order"
        $orderId = $request->getData('order_id') === null ? null : (int)$request->getData('order_id');
        $limitKey = $this->keyedHash->hash('message|' . $requestId);
        $db = $this->resource->getConnection();
        $stored = [];
        $counted = false;
        // a caller's transaction (level > 0) is the caller's to roll back
        $own = $db->getTransactionLevel() === 0;
        $own && $db->beginTransaction();
        try {
            // every request of the order is locked, so posts on the same order take turns: the cancel check,
            // the hourly count and both caps below read what the previous post committed; with no order
            // (order_id NULL) only this request's row is locked, the scope checkQuota() uses too
            $lock = $db->select()->from($this->resource->getTableName('smcstylus_rma_request'), ['request_id', 'status']);
            $orderId === null ? $lock->where('request_id = ?', $requestId) : $lock->where('order_id = ?', $orderId);
            $statuses = $db->fetchPairs($lock->forUpdate(true));
            if (!isset($statuses[$requestId])) {
                throw new LocalizedException(__('The message could not be saved. Please try again later.'));
            }
            if ($customer && $statuses[$requestId] === 'canceled') {
                throw new LocalizedException(__('This request was canceled; it accepts no new messages.'));
            }
            // counted when allowed, whatever happens next: the limit is against flooding, not against mistakes
            if ($customer && !$this->limiter->hit($limitKey, self::POSTS_PER_HOUR, 3600)) {
                throw new LocalizedException(__('Too many messages on this request in the last hour. Please try again later.'));
            }
            $counted = $customer;
            // cheap estimate from the uploaded sizes before any image is decoded, the exact check after
            $this->checkQuota($requestId, $orderId, count($uploads), (int)array_sum(array_map(
                static fn (array $u) => is_file((string)($u['tmp_name'] ?? '')) ? (int)filesize((string)$u['tmp_name']) : 0, $uploads)));
            $files = $this->validator->check($uploads);
            $this->checkQuota($requestId, $orderId, count($files), (int)array_sum(array_map(static fn (array $f) => strlen($f['content']), $files)));
            foreach ($files as $file) {
                $stored[] = $this->storage->put($requestId, $file['ext'], $file['content']);
            }
            $db->insert($this->resource->getTableName('smcstylus_rma_message'), [
                'request_id' => $requestId,
                'author_type' => $authorType,
                'author_id' => $authorId,
                'author_name' => mb_substr(Statement::oneLine($authorName), 0, 255),
                'body' => $body === '' ? null : $body,
                'is_internal' => $internal ? 1 : 0,
            ]);
            $messageId = (int)$db->lastInsertId($this->resource->getTableName('smcstylus_rma_message'));
            foreach ($files as $i => $file) {
                $db->insert($this->resource->getTableName('smcstylus_rma_file'), [
                    'message_id' => $messageId,
                    'path' => $stored[$i],
                    'original_name' => $file['name'],
                    'mime' => $file['mime'],
                    'size' => strlen($file['content']),
                    'sha256' => hash('sha256', $file['content']),
                ]);
            }
            $own && $db->commit();
        } catch (\Throwable $e) {
            $own && $db->getTransactionLevel() > 0 && $db->rollBack();
            array_map([$this->storage, 'delete'], $stored);
            if ($own && $counted) {
                // the rollback took the hourly count with it: written again on its own
                try {
                    $this->limiter->record($limitKey);
                } catch (\Throwable $ignored) {
                    unset($ignored);
                }
            }
            throw $e instanceof LocalizedException ? $e : new LocalizedException(__('The message could not be saved. Please try again later.'), $e);
        }
        $this->notify($request, $authorType, $internal, $body, count($files));

        return $messageId;
    }

    /**
     * Messages oldest first, each with its files.
     *
     * @param int $requestId
     * @param bool $withInternal admin view
     * @return array<int,array{message_id: int, author_type: string, author_name: string, body: string, is_internal: bool,
     *     created_at: string, files: array<int,array{file_id: int, original_name: string, mime: string, size: int}>}>
     */
    public function thread(int $requestId, bool $withInternal): array
    {
        $db = $this->resource->getConnection();
        $select = $db->select()->from($this->resource->getTableName('smcstylus_rma_message'))
            ->where('request_id = ?', $requestId)->order('message_id ASC');
        $withInternal || $select->where('is_internal = 0');
        $out = [];
        foreach ($db->fetchAll($select) as $row) {
            $out[(int)$row['message_id']] = [
                'message_id' => (int)$row['message_id'],
                'author_type' => (string)$row['author_type'],
                'author_name' => (string)$row['author_name'],
                'body' => (string)$row['body'],
                'is_internal' => (bool)$row['is_internal'],
                'created_at' => (string)$row['created_at'],
                'files' => [],
            ];
        }
        if ($out) {
            $files = $db->fetchAll($db->select()->from($this->resource->getTableName('smcstylus_rma_file'),
                ['file_id', 'message_id', 'original_name', 'mime', 'size'])
                ->where('message_id IN (?)', array_keys($out))->order('file_id ASC'));
            foreach ($files as $f) {
                $out[(int)$f['message_id']]['files'][] = ['file_id' => (int)$f['file_id'], 'original_name' => (string)$f['original_name'],
                    'mime' => (string)$f['mime'], 'size' => (int)$f['size']];
            }
        }

        return array_values($out);
    }

    /**
     * A file with what is needed to decide access. The id alone grants nothing: the caller checks the request.
     *
     * @param int $fileId
     * @return array{path: string, original_name: string, mime: string, request_id: int, is_internal: bool}|null
     */
    public function file(int $fileId): ?array
    {
        if ($fileId < 1) {
            return null;
        }
        $db = $this->resource->getConnection();
        $row = $db->fetchRow($db->select()->from(['f' => $this->resource->getTableName('smcstylus_rma_file')], ['path', 'original_name', 'mime'])
            ->join(['m' => $this->resource->getTableName('smcstylus_rma_message')], 'm.message_id = f.message_id', ['request_id', 'is_internal'])
            ->where('f.file_id = ?', $fileId));

        return $row ? ['path' => (string)$row['path'], 'original_name' => (string)$row['original_name'], 'mime' => (string)$row['mime'],
            'request_id' => (int)$row['request_id'], 'is_internal' => (bool)$row['is_internal']] : null;
    }

    /**
     * Fills the download answer. Images inline, PDFs as attachments; always nosniff, no caching and a policy that
     * forbids everything (an image shown on its own needs nothing).
     *
     * @param Raw $result
     * @param array $file Messages::file()
     * @return Raw
     * @throws LocalizedException the stored file is missing
     */
    public function respond(Raw $result, array $file): Raw
    {
        $content = $this->storage->read($file['path']);
        $ext = pathinfo($file['path'], PATHINFO_EXTENSION);
        $name = (string)$file['original_name'];
        $name = strtolower(pathinfo($name, PATHINFO_EXTENSION)) === $ext || ($ext === 'jpg' && preg_match('/\.jpe?g$/i', $name))
            ? $name : $name . '.' . $ext;
        $ascii = trim((string)preg_replace(['/["\\\\%;]+/', '/[^\x20-\x7E]+/'], ['', '_'], $name));
        $result->setHttpResponseCode(200);
        foreach ([
            'Content-Type' => Validator::MIME[$ext] ?? 'application/octet-stream',
            'Content-Length' => (string)strlen($content),
            'Content-Disposition' => ($ext === 'pdf' ? 'attachment' : 'inline') . '; filename="' . ($ascii === '' ? 'file.' . $ext : $ascii)
                . '"; filename*=UTF-8\'\'' . rawurlencode($name),
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => self::DOWNLOAD_CSP,
            'Cache-Control' => 'private, no-store, max-age=0',
            'Pragma' => 'no-cache',
            'Referrer-Policy' => 'no-referrer',
        ] as $header => $value) {
            $result->setHeader($header, $value, true);
        }

        return $result->setContents($content);
    }

    /**
     * Control and format characters dropped (line breaks, tabs and the zero-width joiner kept), characters above U+FFFF replaced (utf8mb3 column).
     * Stored as typed: every output escapes it.
     *
     * @param string $body
     * @param int $max
     * @return string
     * @throws LocalizedException invalid UTF-8 or longer than $max
     */
    public static function cleanBody(string $body, int $max = self::MAX_BODY): string
    {
        if (!mb_check_encoding($body, 'UTF-8')) {
            throw new LocalizedException(__('The message contains invalid characters.'));
        }
        // control characters and invisible format characters (bidi overrides) go; the zero-width joiner stays (emoji)
        $body = trim(Statement::bmpOnly((string)preg_replace(['/[^\P{Cc}\n\t]+/u', '/(?!\x{200D})\p{Cf}/u'], '', str_replace("\r\n", "\n", $body))));
        if (mb_strlen($body) > $max) {
            throw new LocalizedException(__('A message can have at most %1 characters.', $max));
        }

        return $body;
    }

    /**
     * Bounds the disk used by one request (getMaxRequestFiles/Bytes) and by all requests of its order together
     * (getMaxOrderFiles/Bytes), so canceling and creating requests again gains no space.
     * Called under the lock of post(). ponytail: the first call estimates from the uploaded sizes; an image that
     * would shrink when encoded again can be refused at the very edge of a cap.
     *
     * @param int $requestId
     * @param int|null $orderId null = the order is gone, the request is its own scope
     * @param int $count new files
     * @param int $bytes new bytes
     * @throws LocalizedException
     */
    private function checkQuota(int $requestId, ?int $orderId, int $count, int $bytes): void
    {
        if ($count === 0) {
            return;
        }
        $db = $this->resource->getConnection();
        $row = $db->fetchRow($db->select()->from(['f' => $this->resource->getTableName('smcstylus_rma_file')], [
                'n' => 'COUNT(*)', 'bytes' => 'COALESCE(SUM(f.size), 0)',
                'req_n' => $db->quoteInto('COALESCE(SUM(m.request_id = ?), 0)', $requestId),
                'req_bytes' => $db->quoteInto('COALESCE(SUM(IF(m.request_id = ?, f.size, 0)), 0)', $requestId)])
            ->join(['m' => $this->resource->getTableName('smcstylus_rma_message')], 'm.message_id = f.message_id', [])
            ->join(['r' => $this->resource->getTableName('smcstylus_rma_request')], 'r.request_id = m.request_id', [])
            ->where($orderId === null ? 'r.request_id = ?' : 'r.order_id = ?', $orderId ?? $requestId));
        if ((int)$row['req_n'] + $count > $this->config->getMaxRequestFiles()
            || (int)$row['req_bytes'] + $bytes > $this->config->getMaxRequestBytes()) {
            throw new LocalizedException(__('This request has reached its limit of %1 files or %2 MB of attachments.',
                $this->config->getMaxRequestFiles(), intdiv($this->config->getMaxRequestBytes(), 1048576)));
        }
        if ((int)$row['n'] + $count > $this->config->getMaxOrderFiles()
            || (int)$row['bytes'] + $bytes > $this->config->getMaxOrderBytes()) {
            throw new LocalizedException(__('The returns of this order have reached their limit of %1 files or %2 MB of attachments.',
                $this->config->getMaxOrderFiles(), intdiv($this->config->getMaxOrderBytes(), 1048576)));
        }
    }

    /**
     * Shop message (not internal) → the customer. Customer message → the recipients, at most one email per request
     * every THROTTLE_SECONDS (the conditional UPDATE claims the slot, so two posts at once send one).
     */
    private function notify(Request $request, string $authorType, bool $internal, string $body, int $files): void
    {
        if ($authorType === 'admin') {
            $internal || $this->afterCommit->run($request, 'new_message_customer',
                fn () => $this->mailer->sendNewMessageCustomer($request, $body, $files, $this->viewToken->link($request)));

            return;
        }
        $this->afterCommit->run($request, 'new_message_admin', function () use ($request, $body, $files) {
            if (!$this->mailer->wantsAdminNew($request)) {
                return null;
            }
            $previous = $this->claimAdminSlot((int)$request->getRequestId());
            if ($previous === false) {
                return null; // an email went out less than THROTTLE_SECONDS ago
            }
            $sent = false;
            try {
                $sent = $this->mailer->sendNewMessageAdmin($request, $body, $files);
            } finally {
                // a failed send gives the slot back: the next customer message tries again
                $sent || $this->setNotified((int)$request->getRequestId(), $previous);
            }

            return $sent;
        });
    }

    /**
     * Compare-and-set on message_notified_at, so two posts at once claim the slot once.
     *
     * @return string|null|false the previous value (null = never notified), false = slot taken
     */
    private function claimAdminSlot(int $requestId)
    {
        $db = $this->resource->getConnection();
        $table = $this->resource->getTableName('smcstylus_rma_request');
        $previous = $db->fetchOne($db->select()->from($table, 'message_notified_at')->where('request_id = ?', $requestId));
        $previous = $previous === false || $previous === null ? null : (string)$previous;
        $where = ['request_id = ?' => $requestId,
            $previous === null ? 'message_notified_at IS NULL' : $db->quoteInto('message_notified_at = ?', $previous),
            'message_notified_at IS NULL OR message_notified_at <= NOW() - INTERVAL ' . self::THROTTLE_SECONDS . ' SECOND'];

        return $this->setNotified($requestId, new \Zend_Db_Expr('NOW()'), $where) === 1 ? $previous : false;
    }

    /**
     * Writes message_notified_at without touching updated_at (a message is not an edit of the request).
     *
     * @param int $requestId
     * @param mixed $value
     * @param array|null $where
     * @return int rows changed
     */
    private function setNotified(int $requestId, $value, ?array $where = null): int
    {
        return $this->resource->getConnection()->update($this->resource->getTableName('smcstylus_rma_request'),
            ['message_notified_at' => $value, 'updated_at' => new \Zend_Db_Expr('updated_at')], $where ?? ['request_id = ?' => $requestId]);
    }
}
