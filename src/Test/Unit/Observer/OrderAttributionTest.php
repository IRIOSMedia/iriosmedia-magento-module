<?php
declare(strict_types=1);

namespace Irios\Media\Test\Unit\Observer;

use Irios\Media\Model\Consent;
use Irios\Media\Model\CustomerConsent;
use Irios\Media\Model\CustomerUids;
use Irios\Media\Model\OrderAttribution;
use Irios\Media\Model\Revocations;
use Irios\Media\Model\Settings;
use Irios\Media\Observer\OrderPlaced;
use Irios\Media\Observer\OrderSaved;
use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Customer\Api\Data\CustomerInterface;
use Magento\Framework\DataObject;
use Magento\Framework\Event\Observer;
use Magento\Framework\Stdlib\CookieManagerInterface;
use Magento\Sales\Model\Order;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * The attribution is noted before the order is saved and written to irios_media_order once it has its ID. A registered
 * customer who counted as consenting and orders without consent withdraws it: IRIOS Media is asked to erase them.
 */
class OrderAttributionTest extends TestCase
{
    private const UID = '3f2b1c9e-8a7d-4e6f-9b0a-1c2d3e4f5a6b';

    /** @var array */
    private array $saved = [];

    /** @var array Customers' answers kept: [customer ID, consent, source] */
    private array $answers = [];

    /** @var array Withdrawals recorded: [store ID, customer ID, uids, browser ID] */
    private array $revoked = [];

    /** @var bool Whether the customer counts as consenting before the order (CustomerConsent::given) */
    private bool $given = false;

    /** @var array Calls to CustomerConsent::given: [customer ID, order ID not counted], with the orders saved so far */
    private array $asked = [];

    private function order(?int $customerId = null): Order
    {
        $order = $this->getMockBuilder(Order::class)->disableOriginalConstructor()
            ->onlyMethods(['getStoreId', 'getEntityId'])->getMock();
        $order->method('getStoreId')->willReturn(1);
        $order->setData('customer_id', $customerId);
        $order->setData('customer_is_guest', $customerId === null ? 1 : 0);
        return $order;
    }

    private function place(Order $order, bool $consent, ?string $cookie, bool $configured = true): void
    {
        $settings = $this->createMock(Settings::class);
        $settings->method('isConfigured')->willReturn($configured);
        $consentModel = $this->createMock(Consent::class);
        $consentModel->method('granted')->willReturn($consent);
        $cookies = $this->createMock(CookieManagerInterface::class);
        $cookies->method('getCookie')->willReturn($cookie);
        (new OrderPlaced($settings, $consentModel, $cookies, new NullLogger()))
            ->execute(new Observer(['event' => new DataObject(['order' => $order])]));
    }

    private function save(Order $order): void
    {
        $attribution = $this->createMock(OrderAttribution::class);
        $attribution->method('save')->willReturnCallback(function (int $id, bool $consent, ?string $uid) {
            $this->saved[] = [$id, $consent, $uid];
        });
        $customerConsent = $this->createMock(CustomerConsent::class);
        $customerConsent->method('remember')->willReturnCallback(function (int $id, bool $consent, string $source) {
            $this->answers[] = [$id, $consent, $source];
        });
        $customerConsent->method('given')->willReturnCallback(function (int $id, ?int $except) {
            $this->asked[] = [$id, $except, count($this->saved)];
            return $this->given;
        });
        $revocations = $this->createMock(Revocations::class);
        $revocations->method('record')->willReturnCallback(function (int $store, ?int $id, array $uids, ?string $browser) {
            $this->revoked[] = [$store, $id, $uids, $browser];
            return true;
        });
        $customer = $this->createMock(CustomerInterface::class);
        $customers = $this->createMock(CustomerRepositoryInterface::class);
        $customers->method('getById')->willReturn($customer);
        $customerUids = $this->createMock(CustomerUids::class);
        $customerUids->method('of')->with($customer)->willReturn([
            ['namespace' => 'CRM', 'uid' => '5'],
            ['namespace' => 'EMAIL_SHA_256', 'uid' => 'e'],
        ]);
        (new OrderSaved($attribution, $customerConsent, $revocations, $customerUids, $customers, new NullLogger()))
            ->execute(new Observer(['event' => new DataObject(['order' => $order])]));
    }

    public function testKeepsTheBrowserIdWithConsentOnce(): void
    {
        $order = $this->order();
        $order->method('getEntityId')->willReturn(7);
        $this->place($order, true, 'fc:' . strtoupper(self::UID));
        $this->save($order);
        $this->save($order);
        $this->assertSame([[7, true, self::UID]], $this->saved);
    }

    public function testWithoutConsentOnlyTheAnswer(): void
    {
        $order = $this->order();
        $order->method('getEntityId')->willReturn(8);
        $this->place($order, false, 'fc:' . self::UID);
        $this->save($order);
        $this->assertSame([[8, false, null]], $this->saved);
    }

    public function testNothingWhenNotConfiguredOrNotFromTheCheckout(): void
    {
        $order = $this->order();
        $order->method('getEntityId')->willReturn(9);
        $this->place($order, true, 'fc:' . self::UID, false);
        $this->save($order);
        $this->save($this->order());
        $this->assertSame([], $this->saved);
    }

    /** A registered customer's order: its answer becomes the customer's last answer; a guest's order has no customer. */
    public function testTheOrderOfACustomerIsTheirLastAnswer(): void
    {
        $order = $this->order(5);
        $order->method('getEntityId')->willReturn(10);
        $this->place($order, false, null);
        $this->save($order);

        $guest = $this->order();
        $guest->method('getEntityId')->willReturn(11);
        $this->place($guest, true, null);
        $this->save($guest);

        $this->assertSame([[5, false, CustomerConsent::SOURCE_ORDER]], $this->answers);
    }

    /**
     * A customer who counted as consenting (their last answer, or their last order) and orders without consent: a
     * withdrawal with their hashed uids and no browser id, read before this order counts.
     */
    public function testAnOrderWithoutConsentAfterAYesWithdrawsIt(): void
    {
        $this->given = true;
        $order = $this->order(5);
        $order->method('getEntityId')->willReturn(12);
        $this->place($order, false, 'fc:' . self::UID);
        $this->save($order);

        $this->assertSame([[5, 12, 0]], $this->asked, 'asked without this order, before it is saved');
        $this->assertSame([[1, 5, ['crm' => '5', 'email_sha256' => 'e'], null]], $this->revoked);
        $this->assertSame([], $this->answers, 'the withdrawal makes "no" their last answer');
        $this->assertSame([[12, false, null]], $this->saved);
    }

    /** Without a "yes" before, an order without consent is only their answer; with consent nothing is withdrawn. */
    public function testOtherwiseTheOrderIsOnlyTheirAnswer(): void
    {
        $order = $this->order(5);
        $order->method('getEntityId')->willReturn(13);
        $this->place($order, false, null);
        $this->save($order);

        $this->given = true;
        $granted = $this->order(5);
        $granted->method('getEntityId')->willReturn(14);
        $this->place($granted, true, null);
        $this->save($granted);

        $this->assertSame([], $this->revoked);
        $this->assertSame([[5, false, CustomerConsent::SOURCE_ORDER], [5, true, CustomerConsent::SOURCE_ORDER]], $this->answers);
        $this->assertSame([[5, 13, 0]], $this->asked, 'only an order without consent asks');
    }

    /** A guest has no customer to withdraw. */
    public function testAGuestOrderWithdrawsNothing(): void
    {
        $this->given = true;
        $guest = $this->order();
        $guest->method('getEntityId')->willReturn(15);
        $this->place($guest, false, null);
        $this->save($guest);

        $this->assertSame([], $this->asked);
        $this->assertSame([], $this->revoked);
    }
}
