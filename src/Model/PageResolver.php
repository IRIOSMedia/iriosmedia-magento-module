<?php
declare(strict_types=1);

namespace Irios\Media\Model;

use Magento\Catalog\Api\Data\CategoryInterface;
use Magento\Catalog\Helper\Data as CatalogHelper;
use Magento\Catalog\Model\Layer\Resolver as LayerResolver;
use Magento\Catalog\Model\ResourceModel\Category\CollectionFactory as CategoryCollectionFactory;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Search\Model\QueryFactory;
use Magento\Store\Model\StoreManagerInterface;

/**
 * Page context of the page being rendered (PageContext): its type from the Magento page (full action name) and the
 * category path or search its type requires. Only catalog data: the page may be cached (Full Page Cache, Varnish).
 */
class PageResolver
{
    public function __construct(
        private readonly HttpRequest $request,
        private readonly LayerResolver $layerResolver,
        private readonly CatalogHelper $catalogHelper,
        private readonly QueryFactory $queryFactory,
        private readonly CategoryCollectionFactory $categories,
        private readonly StoreManagerInterface $storeManager,
        private readonly Sensitivity $sensitivity
    ) {
    }

    /** @return array{pageType: string, category?: list<string>, searchQuery?: string} */
    public function context(): array
    {
        $type = PageContext::BY_ACTION[$this->request->getFullActionName()] ?? '';
        return match ($type) {
            'CATEGORY' => PageContext::context($type, ['category' => $this->currentCategoryPath()]),
            'PRODUCT_DETAIL' => PageContext::context($type, ['category' => $this->currentProductPath()]),
            'SEARCH' => PageContext::context($type, ['searchQuery' => (string) $this->queryFactory->get()->getQueryText()]),
            default => PageContext::context($type),
        };
    }

    /**
     * Whether this page is sensitive (Sensitivity): a page of a sensitive category, of a sensitive product, or a search
     * when every search is. Catalog data only: the page may be cached. A category page whose category cannot be read
     * is sensitive when there are sensitive categories.
     */
    public function sensitive(): bool
    {
        $type = PageContext::BY_ACTION[$this->request->getFullActionName()] ?? '';
        if ($type === 'SEARCH') {
            return $this->sensitivity->searches();
        }
        if (($type !== 'CATEGORY' && $type !== 'PRODUCT_DETAIL') || !$this->sensitivity->enabled()) {
            return false;
        }
        if ($type === 'CATEGORY') {
            try {
                $category = $this->layerResolver->get()->getCurrentCategory();
            } catch (\Throwable) {
                return true;
            }
            return !$category || $this->sensitivity->isCategoryPath((string) $category->getPath());
        }
        $product = $this->catalogHelper->getProduct();
        // A product page with no product reveals nothing
        return $product !== null && $this->sensitivity->anySensitive([$product->getId()]);
    }

    /**
     * Events of this page that only carry catalog data (the page may be cached): category-view, search, product-view
     * and checkout-step. page-view is sent by the browser; the cart events come from the session (PendingEvents).
     * None on a sensitive page, and no product-view of a sensitive variant.
     *
     * @return list<array>
     */
    public function events(): array
    {
        $action = $this->request->getFullActionName();
        if ($action === 'checkout_index_index') {
            return [['id' => 'checkout-step', 'value' => 'checkout']];
        }
        if ($this->sensitive()) {
            return [];
        }
        $type = PageContext::BY_ACTION[$action] ?? '';
        if ($type === 'CATEGORY') {
            $path = $this->currentCategoryPath();
            return $path ? [['id' => 'category-view', 'value' => implode(' > ', $path)]] : [];
        }
        if ($type === 'SEARCH') {
            $query = trim((string) $this->queryFactory->get()->getQueryText());
            return $query !== '' ? [['id' => 'search', 'value' => mb_substr($query, 0, 255)]] : [];
        }
        if ($type === 'PRODUCT_DETAIL') {
            $product = $this->catalogHelper->getProduct();
            $shown = $product ? $this->representative($product) : null;
            if ($shown && $shown !== $product && $this->sensitivity->anySensitive([$shown->getId()])) {
                return [];
            }
            $line = $shown ? Events::line($shown->getId(), Events::shownPrice($shown), 1) : null;
            return $line ? [['id' => 'product-view', 'products' => [$line]]] : [];
        }
        return [];
    }

    /**
     * Variants of the configurable product of this page, for the product-view of the one the shopper chooses: each
     * with its options (attribute id → option id, as the super_attribute[…] fields of the page) and its price, and
     * `sensitive: true` if it is sensitive (Sensitivity: its own categories or its configurable's), so that the
     * storefront does not send its product-view.
     *
     * @return list<array{id: string, price: ?float, options: array<string, string>, sensitive?: true}>|null
     */
    public function variants(): ?array
    {
        if (!isset(PageContext::BY_ACTION[$this->request->getFullActionName()])
            || PageContext::BY_ACTION[$this->request->getFullActionName()] !== 'PRODUCT_DETAIL') {
            return null;
        }
        $product = $this->catalogHelper->getProduct();
        if (!$product || $product->getTypeId() !== 'configurable') {
            return null;
        }
        $type = $product->getTypeInstance();
        $attributes = [];
        foreach ($type->getConfigurableAttributes($product) as $attribute) {
            $attributes[(string) $attribute->getAttributeId()] = (string) $attribute->getProductAttribute()->getAttributeCode();
        }
        $children = $type->getUsedProducts($product);
        $sensitive = [];
        if ($this->sensitivity->enabled()) {
            $sensitive = $this->sensitivity->anySensitive([$product->getId()])
                ? array_fill_keys(array_map(static fn ($c) => (int) $c->getId(), $children), true)
                : $this->sensitivity->sensitiveProducts(array_map(static fn ($c) => $c->getId(), $children));
        }
        $variants = [];
        foreach ($children as $child) {
            $options = [];
            foreach ($attributes as $id => $code) {
                $options[$id] = (string) $child->getData($code);
            }
            $variant = ['id' => (string) $child->getId(), 'price' => Events::shownPrice($child), 'options' => $options];
            if (isset($sensitive[(int) $child->getId()])) {
                $variant['sensitive'] = true;
            }
            $variants[] = $variant;
        }
        return $variants;
    }

    /**
     * The product a product page stands for in its product-view: the product itself or, for a configurable (whose
     * page shows no variant until one is chosen), its first variant in stock, otherwise the first one. Magento has no
     * default variant, so this is the plugin's rule without that first step.
     */
    private function representative(\Magento\Catalog\Api\Data\ProductInterface $product): ?\Magento\Catalog\Api\Data\ProductInterface
    {
        if ($product->getTypeId() !== 'configurable') {
            return $product;
        }
        $children = $product->getTypeInstance()->getUsedProducts($product);
        foreach ($children as $child) {
            if ($child->isSalable()) {
                return $child;
            }
        }
        return $children[0] ?? $product;
    }

    /** @return list<string> */
    private function currentCategoryPath(): array
    {
        try {
            $category = $this->layerResolver->get()->getCurrentCategory();
        } catch (\Throwable) {
            return [];
        }
        return $category ? $this->namesOf($category) : [];
    }

    /** @return list<string> */
    private function currentProductPath(): array
    {
        $product = $this->catalogHelper->getProduct();
        $ids = $product ? array_map('intval', (array) $product->getCategoryIds()) : [];
        if ($ids === []) {
            return [];
        }
        $collection = $this->categories->create()
            ->addAttributeToSelect('name')
            ->addIdFilter($ids)
            ->addPathsFilter($this->storeRootPath() . '/')
            ->addIsActiveFilter();
        $levels = [];
        $byId = [];
        foreach ($collection as $category) {
            $levels[(int) $category->getId()] = (int) $category->getLevel();
            $byId[(int) $category->getId()] = $category;
        }
        $deepest = PageContext::deepest($levels);
        return $deepest !== null ? $this->namesOf($byId[$deepest]) : [];
    }

    /**
     * Names from the top-level category to this one, in the store view's language. The tree root and the store's root
     * category (levels 0 and 1), which shoppers never see, are left out.
     *
     * @return list<string>
     */
    private function namesOf(CategoryInterface $category): array
    {
        $ids = array_map('intval', explode('/', (string) $category->getPath()));
        $names = [];
        foreach ($this->categories->create()->addAttributeToSelect('name')->addIdFilter($ids) as $item) {
            if ((int) $item->getLevel() >= 2) {
                $names[(int) $item->getLevel()] = (string) $item->getName();
            }
        }
        ksort($names);
        return array_values($names);
    }

    private function storeRootPath(): string
    {
        return '1/' . (int) $this->storeManager->getStore()->getRootCategoryId();
    }
}
