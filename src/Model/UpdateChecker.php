<?php
declare(strict_types=1);

namespace Irios\Media\Model;

use Magento\AdminNotification\Model\InboxFactory;
use Magento\Framework\Notification\MessageInterface;
use Magento\Framework\App\CacheInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\HTTP\Client\CurlFactory;
use Psr\Log\LoggerInterface;

/**
 * New version notice: the latest GitHub release is checked at most once every 12 hours, by Magento's cron
 * (Cron\CheckForUpdates), and if it is newer than the installed version a notice goes to the admin notifications (the
 * bell), once per version, with a link to its release notes. Updating is up to the developer (composer update + setup:upgrade).
 * The request to api.github.com carries no store data. Turned off with
 * `bin/magento config:set irios_media/general/check_updates 0`.
 */
class UpdateChecker
{
    private const CACHE_KEY = 'irios_media_latest_release';
    private const CACHE_TAG = 'irios_media';
    private const LIFETIME = 12 * 3600;

    public function __construct(
        private readonly CacheInterface $cache,
        private readonly CurlFactory $curlFactory,
        private readonly InboxFactory $inboxFactory,
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly Version $version,
        private readonly LoggerInterface $logger
    ) {
    }

    /** Latest release known (from the last check), or null. */
    public function latest(): ?array
    {
        $cached = $this->cache->load(self::CACHE_KEY);
        if ($cached === false) {
            return null;
        }
        $release = json_decode((string) $cached, true);
        return is_array($release) && isset($release['version'], $release['url']) ? $release : null;
    }

    /** Checks GitHub if the last check is older than 12 hours, and notifies a newer version. Never throws. */
    public function check(): void
    {
        if (!$this->scopeConfig->isSetFlag('irios_media/general/check_updates')
            || $this->cache->load(self::CACHE_KEY) !== false) {
            return;
        }
        $release = null;
        try {
            $curl = $this->curlFactory->create();
            $curl->setTimeout(3);
            $curl->addHeader('Accept', 'application/vnd.github+json');
            $curl->addHeader('User-Agent', 'IRIOS-Media-Magento');
            $curl->get('https://api.github.com/repos/' . Release::REPOSITORY . '/releases/latest');
            if ($curl->getStatus() === 200) {
                $release = Release::parse(json_decode($curl->getBody(), true));
            }
        } catch (\Throwable $e) {
            $this->logger->info('IRIOS Media: the latest version could not be checked: ' . $e->getMessage());
        }
        // Also without an answer, so that a slow or unreachable GitHub is not asked again before the next check
        $this->cache->save((string) json_encode($release ?? []), self::CACHE_KEY, [self::CACHE_TAG], self::LIFETIME);
        if ($release !== null && Release::isNewer($release['version'], $this->version->installed())) {
            $this->notify($release);
        }
    }

    /** @param array{version: string, url: string} $release */
    private function notify(array $release): void
    {
        try {
            // parse() without the "internal" mark (addNotice() always sets it) adds it only if there is none with the
            // same title and URL: one notice per version
            $this->inboxFactory->create()->parse([[
                'severity' => MessageInterface::SEVERITY_NOTICE,
                'date_added' => date('Y-m-d H:i:s'),
                'title' => sprintf('IRIOS Media for Magento %s is available', $release['version']),
                'description' => sprintf(
                    'Installed: %s. Update it with: composer update %s && bin/magento setup:upgrade.',
                    $this->version->installed(),
                    Version::PACKAGE
                ),
                'url' => $release['url'],
            ]]);
        } catch (\Throwable $e) {
            $this->logger->info('IRIOS Media: the new version notice could not be added: ' . $e->getMessage());
        }
    }
}
