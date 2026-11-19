<?php
declare(strict_types=1);

namespace Irios\Media\Controller\Ads;

use Irios\Media\Model\Settings;
use Magento\Catalog\Helper\Image as ImageHelper;
use Magento\Catalog\Model\Config as CatalogConfig;
use Magento\Framework\Escaper;
use Magento\Framework\Url\EncoderInterface;
use Magento\Framework\UrlInterface;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Framework\Pricing\Helper\Data as PricingHelper;
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\Catalog\Model\Product\Visibility;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;
use Magento\CatalogInventory\Helper\Stock;
use Magento\ConfigurableProduct\Model\ResourceModel\Product\Type\Configurable;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\View\Result\PageFactory;
use Magento\Catalog\Block\Product\ListProduct;
use Psr\Log\LoggerInterface;

/**
 * Sponsored Products cards: GET /irios/ads/cards?ids=1,2 (the IRIOS product ids of the winning ads, in order) →
 * {"cards": [{"id", "productId"}], "html"}: the theme's own search results listing (its search_result_list block)
 * with those products, so each ad looks exactly like an organic result; the storefront JS takes each product's item
 * from it and only adds the "Sponsored" label. An ad for a variant shows its configurable (what the listing shows).
 * Products that are not enabled and visible in this store view are left out. Never cached (it depends on the auction).
 *
 * With layout=data (live search), no listing: each card carries the product's link, name, image and price, for the
 * storefront JS to fill a copy of a row of the search dropdown.
 */
class Cards implements HttpGetActionInterface
{
    private const MAX = 20;

    public function __construct(
        private readonly RequestInterface $request,
        private readonly JsonFactory $json,
        private readonly PageFactory $pages,
        private readonly CollectionFactory $products,
        private readonly CatalogConfig $catalogConfig,
        private readonly Visibility $visibility,
        private readonly Stock $stock,
        private readonly Configurable $configurable,
        private readonly Settings $settings,
        private readonly ImageHelper $images,
        private readonly PricingHelper $pricing,
        private readonly Escaper $escaper,
        private readonly EncoderInterface $urlEncoder,
        private readonly UrlInterface $urlBuilder,
        private readonly StoreManagerInterface $storeManager,
        private readonly LoggerInterface $logger
    ) {
    }

    public function execute(): Json
    {
        $result = $this->json->create();
        $result->setHeader('Cache-Control', 'no-store, private, max-age=0', true);
        if (!$this->settings->isConfigured()) {
            return $result->setData(['cards' => []]);
        }
        try {
            $ids = self::ids((string) $this->request->getParam('ids'));
            return $result->setData($this->request->getParam('layout') === 'data' ? $this->data($ids) : $this->cards($ids));
        } catch (\Throwable $e) {
            $this->logger->error('IRIOS Media: the Sponsored Products cards could not be rendered: ' . $e->getMessage());
            return $result->setData(['cards' => []]);
        }
    }

    /** @return int[] unique positive ids, at most MAX */
    public static function ids(string $value): array
    {
        $ids = [];
        foreach (explode(',', $value) as $part) {
            $part = trim($part);
            if (preg_match('/^[1-9][0-9]{0,9}$/', $part) === 1) {
                $ids[(int) $part] = (int) $part;
            }
        }
        return array_slice(array_values($ids), 0, self::MAX);
    }

    /**
     * @param int[] $ids
     * @return array{cards: list<array{id: string, productId: int}>, html?: string}
     */
    private function cards(array $ids): array
    {
        if ($ids === []) {
            return ['cards' => []];
        }
        $tileOf = $this->tiles($ids);
        $visible = $this->collection(array_values(array_unique($tileOf)))->getAllIds();
        // The theme's own search results layout, isolated: its product list block (template, view model, toolbar,
        // swatches, add-to links and price renderer) renders each card exactly as on the results page
        $visible = array_map('intval', $visible);
        $cards = [];
        foreach ($ids as $id) {
            if (in_array($tileOf[$id], $visible, true)) {
                $cards[] = ['id' => (string) $id, 'productId' => $tileOf[$id]];
            } // else not visible in this store view: neither rendered nor tracked
        }
        if ($cards === []) {
            return ['cards' => []];
        }
        // The theme's own search results layout: its product list block (template, view model, toolbar, swatches,
        // add-to links and price renderer) renders the cards exactly as on the results page
        $page = $this->pages->create();
        $page->addHandle('catalogsearch_result_index');
        $layout = $page->getLayout();
        $layout->getUpdate()->load();
        $layout->generateXml();
        $layout->generateElements();
        $block = $layout->getBlock('search_result_list');
        if (!$block instanceof ListProduct) {
            $this->logger->warning('IRIOS Media: the theme has no search_result_list block: no Sponsored Products cards');
            return ['cards' => []];
        }
        $html = $this->render($block, $this->collection(array_values(array_unique(array_column($cards, 'productId')))));
        return trim($html) === '' ? ['cards' => []] : ['cards' => $cards, 'html' => $this->returnTo($html)];
    }

    /**
     * @param int[] $ids
     * @return array{cards: list<array{id: string, productId: int, link: string, title: string, image: string, priceHtml: string}>}
     */
    private function data(array $ids): array
    {
        $tileOf = $this->tiles($ids);
        $products = [];
        foreach ($this->collection(array_values(array_unique($tileOf))) as $product) {
            $products[(int) $product->getId()] = $product;
        }
        $cards = [];
        foreach ($ids as $id) {
            $product = $products[$tileOf[$id]] ?? null;
            if ($product === null) {
                continue;
            }
            $price = $product->getPriceInfo()->getPrice('final_price')->getAmount()->getValue();
            $cards[] = [
                'id' => (string) $id,
                'productId' => (int) $product->getId(),
                'link' => (string) $product->getProductUrl(),
                'title' => (string) $product->getName(),
                'image' => (string) $this->images->init($product, 'product_thumbnail_image')->getUrl(),
                'priceHtml' => '<span class="price">' . $this->escaper->escapeHtml(
                    (string) $this->pricing->currency((float) $price, true, false)
                ) . '</span>',
            ];
        }
        return ['cards' => $cards];
    }

    /**
     * Product shown for each ad: an ad for a variant (not visible on its own) is shown with its configurable.
     *
     * @param int[] $ids
     * @return array<int, int>
     */
    private function tiles(array $ids): array
    {
        $tileOf = [];
        foreach ($ids as $id) {
            $parents = $this->configurable->getParentIdsByChild($id);
            $tileOf[$id] = $parents ? (int) reset($parents) : $id;
        }
        return $tileOf;
    }

    /**
     * The cards' forms and links (add to cart, wishlist, compare) go back to the URL being rendered (uenc): this
     * endpoint. They must go back to the page the cards are shown on, given by the storefront JS ("return", only a
     * URL of this store).
     */
    private function returnTo(string $html): string
    {
        $return = (string) $this->request->getParam('return');
        $base = (string) parse_url($this->storeManager->getStore()->getBaseUrl(), PHP_URL_HOST);
        if ($return === '' || (string) parse_url($return, PHP_URL_HOST) !== $base
            || !in_array(parse_url($return, PHP_URL_SCHEME), ['http', 'https'], true)) {
            return $html;
        }
        return str_replace(
            $this->urlEncoder->encode($this->urlBuilder->getCurrentUrl()),
            $this->urlEncoder->encode($return),
            $html
        );
    }

    /** The list block with the ad products only (grid mode, as many as they are). */
    private function render(ListProduct $block, \Magento\Catalog\Model\ResourceModel\Product\Collection $collection): string
    {
        $collection->setPageSize(self::MAX)->setCurPage(1);
        $block->setCollection($collection);
        $toolbar = $block->getChildBlock('toolbar');
        if ($toolbar) {
            $toolbar->setData('_current_grid_mode', 'grid');
        }
        $block->setData('mode', 'grid');
        return (string) $block->toHtml();
    }

    /** Enabled products visible in the catalog or the search of this store view, with what the listing needs. */
    private function collection(array $ids): \Magento\Catalog\Model\ResourceModel\Product\Collection
    {
        $collection = $this->products->create();
        $collection->addIdFilter($ids)
            ->addStoreFilter()
            ->addAttributeToSelect($this->catalogConfig->getProductAttributes())
            ->addAttributeToFilter('status', Status::STATUS_ENABLED)
            ->setVisibility($this->visibility->getVisibleInSiteIds())
            ->addMinimalPrice()
            ->addFinalPrice()
            ->addTaxPercents()
            ->addUrlRewrite();
        $this->stock->addIsInStockFilterToCollection($collection);
        return $collection;
    }
}
