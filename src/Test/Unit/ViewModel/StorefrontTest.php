<?php
declare(strict_types=1);

namespace Irios\Media\Test\Unit\ViewModel;

use Irios\Media\ViewModel\Storefront;
use PHPUnit\Framework\TestCase;

class StorefrontTest extends TestCase
{
    public function testMagentoLocalesAsBcp47(): void
    {
        $this->assertSame('es-ES', Storefront::language('es_ES'));
        $this->assertSame('en', Storefront::language('en'));
        $this->assertNull(Storefront::language(''));
    }

    /**
     * irios-loader.js rejects a banner, video or product auction without a valid language (es or es-ES): the config
     * carries one whenever any locale has a language, and null (no ads requested) only when none has.
     */
    public function testTheAuctionLanguageIsAlwaysValidOrNull(): void
    {
        $this->assertSame('pt-BR', Storefront::language('pt_BR', 'en_US'));
        $this->assertSame('de-DE', Storefront::language('de_DE_formal'));
        $this->assertSame('es', Storefront::language('es_419'), 'a region irios-loader.js rejects: the language alone');
        $this->assertSame('en-GB', Storefront::language('', 'en_GB'), 'without the store view locale: the configured one');
        $this->assertSame('es-ES', Storefront::language('es-es'));
        $this->assertNull(Storefront::language('', '??'));
        $this->assertNull(Storefront::language());
        foreach (['es_ES', 'es_419', 'zh_Hans_CN', 'ast_ES', 'EN', 'x', ''] as $locale) {
            $language = Storefront::language($locale);
            $this->assertTrue(
                $language === null || preg_match('/^[a-z]{2,3}(-[A-Z]{2,3})?$/', $language) === 1,
                "{$locale} → {$language}"
            );
        }
    }

    public function testLiveSearchIsOneAdOfTheUnitOfTheLowestPosition(): void
    {
        $units = [
            ['adUnit' => 8, 'auth' => 'b', 'positions' => [4, 6]],
            ['adUnit' => 7, 'auth' => 'a', 'positions' => [3, 1]],
        ];
        $this->assertSame([['adUnit' => 7, 'auth' => 'a', 'positions' => [1]]], Storefront::liveSearchUnits($units));
        $this->assertNull(Storefront::liveSearchUnits([]));
    }
}
