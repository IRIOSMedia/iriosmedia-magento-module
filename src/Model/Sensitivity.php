<?php
declare(strict_types=1);

namespace Irios\Media\Model;

use Magento\Framework\App\ResourceConnection;
use Magento\Quote\Model\Quote\Item as QuoteItem;

/**
 * Sensitive categories (admin menu IRIOS Media → General → Privacy): what a shopper looks at or buys
 * there may reveal their health, which the GDPR (art. 9) treats as a special category of data, and the Digital Services
 * Act (art. 26.3) does not allow ads based on profiles built with it. So nothing of those categories, their products
 * (and, if the store says so, the searches) is tied to a person:
 *   · the storefront sends no event of those pages, and cart events go without those products;
 *   · the ads on those pages are requested without identifiers (contextual, as without consent);
 *   · the sync API leaves out the orders with any of those products, so the purchase never reaches IRIOS Media.
 *
 * A marked category covers its whole subtree, including categories created later: a category is sensitive if its path
 * contains a marked one. A product is sensitive if any of its categories is, and a variant also through its
 * configurable (callers pass both). What cannot be checked (a product that no longer exists, a database error) counts
 * as sensitive. Categories are global: the same marks apply to every store view.
 */
class Sensitivity
{
    /** @var array<int, bool> */
    private array $known = [];

    public function __construct(
        private readonly Settings $settings,
        private readonly ResourceConnection $resource
    ) {
    }

    /** @return list<int> ids of the marked categories */
    public function categoryIds(): array
    {
        return $this->settings->sensitiveCategories();
    }

    /** Whether every search of this store view (results page and live search) is sensitive. */
    public function searches(): bool
    {
        return (bool) ($this->settings->get()['sensitiveSearches'] ?? false);
    }

    /** Without marked categories nothing in the catalog is sensitive (the searches may still be). */
    public function enabled(): bool
    {
        return $this->categoryIds() !== [];
    }

    /** Whether a category (by its path, e.g. "1/2/5/7") is a marked category or inside one. */
    public function isCategoryPath(string $path): bool
    {
        return self::inPath($path, $this->categoryIds());
    }

    /**
     * The sensitive ones among these products: id => true. An id that is not a product (0, empty, deleted) is
     * sensitive, under the key 0 when it is not a positive number.
     *
     * @param list<mixed> $productIds
     * @return array<int, true>
     */
    public function sensitiveProducts(array $productIds): array
    {
        $marked = $this->categoryIds();
        if ($marked === [] || $productIds === []) {
            return [];
        }
        $ids = [];
        $sensitive = [];
        foreach ($productIds as $id) {
            if (is_numeric($id) && (int) $id > 0) {
                $ids[(int) $id] = true;
            } else {
                $sensitive[0] = true;
            }
        }
        $unknown = array_keys(array_diff_key($ids, $this->known));
        if ($unknown !== []) {
            $paths = $this->productPaths($unknown);
            foreach ($unknown as $id) {
                $this->known[$id] = $paths === null || !isset($paths[$id]) || self::anyInPath($paths[$id], $marked);
            }
        }
        foreach (array_keys($ids) as $id) {
            if ($this->known[$id]) {
                $sensitive[$id] = true;
            }
        }
        return $sensitive;
    }

    /** @param list<mixed> $productIds */
    public function anySensitive(array $productIds): bool
    {
        return $this->sensitiveProducts($productIds) !== [];
    }

    /** A cart line: its product or, for a configurable, the chosen variant (the simple product of the line). */
    public function isQuoteItemSensitive(QuoteItem $item): bool
    {
        if (!$this->enabled()) {
            return false;
        }
        $ids = [$item->getData('product_id') ?: ($item->getProduct() ? $item->getProduct()->getId() : null)];
        $option = $item->getOptionByCode('simple_product');
        if ($option && $option->getProduct()) {
            $ids[] = $option->getProduct()->getId();
        }
        return $this->anySensitive($ids);
    }

    /**
     * Category paths of each of these products that exists (a product in no category: an empty list); null if they
     * cannot be read.
     *
     * @param list<int> $productIds
     * @return array<int, list<string>>|null
     */
    public function productPaths(array $productIds): ?array
    {
        try {
            $connection = $this->resource->getConnection();
            $paths = [];
            $existing = $connection->fetchCol(
                $connection->select()
                    ->from($this->resource->getTableName('catalog_product_entity'), ['entity_id'])
                    ->where('entity_id IN (?)', $productIds)
            );
            foreach ($existing as $id) {
                $paths[(int) $id] = [];
            }
            $rows = $connection->fetchAll(
                $connection->select()
                    ->from(['ccp' => $this->resource->getTableName('catalog_category_product')], ['product_id'])
                    ->join(
                        ['cce' => $this->resource->getTableName('catalog_category_entity')],
                        'cce.entity_id = ccp.category_id',
                        ['path']
                    )
                    ->where('ccp.product_id IN (?)', $productIds)
            );
            foreach ($rows as $row) {
                if (isset($paths[(int) $row['product_id']])) {
                    $paths[(int) $row['product_id']][] = (string) $row['path'];
                }
            }
            return $paths;
        } catch (\Throwable) {
            return null;
        }
    }

    /** @param list<int> $marked */
    public static function inPath(string $path, array $marked): bool
    {
        return $marked !== [] && array_intersect(array_map('intval', explode('/', $path)), $marked) !== [];
    }

    /**
     * @param list<string> $paths
     * @param list<int> $marked
     */
    public static function anyInPath(array $paths, array $marked): bool
    {
        foreach ($paths as $path) {
            if (self::inPath($path, $marked)) {
                return true;
            }
        }
        return false;
    }

    /** Category ids as stored by the admin tree ("3,7,12") or given as a list: positive numbers only, once each. */
    public static function parseIds(mixed $stored): array
    {
        $values = is_array($stored) ? $stored : explode(',', (string) $stored);
        $ids = [];
        foreach ($values as $value) {
            $value = trim((string) $value);
            if (Validator::isPositiveInt($value)) {
                $ids[(int) $value] = (int) $value;
            }
        }
        return array_values($ids);
    }
}
