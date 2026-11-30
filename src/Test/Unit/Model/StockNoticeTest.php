<?php
declare(strict_types=1);

namespace Irios\Media\Test\Unit\Model;

use Irios\Media\Model\Settings;
use Irios\Media\Model\StockNotice;
use Irios\Media\Model\SyncSecret;
use Irios\Media\Observer\OrderStockNotice;
use Magento\Framework\DataObject;
use Magento\Framework\Event\Observer;
use Magento\Framework\HTTP\Client\Curl;
use Magento\Framework\HTTP\Client\CurlFactory;
use Magento\Sales\Model\Order;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;

/**
 * Stock notices: when an order is placed, the products whose stock it took go to the IRIOS Media sync service, signed
 * with a secret the module generates and the service reads through GET /V1/irios-media/v1/sync. Nothing to configure,
 * and the checkout never breaks.
 */
class StockNoticeTest extends TestCase
{
    private const SECRET = 'generated-by-the-module-0123456789abcdef';

    /** @var list<array{url:string, body:string, headers:array, timeout:int}> */
    private array $calls = [];
    /** @var list<string> */
    private array $warnings = [];

    private function notice(bool $configured = true, int $status = 202, ?\Throwable $failure = null): StockNotice
    {
        $settings = $this->createMock(Settings::class);
        $settings->method('get')->willReturn([
            'configured' => $configured,
            'jsDomain' => 'shop.iriosmedia.online',
            'storeId' => 42,
        ]);
        $secret = $this->createMock(SyncSecret::class);
        $secret->method('get')->willReturn(self::SECRET);
        $curlFactory = $this->createMock(CurlFactory::class);
        $curlFactory->method('create')->willReturnCallback(function () use ($status, $failure) {
            $call = ['url' => '', 'body' => '', 'headers' => [], 'timeout' => 0];
            $curl = $this->createMock(Curl::class);
            $curl->method('setTimeout')->willReturnCallback(function ($seconds) use (&$call) {
                $call['timeout'] = $seconds;
            });
            $curl->method('addHeader')->willReturnCallback(function ($name, $value) use (&$call) {
                $call['headers'][$name] = $value;
            });
            $curl->method('post')->willReturnCallback(function ($url, $body) use (&$call, $failure) {
                if ($failure !== null) {
                    throw $failure;
                }
                $call['url'] = $url;
                $call['body'] = $body;
                $this->calls[] = &$call;
            });
            $curl->method('getStatus')->willReturn($status);
            return $curl;
        });
        $store = $this->createMock(StoreInterface::class);
        $store->method('getId')->willReturn(1);
        $storeManager = $this->createMock(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);
        $logger = new class ($this->warnings) extends AbstractLogger {
            public function __construct(private array &$warnings)
            {
            }

            public function log($level, $message, array $context = []): void
            {
                $this->warnings[] = (string) $message;
            }
        };
        return new StockNotice($settings, $secret, $curlFactory, $storeManager, $logger);
    }

    /** @param list<int> $productIds */
    private function order(array $productIds): Order
    {
        $order = $this->getMockBuilder(Order::class)->disableOriginalConstructor()
            ->onlyMethods(['getAllItems', 'getStoreId', 'getIncrementId'])->getMock();
        $order->method('getAllItems')->willReturn(array_map(
            fn (int $id) => new DataObject(['product_id' => $id]),
            $productIds
        ));
        $order->method('getStoreId')->willReturn(1);
        $order->method('getIncrementId')->willReturn('000000101');
        return $order;
    }

    public function testGoesToTheIriosMediaDomainWithTheStoreId(): void
    {
        $this->assertSame('https://shop.iriosmedia.online/v1/webhooks/magento/42', $this->notice()->url(1));
        $this->assertSame('', $this->notice(false)->url(1));
    }

    public function testSendsTheProductsOfTheOrderOnceEachSignedWithTheSecret(): void
    {
        // A configurable line has two items: the configurable (10) and the simple product sold (47)
        $this->assertTrue($this->notice()->send($this->order([10, 47, 10, 48])));

        $this->assertCount(1, $this->calls);
        $call = $this->calls[0];
        $this->assertSame('https://shop.iriosmedia.online/v1/webhooks/magento/42', $call['url']);
        $this->assertSame(['product_ids' => ['10', '47', '48']], json_decode($call['body'], true));
        $this->assertSame(2, $call['timeout']);
        $this->assertSame('application/json', $call['headers']['Content-Type']);
        // The same signature the sync service checks: HMAC-SHA256 of the body in base64
        $this->assertSame(
            base64_encode(hash_hmac('sha256', $call['body'], self::SECRET, true)),
            $call['headers']['X-Irios-Signature']
        );
    }

    public function testNeverBreaksTheCheckoutAFailureIsOnlyLogged(): void
    {
        $this->assertFalse($this->notice(true, 202, new \RuntimeException('connection refused'))->send($this->order([47])));
        $this->assertFalse($this->notice(true, 401)->send($this->order([47])));
        $this->assertCount(2, $this->warnings);
        $this->assertStringContainsString('connection refused', $this->warnings[0]);
        $this->assertStringContainsString('401', $this->warnings[1]);
    }

    public function testSendsNothingWithoutIriosMediaSetUpOrWithoutProducts(): void
    {
        $this->assertFalse($this->notice(false)->send($this->order([47])));
        $this->assertFalse($this->notice()->send($this->order([])));
        $this->assertSame([], $this->calls);
    }

    public function testGivesTheSyncServiceTheUrlAndTheSecretOrNullsWithoutIriosMedia(): void
    {
        $this->assertSame([[
            'webhook_url' => 'https://shop.iriosmedia.online/v1/webhooks/magento/42',
            'webhook_secret' => self::SECRET,
        ]], $this->notice()->sync());
        $this->assertSame([['webhook_url' => null, 'webhook_secret' => null]], $this->notice(false)->sync());
    }

    public function testTheObserverSendsEveryOrderOfAMultishippingCheckout(): void
    {
        $observer = new OrderStockNotice($this->notice());
        $observer->execute(new Observer(['event' => new DataObject(['orders' => [$this->order([47]), $this->order([48])]])]));
        $observer->execute(new Observer(['event' => new DataObject(['order' => $this->order([49])])]));

        $this->assertSame(
            [['47'], ['48'], ['49']],
            array_map(fn ($call) => json_decode($call['body'], true)['product_ids'], $this->calls)
        );
    }
}
