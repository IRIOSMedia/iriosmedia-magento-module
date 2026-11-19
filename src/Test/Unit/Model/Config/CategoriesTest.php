<?php
declare(strict_types=1);

namespace Irios\Media\Test\Unit\Model\Config;

use Irios\Media\Model\Config\Source\Categories;
use PHPUnit\Framework\TestCase;

/** "Sensitive categories" lists the whole tree of every root catalog, each category under its parent. */
class CategoriesTest extends TestCase
{
    public function testEveryRootCatalogAsATreeIndentedByDepthWithSiblingsInTheirOrder(): void
    {
        $row = static fn (int $id, int $parent, int $level, int $position, string $name) =>
            ['id' => $id, 'parent' => $parent, 'level' => $level, 'position' => $position, 'name' => $name];
        $options = Categories::tree([
            $row(12, 3, 2, 1, 'Outlet'),
            $row(7, 5, 3, 2, 'Vitamins'),
            $row(2, 1, 1, 1, 'Default Category'),
            $row(5, 2, 2, 1, 'Health'),
            $row(3, 1, 1, 2, 'Second Catalog'),
            $row(9, 5, 3, 1, 'First aid'),
        ]);

        $indent = "\u{00A0}\u{00A0}\u{00A0}\u{00A0}";
        $this->assertSame(['2', '5', '9', '7', '3', '12'], array_column($options, 'value'));
        $this->assertSame([
            'Default Category (ID 2)',
            $indent . 'Health (ID 5)',
            $indent . $indent . 'First aid (ID 9)',
            $indent . $indent . 'Vitamins (ID 7)',
            'Second Catalog (ID 3)',
            $indent . 'Outlet (ID 12)',
        ], array_column($options, 'label'));
    }
}
