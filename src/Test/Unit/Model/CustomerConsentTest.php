<?php
declare(strict_types=1);

namespace Irios\Media\Test\Unit\Model;

use Irios\Media\Model\CustomerConsent;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use PHPUnit\Framework\TestCase;

/**
 * Each customer's last answer about consent: read back as given, written only when it changes. Whether they count as
 * consenting (their answer or, with none, their last order) and whether their "no" is a withdrawal.
 */
class CustomerConsentTest extends TestCase
{
    /** @var array irios_media_customer, by customer ID */
    private array $table = [];

    /** @var array Rows written with insertOnDuplicate */
    private array $writes = [];

    /** @var list<array{int, int, string, string}> Orders: [order ID, customer ID, created at, IRIOS consent] */
    private array $orders = [];

    protected function setUp(): void
    {
        $this->table = [];
        $this->writes = [];
        $this->orders = [];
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
        $this->table[7] = ['consent' => '1', 'source' => 'storefront'];
        $this->consent()->remember(7, true, CustomerConsent::SOURCE_ORDER);
        $this->assertSame([], $this->writes);
    }

    public function testAGuestHasNoAnswerToKeep(): void
    {
        $this->consent()->remember(0, true, CustomerConsent::SOURCE_ORDER);
        $this->assertSame([], $this->writes);
    }

    public function testAnAnswerOfTheirOwnSaysWhetherTheyCountAsConsenting(): void
    {
        $this->orders = [[1, 7, '2026-01-01 10:00:00', '1']];
        $this->table[7] = ['consent' => '0', 'source' => 'order'];
        $this->assertFalse($this->consent()->given(7));
        $this->table[7] = ['consent' => '1', 'source' => 'storefront'];
        $this->assertTrue($this->consent()->given(7));
    }

    /** With no answer of their own, the most recent order counts, as in the customers of the sync API. */
    public function testWithoutAnAnswerTheirMostRecentOrderCounts(): void
    {
        $this->orders = [[1, 7, '2026-01-01 10:00:00', '0'], [2, 7, '2026-02-01 10:00:00', '1'], [3, 8, '2026-03-01 10:00:00', '0']];
        $this->assertTrue($this->consent()->given(7));
        $this->orders[] = [4, 7, '2026-03-01 10:00:00', '0'];
        $this->assertFalse($this->consent()->given(7));
        $this->assertTrue($this->consent()->given(7, 4), 'the order being placed does not count');
        $this->assertFalse($this->consent()->given(9), 'no answer and no order');
    }

    public function testOnlyANoGivenByWithdrawingIsAWithdrawal(): void
    {
        $this->assertFalse($this->consent()->withdrawn(7));
        $this->table[7] = ['consent' => '0', 'source' => 'order'];
        $this->assertFalse($this->consent()->withdrawn(7));
        $this->table[7] = ['consent' => '1', 'source' => 'revocation'];
        $this->assertFalse($this->consent()->withdrawn(7));
        $this->table[7] = ['consent' => '0', 'source' => 'revocation'];
        $this->assertTrue($this->consent()->withdrawn(7));
    }

    /**
     * CustomerConsent over an in-memory irios_media_customer table ($table) and the orders with their IRIOS consent
     * ($orders: sales_order joined with irios_media_order).
     */
    private function consent(): CustomerConsent
    {
        $connection = $this->createMock(AdapterInterface::class);
        $connection->method('select')->willReturnCallback(function () {
            $query = new \ArrayObject(['from' => null, 'where' => []]);
            $select = $this->createMock(Select::class);
            $select->method('from')->willReturnCallback(function ($table) use ($select, $query) {
                $query['from'] = is_array($table) ? reset($table) : $table;
                return $select;
            });
            foreach (['join', 'order', 'limit'] as $method) {
                $select->method($method)->willReturnSelf();
            }
            $select->method('where')->willReturnCallback(function ($condition, $value) use ($select, $query) {
                $query['where'] = $query['where'] + [$condition => (int) $value];
                return $select;
            });
            $select->method('__toString')->willReturnCallback(static fn () => json_encode($query->getArrayCopy()));
            return $select;
        });
        $connection->method('fetchOne')->willReturnCallback(function (Select $select) {
            $query = json_decode((string) $select, true);
            if ($query['from'] === 'sales_order') {
                $orders = array_filter($this->orders, static fn (array $o) => $o[1] === $query['where']['o.customer_id = ?']
                    && $o[0] !== ($query['where']['o.entity_id <> ?'] ?? null));
                usort($orders, static fn (array $a, array $b) => [$b[2], $b[0]] <=> [$a[2], $a[0]]);
                return $orders === [] ? false : $orders[0][3];
            }
            return $this->table[$query['where']['customer_id = ?']]['consent'] ?? false;
        });
        $connection->method('fetchRow')->willReturnCallback(function (Select $select) {
            return $this->table[json_decode((string) $select, true)['where']['customer_id = ?']] ?? false;
        });
        $connection->method('insertOnDuplicate')->willReturnCallback(function ($table, array $row) {
            $this->writes[] = $row;
            $this->table[$row['customer_id']] = ['consent' => (string) $row['consent'], 'source' => $row['source']];
            return 1;
        });
        $resource = $this->createMock(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($connection);
        $resource->method('getTableName')->willReturnArgument(0);
        return new CustomerConsent($resource);
    }
}
