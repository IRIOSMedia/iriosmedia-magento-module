<?php
declare(strict_types=1);

namespace Irios\Media\Test\Unit\Model;

use Irios\Media\Model\CustomerConsent;
use Irios\Media\Model\Feed;
use Irios\Media\Model\Sensitivity;
use Irios\Media\Model\Settings;
use Irios\Media\Model\OrderAttribution;
use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Customer\Api\Data\AddressInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\Sales\Model\ResourceModel\Order\CollectionFactory as OrderCollectionFactory;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\TestCase;

/**
 * Which address of the customer the feed reads, and which shoppers it calls customers at all. The phone hash and the
 * country, region and postcode traits come from that address, so it must be the customer's default billing address and
 * never another one: a shipping address can be a present sent to somebody else, with their phone.
 */
class FeedBillingTest extends TestCase
{
    private function address(string $id): AddressInterface
    {
        $address = $this->createMock(AddressInterface::class);
        $address->method('getId')->willReturn((int) $id);
        return $address;
    }

    public function testTheDefaultBillingAddressIsTheOneUsed(): void
    {
        $shipping = $this->address('11');
        $billing = $this->address('22');

        $this->assertSame($billing, Feed::defaultBilling([$shipping, $billing], '22'));
    }

    public function testWithoutADefaultBillingAddressNoAddressIsUsed(): void
    {
        $someone_elses = $this->address('11');

        $this->assertNull(Feed::defaultBilling([$someone_elses], null));
        $this->assertNull(Feed::defaultBilling([$someone_elses], ''));
    }

    public function testADefaultThatIsNotAmongTheAddressesGivesNothing(): void
    {
        $this->assertNull(Feed::defaultBilling([$this->address('11')], '99'));
        $this->assertNull(Feed::defaultBilling([], '22'));
    }

    /**
     * Who the customer feed asks the database for, as the conditions of its query: [condition, value].
     *
     * @return list<array{0: string, 1: mixed}>
     */
    private function customerConditions(?string $updatedSince = null, ?string $cursor = null): array
    {
        $conditions = [];
        $select = $this->createMock(Select::class);
        foreach (['from', 'columns', 'group', 'order', 'limit', 'having'] as $method) {
            $select->method($method)->willReturnSelf();
        }
        foreach (['join', 'joinLeft'] as $method) {
            $select->method($method)->willReturnCallback(function (array $table, string $condition) use (&$conditions, $select) {
                $conditions[] = [$condition, array_values($table)[0]];
                return $select;
            });
        }
        $select->method('where')->willReturnCallback(function (string $condition, $value = null) use (&$conditions, $select) {
            $conditions[] = [$condition, $value];
            return $select;
        });

        $connection = $this->createMock(AdapterInterface::class);
        $connection->method('select')->willReturn($select);
        $connection->method('fetchAll')->willReturn([]);
        $connection->method('quoteInto')->willReturnCallback(
            static fn (string $text, $value) => str_replace('?', is_string($value) ? "'$value'" : (string) $value, $text)
        );
        $resource = $this->createMock(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($connection);
        $resource->method('getTableName')->willReturnArgument(0);

        $store = $this->createMock(Store::class);
        $store->method('getId')->willReturn(1);
        $store->method('getWebsiteId')->willReturn(1);
        $storeManager = $this->createMock(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);

        (new Feed(
            $this->createMock(OrderCollectionFactory::class),
            $this->createMock(CustomerRepositoryInterface::class),
            $resource,
            $storeManager,
            $this->createMock(ScopeConfigInterface::class),
            $this->createMock(Sensitivity::class),
            $this->createMock(Settings::class)
        ))->customers($updatedSince, $cursor);

        return $conditions;
    }

    /** A page of customers read from these database rows. */
    private function customerPage(array $rows, int $limit): array
    {
        $select = $this->createMock(Select::class);
        foreach (['from', 'columns', 'order', 'limit', 'where', 'join', 'joinLeft'] as $method) {
            $select->method($method)->willReturnSelf();
        }
        $connection = $this->createMock(AdapterInterface::class);
        $connection->method('select')->willReturn($select);
        $connection->method('fetchAll')->willReturn($rows);
        $resource = $this->createMock(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($connection);
        $resource->method('getTableName')->willReturnArgument(0);
        $store = $this->createMock(Store::class);
        $store->method('getWebsiteId')->willReturn(1);
        $storeManager = $this->createMock(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);
        $customers = $this->createMock(CustomerRepositoryInterface::class);
        $customers->method('getById')->willReturnCallback(function (int $id) {
            $customer = $this->createMock(\Magento\Customer\Api\Data\CustomerInterface::class);
            $customer->method('getId')->willReturn($id);
            $customer->method('getEmail')->willReturn("c$id@example.com");
            $customer->method('getAddresses')->willReturn([]);
            return $customer;
        });

        return (new Feed(
            $this->createMock(OrderCollectionFactory::class),
            $customers,
            $resource,
            $storeManager,
            $this->createMock(ScopeConfigInterface::class),
            $this->createMock(Sensitivity::class),
            $this->createMock(Settings::class)
        ))->customers(null, null, $limit)[0];
    }

    /** Orders play no part in who is a customer: a registered customer with no order at all is listed too. */
    public function testACustomerNeedsNoOrder(): void
    {
        $conditions = $this->customerConditions();

        $this->assertEmpty(array_filter($conditions, static fn (array $c) => $c[1] === 'sales_order'));
        $this->assertEmpty(array_filter($conditions, static fn (array $c) => str_contains($c[0], 'o.state')));
        $this->assertEmpty(array_filter($conditions, static fn (array $c) => str_contains($c[0], 'o.store_id')));
        $this->assertContains(['c.website_id = ?', 1], $conditions);
    }

    /**
     * The customer's last answer counts (irios_media_customer): yes on the storefront, no when withdrawn, or the
     * answer of each order; without one, the consent of their most recent order. A "no" is never listed.
     */
    public function testOnlyCustomersWhoseLastAnswerIsYesAreCustomers(): void
    {
        $conditions = $this->customerConditions();

        $this->assertContains(['ic.customer_id = c.entity_id', CustomerConsent::TABLE], $conditions);
        $this->assertContains(['lio.order_id = lo.entity_id', OrderAttribution::TABLE], $conditions);
        $this->assertContains(['lo.customer_id = c.entity_id', null], $conditions);
        $this->assertNotEmpty(array_filter(
            $conditions,
            static fn (array $c) => str_starts_with($c[0], 'COALESCE(ic.consent, (') && str_ends_with($c[0], ')) = 1')
        ));
        $this->assertEmpty(array_filter($conditions, static fn (array $c) => str_contains($c[0], 'io.irios_consent = 1')));
    }

    /**
     * The incremental feed: a customer whose answer turns yes (the irios_media_customer row's update time) is
     * picked up by updatedSince and by the cursor, even without any order.
     */
    public function testAnAnswerTurningYesIsAChangeOfTheCustomer(): void
    {
        $changed = 'GREATEST(c.updated_at, COALESCE(ic.updated_at, c.updated_at))';
        $cursor = rtrim(strtr(base64_encode('2026-11-20 10:00:00|42'), '+/', '-_'), '=');

        $this->assertContains(
            ["$changed > '2026-11-20 10:00:00' OR ($changed = '2026-11-20 10:00:00' AND c.entity_id > 42)", null],
            $this->customerConditions(null, $cursor)
        );
        $this->assertContains(
            ["$changed > '2026-11-20 09:59:59' OR ($changed = '2026-11-20 09:59:59' AND c.entity_id > " . PHP_INT_MAX . ')', null],
            $this->customerConditions('2026-11-20T10:00:00Z')
        );
    }

    public function testTheChangeDateIsReturnedAsTheCustomersUpdatedAtAndCursor(): void
    {
        $rows = [
            ['entity_id' => '5', 'created_at' => '2026-01-01 00:00:00', 'changed_at' => '2026-11-20 10:00:00'],
            ['entity_id' => '6', 'created_at' => '2026-01-01 00:00:00', 'changed_at' => '2026-11-20 11:00:00'],
        ];
        $page = $this->customerPage($rows, 1);

        $this->assertSame('5', $page['data'][0]['id']);
        $this->assertSame('2026-11-20T10:00:00Z', $page['data'][0]['updated_at']);
        $this->assertSame('2026-11-20 10:00:00|5', base64_decode(strtr($page['next_cursor'], '-_', '+/')));
    }
}
