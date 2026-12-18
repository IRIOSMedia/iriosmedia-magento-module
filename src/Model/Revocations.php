<?php
declare(strict_types=1);

namespace Irios\Media\Model;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Stdlib\DateTime\DateTime;

/**
 * Consent withdrawals, in the module's own table irios_media_revocation, for the IRIOS Media sync service to erase
 * the shopper in IRIOS Media (Feed::revocations). Only hashed uids and the IRIOS browser id are kept, never an email
 * or a phone in the clear.
 *
 * A withdrawal of a logged-in customer also makes "no" their last answer (CustomerConsent). The same withdrawal sent
 * again, with no consent given in between, is recorded once. For a customer who already withdrew, that holds whatever
 * the browser: another tab that still had the old consent sends it again without a browser id (the first one cleared
 * the irs1P cookie), and only a browser id not recorded yet is new.
 *
 * The table is a mailbox for the sync service, which reads it every few minutes, not an archive: a daily cron job
 * deletes the rows older than 90 days (purge). A row's age counts from the last time the storefront sent that
 * withdrawal: a repeat refreshes it instead of adding a row, so a browser that keeps sending it (a cookie the
 * storefront could not clear) still finds its row and is never recorded twice, even across purges.
 */
class Revocations
{
    public const TABLE = 'irios_media_revocation';

    /** Days a revocation row is kept after the storefront last sent it */
    public const RETENTION_DAYS = 90;

    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly CustomerConsent $customerConsent,
        private readonly DateTime $date
    ) {
    }

    /**
     * @param array<string, string> $uids keyed as the sync API serves them (Identity::keyed), without browser_id
     * @return bool whether a new revocation was recorded
     */
    public function record(int $storeId, ?int $customerId, array $uids, ?string $browserId): bool
    {
        $customerId = $customerId ?: null;
        if ($customerId === null && $browserId === null) {
            return false; // nobody to erase
        }
        $answeredNo = $customerId !== null && $this->customerConsent->answer($customerId) === false;
        // The customer's erasure was already asked for when they withdrew: saying no again asks for nothing new about
        // them. It happens when another tab that still had the old consent learns of the "no": its request has no
        // browser id any more, the first one cleared the cookie
        $customerErased = $customerId !== null && $this->customerConsent->withdrawn($customerId);
        if ($customerId !== null) {
            $this->customerConsent->remember($customerId, false, CustomerConsent::SOURCE_REVOCATION);
        }
        // A new consent gives a new browser id (the old cookie is cleared) and makes the customer's answer "yes" again
        if ($customerId === null || $answeredNo) {
            $recorded = $this->recorded($storeId, $customerId, $browserId, $customerErased && $browserId === null);
            if ($recorded !== null) {
                $this->refresh($recorded);
                return false;
            }
        }
        if ($customerErased) {
            if ($browserId === null) {
                return false; // nothing left to erase
            }
            $uids = []; // only the browser: a cookie set after the customer's withdrawal
        }
        $this->resource->getConnection()->insert($this->resource->getTableName(self::TABLE), [
            'store_id' => $storeId,
            'customer_id' => $customerId,
            'crm' => $uids['crm'] ?? null,
            'email_sha256' => $uids['email_sha256'] ?? null,
            'phone_sha256' => $uids['phone_sha256'] ?? null,
            'browser_id' => $browserId,
            'last_requested_at' => $this->now(),
        ]);
        return true;
    }

    /**
     * Deletes the rows the storefront has not sent for RETENTION_DAYS. The sync service has read them long before.
     *
     * @return int rows deleted
     */
    public function purge(): int
    {
        $before = gmdate('Y-m-d H:i:s', $this->date->gmtTimestamp() - self::RETENTION_DAYS * 86400);
        return $this->resource->getConnection()->delete(
            $this->resource->getTableName(self::TABLE),
            ['last_requested_at < ?' => $before]
        );
    }

    /** The ID of the same withdrawal already recorded (anyBrowser: the customer's, whatever its browser), or null. */
    private function recorded(int $storeId, ?int $customerId, ?string $browserId, bool $anyBrowser = false): ?int
    {
        $connection = $this->resource->getConnection();
        $select = $connection->select()
            ->from($this->resource->getTableName(self::TABLE), ['revocation_id'])
            ->where('store_id = ?', $storeId)
            ->order('revocation_id DESC')
            ->limit(1);
        $customerId === null ? $select->where('customer_id IS NULL') : $select->where('customer_id = ?', $customerId);
        if (!$anyBrowser) {
            $browserId === null ? $select->where('browser_id IS NULL') : $select->where('browser_id = ?', $browserId);
        }
        $id = $connection->fetchOne($select);
        return $id === false || $id === null ? null : (int) $id;
    }

    /**
     * The withdrawal was sent again: its row starts its RETENTION_DAYS again. revoked_at stays, so the sync service
     * does not read it twice.
     */
    private function refresh(int $revocationId): void
    {
        $this->resource->getConnection()->update(
            $this->resource->getTableName(self::TABLE),
            ['last_requested_at' => $this->now()],
            ['revocation_id = ?' => $revocationId]
        );
    }

    /** Now, as a database date (UTC) */
    private function now(): string
    {
        return gmdate('Y-m-d H:i:s', $this->date->gmtTimestamp());
    }
}
