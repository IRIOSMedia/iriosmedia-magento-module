<?php
declare(strict_types=1);

namespace Irios\Media\Model;

use Irios\Media\Api\FeedInterface;
use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Customer\Api\Data\AddressInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\InputException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Item;
use Magento\Sales\Model\ResourceModel\Order\CollectionFactory as OrderCollectionFactory;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;

/**
 * The IRIOS Media sync API (see FeedInterface). The identifiers are hashed here, in the store, with the same
 * normalization as the storefront (Identity): the sync service maps them to its IRIOS namespaces and sends them.
 */
class Feed implements FeedInterface
{
    /** Paid orders: the purchase is sent once they reach one of these states */
    public const PAID_STATES = [Order::STATE_PROCESSING, Order::STATE_COMPLETE];

    private const MAX_LIMIT = 500;

    public function __construct(
        private readonly OrderCollectionFactory $orders,
        private readonly CustomerRepositoryInterface $customerRepository,
        private readonly ResourceConnection $resource,
        private readonly StoreManagerInterface $storeManager,
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly Sensitivity $sensitivity,
        private readonly Settings $settings
    ) {
    }

    /** @inheritdoc */
    public function orders(?string $updatedSince = null, ?string $cursor = null, int $limit = 100)
    {
        $limit = $this->limit($limit);
        $collection = $this->paidOrders();
        $this->after($collection->getSelect(), 'main_table.updated_at', 'main_table.entity_id', $updatedSince, $cursor);
        $collection->getSelect()
            ->order(['main_table.updated_at ASC', 'main_table.entity_id ASC'])
            ->limit($limit + 1);
        $rows = array_values($collection->getItems());
        $page = array_slice($rows, 0, $limit);
        $last = end($page);
        // The cursor goes after the last order read, even if it is left out: a page may have fewer orders than the limit
        $sensitive = $this->sensitiveOrders($page);
        $data = [];
        foreach ($page as $o) {
            if (!isset($sensitive[(int) $o->getEntityId()])) {
                $data[] = $this->orderData($o);
            }
        }
        return $this->page($data, count($rows) > $limit && $last
            ? $this->cursor((string) $last->getUpdatedAt(), (int) $last->getEntityId()) : null);
    }

    /** @inheritdoc */
    public function order(int $id)
    {
        $collection = $this->paidOrders()->addFieldToFilter('main_table.entity_id', $id);
        $order = $collection->getFirstItem();
        // An order with a sensitive product does not exist for IRIOS Media: the sync service neither sends it nor retries
        if (!$order instanceof Order || !$order->getEntityId() || $this->sensitiveOrders([$order]) !== []) {
            throw new NoSuchEntityException(__('Paid order %1 not found in this IRIOS Media store.', $id));
        }
        return [['data' => $this->orderData($order)]];
    }

    /** @inheritdoc */
    public function customers(?string $updatedSince = null, ?string $cursor = null, int $limit = 100)
    {
        $limit = $this->limit($limit);
        $connection = $this->resource->getConnection();
        $store = $this->storeManager->getStore();
        // When the answer turns yes the customer counts as changed, so the incremental feed picks them up even
        // without any order. A customer with no answer of their own changes only with their account.
        $changed = 'GREATEST(c.updated_at, COALESCE(ic.updated_at, c.updated_at))';
        $select = $connection->select()
            ->from(['c' => $this->resource->getTableName('customer_entity')], ['entity_id', 'created_at'])
            ->joinLeft(['ic' => $this->resource->getTableName(CustomerConsent::TABLE)], 'ic.customer_id = c.entity_id', [])
            ->columns(['changed_at' => new \Zend_Db_Expr($changed)])
            ->where('c.website_id = ?', (int) $store->getWebsiteId())
            // The customer's last answer is yes; no order needed
            ->where('COALESCE(ic.consent, (' . $this->lastOrderConsent() . ')) = 1')
            ->order(['changed_at ASC', 'c.entity_id ASC'])
            ->limit($limit + 1);
        $this->after($select, $changed, 'c.entity_id', $updatedSince, $cursor);
        $rows = $connection->fetchAll($select);
        $page = array_slice($rows, 0, $limit);
        $data = [];
        foreach ($page as $row) {
            try {
                $customer = $this->customerRepository->getById((int) $row['entity_id']);
            } catch (NoSuchEntityException) {
                continue;
            }
            $address = self::defaultBilling($customer->getAddresses() ?? [], $customer->getDefaultBilling());
            $data[] = [
                'id' => (string) $customer->getId(),
                'created_at' => $this->iso((string) $row['created_at']),
                'updated_at' => $this->iso((string) $row['changed_at']),
                'uids' => $this->uids(
                    (int) $customer->getId(),
                    $customer->getEmail(),
                    $address?->getTelephone(),
                    $address?->getCountryId(),
                    null
                ),
                'address' => $address === null ? null : [
                    'country' => $address->getCountryId(),
                    'region' => $address->getRegion()?->getRegionCode() ?: $address->getRegion()?->getRegion(),
                    'postcode' => $address->getPostcode(),
                ],
            ];
        }
        $last = end($page);
        return $this->page($data, count($rows) > $limit && $last
            ? $this->cursor((string) $last['changed_at'], (int) $last['entity_id']) : null);
    }

    /** @inheritdoc */
    public function revocations(?string $updatedSince = null, ?string $cursor = null, int $limit = 100)
    {
        $limit = $this->limit($limit);
        $connection = $this->resource->getConnection();
        $select = $connection->select()
            ->from(
                ['r' => $this->resource->getTableName(Revocations::TABLE)],
                ['revocation_id', 'revoked_at', 'crm', 'email_sha256', 'phone_sha256', 'browser_id']
            )
            // Withdrawn in any store view of this website: the shopper is erased wherever IRIOS Media has them
            ->join(['s' => $this->resource->getTableName('store')], 's.store_id = r.store_id', [])
            ->where('s.website_id = ?', (int) $this->storeManager->getStore()->getWebsiteId())
            ->order(['r.revoked_at ASC', 'r.revocation_id ASC'])
            ->limit($limit + 1);
        $this->after($select, 'r.revoked_at', 'r.revocation_id', $updatedSince, $cursor);
        $rows = $connection->fetchAll($select);
        $page = array_slice($rows, 0, $limit);
        $data = [];
        foreach ($page as $row) {
            $data[] = [
                'id' => (string) $row['revocation_id'],
                'revoked_at' => $this->iso((string) $row['revoked_at']),
                'uids' => self::revocationUids($row),
            ];
        }
        $last = end($page);
        return $this->page($data, count($rows) > $limit && $last
            ? $this->cursor((string) $last['revoked_at'], (int) $last['revocation_id']) : null);
    }

    /**
     * The uids of a revocation row, only the ones it has: {crm?, email_sha256?, phone_sha256?, browser_id?}.
     *
     * @return array<string, string>
     */
    public static function revocationUids(array $row): array
    {
        $uids = [];
        foreach (['crm', 'email_sha256', 'phone_sha256', 'browser_id'] as $key) {
            if (isset($row[$key]) && $row[$key] !== '') {
                $uids[$key] = (string) $row[$key];
            }
        }
        return $uids;
    }

    /**
     * The consent of the customer's most recent order (c.entity_id), for a customer with no answer of their own
     * (CustomerConsent).
     */
    private function lastOrderConsent(): string
    {
        return (string) $this->resource->getConnection()->select()
            ->from(['lo' => $this->resource->getTableName('sales_order')], [])
            ->join(['lio' => $this->resource->getTableName(OrderAttribution::TABLE)], 'lio.order_id = lo.entity_id', ['irios_consent'])
            ->where('lo.customer_id = c.entity_id')
            ->order(['lo.created_at DESC', 'lo.entity_id DESC'])
            ->limit(1);
    }

    /**
     * Magento's REST output drops the keys of a top-level associative array: wrapped in a list, the response is the
     * object {"data": [...], "next_cursor": ...}.
     */
    private function page(array $data, ?string $nextCursor): array
    {
        return [['data' => $data, 'next_cursor' => $nextCursor]];
    }

    /**
     * Paid orders of this IRIOS Media store (storeViews), with their IRIOS attribution (irios_media_order).
     */
    private function paidOrders(): \Magento\Sales\Model\ResourceModel\Order\Collection
    {
        $collection = $this->orders->create();
        $collection->addFieldToFilter('main_table.store_id', ['in' => $this->storeViews()])
            ->addFieldToFilter('main_table.state', ['in' => self::PAID_STATES]);
        $collection->getSelect()->joinLeft(
            ['io' => $this->resource->getTableName(OrderAttribution::TABLE)],
            'io.order_id = main_table.entity_id',
            ['irios_media_uid' => 'io.irios_uid', 'irios_media_consent' => 'io.irios_consent']
        );
        return $collection;
    }

    /**
     * The store views whose orders belong to the IRIOS Media store of the current one: the current store view and the
     * others of its website where IRIOS Media is set up with the same Store ID, such as one store view per language.
     * Their shoppers see the same IRIOS Media store, so their purchases go to it too.
     *
     * @return list<int>
     */
    private function storeViews(): array
    {
        $current = $this->storeManager->getStore();
        $ids = [(int) $current->getId()];
        $iriosStore = $this->settings->get((int) $current->getId())['storeId'] ?? null;
        if ($iriosStore === null) {
            return $ids;
        }
        foreach ($this->storeManager->getStores() as $store) {
            $id = (int) $store->getId();
            if ($id === $ids[0] || (int) $store->getWebsiteId() !== (int) $current->getWebsiteId()) {
                continue;
            }
            $settings = $this->settings->get($id);
            if (($settings['configured'] ?? false) && ($settings['storeId'] ?? null) === $iriosStore) {
                $ids[] = $id;
            }
        }
        return $ids;
    }

    /**
     * Orders with a sensitive product (Sensitivity), whose purchase must not reach IRIOS Media: entity id => true. Every
     * line counts, the configurable and its variant; a line whose product cannot be checked makes the order sensitive.
     *
     * @param Order[] $orders
     * @return array<int, true>
     */
    private function sensitiveOrders(array $orders): array
    {
        if ($orders === [] || !$this->sensitivity->enabled()) {
            return [];
        }
        $productsOf = [];
        foreach ($orders as $o) {
            $ids = [];
            foreach ($o->getAllVisibleItems() as $item) {
                $ids[] = (int) $item->getProductId();
                foreach ($item->getChildrenItems() ?: [] as $child) {
                    $ids[] = (int) $child->getProductId();
                }
            }
            $productsOf[(int) $o->getEntityId()] = $ids;
        }
        $sensitive = $this->sensitivity->sensitiveProducts(array_merge(...array_values($productsOf)));
        $out = [];
        foreach ($productsOf as $orderId => $ids) {
            if (array_intersect_key(array_flip($ids), $sensitive) !== []) {
                $out[$orderId] = true;
            }
        }
        return $out;
    }

    /**
     * An order for IRIOS Media: amounts in the order currency; per line, the variant for configurable products. The
     * identifiers (and the billing country, region and postcode for the customer profile) only with consent.
     */
    private function orderData(Order $o): array
    {
        $consent = (bool) $o->getData('irios_media_consent');
        $billing = $o->getBillingAddress();
        $items = [];
        foreach ($o->getAllVisibleItems() as $item) {
            $line = $this->line($item);
            if ($line !== null) {
                $items[] = $line;
            }
        }
        return [
            'id' => (string) $o->getEntityId(),
            'number' => (string) $o->getIncrementId(),
            'created_at' => $this->iso((string) $o->getCreatedAt()),
            'updated_at' => $this->iso((string) $o->getUpdatedAt()),
            'state' => (string) $o->getState(),
            'consent' => $consent,
            'customer_id' => $consent && $o->getCustomerId() ? (string) $o->getCustomerId() : null,
            'uids' => $consent ? $this->uids(
                $o->getCustomerIsGuest() ? null : (int) $o->getCustomerId(),
                $o->getCustomerEmail(),
                $billing?->getTelephone(),
                $billing?->getCountryId(),
                $o->getData('irios_media_uid')
            ) : null,
            'address' => $consent && $billing ? [
                'country' => $billing->getCountryId(),
                'region' => $billing->getRegionCode() ?: $billing->getRegion(),
                'postcode' => $billing->getPostcode(),
            ] : null,
            'currency' => (string) $o->getOrderCurrencyCode(),
            'total' => $this->money($o->getGrandTotal()),
            'subtotal' => $this->money($o->getSubtotal()),
            'tax' => $this->money($o->getTaxAmount()),
            'shipping' => $this->money($o->getShippingInclTax()),
            'discount' => $this->money(abs((float) $o->getDiscountAmount())),
            // The same amounts split as IRIOS Media wants them: tax-free, with all the tax in `tax`
            'subtotal_excl_tax' => $this->money($o->getSubtotal()),
            'subtotal_incl_tax' => $this->money($o->getSubtotalInclTax()),
            'shipping_excl_tax' => $this->money($o->getShippingAmount()),
            'shipping_tax' => $this->money($o->getShippingTaxAmount()),
            'discount_excl_tax' => $this->money($this->withoutTax(
                (float) $o->getDiscountAmount(),
                (float) $o->getDiscountTaxCompensationAmount() + (float) $o->getShippingDiscountTaxCompensationAmount()
            )),
            // Names as the shopper saw them at the checkout; null when the order has none (a virtual order has no
            // shipping)
            'payment_method' => $this->paymentMethod($o),
            'shipping_method' => $this->text($o->getShippingDescription()),
            'items' => $items,
        ];
    }

    /**
     * The payment method's title kept with the order when it was placed, or the method's current title, or its code
     * when the method is no longer installed.
     */
    private function paymentMethod(Order $o): ?string
    {
        $payment = $o->getPayment();
        if (!$payment) {
            return null;
        }
        $title = $this->text($payment->getAdditionalInformation('method_title'));
        if ($title !== null) {
            return $title;
        }
        try {
            $title = $this->text($payment->getMethodInstance()->getTitle());
        } catch (\Throwable $e) {
            $title = null;
        }
        return $title ?? $this->text($payment->getMethod());
    }

    private function text(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    /**
     * A visible order line: unit price with tax before and after discounts. A configurable line is sent as its
     * variant (the simple product of its child line) with the parent's prices.
     */
    private function line(Item $item): ?array
    {
        $qty = (float) $item->getQtyOrdered();
        if ($qty <= 0) {
            return null;
        }
        $productId = (int) $item->getProductId();
        $parentId = null;
        if ($item->getProductType() === 'configurable') {
            $children = $item->getChildrenItems();
            $child = $children ? reset($children) : null;
            if ($child && $child->getProductId()) {
                $parentId = $productId;
                $productId = (int) $child->getProductId();
            }
        }
        $rowTotal = (float) $item->getRowTotalInclTax();
        $afterDiscounts = max(0.0, $rowTotal - abs((float) $item->getDiscountAmount()));
        return [
            'product_id' => (string) $productId,
            'parent_id' => $parentId === null ? null : (string) $parentId,
            'sku' => (string) $item->getSku(),
            'quantity' => (int) round($qty),
            'price' => $this->money($item->getPriceInclTax()),
            'price_after_discounts' => $this->money($afterDiscounts / $qty),
            'price_excl_tax' => $this->money($item->getPrice()),
            'price_incl_tax' => $this->money($item->getPriceInclTax()),
            'row_total_excl_tax' => $this->money($item->getRowTotal()),
            'row_total_incl_tax' => $this->money($rowTotal),
            'row_discount_excl_tax' => $this->money($this->withoutTax(
                (float) $item->getDiscountAmount(),
                (float) $item->getDiscountTaxCompensationAmount()
            )),
            'row_tax' => $this->money($item->getTaxAmount()),
        ];
    }

    /**
     * A discount without its tax, as a positive amount. When the store applies discounts on prices including tax
     * (Stores → Configuration → Sales → Tax → Calculation Settings), Magento's discount amount includes tax, and that
     * tax is kept apart as the discount tax compensation; otherwise the compensation is 0. Either way, the discount
     * without tax is the discount minus its compensation: subtotal + shipping - discount + tax = grand total, all
     * without tax but the tax.
     */
    private function withoutTax(float $discount, float $compensation): float
    {
        return max(0.0, round(abs($discount) - abs($compensation), 4));
    }

    /**
     * Hashed identifiers, with the same normalization as the storefront: phone in E.164 with its country, else the
     * store's. Keys: crm, email_sha256, phone_sha256 and browser_id (UUID of the irs1P cookie).
     *
     * @return array<string, string>
     */
    private function uids(?int $customerId, ?string $email, ?string $phone, ?string $country, mixed $browserId): array
    {
        $country = $country ?: (string) $this->scopeConfig->getValue('general/country/default', ScopeInterface::SCOPE_STORE);
        return Identity::keyed(Identity::uids($customerId ?: null, $email, Identity::e164($phone, $country)), $browserId);
    }

    /**
     * The customer's default billing address, or null. Never another one of their addresses: the phone and the
     * country, region and postcode of the traits come from here, and a shipping address can be someone else's.
     *
     * @param AddressInterface[] $addresses
     */
    public static function defaultBilling(array $addresses, ?string $defaultId): ?AddressInterface
    {
        if ($defaultId === null || $defaultId === '') {
            return null;
        }
        foreach ($addresses as $address) {
            if ((string) $address->getId() === (string) $defaultId) {
                return $address;
            }
        }
        return null;
    }

    /** Rows after the cursor, or changed after updatedSince (the cursor wins). */
    private function after(\Magento\Framework\DB\Select $select, string $date, string $id, ?string $updatedSince, ?string $cursor): void
    {
        [$since, $afterId] = $this->position($updatedSince, $cursor);
        if ($since === null) {
            return;
        }
        $connection = $this->resource->getConnection();
        $select->where(
            $connection->quoteInto("$date > ?", $since) . ' OR ('
            . $connection->quoteInto("$date = ?", $since) . ' AND '
            . $connection->quoteInto("$id > ?", $afterId) . ')'
        );
    }

    /** @return array{0: ?string, 1: int} database date (UTC) and ID to continue after */
    private function position(?string $updatedSince, ?string $cursor): array
    {
        if ($cursor !== null && $cursor !== '') {
            $decoded = base64_decode(strtr($cursor, '-_', '+/'), true);
            if ($decoded === false || preg_match('/^(\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2})\|(\d+)$/', $decoded, $m) !== 1) {
                throw new InputException(__('Invalid cursor.'));
            }
            return [$m[1], (int) $m[2]];
        }
        if ($updatedSince !== null && $updatedSince !== '') {
            try {
                $date = new \DateTimeImmutable($updatedSince);
            } catch (\Exception) {
                throw new InputException(__('Invalid updatedSince: use ISO 8601.'));
            }
            // Strictly after the second before: rows changed at that very second are included
            return [$date->setTimezone(new \DateTimeZone('UTC'))->modify('-1 second')->format('Y-m-d H:i:s'), PHP_INT_MAX];
        }
        return [null, 0];
    }

    private function cursor(string $date, int $id): string
    {
        return rtrim(strtr(base64_encode($date . '|' . $id), '+/', '-_'), '=');
    }

    private function limit(int $limit): int
    {
        return max(1, min(self::MAX_LIMIT, $limit));
    }

    /** Database dates are UTC */
    private function iso(string $date): ?string
    {
        return $date === '' ? null : (new \DateTimeImmutable($date, new \DateTimeZone('UTC')))->format('Y-m-d\TH:i:s\Z');
    }

    private function money(mixed $value): string
    {
        return number_format((float) $value, 2, '.', '');
    }
}
