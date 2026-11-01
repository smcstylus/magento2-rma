<?php
/**
 * SMCstylus_Rma – History logger (insert-only).
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-rma
 */

declare(strict_types=1);

namespace SMCstylus\Rma\Model;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Serialize\SerializerInterface;
use SMCstylus\Rma\Api\Data\RequestInterface;

/**
 * The history is append-only: this class has no update or delete, and nothing else writes the table.
 */
class HistoryLogger
{
    /** @var ResourceConnection */
    private ResourceConnection $resource;

    /** @var SerializerInterface */
    private SerializerInterface $serializer;

    public function __construct(ResourceConnection $resource, SerializerInterface $serializer)
    {
        $this->resource = $resource;
        $this->serializer = $serializer;
    }

    /**
     * @param RequestInterface $request
     * @param string $event
     * @param string $actorType customer|guest|admin|system
     * @param int|null $actorId
     * @param string $actorName
     * @param array $data
     * @param bool $visibleToCustomer
     * @return void
     */
    public function log(
        RequestInterface $request,
        string $event,
        string $actorType,
        ?int $actorId,
        string $actorName,
        array $data = [],
        bool $visibleToCustomer = false
    ): void {
        $this->resource->getConnection()->insert($this->resource->getTableName('smcstylus_rma_history'), [
            'request_id' => $request->getRequestId(),
            'actor_type' => $actorType,
            'actor_id' => $actorId,
            'actor_name' => $actorName,
            'event' => $event,
            'data' => $data ? $this->serializer->serialize($data) : null,
            'visible_to_customer' => $visibleToCustomer ? 1 : 0,
        ]);
    }
}
