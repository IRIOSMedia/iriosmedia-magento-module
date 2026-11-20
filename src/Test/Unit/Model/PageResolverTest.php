<?php
declare(strict_types=1);

namespace Irios\Media\Test\Unit\Model;

use Irios\Media\Model\PageResolver;
use Irios\Media\Model\Sensitivity;
use Magento\Catalog\Api\Data\CategoryInterface;
use Magento\Catalog\Helper\Data as CatalogHelper;
use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\Layer;
use Magento\Catalog\Model\Layer\Resolver as LayerResolver;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\ResourceModel\Category\Collection as CategoryCollection;
use Magento\Catalog\Model\ResourceModel\Category\CollectionFactory as CategoryCollectionFactory;
use Magento\ConfigurableProduct\Model\Product\Type\Configurable;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\Pricing\Amount\AmountInterface;
use Magento\Framework\Pricing\Price\PriceInterface;
use Magento\Framework\Pricing\PriceInfoInterface;
use Magento\Search\Model\Query;
use Magento\Search\Model\QueryFactory;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\TestCase;

/**
 * What the module says about the page being rendered: its IRIOS Media page type and what that type requires (the
 * category path, the search), plus the events that only depend on the catalog. A type without what it requires asks
 * for no ads at all; it never becomes another type.
 */
class PageResolverTest extends TestCase
{
    /**
     * The catalog tree of the store: id => [level, name, path], as Magento keeps it. Levels 0 and 1 are the tree root
     * and the store's root category.
     *
     * @var array<int, array{0: int, 1: string, 2: string}>
     */
    private const TREE = [
        1 => [0, 'Root Catalog', '1'],
        2 => [1, 'Default Category', '1/2'],
        5 => [2, 'Gear', '1/2/5'],
        7 => [3, 'Bags', '1/2/5/7'],
        9 => [3, 'Fitness', '1/2/5/9'],
        // Another store view's tree, and deeper than anything in this one
        20 => [4, 'Staff picks', '1/3/18/21/20'],
    ];

    /**
     * @param array{action?: string, category?: int, product?: ?Product, query?: string, root?: int,
     *     sensitive?: list<int>, paths?: array<int, list<string>>, searches?: bool} $page sensitive: the sensitive
     *     categories; paths: the category paths of each product that exists
     */
    private function resolver(array $page): PageResolver
    {
        $request = $this->createMock(HttpRequest::class);
        $request->method('getFullActionName')->willReturn($page['action'] ?? '');

        $layer = $this->createMock(Layer::class);
        $layer->method('getCurrentCategory')->willReturn(isset($page['category']) ? $this->category($page['category']) : null);
        $layerResolver = $this->createMock(LayerResolver::class);
        $layerResolver->method('get')->willReturn($layer);

        $catalogHelper = $this->createMock(CatalogHelper::class);
        $catalogHelper->method('getProduct')->willReturn($page['product'] ?? null);

        $query = $this->createMock(Query::class);
        $query->method('getQueryText')->willReturn($page['query'] ?? '');
        $queryFactory = $this->createMock(QueryFactory::class);
        $queryFactory->method('get')->willReturn($query);

        $factory = $this->createMock(CategoryCollectionFactory::class);
        $factory->method('create')->willReturnCallback(fn () => $this->categoryCollection());

        $store = $this->createMock(Store::class);
        $store->method('getRootCategoryId')->willReturn($page['root'] ?? 2);
        $storeManager = $this->createMock(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);

        $sensitivity = $this->getMockBuilder(Sensitivity::class)->disableOriginalConstructor()
            ->onlyMethods(['categoryIds', 'searches', 'productPaths'])->getMock();
        $sensitivity->method('categoryIds')->willReturn($page['sensitive'] ?? []);
        $sensitivity->method('searches')->willReturn($page['searches'] ?? false);
        $paths = $page['paths'] ?? [];
        $sensitivity->method('productPaths')->willReturnCallback(
            static fn (array $ids) => array_intersect_key($paths, array_flip($ids))
        );

        return new PageResolver($request, $layerResolver, $catalogHelper, $queryFactory, $factory, $storeManager, $sensitivity);
    }

    private function category(int $id): CategoryInterface
    {
        [$level, $name, $path] = self::TREE[$id];
        $category = $this->createMock(Category::class);
        $category->method('getId')->willReturn($id);
        $category->method('getLevel')->willReturn($level);
        $category->method('getName')->willReturn($name);
        $category->method('getPath')->willReturn($path);
        return $category;
    }

    /** The categories of the tree the collection was asked for: by id, and within the store's root category. */
    private function categoryCollection(): CategoryCollection
    {
        $ids = null;
        $under = null;
        $collection = $this->createMock(CategoryCollection::class);
        $collection->method('addAttributeToSelect')->willReturnSelf();
        $collection->method('addIsActiveFilter')->willReturnSelf();
        $collection->method('addIdFilter')->willReturnCallback(function ($filter) use (&$ids, $collection) {
            $ids = array_map('intval', (array) $filter);
            return $collection;
        });
        $collection->method('addPathsFilter')->willReturnCallback(function ($filter) use (&$under, $collection) {
            $under = (string) $filter;
            return $collection;
        });
        $collection->method('getIterator')->willReturnCallback(function () use (&$ids, &$under) {
            $items = [];
            foreach (self::TREE as $id => [, , $path]) {
                if (($ids !== null && !in_array($id, $ids, true)) || ($under !== null && !str_starts_with($path . '/', $under))) {
                    continue;
                }
                $items[] = $this->category($id);
            }
            return new \ArrayIterator($items);
        });
        return $collection;
    }

    private function product(string $type = 'simple', ?float $price = null, array $categoryIds = []): Product
    {
        $product = $this->createMock(Product::class);
        $product->method('getId')->willReturn(12);
        $product->method('getTypeId')->willReturn($type);
        $product->method('getCategoryIds')->willReturn($categoryIds);
        if ($price !== null) {
            $amount = $this->createMock(AmountInterface::class);
            $amount->method('getValue')->willReturn($price);
            $finalPrice = $this->createMock(PriceInterface::class);
            $finalPrice->method('getAmount')->willReturn($amount);
            $priceInfo = $this->createMock(PriceInfoInterface::class);
            $priceInfo->method('getPrice')->willReturn($finalPrice);
            $product->method('getPriceInfo')->willReturn($priceInfo);
        }
        return $product;
    }

    public function testEachMagentoPageGetsItsIriosPageType(): void
    {
        $this->assertSame(['pageType' => 'HOMEPAGE'], $this->resolver(['action' => 'cms_index_index'])->context());
        $this->assertSame(['pageType' => 'CHECKOUT'], $this->resolver(['action' => 'checkout_cart_index'])->context());
        $this->assertSame(['pageType' => 'CHECKOUT'], $this->resolver(['action' => 'checkout_index_index'])->context());
        $this->assertSame(['pageType' => 'CONFIRMATION'], $this->resolver(['action' => 'checkout_onepage_success'])->context());
    }

    /** A page the module does not classify (a CMS page, a customer account page) asks for no ads by itself. */
    public function testAPageTheModuleDoesNotClassifyHasNoType(): void
    {
        $this->assertSame(['pageType' => ''], $this->resolver(['action' => 'cms_page_view'])->context());
        $this->assertSame(['pageType' => ''], $this->resolver([])->context());
    }

    public function testACategoryPageCarriesTheCategoryPathWithoutTheRoots(): void
    {
        // The tree root and the store's root category are not categories a shopper ever sees
        $context = $this->resolver(['action' => 'catalog_category_view', 'category' => 7])->context();

        $this->assertSame(['pageType' => 'CATEGORY', 'category' => ['Gear', 'Bags']], $context);
    }

    /** Without the path there is no CATEGORY auction, and the page does not become something else either. */
    public function testACategoryPageWithoutAPathAsksForNoAds(): void
    {
        $this->assertSame(['pageType' => ''], $this->resolver(['action' => 'catalog_category_view'])->context());
    }

    /** The rule of every IRIOS Media integration: the deepest category and, on a tie, the one with the lowest id. */
    public function testAProductPageUsesItsDeepestCategoryAndTheLowestIdOnATie(): void
    {
        // Bags (7) and Fitness (9) are both level 3: the lowest id wins, and Gear (5) is shallower than both
        $context = $this->resolver([
            'action' => 'catalog_product_view',
            'product' => $this->product('simple', null, [5, 9, 7]),
        ])->context();

        $this->assertSame(['pageType' => 'PRODUCT_DETAIL', 'category' => ['Gear', 'Bags']], $context);
    }

    /** Categories of another store view's tree are not this store view's: they are not what the page is about. */
    public function testAProductPageIgnoresCategoriesOutsideTheStoresRootCategory(): void
    {
        $context = $this->resolver([
            'action' => 'catalog_product_view',
            'product' => $this->product('simple', null, [5, 20]),
        ])->context();

        $this->assertSame(['pageType' => 'PRODUCT_DETAIL', 'category' => ['Gear']], $context);
    }

    public function testAProductInNoCategoryAsksForNoAds(): void
    {
        $context = $this->resolver([
            'action' => 'catalog_product_view',
            'product' => $this->product('simple', null, []),
        ])->context();

        $this->assertSame(['pageType' => ''], $context);
    }

    public function testASearchPageCarriesWhatWasSearchedFor(): void
    {
        $page = ['action' => 'catalogsearch_result_index', 'query' => '  yoga bag  '];
        $this->assertSame(['pageType' => 'SEARCH', 'searchQuery' => 'yoga bag'], $this->resolver($page)->context());

        $empty = ['action' => 'catalogsearch_result_index', 'query' => '   '];
        $this->assertSame(['pageType' => ''], $this->resolver($empty)->context());
    }

    public function testTheCheckoutPageSendsItsStep(): void
    {
        $this->assertSame(
            [['id' => 'checkout-step', 'value' => 'checkout']],
            $this->resolver(['action' => 'checkout_index_index'])->events()
        );
    }

    public function testACategoryPageSendsTheCategoryViewedAsItsPath(): void
    {
        $events = $this->resolver(['action' => 'catalog_category_view', 'category' => 7])->events();

        $this->assertSame([['id' => 'category-view', 'value' => 'Gear > Bags']], $events);
    }

    public function testASearchPageSendsWhatWasSearchedFor(): void
    {
        $page = ['action' => 'catalogsearch_result_index', 'query' => ' yoga bag '];
        $this->assertSame([['id' => 'search', 'value' => 'yoga bag']], $this->resolver($page)->events());
        $this->assertSame([], $this->resolver(['action' => 'catalogsearch_result_index', 'query' => ' '])->events());
    }

    public function testAProductPageSendsTheProductViewedWithThePriceItIsShownAt(): void
    {
        $events = $this->resolver([
            'action' => 'catalog_product_view',
            'product' => $this->product('simple', 19.999),
        ])->events();

        $this->assertSame([['id' => 'product-view', 'products' => [['id' => '12', 'quantity' => 1, 'price' => 20.0]]]], $events);
    }

    /** A page the module does not classify sends nothing: the browser still sends its page-view. */
    public function testAPageTheModuleDoesNotClassifySendsNoEvents(): void
    {
        $this->assertSame([], $this->resolver(['action' => 'cms_index_index'])->events());
        $this->assertSame([], $this->resolver(['action' => 'customer_account_index'])->events());
    }

    /**
     * Magento has no default variant, so the product page stands for the first variant in stock: that is the one the
     * product-view counts, and the storefront sends another one when the shopper picks it.
     */
    public function testAConfigurableProductPageCountsAsItsFirstVariantInStock(): void
    {
        $outOfStock = $this->product('simple', 10.0);
        $outOfStock->method('isSalable')->willReturn(false);
        $inStock = $this->createMock(Product::class);
        $inStock->method('getId')->willReturn(34);
        $inStock->method('isSalable')->willReturn(true);
        $inStock->method('getPriceInfo')->willThrowException(new \RuntimeException('no price'));

        $events = $this->resolver([
            'action' => 'catalog_product_view',
            'product' => $this->configurable([$outOfStock, $inStock]),
        ])->events();

        $this->assertSame('34', $events[0]['products'][0]['id']);
    }

    public function testTheVariantsOfAConfigurableCarryTheirOptionsAndPrice(): void
    {
        $child = $this->createMock(Product::class);
        $child->method('getId')->willReturn(34);
        $child->method('getData')->willReturnCallback(static fn (string $code) => $code === 'color' ? '15' : null);

        $variants = $this->resolver([
            'action' => 'catalog_product_view',
            'product' => $this->configurable([$child]),
        ])->variants();

        $this->assertSame([['id' => '34', 'price' => null, 'options' => ['93' => '15']]], $variants);
    }

    public function testOnlyAConfigurableProductPageHasVariants(): void
    {
        $this->assertNull($this->resolver(['action' => 'catalog_product_view', 'product' => $this->product()])->variants());
        $this->assertNull($this->resolver(['action' => 'cms_index_index'])->variants());
    }

    /** @param list<Product> $children */
    private function configurable(array $children): Product
    {
        $attribute = new \Magento\Framework\DataObject();
        $attribute->setData('attribute_id', '93');
        $attribute->setData('product_attribute', new \Magento\Framework\DataObject(['attribute_code' => 'color']));

        $type = $this->createMock(Configurable::class);
        $type->method('getConfigurableAttributes')->willReturn([$attribute]);
        $type->method('getUsedProducts')->willReturn($children);

        $product = $this->createMock(Product::class);
        $product->method('getId')->willReturn(12);
        $product->method('getTypeId')->willReturn('configurable');
        $product->method('getTypeInstance')->willReturn($type);
        return $product;
    }

    /** Marking a category covers everything under it, including subcategories created after it was marked. */
    public function testAPageOfASensitiveCategoryOrOfOneUnderItIsSensitiveAndSendsNoEvents(): void
    {
        foreach ([5, 7] as $category) {
            $resolver = $this->resolver(['action' => 'catalog_category_view', 'category' => $category, 'sensitive' => [5]]);
            $this->assertTrue($resolver->sensitive());
            $this->assertSame([], $resolver->events());
            // Ads are still requested, with the page context: the storefront requests them without identifiers
            $this->assertSame('CATEGORY', $resolver->context()['pageType']);
        }
        $other = $this->resolver(['action' => 'catalog_category_view', 'category' => 9, 'sensitive' => [7]]);
        $this->assertFalse($other->sensitive());
        $this->assertSame('category-view', $other->events()[0]['id']);
    }

    public function testAProductPageIsSensitiveIfAnyOfItsCategoriesIs(): void
    {
        $page = ['action' => 'catalog_product_view', 'product' => $this->product('simple', 10.0), 'sensitive' => [7]];
        $sensitive = $this->resolver($page + ['paths' => [12 => ['1/2/5/9', '1/2/5/7']]]);
        $this->assertTrue($sensitive->sensitive());
        $this->assertSame([], $sensitive->events());

        $notSensitive = $this->resolver($page + ['paths' => [12 => ['1/2/5/9']]]);
        $this->assertFalse($notSensitive->sensitive());
        $this->assertSame('product-view', $notSensitive->events()[0]['id']);
    }

    /** A product that cannot be checked (it is not in the catalog tables) counts as sensitive. */
    public function testAProductThatCannotBeCheckedIsSensitive(): void
    {
        $this->assertTrue($this->resolver([
            'action' => 'catalog_product_view', 'product' => $this->product(), 'sensitive' => [7], 'paths' => [],
        ])->sensitive());
    }

    public function testWithoutSensitiveCategoriesNoPageIsSensitive(): void
    {
        $this->assertFalse($this->resolver(['action' => 'catalog_category_view', 'category' => 7])->sensitive());
        $this->assertFalse($this->resolver(['action' => 'catalog_product_view', 'product' => $this->product()])->sensitive());
        $this->assertFalse($this->resolver(['action' => 'cms_index_index', 'sensitive' => [5]])->sensitive());
    }

    public function testSearchesAreSensitiveOnlyWhenTheStoreSaysSo(): void
    {
        $page = ['action' => 'catalogsearch_result_index', 'query' => 'cystitis'];
        $this->assertFalse($this->resolver($page)->sensitive());
        $this->assertSame('search', $this->resolver($page)->events()[0]['id']);

        $sensitive = $this->resolver($page + ['searches' => true]);
        $this->assertTrue($sensitive->sensitive());
        $this->assertSame([], $sensitive->events());
    }

    /** The checkout step carries no product and no category: it is always sent. */
    public function testTheCheckoutStepIsSentEvenWithSensitiveCategories(): void
    {
        $this->assertSame('checkout-step', $this->resolver(['action' => 'checkout_index_index', 'sensitive' => [5]])->events()[0]['id']);
    }

    /** The cart and the checkout are never sensitive pages: the cart events carry their own check, product by product. */
    public function testTheCartAndTheCheckoutAreNeverSensitive(): void
    {
        foreach (['checkout_index_index', 'checkout_cart_index', 'checkout_onepage_success'] as $action) {
            $this->assertFalse($this->resolver(['action' => $action, 'sensitive' => [5]])->sensitive(), $action);
        }
    }

    /** A variant in a sensitive category is marked (its product-view is not sent), even if its configurable is not. */
    public function testASensitiveVariantIsMarkedAndIsNotTheProductViewOfThePage(): void
    {
        $child = $this->createMock(Product::class);
        $child->method('getId')->willReturn(34);
        $child->method('isSalable')->willReturn(true);
        $other = $this->createMock(Product::class);
        $other->method('getId')->willReturn(35);
        $page = [
            'action' => 'catalog_product_view',
            'product' => $this->configurable([$child, $other]),
            'sensitive' => [7],
            'paths' => [12 => ['1/2/5/9'], 34 => ['1/2/5/7'], 35 => ['1/2/5/9']],
        ];
        $resolver = $this->resolver($page);
        $this->assertFalse($resolver->sensitive());
        $this->assertSame([true, false], array_map(static fn ($v) => $v['sensitive'] ?? false, $resolver->variants()));
        $this->assertSame([], $resolver->events());
    }

    /** Every variant of a sensitive configurable is sensitive, whatever its own categories. */
    public function testEveryVariantOfASensitiveConfigurableIsSensitive(): void
    {
        $child = $this->createMock(Product::class);
        $child->method('getId')->willReturn(34);
        $resolver = $this->resolver([
            'action' => 'catalog_product_view',
            'product' => $this->configurable([$child]),
            'sensitive' => [7],
            'paths' => [12 => ['1/2/5/7'], 34 => []],
        ]);
        $this->assertTrue($resolver->sensitive());
        $this->assertTrue($resolver->variants()[0]['sensitive']);
    }
}
