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
