<?php
declare(strict_types=1);

namespace Irios\Media\Test\Unit\Model;

use Irios\Media\Model\Validator;
use PHPUnit\Framework\TestCase;

class ValidatorTest extends TestCase
{
    public function testDomainIsNormalisedOrRejected(): void
    {
        $this->assertSame('shop.iriosmedia.online', Validator::normalizeDomain(' https://Shop.IriosMedia.online/ '));
        $this->assertSame('', Validator::normalizeDomain('not a domain'));
        $this->assertSame('', Validator::normalizeDomain('shop.iriosmedia.online/path'));
    }

    public function testSponsoredSlotsAreValidatedSortedAndGroupedByAdUnit(): void
    {
        $result = Validator::sponsoredSlots([
            '_1' => ['position' => '3', 'ad_unit' => '7', 'auth' => 'a'],
            '_2' => ['position' => '1', 'ad_unit' => '7', 'auth' => 'a'],
            '_3' => ['position' => '2', 'ad_unit' => '8', 'auth' => 'b'],
            '_4' => ['position' => '1', 'ad_unit' => '9', 'auth' => 'c'], // duplicate
            '_5' => ['position' => '51', 'ad_unit' => '9', 'auth' => 'c'], // out of range
            '_6' => ['position' => '4', 'ad_unit' => '9', 'auth' => ''], // no auth
            '_7' => ['position' => '', 'ad_unit' => '', 'auth' => ''], // empty: ignored
        ]);
        $this->assertSame([1, 2, 3], array_column($result['slots'], 'position'));
        $this->assertCount(3, $result['errors']);
        $this->assertSame([
            ['adUnit' => 7, 'auth' => 'a', 'positions' => [1, 3]],
            ['adUnit' => 8, 'auth' => 'b', 'positions' => [2]],
        ], Validator::sponsoredUnits($result['slots']));
    }

    public function testDisplayPlacementsNeedAValidUniqueTagFormatIdAuthAndPosition(): void
    {
        $result = Validator::display([
            ['tag' => 'PLP', 'ad_unit' => '1', 'auth' => 'a', 'position' => 'category_after_products'], // no format: image
            ['tag' => 'pdp-video', 'format' => 'video', 'ad_unit' => '5', 'auth' => 'e', 'position' => 'product_before_description'],
            ['tag' => 'plp', 'ad_unit' => '2', 'auth' => 'b', 'position' => ''],
            ['tag' => 'bad tag', 'ad_unit' => '3', 'auth' => 'c', 'position' => ''],
            ['tag' => 'pdp', 'ad_unit' => '4', 'auth' => 'd', 'position' => 'header'],
            ['tag' => 'gif', 'format' => 'gif', 'ad_unit' => '6', 'auth' => 'f', 'position' => ''],
            ['tag' => 'grid-mobile', 'device' => 'mobile', 'ad_unit' => '7', 'auth' => 'g', 'position' => 'category_in_grid'],
            ['tag' => 'tv', 'device' => 'tv', 'ad_unit' => '8', 'auth' => 'h', 'position' => ''],
        ]);
        $this->assertSame([
            ['tag' => 'plp', 'format' => 'image', 'type' => 'banner', 'device' => 'all', 'id' => 1, 'auth' => 'a', 'position' => 'category_after_products'],
            ['tag' => 'pdp-video', 'format' => 'video', 'type' => 'video', 'device' => 'all', 'id' => 5, 'auth' => 'e', 'position' => 'product_before_description'],
            ['tag' => 'grid-mobile', 'format' => 'image', 'type' => 'banner', 'device' => 'mobile', 'id' => 7, 'auth' => 'g', 'position' => 'category_in_grid'],
        ], $result['display']);
        $this->assertCount(5, $result['errors']);
    }

    public function testTheHomePageHasNoAutomaticPosition(): void
    {
        // Every home page is different: home-main and home-secondary are placed by hand (Manual only, the widget)
        $result = Validator::display([
            ['tag' => 'home-main', 'device' => 'desktop', 'ad_unit' => '1', 'auth' => 'a', 'position' => ''],
            ['tag' => 'home-secondary', 'ad_unit' => '3', 'auth' => 'c', 'position' => 'home_secondary'],
        ], true);
        $this->assertSame(['home-main'], array_column($result['display'], 'tag'));
        $this->assertSame(['Placement "home-secondary": unknown position "home_secondary"'], $result['errors']);
    }

    public function testTheCategorySidebarIsDesktopOnly(): void
    {
        $rows = [
            ['tag' => 'side-all', 'device' => 'all', 'ad_unit' => '1', 'auth' => 'a', 'position' => 'category_sidebar'],
            ['tag' => 'side-mobile', 'device' => 'mobile', 'ad_unit' => '2', 'auth' => 'b', 'position' => 'category_sidebar'],
            ['tag' => 'side-desktop', 'device' => 'desktop', 'ad_unit' => '3', 'auth' => 'c', 'position' => 'category_sidebar'],
        ];

        // Saving: only the desktop row
        $saved = Validator::display($rows, true);
        $this->assertSame(['side-desktop'], array_column($saved['display'], 'tag'));
        $this->assertCount(2, $saved['errors']);
        $this->assertStringContainsString('only shown on desktop', $saved['errors'][0]);

        // Reading what was stored: the one for all devices keeps working on desktop, the mobile one never shows
        $read = Validator::display($rows);
        $this->assertSame(['side-all', 'side-desktop'], array_column($read['display'], 'tag'));
        $this->assertSame(['desktop', 'desktop'], array_column($read['display'], 'device'));
    }
}
