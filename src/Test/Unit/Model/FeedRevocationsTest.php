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
use Magento\Sales\Model\ResourceModel\Order\CollectionFactory as OrderCollectionFactory;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\TestCase;

/** GET /V1/irios-media/v1/revocations: what the sync service erases in IRIOS Media, with the same paging as the rest. */
class FeedRevocationsTest extends TestCase
{
    private const UID = '3f2b1c9e-8a7d-4e6f-9b0a-1c2d3e4f5a6b';

    /** @var array */
    private array $conditions = [];

    private function feed(array $rows): Feed
    {
        $select = $this->createMock(Select::class);
        foreach (['from', 'order', 'limit'] as $method) {
            $select->method($method)->willReturnSelf();
        }
        $select->method('join')->willReturnCallback(function (array $table, string $condition) use ($select) {
            $this->conditions[] = [$condition, array_values($table)[0]];
            return $select;
        });
        $select->method('where')->willReturnCallback(function (string $condition, $value = null) use ($select) {
            $this->conditions[] = [$condition, $value];
            return $select;
        });
        $connection = $this->createMock(AdapterInterface::class);
        $connection->method('select')->willReturn($select);
        $connection->method('fetchAll')->willReturn($rows);
        $connection->method('quoteInto')->willReturnCallback(
            static fn (string $text, $value) => str_replace('?', is_string($value) ? "'$value'" : (string) $value, $text)
        );
        $resource = $this->createMock(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($connection);
        $resource->method('getTableName')->willReturnArgument(0);

        $store = $this->createMock(Store::class);
        $store->method('getId')->willReturn(1);
        $store->method('getWebsiteId')->willReturn(3);
        $storeManager = $this->createMock(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);

        return new Feed(
            $this->createMock(OrderCollectionFactory::class),
            $this->createMock(CustomerRepositoryInterface::class),
            $resource,
            $storeManager,
            $this->createMock(ScopeConfigInterface::class),
            $this->createMock(Sensitivity::class),
            $this->createMock(Settings::class)
        );
    }

    private function row(int $id, string $at, array $uids): array
    {
        return ['revocation_id' => (string) $id, 'revoked_at' => $at]
            + $uids + ['crm' => null, 'email_sha256' => null, 'phone_sha256' => null, 'browser_id' => null];
    }

    public function testEachRevocationCarriesOnlyTheUidsItHas(): void
    {
        $page = $this->feed([
            $this->row(4, '2026-11-18 09:30:00', ['crm' => '7', 'email_sha256' => 'e', 'browser_id' => self::UID]),
            $this->row(5, '2026-11-18 09:31:00', ['browser_id' => self::UID]),
        ])->revocations()[0];

        $this->assertSame([
            'data' => [
                ['id' => '4', 'revoked_at' => '2026-11-18T09:30:00Z', 'uids' => ['crm' => '7', 'email_sha256' => 'e', 'browser_id' => self::UID]],
                ['id' => '5', 'revoked_at' => '2026-11-18T09:31:00Z', 'uids' => ['browser_id' => self::UID]],
            ],
            'next_cursor' => null,
        ], $page);
    }

    public function testThePageEndsWithTheCursorOfItsLastRevocation(): void
    {
        $page = $this->feed([
            $this->row(4, '2026-11-18 09:30:00', ['browser_id' => self::UID]),
            $this->row(5, '2026-11-18 09:31:00', ['browser_id' => self::UID]),
        ])->revocations(null, null, 1)[0];

        $this->assertCount(1, $page['data']);
        $this->assertSame('2026-11-18 09:30:00|4', base64_decode(strtr($page['next_cursor'], '-_', '+/')));
    }

    /** Withdrawn in any store view of the website: the shopper is erased wherever IRIOS Media has them. */
    public function testRevocationsOfEveryStoreViewOfTheWebsite(): void
    {
        $this->feed([])->revocations('2026-11-18T10:00:00+01:00');

        $this->assertContains(['s.store_id = r.store_id', 'store'], $this->conditions);
        $this->assertContains(['s.website_id = ?', 3], $this->conditions);
        $this->assertContains([
            "r.revoked_at > '2026-11-18 08:59:59' OR (r.revoked_at = '2026-11-18 08:59:59' AND r.revocation_id > "
            . PHP_INT_MAX . ')',
            null,
        ], $this->conditions);
    }
}
