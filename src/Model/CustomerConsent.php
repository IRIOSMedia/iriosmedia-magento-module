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
 * - the answer of each order they place, at checkout.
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
