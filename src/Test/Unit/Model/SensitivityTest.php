<?php
declare(strict_types=1);

namespace Irios\Media\Test\Unit\Model;

use Irios\Media\Model\Sensitivity;
use Magento\Catalog\Model\Product;
use Magento\Quote\Model\Quote\Item as QuoteItem;
use Magento\Quote\Model\Quote\Item\Option;
use PHPUnit\Framework\TestCase;

/**
 * What counts as sensitive (health: GDPR, art. 9; DSA, art. 26.3): the marked categories and everything under them,
 * and every product in any of them. What cannot be checked counts as sensitive.
 */
class SensitivityTest extends TestCase
{
    /** @param array<int, list<string>>|null $paths category paths of each product that exists; null: database error */
    private function sensitivity(array $marked, ?array $paths = []): Sensitivity
    {
        $sensitivity = $this->getMockBuilder(Sensitivity::class)->disableOriginalConstructor()
            ->onlyMethods(['categoryIds', 'productPaths'])->getMock();
        $sensitivity->method('categoryIds')->willReturn($marked);
        $sensitivity->method('productPaths')->willReturnCallback(
            static fn (array $ids) => $paths === null ? null : array_intersect_key($paths, array_flip($ids))
        );
        return $sensitivity;
    }

    public function testACategoryIsSensitiveIfItOrAnyCategoryAboveItIsMarked(): void
    {
        $sensitivity = $this->sensitivity([5]);
        $this->assertTrue($sensitivity->isCategoryPath('1/2/5'));
        $this->assertTrue($sensitivity->isCategoryPath('1/2/5/7/30'));
        $this->assertFalse($sensitivity->isCategoryPath('1/2/55'));
        $this->assertFalse($sensitivity->isCategoryPath('1/2/15/7'));
        $this->assertFalse($this->sensitivity([])->isCategoryPath('1/2/5'));
    }

    public function testAProductIsSensitiveIfAnyOfItsCategoriesIs(): void
    {
        $sensitivity = $this->sensitivity([7], [11 => ['1/2/5', '1/2/5/7/30'], 12 => ['1/2/5'], 13 => []]);
        $this->assertSame([11 => true], $sensitivity->sensitiveProducts([11, '12', 13]));
        $this->assertTrue($sensitivity->anySensitive([12, 11]));
        $this->assertFalse($sensitivity->anySensitive([12, 13]));
    }

    public function testWhatCannotBeCheckedIsSensitive(): void
    {
        // A product that no longer exists, a line without a product
        $sensitivity = $this->sensitivity([7], [12 => ['1/2/5']]);
        $this->assertSame([99 => true], $sensitivity->sensitiveProducts([12, 99]));
        $this->assertSame([0 => true], $sensitivity->sensitiveProducts([12, null]));
        // The catalog cannot be read
        $this->assertSame([12 => true], $this->sensitivity([7], null)->sensitiveProducts([12]));
    }

    public function testWithoutMarkedCategoriesNothingIsSensitive(): void
    {
        $sensitivity = $this->sensitivity([], null);
        $this->assertFalse($sensitivity->enabled());
        $this->assertSame([], $sensitivity->sensitiveProducts([12, 0]));
    }

    /** A cart line of a configurable: the configurable and the chosen variant both count. */
    public function testACartLineIsSensitiveThroughItsProductOrItsVariant(): void
    {
        $line = function (int $productId, ?int $variantId): QuoteItem {
            $item = $this->getMockBuilder(QuoteItem::class)->disableOriginalConstructor()
                ->onlyMethods(['getOptionByCode'])->getMock();
            $item->setData('product_id', $productId);
            $option = null;
            if ($variantId !== null) {
                $variant = $this->createMock(Product::class);
                $variant->method('getId')->willReturn($variantId);
                $option = $this->getMockBuilder(Option::class)->disableOriginalConstructor()
                    ->onlyMethods(['getProduct'])->getMock();
                $option->method('getProduct')->willReturn($variant);
            }
            $item->method('getOptionByCode')->willReturn($option);
            return $item;
        };
        $sensitivity = $this->sensitivity([7], [62 => ['1/2/5'], 47 => ['1/2/5/7'], 48 => ['1/2/5'], 63 => ['1/2/7']]);
        $this->assertTrue($sensitivity->isQuoteItemSensitive($line(62, 47)));
        $this->assertFalse($sensitivity->isQuoteItemSensitive($line(62, 48)));
        $this->assertTrue($sensitivity->isQuoteItemSensitive($line(63, 48)));
        $this->assertFalse($sensitivity->isQuoteItemSensitive($line(62, null)));
    }

    public function testTheStoredCategoriesArePositiveIdsOnce(): void
    {
        $this->assertSame([3, 7, 12], Sensitivity::parseIds('3, 7,12,7,,abc,0,-4'));
        $this->assertSame([5], Sensitivity::parseIds(['5', 'x']));
        $this->assertSame([], Sensitivity::parseIds(null));
    }
}
