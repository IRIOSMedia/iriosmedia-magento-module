<?php
declare(strict_types=1);

namespace Irios\Media\Test\Unit\Model;

use Irios\Media\Model\Selectors;
use PHPUnit\Framework\TestCase;

/**
 * Ads are placed by finding things in the theme's HTML, so a theme that names them differently needs them changed.
 * That has to be possible from the store's own di.xml: otherwise every theme means a new version of the module.
 */
class SelectorsTest extends TestCase
{
    public function testAThemeCanChangeWhereItsListingIs(): void
    {
        $selectors = (new Selectors(['item' => '.my-product-card']))->all();

        $this->assertSame('.my-product-card', $selectors['item']);
        $this->assertSame(Selectors::defaults()['sidebar'], $selectors['sidebar'], 'the rest keep theirs');
    }

    public function testWhatIsNotGivenKeepsTheTestedDefault(): void
    {
        $this->assertSame(Selectors::defaults(), (new Selectors([]))->all());
    }

    public function testAnEmptyValueIsIgnoredInsteadOfLeavingTheStoreWithoutAds(): void
    {
        $selectors = (new Selectors(['item' => '  ', 'sidebar' => '']))->all();

        $this->assertSame(Selectors::defaults()['item'], $selectors['item']);
        $this->assertSame(Selectors::defaults()['sidebar'], $selectors['sidebar']);
    }

    public function testSomethingThatIsNotASelectorChangesNothing(): void
    {
        $selectors = (new Selectors(['item' => ['nope'], 'related' => null, 'invented' => '.x']))->all();

        $this->assertSame(Selectors::defaults()['item'], $selectors['item']);
        $this->assertSame(Selectors::defaults()['related'], $selectors['related']);
        $this->assertArrayNotHasKey('invented', $selectors, 'only the ones the JS looks for');
    }

    public function testEveryPlaceTheJsLooksForIsThere(): void
    {
        $this->assertSame(
            ['grid', 'item', 'listingControls', 'sidebar', 'productTabs', 'related'],
            array_keys(Selectors::defaults())
        );
    }
}
