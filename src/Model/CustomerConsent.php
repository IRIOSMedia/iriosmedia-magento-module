<?php
declare(strict_types=1);

namespace Irios\Media\Model;

use Magento\Framework\App\ResourceConnection;

/**
 * The last answer of each registered customer about IRIOS Media consent, in the module's own table
 * irios_media_customer (Magento core tables are not altered). It decides whether the customer is sent to IRIOS Media
 * (Feed::customers):
 *
 * - yes when the private content section `irios` is built with consent for the logged-in customer;
 * - no when the customer withdraws consent (Revocations);
 * - the answer of each order they place, at checkout. An order without consent after a "yes" is a withdrawal: the
 *   customer was sent to IRIOS Media and is erased there (OrderSaved, Revocations).
 *
 * A customer without a row counts with the consent of their most recent order. Only a change is written.
 */
class CustomerConsent
{
    public const TABLE = 'irios_media_customer';

    public const SOURCE_STOREFRONT = 'storefront';
    public const SOURCE_ORDER = 'order';
    public const SOURCE_REVOCATION = 'revocation';

    public function __construct(private readonly ResourceConnection $resource)
    {
    }

    /** The customer's last answer, or null if there is none yet. */
    public function answer(int $customerId): ?bool
    {
        $connection = $this->resource->getConnection();
        $value = $connection->fetchOne(
            $connection->select()
                ->from($this->resource->getTableName(self::TABLE), ['consent'])
                ->where('customer_id = ?', $customerId)
        );
        return $value === false || $value === null ? null : (bool) $value;
    }

    /**
     * Whether the customer counts as consenting: their last answer is yes or, with none yet, their most recent order
     * was placed with consent. The same rule as the customers of the sync API (Feed::customers), so it says whether
     * they are sent to IRIOS Media. $exceptOrderId: an order being placed, which does not count yet.
     */
    public function given(int $customerId, ?int $exceptOrderId = null): bool
    {
        $answer = $this->answer($customerId);
        if ($answer !== null) {
            return $answer;
        }
        $connection = $this->resource->getConnection();
        $select = $connection->select()
            ->from(['o' => $this->resource->getTableName('sales_order')], [])
            ->join(
                ['io' => $this->resource->getTableName(OrderAttribution::TABLE)],
                'io.order_id = o.entity_id',
                ['irios_consent']
            )
            ->where('o.customer_id = ?', $customerId)
            ->order(['o.created_at DESC', 'o.entity_id DESC'])
            ->limit(1);
        if ($exceptOrderId !== null) {
            $select->where('o.entity_id <> ?', $exceptOrderId);
        }
        $consent = $connection->fetchOne($select);
        return $consent !== false && $consent !== null && (bool) $consent;
    }

    /** Whether the customer's last answer is a "no" given by withdrawing consent (not by an order without consent). */
    public function withdrawn(int $customerId): bool
    {
        $connection = $this->resource->getConnection();
        $row = $connection->fetchRow(
            $connection->select()
                ->from($this->resource->getTableName(self::TABLE), ['consent', 'source'])
                ->where('customer_id = ?', $customerId)
        );
        return is_array($row) && !(bool) $row['consent'] && $row['source'] === self::SOURCE_REVOCATION;
    }

    /** Keeps the customer's answer; nothing is written when it is the one already kept. */
    public function remember(int $customerId, bool $consent, string $source): void
    {
        if ($customerId <= 0 || $this->answer($customerId) === $consent) {
            return;
        }
        $this->resource->getConnection()->insertOnDuplicate(
            $this->resource->getTableName(self::TABLE),
            ['customer_id' => $customerId, 'consent' => $consent ? 1 : 0, 'source' => $source],
            ['consent', 'source']
        );
    }
}
