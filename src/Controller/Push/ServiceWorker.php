<?php
declare(strict_types=1);

namespace Irios\Media\Controller\Push;

use Irios\Media\Model\Settings;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Controller\Result\Raw;
use Magento\Framework\Controller\Result\RawFactory;
use Magento\Framework\Filesystem\Driver\File;
use Magento\Framework\Module\Dir;
use Magento\Framework\Module\Dir\Reader;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;

/**
 * The IRIOS Media push service worker (view/frontend/web/js/irios-sw.js) at /irios-sw.js (see Controller\Router),
 * allowed to cover the whole store (Service-Worker-Allowed), with the store's name for notifications without a title.
 * 404 when push notifications are not set up. The browser checks it for updates: not cached for long.
 */
class ServiceWorker implements HttpGetActionInterface
{
    public function __construct(
        private readonly RawFactory $raw,
        private readonly Settings $settings,
        private readonly Reader $modules,
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly StoreManagerInterface $storeManager,
        private readonly File $file
    ) {
    }

    public function execute(): Raw
    {
        $result = $this->raw->create();
        if (!$this->settings->isConfigured() || $this->settings->get()['push'] === null) {
            return $result->setHttpResponseCode(404)->setHeader('Content-Type', 'text/plain', true)->setContents('');
        }
        $source = $this->file->fileGetContents(
            $this->modules->getModuleDir(Dir::MODULE_VIEW_DIR, 'Irios_Media') . '/frontend/web/js/irios-sw.js'
        );
        $name = (string) ($this->scopeConfig->getValue('general/store_information/name', ScopeInterface::SCOPE_STORE)
            ?: $this->storeManager->getStore()->getFrontendName());
        $defaults = json_encode(['title' => $name], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG);
        return $result
            ->setHeader('Content-Type', 'application/javascript; charset=utf-8', true)
            ->setHeader('Service-Worker-Allowed', self::scope($this->storeManager->getStore()->getBaseUrl()), true)
            ->setHeader('Cache-Control', 'no-cache, max-age=0', true)
            ->setHeader('X-Content-Type-Options', 'nosniff', true)
            ->setContents('self.IRIOS_DEFAULTS = ' . $defaults . ";\n" . $source);
    }

    /** Scope of the service worker: the path of the store view URL ("/", or "/es/" with the store code in the URL). */
    public static function scope(string $baseUrl): string
    {
        $path = (string) parse_url($baseUrl, PHP_URL_PATH);
        return '/' . ltrim(rtrim($path, '/') . '/', '/');
    }
}
