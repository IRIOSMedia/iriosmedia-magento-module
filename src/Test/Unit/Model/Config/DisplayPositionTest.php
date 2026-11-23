<?php
declare(strict_types=1);

namespace Irios\Media\Test\Unit\Model\Config;

use Irios\Media\Model\Config\Source\DisplayPosition;
use PHPUnit\Framework\TestCase;

class DisplayPositionTest extends TestCase
{
    public function testThePositionsOfTheCommonCatalogInTheirOrder(): void
    {
        $options = (new DisplayPosition())->toOptionArray();
        $this->assertSame(DisplayPosition::POSITIONS, array_column($options, 'value'));
        $this->assertSame([
            'Manual only',
            'Category: top (plp-top)',
            'Category: in grid (plp-in-grid)',
            'Category: bottom (plp-bottom)',
            'Category: sidebar (plp-sidebar)',
            'Product: description (pdp-main)',
            'Product: related (pdp-secondary)',
        ], array_map('strval', array_column($options, 'label')));
    }

    public function testEveryAutomaticPositionHasTheNameOfItsAdUnit(): void
    {
        $automatic = array_values(array_filter(DisplayPosition::POSITIONS));
        $this->assertSame($automatic, array_keys(DisplayPosition::AD_UNIT_NAMES));
        foreach (DisplayPosition::AD_UNIT_NAMES as $name) {
            $this->assertMatchesRegularExpression('/^[a-z0-9-]{1,33}$/', $name, 'a valid tag, also with -mobile');
        }
    }
}
