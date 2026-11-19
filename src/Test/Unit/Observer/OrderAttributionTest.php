<?php
declare(strict_types=1);

namespace Irios\Media\Test\Unit\Observer;

use Irios\Media\Model\Consent;
use Irios\Media\Model\OrderAttribution;
use Irios\Media\Model\Settings;
use Irios\Media\Observer\OrderPlaced;
use Irios\Media\Observer\OrderSaved;
use Magento\Framework\DataObject;
use Magento\Framework\Event\Observer;
use Magento\Framework\Stdlib\CookieManagerInterface;
use Magento\Sales\Model\Order;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/** The attribution is noted before the order is saved and written to irios_media_order once it has its ID. */
class OrderAttributionTest extends TestCase
{
    private const UID = '3f2b1c9e-8a7d-4e6f-9b0a-1c2d3e4f5a6b';

    private array $saved = [];

    private function order(): Order
    {
        $order = $this->getMockBuilder(Order::class)->disableOriginalConstructor()
            ->onlyMethods(['getStoreId', 'getEntityId'])->getMock();
        $order->method('getStoreId')->willReturn(1);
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
        (new OrderSaved($attribution, new NullLogger()))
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
}
