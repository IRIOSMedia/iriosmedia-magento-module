<?php
declare(strict_types=1);

namespace Irios\Media\Test\Unit\Model;

use Irios\Media\Model\Config\Source\ConsentMode;
use Irios\Media\Model\Consent;
use Irios\Media\Model\Settings;
use Magento\Cookie\Helper\Cookie as CookieHelper;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Framework\Stdlib\CookieManagerInterface;
use PHPUnit\Framework\TestCase;

/**
 * The decision that gates every identifier: with it there are uids and the IRIOS uid is kept on the order, without it
 * only contextual ads. Nothing but a clear yes counts as consent.
 */
class ConsentTest extends TestCase
{
    /**
     * @param array{restriction?: bool, answered?: bool, cookie?: ?string} $visitor restriction: the store asks about
     *     cookies at all; answered: the visitor accepted them; cookie: the irios_consent cookie
     */
    private function granted(string $mode, array $visitor = []): bool
    {
        $settings = $this->createMock(Settings::class);
        $settings->method('get')->willReturn(['consentMode' => $mode]);
        $cookieHelper = $this->createMock(CookieHelper::class);
        $cookieHelper->method('isCookieRestrictionModeEnabled')->willReturn($visitor['restriction'] ?? false);
        $cookieHelper->method('isUserNotAllowSaveCookie')->willReturn(!($visitor['answered'] ?? false));
        $cookies = $this->createMock(CookieManagerInterface::class);
        $cookies->method('getCookie')->willReturnCallback(
            static fn (string $name) => $name === Consent::COOKIE ? ($visitor['cookie'] ?? null) : null
        );

        return (new Consent($settings, $cookieHelper, $cookies))->granted();
    }

    public function testAlwaysModeNeedsNoAnswerFromTheShopper(): void
    {
        $this->assertTrue($this->granted(ConsentMode::ALWAYS));
        $this->assertTrue($this->granted(ConsentMode::ALWAYS, ['restriction' => true, 'answered' => false]));
    }

    public function testExternalModeFollowsTheConsentPlatformCookie(): void
    {
        $this->assertTrue($this->granted(ConsentMode::EXTERNAL, ['cookie' => '1']));
        $this->assertFalse($this->granted(ConsentMode::EXTERNAL, ['cookie' => '0']));
        $this->assertFalse($this->granted(ConsentMode::EXTERNAL, ['cookie' => null]));
        // Only the exact value, never anything that merely looks like a yes
        $this->assertFalse($this->granted(ConsentMode::EXTERNAL, ['cookie' => 'true']));
        $this->assertFalse($this->granted(ConsentMode::EXTERNAL, ['cookie' => 'yes']));
    }

    /** Google Consent Mode: the storefront JS keeps the banner's answer in the same cookie. */
    public function testGoogleConsentModeFollowsTheAnswerTheBrowserStored(): void
    {
        $this->assertTrue($this->granted(ConsentMode::GOOGLE, ['cookie' => '1']));
        $this->assertFalse($this->granted(ConsentMode::GOOGLE, ['cookie' => '0']));
        $this->assertFalse($this->granted(ConsentMode::GOOGLE, ['cookie' => null]));
        $this->assertFalse($this->granted(ConsentMode::GOOGLE, ['restriction' => true, 'answered' => true]));
    }

    /** The platform cookie says nothing in the other modes, and the cookie notice says nothing in external mode. */
    public function testEachModeOnlyListensToItsOwnSourceOfConsent(): void
    {
        $this->assertFalse($this->granted(ConsentMode::COOKIE_RESTRICTION, ['cookie' => '1']));
        $this->assertFalse($this->granted(ConsentMode::EXTERNAL, ['restriction' => true, 'answered' => true]));
    }

    public function testCookieRestrictionModeNeedsTheNoticeAndTheShoppersYes(): void
    {
        $this->assertTrue($this->granted(ConsentMode::COOKIE_RESTRICTION, ['restriction' => true, 'answered' => true]));
        $this->assertFalse($this->granted(ConsentMode::COOKIE_RESTRICTION, ['restriction' => true, 'answered' => false]));
    }

    /** With the notice off the shopper is never asked, so there is no consent to assume. */
    public function testWithoutTheCookieNoticeThereIsNoConsent(): void
    {
        $this->assertFalse($this->granted(ConsentMode::COOKIE_RESTRICTION, ['restriction' => false, 'answered' => true]));
    }

    /**
     * @dataProvider storedConsentModes
     */
    public function testAnUnknownStoredModeFallsBackToTheCookieNotice(mixed $stored, string $expected): void
    {
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnCallback(
            static fn (string $path) => $path === 'irios_media/general/consent_mode' ? $stored : null
        );
        $scopeConfig->method('isSetFlag')->willReturn(false);

        $this->assertSame($expected, (new Settings($scopeConfig, new Json()))->get()['consentMode']);
    }

    public static function storedConsentModes(): array
    {
        return [
            'external' => [ConsentMode::EXTERNAL, ConsentMode::EXTERNAL],
            'google consent mode' => [ConsentMode::GOOGLE, ConsentMode::GOOGLE],
            'always' => [ConsentMode::ALWAYS, ConsentMode::ALWAYS],
            'cookie restriction' => [ConsentMode::COOKIE_RESTRICTION, ConsentMode::COOKIE_RESTRICTION],
            // Values that do not come from the admin form: config:set, app/etc/config.php or an older release
            'unknown' => ['whatever', ConsentMode::COOKIE_RESTRICTION],
            'empty' => ['', ConsentMode::COOKIE_RESTRICTION],
            'never set' => [null, ConsentMode::COOKIE_RESTRICTION],
            'almost always' => ['ALWAYS', ConsentMode::COOKIE_RESTRICTION],
        ];
    }
}
