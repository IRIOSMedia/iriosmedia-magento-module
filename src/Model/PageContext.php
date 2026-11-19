<?php
declare(strict_types=1);

namespace Irios\Media\Model;

/**
 * IRIOS Media page context: `pageType` of every ad request (except push) and what that type requires. A type without
 * what it requires is not changed into another type: no ads are requested on that page (pageType ''). CATEGORY and
 * PRODUCT_DETAIL require the category path, SEARCH and SEARCH_BAR the search. Pure, so it can be tested on its own.
 */
class PageContext
{
    public const PAGE_TYPES = ['HOMEPAGE', 'SEARCH', 'SEARCH_BAR', 'CATEGORY', 'PRODUCT_DETAIL', 'MERCHANDISING',
        'CHECKOUT', 'CONFIRMATION', 'AI_ASSISTANT', 'PROMOTIONS'];
    /** Types a Display widget may set on pages the module does not classify (CMS pages…) */
    public const DISPLAY_PAGE_TYPES = ['HOMEPAGE', 'MERCHANDISING', 'CHECKOUT', 'CONFIRMATION', 'AI_ASSISTANT', 'PROMOTIONS'];

    /** Page type of each Magento page (full action name) the module classifies by itself */
    public const BY_ACTION = [
        'cms_index_index' => 'HOMEPAGE',
        'catalogsearch_result_index' => 'SEARCH',
        'catalog_category_view' => 'CATEGORY',
        'catalog_product_view' => 'PRODUCT_DETAIL',
        'checkout_cart_index' => 'CHECKOUT',
        'checkout_index_index' => 'CHECKOUT',
        'checkout_onepage_success' => 'CONFIRMATION',
    ];

    /**
     * @param array{category?: list<string>, searchQuery?: string} $extra
     * @return array{pageType: string, category?: list<string>, searchQuery?: string}
     */
    public static function context(string $pageType, array $extra = []): array
    {
        if (!in_array($pageType, self::PAGE_TYPES, true)) {
            return ['pageType' => ''];
        }
        if ($pageType === 'CATEGORY' || $pageType === 'PRODUCT_DETAIL') {
            $category = array_values(array_filter(array_map(
                static fn ($name) => trim((string) $name),
                $extra['category'] ?? []
            ), static fn ($name) => $name !== ''));
            return $category !== [] ? ['pageType' => $pageType, 'category' => $category] : ['pageType' => ''];
        }
        if ($pageType === 'SEARCH' || $pageType === 'SEARCH_BAR') {
            $query = mb_substr(trim((string) ($extra['searchQuery'] ?? '')), 0, 255);
            return $query !== '' ? ['pageType' => $pageType, 'searchQuery' => $query] : ['pageType' => ''];
        }
        return ['pageType' => $pageType];
    }

    /**
     * The deepest category (on a tie, the lowest id), the same rule as the catalog sent to IRIOS Media.
     *
     * @param array<int, int> $levels category id => level in the tree
     */
    public static function deepest(array $levels): ?int
    {
        $best = null;
        foreach ($levels as $id => $level) {
            if ($best === null || $level > $levels[$best] || ($level === $levels[$best] && $id < $best)) {
                $best = (int) $id;
            }
        }
        return $best;
    }
}
