<?php
declare(strict_types=1);

namespace Irios\Media\Model;

use Irios\Media\Model\Config\Source\ConsentMode;
use Irios\Media\Model\Config\Source\PushTrigger;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Store\Model\ScopeInterface;

/**
 * IRIOS Media settings of a store view (admin menu IRIOS Media, four pages), validated: an invalid row is left out
 * (the admin does not let it be saved, but values can also come from config:set or app/etc/config.php).
 */
class Settings
{
    private const PATH = 'irios_media/';

    /** @var array<string, array<string, mixed>> */
    private array $cache = [];

    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly Json $json
    ) {
    }

    /** Enabled, with a valid domain and store id: otherwise nothing is added to the store. */
    public function isConfigured(?int $storeId = null): bool
    {
        return $this->get($storeId)['configured'];
    }

    /**
     * @return array{configured:bool, jsDomain:string, storeId:?int, consentMode:string, sponsoredUnits:list<array>,
     *     sponsoredLabel:string, display:list<array>, displayInGridAfter:int, push:?array, sensitiveSearches:bool}
     */
    public function get(?int $storeId = null): array
    {
        $key = (string) $storeId;
        if (isset($this->cache[$key])) {
            return $this->cache[$key];
        }
        $value = fn (string $path) => $this->scopeConfig->getValue(self::PATH . $path, ScopeInterface::SCOPE_STORE, $storeId);
        $flag = fn (string $path) => $this->scopeConfig->isSetFlag(self::PATH . $path, ScopeInterface::SCOPE_STORE, $storeId);

        $jsDomain = Validator::normalizeDomain((string) $value('general/js_domain'));
        $iriosStore = Validator::isPositiveInt($value('general/store_id')) ? (int) $value('general/store_id') : null;
        $consent = (string) $value('general/consent_mode');
        $slots = Validator::sponsoredSlots($this->rows($value('sponsored/slots')))['slots'];
        $display = Validator::display($this->rows($value('display/list')))['display'];
        $pushUnit = $value('push/ad_unit');
        $pushAuth = trim((string) $value('push/auth'));

        return $this->cache[$key] = [
            'configured' => $flag('general/enabled') && $jsDomain !== '' && $iriosStore !== null,
            'jsDomain' => $jsDomain,
            'storeId' => $iriosStore,
            'consentMode' => in_array($consent, [ConsentMode::EXTERNAL, ConsentMode::GOOGLE, ConsentMode::ALWAYS], true) ? $consent : ConsentMode::COOKIE_RESTRICTION,
            'sponsoredUnits' => $flag('sponsored/enabled') ? Validator::sponsoredUnits($slots) : [],
            'sponsoredLabel' => trim((string) $value('sponsored/label')),
            'display' => $flag('display/enabled') ? $display : [],
            'displayInGridAfter' => Validator::isPositiveInt($value('display/in_grid_after')) ? (int) $value('display/in_grid_after') : 6,
            'push' => $flag('push/enabled') && Validator::isPositiveInt($pushUnit) && $pushAuth !== ''
                ? [
                    'id' => (int) $pushUnit,
                    'auth' => $pushAuth,
                    'trigger' => $value('push/trigger') === PushTrigger::AFTER_PAGES ? PushTrigger::AFTER_PAGES : PushTrigger::AFTER_PURCHASE,
                    'afterPages' => Validator::isPositiveInt($value('push/after_pages')) ? (int) $value('push/after_pages') : 2,
                    'repeatDays' => is_numeric($value('push/repeat_days')) && (int) $value('push/repeat_days') >= 0 ? (int) $value('push/repeat_days') : 30,
                ]
                : null,
            // Every search (results page and live search) is treated as sensitive (Sensitivity)
            'sensitiveSearches' => $flag('sensitive/searches'),
        ];
    }

    /**
     * Ids of the sensitive categories (Sensitivity). Global, like the categories themselves: the same for every store
     * view.
     *
     * @return list<int>
     */
    public function sensitiveCategories(): array
    {
        return Sensitivity::parseIds($this->scopeConfig->getValue(self::PATH . 'sensitive/categories'));
    }

    /** @return array<mixed> */
    private function rows(mixed $stored): array
    {
        if (is_array($stored)) {
            return $stored;
        }
        if (!is_string($stored) || trim($stored) === '') {
            return [];
        }
        try {
            $rows = $this->json->unserialize($stored);
        } catch (\InvalidArgumentException) {
            return [];
        }
        return is_array($rows) ? $rows : [];
    }
}
