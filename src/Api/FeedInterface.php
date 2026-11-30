<?php
declare(strict_types=1);

namespace Irios\Media\Api;

/**
 * Read-only API for the IRIOS Media sync service (REST, resource Irios_Media::feed), scoped to the store view of the
 * URL (/rest/<store code>/V1/irios-media/v1/...). The shopper's identifiers leave the store already hashed (SHA-256 of
 * the normalized email and of the phone in E.164) and only for orders placed with IRIOS consent: the sync service never
 * receives names, emails, phones, addresses or IP addresses. When a shopper withdraws consent, the revocation lists
 * their hashed uids so that the sync service erases them in IRIOS Media. The integration token needs no access to Sales or
 * Customers.
 *
 * Lists are ordered by (updated_at, id) and paginated with an opaque cursor: follow next_cursor until it is null.
 *
 * Orders with a product of a sensitive category (admin menu IRIOS Media → General → Privacy) are left
 * out: their purchase must not reach IRIOS Media. A page may then hold fewer orders than the limit.
 */
interface FeedInterface
{
    /**
     * Paid orders (state processing or complete), changed since updatedSince (ISO 8601) if given. They are the orders of
     * this store view and of the other store views of its website set up with the same IRIOS Media Store ID (for
     * example, one store view per language).
     *
     * @param string|null $updatedSince
     * @param string|null $cursor
     * @param int $limit
     * @return mixed
     */
    public function orders(?string $updatedSince = null, ?string $cursor = null, int $limit = 100);

    /**
     * One paid order of this IRIOS Media store (see orders), by its ID (entity_id); not found if it has a sensitive
     * product.
     *
     * @param int $id
     * @return mixed
     * @throws \Magento\Framework\Exception\NoSuchEntityException if it does not exist or is not paid
     */
    public function order(int $id);

    /**
     * Registered customers of this website whose last answer about IRIOS consent is yes, with or without orders,
     * changed (their account, or their answer turning yes) since updatedSince if given. The last answer is the
     * customer's own (given on the storefront while logged in, withdrawn, or at checkout); without one, the consent of
     * their most recent order. A customer whose last answer is no is never listed.
     *
     * @param string|null $updatedSince
     * @param string|null $cursor
     * @param int $limit
     * @return mixed
     */
    public function customers(?string $updatedSince = null, ?string $cursor = null, int $limit = 100);

    /**
     * Consent withdrawals in any store view of this website, revoked since updatedSince if given, ordered by
     * (revoked_at, id): [{id, revoked_at, uids: {crm?, email_sha256?, phone_sha256?, browser_id?}}]. The sync service
     * erases those uids in IRIOS Media.
     *
     * @param string|null $updatedSince
     * @param string|null $cursor
     * @param int $limit
     * @return mixed
     */
    public function revocations(?string $updatedSince = null, ?string $cursor = null, int $limit = 100);
}
