<?php
declare(strict_types=1);

namespace Irios\Media\Model;

use Irios\Media\Model\Config\Source\ConsentMode;
use Magento\Cookie\Helper\Cookie as CookieHelper;
use Magento\Framework\Stdlib\CookieManagerInterface;

/**
 * Shopper consent for IRIOS Media (personalised advertising), on the server: needed to return uids and to keep the
 * IRIOS uid on the order. Without consent there are still ads (contextual), but no tracker, uids or session.
 *
 * - cookie_restriction: Magento's cookie restriction notice (Stores → Configuration → General → Web → Default Cookie
 *   Settings → Cookie Restriction Mode). If that mode is off, the shopper is never asked: no consent.
 * - external: a consent platform calls window.IriosMagento.setConsent(), which stores the irios_consent cookie.
 * - google_consent_mode: the store's cookie banner sets Google Consent Mode v2; the storefront JS reads it and stores
 *   the answer in the irios_consent cookie too.
 * - always: the merchant handles consent elsewhere.
 */
class Consent
{
    public const COOKIE = 'irios_consent';

    public function __construct(
        private readonly Settings $settings,
        private readonly CookieHelper $cookieHelper,
        private readonly CookieManagerInterface $cookies
    ) {
    }

    public function granted(?int $storeId = null): bool
    {
        return match ($this->settings->get($storeId)['consentMode']) {
            ConsentMode::ALWAYS => true,
            // The browser keeps the answer of the platform or of Google Consent Mode in the irios_consent cookie
            ConsentMode::EXTERNAL, ConsentMode::GOOGLE => $this->cookies->getCookie(self::COOKIE) === '1',
            default => $this->cookieHelper->isCookieRestrictionModeEnabled()
                && !$this->cookieHelper->isUserNotAllowSaveCookie(),
        };
    }
}
