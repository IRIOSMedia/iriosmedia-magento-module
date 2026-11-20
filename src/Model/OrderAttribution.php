<?php
declare(strict_types=1);

namespace Irios\Media\Model;

use Magento\Framework\App\ResourceConnection;

/**
 * IRIOS Media attribution of the orders (IRIOS browser id and consent), kept in the module's own table
 * irios_media_order so that Magento core tables are not altered. One row per order, deleted with it.
 */
class OrderAttribution
{
    public const TABLE = 'irios_media_order';

    public function __construct(private readonly ResourceConnection $resource)
    {
    }

    public function save(int $orderId, bool $consent, ?string $uid): void
    {
        $connection = $this->resource->getConnection('sales');
        $connection->insertOnDuplicate(
            $this->resource->getTableName(self::TABLE, 'sales'),
            ['order_id' => $orderId, 'irios_uid' => $uid, 'irios_consent' => $consent ? 1 : 0],
            ['irios_uid', 'irios_consent']
        );
    }
}
