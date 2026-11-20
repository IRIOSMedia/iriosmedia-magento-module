<?php
declare(strict_types=1);

namespace Irios\Media\Test\Unit\Model;

use Irios\Media\Model\UpdateChecker;
use Irios\Media\Model\Version;
use Magento\AdminNotification\Model\Inbox;
use Magento\AdminNotification\Model\InboxFactory;
use Magento\Framework\App\CacheInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\HTTP\Client\Curl;
use Magento\Framework\HTTP\Client\CurlFactory;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

class UpdateCheckerTest extends TestCase
{
    /** @var array */
    private array $cache = [];
    /** @var int */
    private int $requests = 0;
    /** @var array */
    private array $notices = [];

    private function checker(string $installed, string $tag, bool $enabled = true): UpdateChecker
    {
        $cache = $this->createMock(CacheInterface::class);
        $cache->method('load')->willReturnCallback(fn ($key) => $this->cache[$key] ?? false);
        $cache->method('save')->willReturnCallback(function ($value, $key) {
            $this->cache[$key] = $value;
            return true;
        });
        $curl = $this->createMock(Curl::class);
        $curl->method('get')->willReturnCallback(function () {
            $this->requests++;
        });
        $curl->method('getStatus')->willReturn(200);
        $curl->method('getBody')->willReturn(json_encode(['tag_name' => $tag, 'html_url' => 'https://github.com/r/' . $tag]));
        $curlFactory = $this->createMock(CurlFactory::class);
        $curlFactory->method('create')->willReturn($curl);
        $inbox = $this->createMock(Inbox::class);
        $inbox->method('parse')->willReturnCallback(function (array $items) use ($inbox) {
            $this->notices[] = $items[0];
            return $inbox;
        });
        $inboxFactory = $this->createMock(InboxFactory::class);
        $inboxFactory->method('create')->willReturn($inbox);
        $config = $this->createMock(ScopeConfigInterface::class);
        $config->method('isSetFlag')->willReturn($enabled);
        $version = $this->createMock(Version::class);
        $version->method('installed')->willReturn($installed);
        return new UpdateChecker($cache, $curlFactory, $inboxFactory, $config, $version, new NullLogger());
    }

    public function testANewerReleaseIsNotifiedOnceAndCheckedAtMostEvery12Hours(): void
    {
        $checker = $this->checker('1.1.0', '1.2.0');
        $checker->check();
        $checker->check(); // cached: no second request
        $this->assertSame(1, $this->requests);
        $this->assertCount(1, $this->notices);
        $this->assertSame('IRIOS Media for Magento 1.2.0 is available', $this->notices[0]['title']);
        $this->assertSame('https://github.com/r/1.2.0', $this->notices[0]['url']);
        $this->assertArrayNotHasKey('internal', $this->notices[0]); // so that Magento adds it only once
        $this->assertSame(['version' => '1.2.0', 'url' => 'https://github.com/r/1.2.0'], $checker->latest());
    }

    public function testNoNoticeForTheSameVersionOrWhenTurnedOff(): void
    {
        $this->checker('1.2.0', '1.2.0')->check();
        $this->assertSame([], $this->notices);
        $this->cache = [];
        $this->requests = 0;
        $this->checker('1.1.0', '1.2.0', false)->check();
        $this->assertSame(0, $this->requests);
    }
}
