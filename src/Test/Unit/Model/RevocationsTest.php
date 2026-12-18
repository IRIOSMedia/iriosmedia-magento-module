<?php
declare(strict_types=1);

namespace Irios\Media\Test\Unit\Model;

use Irios\Media\Model\CustomerConsent;
use Irios\Media\Model\Revocations;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\Framework\Stdlib\DateTime\DateTime;
use PHPUnit\Framework\TestCase;

/**
 * A consent withdrawal is recorded for IRIOS Media to erase the shopper: hashed uids and the browser id only, once
 * per withdrawal, and the customer's last answer becomes "no". The rows are a mailbox: those the storefront has not
 * sent for 90 days are deleted, and a withdrawal is still recorded once after that.
 */
class RevocationsTest extends TestCase
{
    private const UID = '3f2b1c9e-8a7d-4e6f-9b0a-1c2d3e4f5a6b';
    private const UIDS = ['crm' => '7', 'email_sha256' => 'e', 'phone_sha256' => 'p'];
    private const DAY = 86400;

    /** @var array irios_media_revocation, by revocation ID */
    private array $table = [];

    /** @var array Answers kept: [customer ID, consent, source] */
    private array $answers = [];

    /** @var array Conditions of the "already recorded?" queries */
    private array $lookups = [];

    /** @var int The clock, as a Unix timestamp */
    private int $now = 1795000000;

    /** @var ?bool The customer's last answer */
    private ?bool $answer = null;

    /** @var ?string Where the customer's last answer came from (CustomerConsent::SOURCE_*) */
    private ?string $source = null;

    protected function setUp(): void
    {
        $this->table = [];
        $this->answers = [];
        $this->lookups = [];
        $this->answer = null;
        $this->source = null;
    }

    /** Revocations over an in-memory irios_media_revocation table. */
    private function revocations(): Revocations
    {
        $connection = $this->createMock(AdapterInterface::class);
        $connection->method('select')->willReturnCallback(function () {
            $conditions = [];
            $select = $this->createMock(Select::class);
            foreach (['from', 'limit', 'order'] as $method) {
                $select->method($method)->willReturnSelf();
            }
            $select->method('where')->willReturnCallback(function (string $condition, $value = null) use ($select, &$conditions) {
                $conditions[] = [$condition, $value];
                $this->lookups[] = [$condition, $value];
                return $select;
            });
            $select->method('__toString')->willReturnCallback(static function () use (&$conditions) {
                return json_encode($conditions);
            });
            return $select;
        });
        $connection->method('fetchOne')->willReturnCallback(function (Select $select) {
            $matches = array_filter($this->table, static function (array $row) use ($select) {
                foreach (json_decode((string) $select, true) as [$condition, $value]) {
                    $ok = match ($condition) {
                        'store_id = ?' => $row['store_id'] === $value,
                        'customer_id IS NULL' => $row['customer_id'] === null,
                        'customer_id = ?' => $row['customer_id'] === $value,
                        'browser_id IS NULL' => $row['browser_id'] === null,
                        'browser_id = ?' => $row['browser_id'] === $value,
                    };
                    if (!$ok) {
                        return false;
                    }
                }
                return true;
            });
            return $matches === [] ? false : (string) max(array_keys($matches));
        });
        $connection->method('insert')->willReturnCallback(function (string $table, array $row) {
            $this->table[count($this->table) + 1] = $row;
            return 1;
        });
        $connection->method('update')->willReturnCallback(function (string $table, array $data, array $where) {
            $id = $where['revocation_id = ?'];
            $this->table[$id] = array_merge($this->table[$id], $data);
            return 1;
        });
        $connection->method('delete')->willReturnCallback(function (string $table, array $where) {
            $before = $where['last_requested_at < ?'];
            $old = array_filter($this->table, static fn (array $row) => $row['last_requested_at'] < $before);
            $this->table = array_diff_key($this->table, $old);
            return count($old);
        });
        $resource = $this->createMock(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($connection);
        $resource->method('getTableName')->willReturnArgument(0);

        $customerConsent = $this->createMock(CustomerConsent::class);
        $customerConsent->method('answer')->willReturnCallback(fn () => $this->answer);
        $customerConsent->method('remember')->willReturnCallback(function (int $id, bool $consent, string $source) {
            $this->answers[] = [$id, $consent, $source];
            if ($this->answer !== $consent) {
                $this->answer = $consent;
                $this->source = $source;
            }
        });
        $customerConsent->method('withdrawn')->willReturnCallback(
            fn () => $this->answer === false && $this->source === CustomerConsent::SOURCE_REVOCATION
        );
        $date = $this->createMock(DateTime::class);
        $date->method('gmtTimestamp')->willReturnCallback(fn () => $this->now);
        return new Revocations($resource, $customerConsent, $date);
    }

    private function at(int $timestamp): string
    {
        return gmdate('Y-m-d H:i:s', $timestamp);
    }

    public function testALoggedInCustomerIsRecordedWithTheirHashedUidsAndTheirAnswerBecomesNo(): void
    {
        $this->answer = true;
        $this->assertTrue($this->revocations()->record(1, 7, self::UIDS, self::UID));

        $this->assertSame([1 => [
            'store_id' => 1,
            'customer_id' => 7,
            'crm' => '7',
            'email_sha256' => 'e',
            'phone_sha256' => 'p',
            'browser_id' => self::UID,
            'last_requested_at' => $this->at($this->now),
        ]], $this->table);
        $this->assertSame([[7, false, CustomerConsent::SOURCE_REVOCATION]], $this->answers);
    }

    public function testAnAnonymousShopperIsRecordedWithTheBrowserIdOnly(): void
    {
        $this->assertTrue($this->revocations()->record(1, null, [], self::UID));

        $this->assertSame(
            [
                'store_id' => 1, 'customer_id' => null, 'crm' => null, 'email_sha256' => null, 'phone_sha256' => null,
                'browser_id' => self::UID, 'last_requested_at' => $this->at($this->now),
            ],
            $this->table[1]
        );
        $this->assertSame([], $this->answers);
        $this->assertContains(['customer_id IS NULL', null], $this->lookups);
        $this->assertContains(['browser_id = ?', self::UID], $this->lookups);
    }

    public function testWithNobodyToEraseNothingIsRecorded(): void
    {
        $this->assertFalse($this->revocations()->record(1, null, [], null));
        $this->assertSame([], $this->table);
    }

    /** The same withdrawal sent again (another tab, a retry), with no consent given since: recorded once. */
    public function testTheSameWithdrawalIsRecordedOnce(): void
    {
        $revocations = $this->revocations();
        $this->assertTrue($revocations->record(1, null, [], self::UID));
        $this->assertFalse($revocations->record(1, null, [], self::UID));

        $this->answer = true;
        $this->assertTrue($revocations->record(1, 7, self::UIDS, null));
        $this->assertFalse($revocations->record(1, 7, self::UIDS, null));

        $this->assertCount(2, $this->table);
    }

    /**
     * Another tab that still had the old consent learns of the "no" after the first one cleared the irs1P cookie: the
     * same withdrawal comes without a browser id. The customer is not recorded again: IRIOS Media would be asked to
     * erase them twice.
     */
    public function testARepeatFromAnotherTabWithoutTheBrowserIdIsNotRecordedAgain(): void
    {
        $revocations = $this->revocations();
        $this->answer = true;
        $this->assertTrue($revocations->record(1, 7, self::UIDS, self::UID));
        $this->now += self::DAY;

        $this->assertFalse($revocations->record(1, 7, self::UIDS, null));

        $this->assertCount(1, $this->table);
        $this->assertSame($this->at($this->now), $this->table[1]['last_requested_at'], 'the row is refreshed');
    }

    /** Once the row is purged, a repeat without a browser id still has nothing new to erase. */
    public function testARepeatWithoutTheBrowserIdAfterThePurgeIsNotRecordedEither(): void
    {
        $revocations = $this->revocations();
        $this->answer = true;
        $revocations->record(1, 7, self::UIDS, self::UID);
        $this->now += 100 * self::DAY;
        $revocations->purge();

        $this->assertFalse($revocations->record(1, 7, self::UIDS, null));
        $this->assertSame([], $this->table);
    }

    /** A browser id the customer's withdrawal did not have is new: only that browser is recorded. */
    public function testAfterAWithdrawalANewBrowserIdIsRecordedWithoutTheCustomersUids(): void
    {
        $revocations = $this->revocations();
        $this->answer = true;
        $revocations->record(1, 7, self::UIDS, null);

        $this->assertTrue($revocations->record(1, 7, self::UIDS, 'other'));

        $this->assertSame(
            ['store_id' => 1, 'customer_id' => 7, 'crm' => null, 'email_sha256' => null, 'phone_sha256' => null,
                'browser_id' => 'other', 'last_requested_at' => $this->at($this->now)],
            $this->table[2]
        );
    }

    /** A "no" given by an order without consent was never a withdrawal: a withdrawal after it is recorded. */
    public function testAWithdrawalAfterANoFromAnOrderIsRecorded(): void
    {
        $this->answer = false;
        $this->source = CustomerConsent::SOURCE_ORDER;

        $this->assertTrue($this->revocations()->record(1, 7, self::UIDS, null));
        $this->assertSame('7', $this->table[1]['crm']);
    }

    /** A repeat refreshes the row's last request, never its revocation date: the sync service does not read it twice. */
    public function testARepeatRefreshesTheRowButNotItsRevocationDate(): void
    {
        $revocations = $this->revocations();
        $revocations->record(1, null, [], self::UID);
        $this->now += 10 * self::DAY;
        $revocations->record(1, null, [], self::UID);

        $this->assertSame($this->at($this->now), $this->table[1]['last_requested_at']);
        $this->assertArrayNotHasKey('revoked_at', $this->table[1]);
    }

    /** A customer who consented again (their last answer is yes) and withdraws again: a new revocation. */
    public function testAWithdrawalAfterANewConsentIsRecordedAgain(): void
    {
        $revocations = $this->revocations();
        $this->answer = true;
        $this->assertTrue($revocations->record(1, 7, self::UIDS, null));
        $this->answer = true; // consented again
        $this->assertTrue($revocations->record(1, 7, self::UIDS, null));

        $this->assertCount(2, $this->table);
    }

    public function testThePurgeDeletesTheRowsNotSentForNinetyDays(): void
    {
        $revocations = $this->revocations();
        $revocations->record(1, null, [], 'old');
        $this->now += 30 * self::DAY;
        $revocations->record(1, null, [], 'recent');
        $this->now += 61 * self::DAY;

        $this->assertSame(1, $revocations->purge());
        $this->assertSame(['recent'], array_column($this->table, 'browser_id'));
    }

    public function testARowOfExactlyNinetyDaysIsKept(): void
    {
        $revocations = $this->revocations();
        $revocations->record(1, null, [], self::UID);
        $this->now += Revocations::RETENTION_DAYS * self::DAY;

        $this->assertSame(0, $revocations->purge());
    }

    /**
     * A browser that keeps sending the withdrawal (its cookie could not be cleared) keeps its row alive: after the
     * purge it is still recorded once.
     */
    public function testAWithdrawalStillSentIsRecordedOnceAcrossPurges(): void
    {
        $revocations = $this->revocations();
        $this->assertTrue($revocations->record(1, null, [], self::UID));
        for ($i = 0; $i < 4; $i++) {
            $this->now += 60 * self::DAY;
            $revocations->purge();
            $this->assertFalse($revocations->record(1, null, [], self::UID));
        }

        $this->answer = true;
        $this->assertTrue($revocations->record(1, 7, self::UIDS, self::UID));
        for ($i = 0; $i < 4; $i++) {
            $this->now += 60 * self::DAY;
            $revocations->purge();
            $this->assertFalse($revocations->record(1, 7, self::UIDS, self::UID));
        }

        // One row each time; the anonymous one, no longer sent, is gone by now
        $this->assertSame([7], array_column($this->table, 'customer_id'));
    }

    /** The purge only reaches rows nobody asks about any more; the other withdrawals are untouched. */
    public function testThePurgeLeavesTheDeduplicationOfTheOtherRowsIntact(): void
    {
        $revocations = $this->revocations();
        $revocations->record(1, null, [], 'gone');
        $this->now += 100 * self::DAY;
        $revocations->record(1, null, [], 'kept');
        $revocations->purge();

        $this->assertFalse($revocations->record(1, null, [], 'kept'));
        $this->assertSame(['kept'], array_column($this->table, 'browser_id'));
    }
}
