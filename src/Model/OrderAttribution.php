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

    /**
     * @param int[] $orderIds
     * @return array<int, array{uid: ?string, consent: bool}> by order ID; orders without a row are left out
     */
    public function load(array $orderIds): array
    {
        $orderIds = array_values(array_unique(array_filter(array_map('intval', $orderIds))));
        if ($orderIds === []) {
            return [];
        }
        $connection = $this->resource->getConnection('sales');
        $select = $connection->select()
            ->from($this->resource->getTableName(self::TABLE, 'sales'), ['order_id', 'irios_uid', 'irios_consent'])
            ->where('order_id IN (?)', $orderIds);
        $rows = [];
        foreach ($connection->fetchAll($select) as $row) {
            $rows[(int) $row['order_id']] = [
                'uid' => $row['irios_uid'] !== null ? (string) $row['irios_uid'] : null,
                'consent' => (bool) $row['irios_consent'],
            ];
        }
        return $rows;
    }
}
