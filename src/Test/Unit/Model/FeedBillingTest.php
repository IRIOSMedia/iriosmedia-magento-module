<?php
declare(strict_types=1);

namespace Irios\Media\Test\Unit\Model;

use Irios\Media\Model\Feed;
use Irios\Media\Model\Sensitivity;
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
    private function customerConditions(): array
    {
        $conditions = [];
        $select = $this->createMock(Select::class);
        foreach (['from', 'columns', 'group', 'order', 'limit', 'having'] as $method) {
            $select->method($method)->willReturnSelf();
        }
        $select->method('join')->willReturnCallback(function (array $table, string $condition) use (&$conditions, $select) {
            $conditions[] = [$condition, array_values($table)[0]];
            return $select;
        });
        $select->method('where')->willReturnCallback(function (string $condition, $value = null) use (&$conditions, $select) {
            $conditions[] = [$condition, $value];
            return $select;
        });

        $connection = $this->createMock(AdapterInterface::class);
        $connection->method('select')->willReturn($select);
        $connection->method('fetchAll')->willReturn([]);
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
            $this->createMock(Sensitivity::class)
        ))->customers();

        return $conditions;
    }

    /** A cancelled or still unpaid order does not make somebody a customer of IRIOS Media, as in orders(). */
    public function testOnlyPaidOrdersMakeACustomer(): void
    {
        $this->assertContains(['o.state IN (?)', Feed::PAID_STATES], $this->customerConditions());
    }

    /** Customers are built from the orders whose shopper consented: the rest are not profiled. */
    public function testOnlyOrdersWithConsentMakeACustomer(): void
    {
        $this->assertContains(
            ['io.order_id = o.entity_id AND io.irios_consent = 1', OrderAttribution::TABLE],
            $this->customerConditions()
        );
    }
}
