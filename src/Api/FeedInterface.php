<?php
declare(strict_types=1);

namespace Irios\Media\Api;

/**
 * Read-only API for the IRIOS Media sync service (REST, resource Irios_Media::feed), scoped to the store view of the
 * URL (/rest/<store code>/V1/irios-media/...). The shopper's identifiers leave the store already hashed (SHA-256 of
 * the normalized email and of the phone in E.164) and only for orders placed with IRIOS consent: the sync service never
 * receives names, emails, phones, addresses or IP addresses. The integration token needs no access to Sales or
 * Customers.
 *
 * Lists are ordered by (updated_at, id) and paginated with an opaque cursor: follow next_cursor until it is null.
 *
 * Orders with a product of a sensitive category (Stores → Configuration → IRIOS Media → Sensitive Categories) are left
 * out: their purchase must not reach IRIOS Media. A page may then hold fewer orders than the limit.
 */
interface FeedInterface
{
    /**
     * Paid orders (state processing or complete), changed since updatedSince (ISO 8601) if given.
     *
     * @param string|null $updatedSince
     * @param string|null $cursor
     * @param int $limit
     * @return mixed
     */
    public function orders(?string $updatedSince = null, ?string $cursor = null, int $limit = 100);

    /**
     * One paid order of this store view, by its ID (entity_id); not found if it has a sensitive product.
     *
     * @param int $id
     * @return mixed
     * @throws \Magento\Framework\Exception\NoSuchEntityException if it does not exist or is not paid
     */
    public function order(int $id);

    /**
     * Registered customers of this website with at least one order placed with IRIOS consent in this store view,
     * changed (or with a new such order) since updatedSince if given.
     *
     * @param string|null $updatedSince
     * @param string|null $cursor
     * @param int $limit
     * @return mixed
     */
    public function customers(?string $updatedSince = null, ?string $cursor = null, int $limit = 100);
}
