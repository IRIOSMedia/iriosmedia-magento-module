<?php
declare(strict_types=1);

namespace Irios\Media\ViewModel;

use Irios\Media\Model\Selectors;
use Irios\Media\Model\PageResolver;
use Irios\Media\Model\Settings;
use Magento\Cms\Helper\Page as CmsPageHelper;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Locale\ResolverInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\Asset\Repository as AssetRepository;
use Magento\Framework\View\Element\Block\ArgumentInterface;

/**
 * Configuration of the storefront JS (view/frontend/web/js/irios.js), printed at the end of every page. Only store
 * settings and the page context, never anything of the visitor: pages are cached, so consent and uids come from the
 * private content section `irios`.
 */
class Storefront implements ArgumentInterface
{
    private const PRIVACY_PAGE = 'privacy-policy-cookie-restriction-mode';

    /**
     * Printed inline in the <head> (queue.phtml): keeps the calls to window.IriosMagento made before the module's
     * deferred script loads (a consent platform's setConsent(), track(), onReady()), which the script then applies.
     * It also asks the store for the visitor's consent and uids (the URL in its data-context attribute) right away,
     * from the <head>, instead of when the deferred script runs at the end of the page: the ads wait for that
     * answer. Nothing else on the page changes. ES5, no line breaks needed.
     */
    public const QUEUE_SCRIPT = <<<'JS'
(function(w,d){if(w.IriosMagento){return;}var q=[],c=null,s=d.currentScript,u=s&&s.getAttribute('data-context');function k(n){return function(){q.push([n,Array.prototype.slice.call(arguments)]);};}if(u&&w.fetch){c=w.fetch(u,{credentials:'same-origin',headers:{Accept:'application/json','X-Requested-With':'XMLHttpRequest'}}).then(function(r){return r.ok?r.json():null;})['catch'](function(){return null;});}w.IriosMagento={_queued:true,_queue:q,_context:c,setConsent:k('setConsent'),track:k('track'),onReady:k('onReady')};})(window,document);
JS;

    public function __construct(
        private readonly Settings $settings,
        private readonly PageResolver $pageResolver,
        private readonly UrlInterface $url,
        private readonly AssetRepository $assets,
        private readonly ResolverInterface $locale,
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly CmsPageHelper $cmsPage,
        private readonly Selectors $selectors
    ) {
    }

    public function isEnabled(): bool
    {
        return $this->settings->isConfigured();
    }

    /** Sponsored Products on this search page: its results wait for the ads (anti-flicker). */
    public function hasSearchAds(): bool
    {
        return $this->settings->isConfigured() && $this->settings->get()['sponsoredUnits'] !== []
            && ($this->pageResolver->context()['pageType'] ?? '') === 'SEARCH';
    }

    /** JSON for a <script type="application/json"> block: "<", ">" and "&" escaped so it cannot close the tag. */
    public function configJson(): string
    {
        $settings = $this->settings->get();
        $config = [
            'jsDomain' => $settings['jsDomain'],
            'storeId' => $settings['storeId'],
            'consentMode' => $settings['consentMode'],
            'consentCookie' => \Irios\Media\Model\Consent::COOKIE,
            // Language of every banner, video and Sponsored Products auction: this store view's locale, else the
            // locale configured for it (General > Locale Options); null only if neither has a language
            'language' => self::language(
                (string) $this->locale->getLocale(),
                (string) $this->scopeConfig->getValue('general/locale/code', ScopeInterface::SCOPE_STORE)
            ),
            'page' => $this->pageResolver->context(),
            // Sensitive categories (Model\Sensitivity): on a sensitive page no event is sent and ads go without
            // identifiers; with "searches", so do the search results and the live search
            'sensitive' => [
                'page' => $this->pageResolver->sensitive(),
                'searches' => $settings['sensitiveSearches'],
            ],
            // Catalog data only (the page may be cached): category-view, search, product-view, checkout-step
            'events' => $this->pageResolver->events(),
            'variants' => $this->pageResolver->variants(),
            'sponsored' => $settings['sponsoredUnits'] !== [] ? [
                'units' => $settings['sponsoredUnits'],
                'label' => $settings['sponsoredLabel'] !== '' ? $settings['sponsoredLabel'] : (string) __('Sponsored'),
                // Live search: at most one ad, at the top (the ad unit of the lowest search position)
                'liveSearch' => self::liveSearchUnits($settings['sponsoredUnits']),
            ] : null,
            'adInfo' => $settings['sponsoredUnits'] !== [] || $settings['display'] !== [] ? $this->adInfoTexts() : null,
            // The CSP nonce is NOT here: this block is cached with the page, and a nonce is valid for one response
            // only. It travels in the private content section `irios` (CustomerData\Irios), which is never cached.
            // Where each thing is in this theme's HTML; a theme changes them in its own di.xml (Model\Selectors)
            'selectors' => $this->selectors->all(),
            'productUrlSuffix' => (string) $this->scopeConfig->getValue('catalog/seo/product_url_suffix', ScopeInterface::SCOPE_STORE),
            'display' => $settings['display'],
            'displayInGridAfter' => $settings['displayInGridAfter'],
            // The service worker at the store root (/irios-sw.js) and its scope: the store in IRIOS Media must have that
            // path as its service worker
            'push' => $settings['push'] === null ? null : $settings['push'] + [
                'serviceWorker' => $this->url->getBaseUrl() . \Irios\Media\Controller\Router::PATH,
                'scope' => \Irios\Media\Controller\Push\ServiceWorker::scope($this->url->getBaseUrl()),
            ],
            'urls' => [
                'context' => $this->contextUrl(),
                'cards' => $this->url->getUrl('irios/ads/cards'),
                // Consent withdrawn (Controller\Consent\Revoke)
                'revoke' => $this->url->getUrl('irios/consent/revoke'),
            ],
        ];
        return (string) json_encode($config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * The ad unit of the lowest search position, with a single position: the live search shows at most one ad, at the
     * top, as in every IRIOS Media integration.
     *
     * @param list<array{adUnit: int, auth: string, positions: list<int>}> $units
     * @return list<array{adUnit: int, auth: string, positions: list<int>}>|null
     */
    public static function liveSearchUnits(array $units): ?array
    {
        $best = null;
        foreach ($units as $unit) {
            if ($unit['positions'] !== [] && ($best === null || min($unit['positions']) < min($best['positions']))) {
                $best = $unit;
            }
        }
        return $best === null ? null : [['adUnit' => $best['adUnit'], 'auth' => $best['auth'], 'positions' => [1]]];
    }

    /** Texts of "About this ad" (DSA, art. 26), in the store's language. */
    private function adInfoTexts(): array
    {
        return [
            'button' => (string) __('Information about this ad'),
            'title' => (string) __('About this ad'),
            'why' => (string) __('Why am I seeing this ad?'),
            'because' => (string) __('You are seeing this ad because of:'),
            'noTargeting' => (string) __('No information about you was used. It is shown to everyone who visits this part of the store.'),
            'reasons' => [
                'SEARCH' => (string) __('The search terms you have used.'),
                'STORE_CATEGORY' => (string) __('The content or products you are viewing on this page.'),
                'PAGE_TYPE' => (string) __('The section of the store you are in (home page, search, product page…).'),
                'LOCATION' => (string) __('Your approximate location (country).'),
                'LANGUAGE' => (string) __('Your language.'),
                'DEVICE' => (string) __('Your device, operating system, browser or carrier.'),
                'CUSTOM_PARAM' => (string) __('Information about you held by the store.'),
                'SEGMENT' => (string) __('Your activity and history in this store.'),
                'ADVERTISER_AUDIENCE' => (string) __('Your previous interaction with the advertiser.'),
            ],
            'profiling' => (string) __('Information about you was used to choose it. You can change this as explained in the'),
            'privacy' => (string) __('privacy policy'),
            // Magento's privacy policy CMS page, if the store has it active
            'privacyUrl' => (string) $this->cmsPage->getPageUrl(self::PRIVACY_PAGE),
            'advertiser' => (string) __('About the advertiser'),
            'name' => (string) __('Advertiser name'),
            'payer' => (string) __('Who paid for this ad'),
            'unknown' => (string) __('Not available'),
            'ok' => (string) __('Got it'),
        ];
    }

    /** URL of the visitor's consent and uids (the `irios` private content section), read by the storefront JS. */
    public function contextUrl(): string
    {
        return $this->url->getUrl('customer/section/load', ['_query' => ['sections' => 'irios']]);
    }

    /** Origin of the IRIOS Media scripts and auctions (https://<script domain>), for the preconnect in the <head>. */
    public function scriptOrigin(): string
    {
        return 'https://' . $this->settings->get()['jsDomain'];
    }

    public function scriptUrl(): string
    {
        return $this->assets->getUrl('Irios_Media::js/irios.js');
    }

    /**
     * First usable Magento locale as the language irios-loader.js requires for banner, video and product auctions:
     * es_ES → es-ES; a region it does not accept (es_419) → the language alone (es). Null if none has a language:
     * then the storefront requests no ads instead of having the loader reject the auction.
     */
    public static function language(string ...$locales): ?string
    {
        foreach ($locales as $locale) {
            $parts = preg_split('/[_-]/', trim($locale));
            $language = strtolower($parts[0]);
            $tag = $language . (isset($parts[1]) ? '-' . strtoupper($parts[1]) : '');
            foreach ([$tag, $language] as $candidate) {
                if (preg_match('/^[a-z]{2,3}(-[A-Z]{2,3})?$/', $candidate) === 1) {
                    return $candidate;
                }
            }
        }
        return null;
    }
}
