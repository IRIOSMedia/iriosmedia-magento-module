<?php
declare(strict_types=1);

namespace Irios\Media\Test\Unit\Model;

use Irios\Media\Model\Prices;
use Magento\Framework\DataObject;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Tax\Model\Calculation;
use Magento\Tax\Model\Config as TaxConfig;
use Magento\Tax\Model\TaxClass\Source\Product as ProductTaxClasses;
use PHPUnit\Framework\TestCase;

/**
 * What the sync service is given to send the catalog prices as the shopper sees them: the store view's tax settings
 * and the rate of each product tax class, from Magento's own tax calculation.
 */
class PricesTest extends TestCase
{
    /** @var Calculation&\PHPUnit\Framework\MockObject\MockObject */
    private Calculation $calculation;

    /** @var Store&\PHPUnit\Framework\MockObject\MockObject */
    private Store $store;

    /**
     * @param array<int, float> $rates destination rate by product tax class
     * @param array<int, float> $storeRates origin rate by product tax class
     */
    private function prices(
        int $displayType,
        bool $includesTax,
        array $rates,
        array $storeRates,
        bool $crossBorder = false
    ): array {
        $this->store = $this->createMock(Store::class);
        $storeManager = $this->createMock(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($this->store);

        $config = $this->createMock(TaxConfig::class);
        $config->method('getPriceDisplayType')->with($this->store)->willReturn($displayType);
        $config->method('priceIncludesTax')->with($this->store)->willReturn($includesTax);
        $config->method('crossBorderTradeEnabled')->with($this->store)->willReturn($crossBorder);

        $this->calculation = $this->createMock(Calculation::class);
        $this->calculation->method('getRateRequest')->with(null, null, null, $this->store)->willReturn(
            new DataObject(['country_id' => 'ES', 'region_id' => '139', 'postcode' => '*', 'customer_class_id' => 3])
        );
        $this->calculation->method('getRate')->willReturnCallback(
            fn (DataObject $r) => $rates[(int) $r->getProductClassId()] ?? 0
        );
        $this->calculation->method('getStoreRate')->willReturnCallback(
            fn (DataObject $r, $s) => $s === $this->store ? ($storeRates[(int) $r->getProductClassId()] ?? 0) : -1
        );

        $classes = $this->createMock(ProductTaxClasses::class);
        $classes->method('getAllOptions')->with(false)->willReturn([
            ['value' => '2', 'label' => 'Taxable Goods'],
            ['value' => '5', 'label' => 'Reduced'],
            ['value' => '7', 'label' => 'Books'],
        ]);

        $result = (new Prices($storeManager, $config, $this->calculation, $classes))->prices();
        $this->assertCount(1, $result, 'Wrapped in a one-element list, so that Magento keeps the keys');
        return $result[0];
    }

    public function testRatesOfEveryProductTaxClassAtTheDefaultDestinationAndAtTheOrigin(): void
    {
        $data = $this->prices(
            TaxConfig::DISPLAY_TYPE_INCLUDING_TAX,
            true,
            [2 => 21.0, 5 => 10.0],
            [2 => 21.0, 5 => 4.0]
        );

        $this->assertSame([
            ['tax_class_id' => '2', 'name' => 'Taxable Goods', 'rate' => 21.0, 'store_rate' => 21.0],
            ['tax_class_id' => '5', 'name' => 'Reduced', 'rate' => 10.0, 'store_rate' => 4.0],
            // A class with no rule there: no tax
            ['tax_class_id' => '7', 'name' => 'Books', 'rate' => 0.0, 'store_rate' => 0.0],
        ], $data['rates']);
        $this->assertSame(['country' => 'ES', 'region_id' => '139', 'postcode' => '*'], $data['destination']);
    }

    public function testPricesEnteredWithTaxAndShownWithTax(): void
    {
        $data = $this->prices(TaxConfig::DISPLAY_TYPE_INCLUDING_TAX, true, [2 => 21.0], [2 => 21.0]);

        $this->assertTrue($data['price_includes_tax']);
        $this->assertSame('incl', $data['display']);
        $this->assertTrue($data['shown_with_tax']);
        $this->assertFalse($data['cross_border_trade']);
    }

    public function testPricesEnteredWithoutTaxAndShownWithoutTax(): void
    {
        $data = $this->prices(TaxConfig::DISPLAY_TYPE_EXCLUDING_TAX, false, [2 => 21.0], [2 => 21.0], true);

        $this->assertFalse($data['price_includes_tax']);
        $this->assertSame('excl', $data['display']);
        $this->assertFalse($data['shown_with_tax']);
        $this->assertTrue($data['cross_border_trade']);
    }

    public function testBothPricesShownCountsAsShownWithTax(): void
    {
        $data = $this->prices(TaxConfig::DISPLAY_TYPE_BOTH, false, [2 => 21.0], [2 => 21.0]);

        $this->assertSame('both', $data['display']);
        $this->assertTrue($data['shown_with_tax'], 'The price with tax is the main one');
    }

    public function testNoDefaultDestinationGivesNulls(): void
    {
        $storeManager = $this->createMock(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($this->createMock(Store::class));
        $calculation = $this->createMock(Calculation::class);
        $calculation->method('getRateRequest')->willReturn(new DataObject(['country_id' => '', 'postcode' => '']));
        $classes = $this->createMock(ProductTaxClasses::class);
        $classes->method('getAllOptions')->willReturn([]);

        $data = (new Prices($storeManager, $this->createMock(TaxConfig::class), $calculation, $classes))->prices()[0];

        $this->assertSame(['country' => null, 'region_id' => null, 'postcode' => null], $data['destination']);
        $this->assertSame([], $data['rates']);
        $this->assertSame('excl', $data['display'], 'Unknown display type: as Magento, without tax');
    }
}
