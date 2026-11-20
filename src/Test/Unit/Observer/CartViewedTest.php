<?php
declare(strict_types=1);

namespace Irios\Media\Test\Unit\Observer;

use Irios\Media\Model\Consent;
use Irios\Media\Model\PendingEvents;
use Irios\Media\Model\Sensitivity;
use Irios\Media\Model\Settings;
use Irios\Media\Observer\CartViewed;
use Magento\Catalog\Model\Product;
use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Framework\Event\Observer;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Item as QuoteItem;
use PHPUnit\Framework\TestCase;

/**
 * The cart view is checked line by line, as every cart event: the sensitive lines are left out and the rest is sent,
 * wherever the shopper is; with no line left, there is no event.
 */
class CartViewedTest extends TestCase
{
    /** @var array */
    private array $added = [];

    private function line(int $productId, float $price): QuoteItem
    {
        $product = $this->createMock(Product::class);
        $product->method('getId')->willReturn($productId);
        $item = $this->getMockBuilder(QuoteItem::class)->disableOriginalConstructor()
            ->onlyMethods(['getOptionByCode', 'getProduct', 'getConvertedPrice', 'getQty'])->getMock();
        $item->method('getOptionByCode')->willReturn(null);
        $item->method('getProduct')->willReturn($product);
        $item->method('getConvertedPrice')->willReturn($price);
        $item->method('getQty')->willReturn(1);
        return $item;
    }

    /** @param QuoteItem[] $items @param int[] $sensitive product IDs */
    private function view(array $items, array $sensitive): void
    {
        $settings = $this->createMock(Settings::class);
        $settings->method('isConfigured')->willReturn(true);
        $consent = $this->createMock(Consent::class);
        $consent->method('granted')->willReturn(true);
        $pending = $this->createMock(PendingEvents::class);
        $pending->method('add')->willReturnCallback(function (?array $event) {
            $this->added[] = $event;
        });
        $quote = $this->createMock(Quote::class);
        $quote->method('getAllVisibleItems')->willReturn($items);
        $checkout = $this->createMock(CheckoutSession::class);
        $checkout->method('getQuote')->willReturn($quote);
        $sensitivity = $this->createMock(Sensitivity::class);
        $sensitivity->method('isQuoteItemSensitive')->willReturnCallback(
            static fn (QuoteItem $item) => in_array((int) $item->getProduct()->getId(), $sensitive, true)
        );
        (new CartViewed($settings, $consent, $pending, $checkout, $sensitivity))->execute(new Observer());
    }

    public function testTheSensitiveLinesAreLeftOutAndTheOthersSent(): void
    {
        $this->view([$this->line(4, 5.0), $this->line(9, 12.5)], [9]);

        $this->assertSame([['id' => 'cart-view', 'products' => [['id' => '4', 'quantity' => 1, 'price' => 5.0]]]], $this->added);
    }

    public function testWithOnlySensitiveLinesThereIsNoEvent(): void
    {
        $this->view([$this->line(9, 12.5)], [9]);

        $this->assertSame([], $this->added);
    }
}
