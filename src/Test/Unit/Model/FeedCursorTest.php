<?php
declare(strict_types=1);

namespace Irios\Media\Test\Unit\Model;

use Irios\Media\Model\Feed;
use Irios\Media\Model\Sensitivity;
use Irios\Media\Model\Settings;
use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\Framework\Exception\InputException;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\ResourceModel\Order\Collection;
use Magento\Sales\Model\ResourceModel\Order\CollectionFactory as OrderCollectionFactory;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\TestCase;

/**
 * How the sync service walks the orders: a page ends with the cursor to continue from, and the same row is never sent
 * twice nor skipped, which is why the cursor carries both the change date and the id.
 */
class FeedCursorTest extends TestCase
{
    /** @var list<string> the conditions the query ended up with */
    private array $conditions = [];

    /** @var list<int> the page sizes asked of the database */
    private array $limits = [];

    /** @param list<array{0: string, 1: int}> $orders updated_at and entity_id of each order in the store */
    private function feed(array $orders): Feed
    {
        $this->conditions = [];
        $this->limits = [];

        $select = $this->createMock(Select::class);
        $select->method('joinLeft')->willReturnSelf();
        $select->method('order')->willReturnSelf();
        $select->method('where')->willReturnCallback(function (string $condition) use (&$select) {
            $this->conditions[] = $condition;
            return $select;
        });
        $select->method('limit')->willReturnCallback(function (int $limit) use (&$select) {
            $this->limits[] = $limit;
            return $select;
        });

        $rows = [];
        foreach ($orders as [$updatedAt, $id]) {
            $order = $this->getMockBuilder(Order::class)->disableOriginalConstructor()
                ->onlyMethods(['getBillingAddress', 'getAllVisibleItems', 'getPayment'])->getMock();
            $order->method('getAllVisibleItems')->willReturn([]);
            $order->setData(['entity_id' => $id, 'updated_at' => $updatedAt, 'created_at' => $updatedAt]);
            $rows[] = $order;
        }

        $collection = $this->createMock(Collection::class);
        $collection->method('addFieldToFilter')->willReturnSelf();
        $collection->method('getSelect')->willReturn($select);
        $collection->method('getItems')->willReturn($rows);

        $factory = $this->createMock(OrderCollectionFactory::class);
        $factory->method('create')->willReturn($collection);

        $connection = $this->createMock(AdapterInterface::class);
        $connection->method('quoteInto')->willReturnCallback(
            static fn (string $text, $value) => str_replace('?', is_string($value) ? "'$value'" : (string) $value, $text)
        );
        $resource = $this->createMock(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($connection);
        $resource->method('getTableName')->willReturnArgument(0);

        $store = $this->createMock(Store::class);
        $store->method('getId')->willReturn(1);
        $storeManager = $this->createMock(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);

        return new Feed(
            $factory,
            $this->createMock(CustomerRepositoryInterface::class),
            $resource,
            $storeManager,
            $this->createMock(ScopeConfigInterface::class),
            $this->createMock(Sensitivity::class),
            $this->createMock(Settings::class)
        );
    }

    private function page(array $orders, ?string $updatedSince = null, ?string $cursor = null, int $limit = 100): array
    {
        return $this->feed($orders)->orders($updatedSince, $cursor, $limit)[0];
    }

    public function testThePageEndsWithTheCursorOfItsLastRow(): void
    {
        $page = $this->page([['2026-11-11 14:48:16', 10], ['2026-11-11 14:49:00', 11]], null, null, 1);

        $this->assertCount(1, $page['data']);
        $this->assertSame('10', $page['data'][0]['id']);
        $this->assertSame('2026-11-11 14:48:16|10', base64_decode(strtr($page['next_cursor'], '-_', '+/')));
    }

    /** The last page has no cursor: that is how the service knows it is done. */
    public function testTheLastPageHasNoCursor(): void
    {
        $page = $this->page([['2026-11-11 14:48:16', 10]], null, null, 10);

        $this->assertCount(1, $page['data']);
        $this->assertNull($page['next_cursor']);
    }

    public function testACursorContinuesAfterItsRowAndNotAfterItsSecond(): void
    {
        $cursor = rtrim(strtr(base64_encode('2026-11-11 14:48:16|10'), '+/', '-_'), '=');
        $this->page([], null, $cursor);

        // Rows of the very same second with a greater id are still to come: they must not be skipped
        $this->assertSame(
            ["main_table.updated_at > '2026-11-11 14:48:16' OR (main_table.updated_at = '2026-11-11 14:48:16' AND main_table.entity_id > 10)"],
            $this->conditions
        );
    }

    /** A row changed during the second the service asked about is sent again rather than lost. */
    public function testUpdatedSinceIncludesTheRowsOfThatVerySecond(): void
    {
        $this->page([], '2026-11-11T15:48:16+01:00');

        $this->assertSame(
            ["main_table.updated_at > '2026-11-11 14:48:15' OR (main_table.updated_at = '2026-11-11 14:48:15' AND main_table.entity_id > " . PHP_INT_MAX . ')'],
            $this->conditions
        );
    }

    public function testTheCursorWinsOverUpdatedSince(): void
    {
        $cursor = rtrim(strtr(base64_encode('2020-01-01 00:00:00|3'), '+/', '-_'), '=');
        $this->page([], '2026-11-11T14:48:16Z', $cursor);

        $this->assertStringContainsString("'2020-01-01 00:00:00'", $this->conditions[0]);
    }

    public function testWithoutACursorOrADateTheWholeStoreIsWalked(): void
    {
        $this->page([]);

        $this->assertSame([], $this->conditions);
    }

    /** A cursor the service did not get from this API would quietly move the window: it is refused instead. */
    public function testATamperedCursorIsRefused(): void
    {
        $this->expectException(InputException::class);
        $this->page([], null, rtrim(strtr(base64_encode("2026-11-11 14:48:16|10' OR 1=1"), '+/', '-_'), '='));
    }

    public function testACursorThatIsNotBase64IsRefused(): void
    {
        $this->expectException(InputException::class);
        $this->page([], null, 'not a cursor');
    }

    public function testADateThatIsNotADateIsRefused(): void
    {
        $this->expectException(InputException::class);
        $this->page([], 'yesterday afternoon');
    }

    /** One row over the page size is read, to tell a full page from the last one. */
    public function testThePageSizeIsClampedBetweenOneAndFiveHundred(): void
    {
        $this->page([], null, null, 100000);
        $this->assertSame([501], $this->limits);

        $this->page([], null, null, 0);
        $this->assertSame([2], $this->limits);

        $this->page([], null, null, -5);
        $this->assertSame([2], $this->limits);
    }
}
