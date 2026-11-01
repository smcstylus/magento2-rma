<?php
/**
 * SMCstylus_Rma – Customer feedback on a resolved request.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-rma
 */

declare(strict_types=1);

namespace SMCstylus\Rma\Model;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\LocalizedException;

/**
 * One rating (1-5) with an optional comment, once, only when the request is resolved. The request row is read
 * FOR UPDATE before the rating is checked and written, so two submits at the same moment store one.
 */
class Feedback
{
    public const MAX_COMMENT = 1000;

    /** @var ResourceConnection */
    private ResourceConnection $resource;

    /** @var HistoryLogger */
    private HistoryLogger $history;

    public function __construct(ResourceConnection $resource, HistoryLogger $history)
    {
        $this->resource = $resource;
        $this->history = $history;
    }

    /**
     * @param Request $request
     * @param string $rating "1" to "5"
     * @param string $comment plain text
     * @param string $actorType customer|guest
     * @param int|null $actorId
     * @param string $actorName
     * @return void
     * @throws LocalizedException
     */
    public function rate(Request $request, string $rating, string $comment, string $actorType, ?int $actorId, string $actorName): void
    {
        if (!preg_match('/^[1-5]$/', $rating)) {
            throw new LocalizedException(__('Please choose a rating from 1 to 5.'));
        }
        $comment = Messages::cleanBody($comment, self::MAX_COMMENT);
        $table = $this->resource->getTableName('smcstylus_rma_request');
        $db = $this->resource->getConnection();
        $own = $db->getTransactionLevel() === 0;
        $own && $db->beginTransaction();
        try {
            $row = $db->fetchRow($db->select()->from($table, ['status', 'rating'])->where('request_id = ?', $request->getRequestId())->forUpdate(true));
            if (!$row || $row['status'] !== 'resolved') {
                throw new LocalizedException(__('You can rate a request once it is resolved.'));
            }
            if ($row['rating'] !== null) {
                throw new LocalizedException(__('You have already rated this request.'));
            }
            $db->update($table, ['rating' => (int)$rating, 'rating_comment' => $comment === '' ? null : $comment,
                'rated_at' => new \Zend_Db_Expr('NOW()'), 'updated_at' => new \Zend_Db_Expr('updated_at')], ['request_id = ?' => $request->getRequestId()]);
            $this->history->log($request, 'rated', $actorType, $actorId, $actorName,
                ['rating' => (int)$rating] + ($comment !== '' ? ['comment' => $comment] : []), true);
            $own && $db->commit();
        } catch (\Throwable $e) {
            $own && $db->rollBack();
            throw $e;
        }
        $request->setData('rating', (int)$rating);
        $request->setData('rating_comment', $comment === '' ? null : $comment);
    }
}
