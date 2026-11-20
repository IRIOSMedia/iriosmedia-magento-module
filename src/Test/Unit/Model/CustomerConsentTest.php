<?php
declare(strict_types=1);

namespace Irios\Media\Test\Unit\Model;

use Irios\Media\Model\CustomerConsent;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use PHPUnit\Framework\TestCase;

/** Each customer's last answer about consent: read back as given, written only when it changes. */
class CustomerConsentTest extends TestCase
{
    /** @var array irios_media_customer, by customer ID */
    private array $table = [];

    /** @var array Rows written with insertOnDuplicate */
    private array $writes = [];

    protected function setUp(): void
    {
        $this->table = [];
        $this->writes = [];
    }

    public function testACustomerWithoutAnAnswerHasNone(): void
    {
        $this->assertNull($this->consent()->answer(7));
    }

    public function testTheLastAnswerIsKeptWithWhereItCameFrom(): void
    {
        $consent = $this->consent();
        $consent->remember(7, true, CustomerConsent::SOURCE_STOREFRONT);
        $this->assertTrue($consent->answer(7));
        $consent->remember(7, false, CustomerConsent::SOURCE_REVOCATION);
        $this->assertFalse($consent->answer(7));
        $this->assertSame([
            ['customer_id' => 7, 'consent' => 1, 'source' => 'storefront'],
            ['customer_id' => 7, 'consent' => 0, 'source' => 'revocation'],
        ], $this->writes);
    }

    public function testTheSameAnswerAgainWritesNothing(): void
    {
        $this->table[7] = '1';
        $this->consent()->remember(7, true, CustomerConsent::SOURCE_ORDER);
        $this->assertSame([], $this->writes);
    }

    public function testAGuestHasNoAnswerToKeep(): void
    {
        $this->consent()->remember(0, true, CustomerConsent::SOURCE_ORDER);
        $this->assertSame([], $this->writes);
    }

    /** CustomerConsent over an in-memory irios_media_customer table. */
    private function consent(): CustomerConsent
    {
        $connection = $this->createMock(AdapterInterface::class);
        $customerId = null;
        $connection->method('select')->willReturnCallback(function () use (&$customerId) {
            $select = $this->createMock(Select::class);
            $select->method('from')->willReturnSelf();
            $select->method('where')->willReturnCallback(function ($condition, $value) use ($select, &$customerId) {
                $customerId = (int) $value;
                return $select;
            });
            return $select;
        });
        $connection->method('fetchOne')->willReturnCallback(function () use (&$customerId) {
            return $this->table[$customerId] ?? false;
        });
        $connection->method('insertOnDuplicate')->willReturnCallback(function ($table, array $row) {
            $this->writes[] = $row;
            $this->table[$row['customer_id']] = (string) $row['consent'];
            return 1;
        });
        $resource = $this->createMock(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($connection);
        $resource->method('getTableName')->willReturnArgument(0);
        return new CustomerConsent($resource);
    }
}
