<?php
declare(strict_types=1);

namespace Irios\Media\Model\Config\Source;

use Magento\Catalog\Model\ResourceModel\Category\CollectionFactory as CategoryCollectionFactory;
use Magento\Framework\Data\OptionSourceInterface;

/**
 * Every category of every root catalog, as a tree (siblings in their order), for "Sensitive categories": nested for
 * its checkbox tree (nodes()), or flat with each one after its parent, indented by its depth (toOptionArray()). The
 * tree root (level 0), which no one sees, is left out.
 */
class Categories implements OptionSourceInterface
{
    private const INDENT = "\u{00A0}\u{00A0}\u{00A0}\u{00A0}";

    public function __construct(private readonly CategoryCollectionFactory $categories)
    {
    }

    public function toOptionArray(): array
    {
        return self::tree($this->rows());
    }

    /**
     * Every category but the tree root, as read from the catalog (names of the admin scope).
     *
     * @return list<array{id: int, parent: int, level: int, position: int, name: string}>
     */
    public function rows(): array
    {
        $rows = [];
        $collection = $this->categories->create()
            ->addAttributeToSelect('name')
            ->addFieldToFilter('level', ['gt' => 0]);
        foreach ($collection as $category) {
            $rows[] = [
                'id' => (int) $category->getId(),
                'parent' => (int) $category->getParentId(),
                'level' => (int) $category->getLevel(),
                'position' => (int) $category->getPosition(),
                'name' => (string) $category->getName(),
            ];
        }
        return $rows;
    }

    /**
     * @param list<array{id: int, parent: int, level: int, position: int, name: string}> $rows
     * @return list<array{value: string, label: string}>
     */
    public static function tree(array $rows): array
    {
        $options = [];
        $walk = function (array $nodes, int $depth) use (&$walk, &$options): void {
            foreach ($nodes as $node) {
                $options[] = [
                    'value' => (string) $node['id'],
                    'label' => str_repeat(self::INDENT, $depth) . $node['name'] . ' (ID ' . $node['id'] . ')',
                ];
                $walk($node['children'], $depth + 1);
            }
        };
        $walk(self::nodes($rows), 0);
        return $options;
    }

    /**
     * The same tree, nested: each category with its children, siblings in their order. A category with no name is
     * called "Category <id>".
     *
     * @param list<array{id: int, parent: int, level: int, position: int, name: string}> $rows
     * @return list<array{id: int, name: string, children: list<array>}>
     */
    public static function nodes(array $rows): array
    {
        $ids = array_column($rows, 'id');
        $children = [];
        foreach ($rows as $row) {
            // A category whose parent is not listed starts a tree (the root catalogs)
            $children[in_array($row['parent'], $ids, true) ? $row['parent'] : 0][] = $row;
        }
        foreach ($children as &$list) {
            usort($list, static fn ($a, $b) => [$a['position'], $a['id']] <=> [$b['position'], $b['id']]);
        }
        unset($list);
        $build = function (int $parent) use (&$build, $children): array {
            $nodes = [];
            foreach ($children[$parent] ?? [] as $row) {
                $name = trim($row['name']) !== '' ? trim($row['name']) : (string) __('Category %1', $row['id']);
                $nodes[] = ['id' => $row['id'], 'name' => $name, 'children' => $build($row['id'])];
            }
            return $nodes;
        };
        return $build(0);
    }
}
