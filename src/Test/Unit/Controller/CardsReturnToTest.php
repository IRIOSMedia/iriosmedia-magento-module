<?php
declare(strict_types=1);

namespace Irios\Media\Test\Unit\Controller;

use Irios\Media\Controller\Ads\Cards;
use Irios\Media\Model\Settings;
use Magento\Catalog\Helper\Image as ImageHelper;
use Magento\Catalog\Model\Config as CatalogConfig;
use Magento\Catalog\Model\Product\Visibility;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;
use Magento\CatalogInventory\Helper\Stock;
use Magento\ConfigurableProduct\Model\ResourceModel\Product\Type\Configurable;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Escaper;
use Magento\Framework\Pricing\Helper\Data as PricingHelper;
use Magento\Framework\Url\EncoderInterface;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\Result\PageFactory;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Where the links of a sponsored card send the shopper back to. The cards are rendered by this endpoint, so their
 * add-to-cart and wishlist links carry its URL: the storefront replaces it with the page the cards are shown on
 * ("return"). That parameter comes from the browser, so a URL outside this store is ignored instead of followed.
 */
class CardsReturnToTest extends TestCase
{
    private const BASE = 'https://magento.test/';
    private const CURRENT = 'https://magento.test/irios/ads/cards';

    private function htmlWithReturnTo(string $return): string
    {
        $request = $this->createMock(RequestInterface::class);
        $request->method('getParam')->willReturnCallback(
            static fn (string $name) => $name === 'return' ? $return : null
        );

        $store = $this->createMock(Store::class);
        $store->method('getBaseUrl')->willReturn(self::BASE);
        $storeManager = $this->createMock(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);

        // Magento's own encoder is URL-safe base64: what matters here is that it is the same for equal URLs
        $encoder = $this->createMock(EncoderInterface::class);
        $encoder->method('encode')->willReturnCallback(static fn (string $url) => strtr(base64_encode($url), '+/=', '-_,'));
        $urlBuilder = $this->createMock(UrlInterface::class);
        $urlBuilder->method('getCurrentUrl')->willReturn(self::CURRENT);

        $cards = new Cards(
            $request,
            $this->createMock(JsonFactory::class),
            $this->createMock(PageFactory::class),
            $this->createMock(CollectionFactory::class),
            $this->createMock(CatalogConfig::class),
            $this->createMock(Visibility::class),
            $this->createMock(Stock::class),
            $this->createMock(Configurable::class),
            $this->createMock(Settings::class),
            $this->createMock(ImageHelper::class),
            $this->createMock(PricingHelper::class),
            $this->createMock(Escaper::class),
            $encoder,
            $urlBuilder,
            $storeManager,
            new NullLogger()
        );
        $html = '<a href="/checkout/cart/add/uenc/' . strtr(base64_encode(self::CURRENT), '+/=', '-_,') . '/">Add</a>';

        return (new \ReflectionMethod($cards, 'returnTo'))->invoke($cards, $html);
    }

    private function uencOf(string $url): string
    {
        return strtr(base64_encode($url), '+/=', '-_,');
    }

    public function testTheCardsGoBackToThePageTheyAreShownOn(): void
    {
        $html = $this->htmlWithReturnTo('https://magento.test/gear/bags.html?p=2');

        $this->assertStringContainsString($this->uencOf('https://magento.test/gear/bags.html?p=2'), $html);
        $this->assertStringNotContainsString($this->uencOf(self::CURRENT), $html);
    }

    /** The one thing this parameter must never do: send the shopper to somebody else's site. */
    public function testAUrlOfAnotherSiteIsIgnored(): void
    {
        foreach ([
            'https://evil.test/phishing',
            'https://magento.test.evil.test/phishing',
            'https://evil.test/?x=magento.test',
            '//evil.test/phishing',
            'http://user@evil.test/',
        ] as $return) {
            $html = $this->htmlWithReturnTo($return);
            $this->assertStringContainsString($this->uencOf(self::CURRENT), $html, $return . ' was followed');
            $this->assertStringNotContainsString('evil.test', $html, $return . ' was followed');
        }
    }

    /** Only pages: no javascript:, data: or anything else a link could be made of. */
    public function testOnlyHttpAndHttpsUrlsAreUsed(): void
    {
        foreach (['javascript:alert(1)', 'data:text/html,<script>alert(1)</script>', 'ftp://magento.test/x'] as $return) {
            $this->assertStringContainsString($this->uencOf(self::CURRENT), $this->htmlWithReturnTo($return));
        }
    }

    public function testWithoutAReturnTheCardsAreLeftAsRendered(): void
    {
        $this->assertStringContainsString($this->uencOf(self::CURRENT), $this->htmlWithReturnTo(''));
        $this->assertStringContainsString($this->uencOf(self::CURRENT), $this->htmlWithReturnTo('/gear/bags.html'));
    }
}
