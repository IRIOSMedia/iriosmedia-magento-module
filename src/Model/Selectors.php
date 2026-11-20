<?php
declare(strict_types=1);

namespace Irios\Media\Model;

/**
 * Where in a theme's HTML each thing is: the results grid, a product of a listing, the sidebar, the product tabs, the
 * related products. Ads are placed by finding these, and a theme that names them differently needs them changed.
 *
 * The defaults are Luma's and the themes based on it. A theme that renders something else (Hyvä, or a custom one)
 * overrides them in its own `di.xml`, without waiting for a version of the module:
 *
 *     <type name="Irios\Media\Model\Selectors">
 *         <arguments>
 *             <argument name="selectors" xsi:type="array">
 *                 <item name="sidebar" xsi:type="string">.page-sidebar</item>
 *             </argument>
 *         </arguments>
 *     </type>
 *
 * The storefront JS keeps the same defaults, so a cached page printed without them still works.
 */
class Selectors
{
    /** @var array<string,string> */
    private const DEFAULTS = [
        // The listing of a category or of the search results.
        'grid' => '.products.wrapper, .products-grid, .product-items',
        // One product of that listing.
        'item' => '.product-item, .item.product',
        // Sorting, result count and pagination: a placement goes after them, not between them.
        'listingControls' => '.toolbar, .toolbar-products, .pages',
        // The sidebar of a category page.
        'sidebar' => '.sidebar.sidebar-main, .sidebar-main, aside.sidebar, .sidebar',
        // The tabs of a product page (description, more information…).
        'productTabs' => '.product.info.detailed, .product-info-detailed, #product-details, #description',
        // Related and upsell products of a product page.
        'related' => '.block.related, .block.upsell, section.related, .related.products',
    ];

    /** @var array<string,string> */
    private readonly array $selectors;

    /** @param array<string,string> $selectors what this store's theme calls them, by name */
    public function __construct(array $selectors = [])
    {
        $merged = [];
        foreach (self::DEFAULTS as $name => $default) {
            $given = $selectors[$name] ?? null;
            $merged[$name] = is_string($given) && trim($given) !== '' ? trim($given) : $default;
        }
        $this->selectors = $merged;
    }

    /** @return array<string,string> */
    public function all(): array
    {
        return $this->selectors;
    }

    /** @return array<string,string> */
    public static function defaults(): array
    {
        return self::DEFAULTS;
    }
}
