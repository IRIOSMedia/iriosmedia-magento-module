<?php
declare(strict_types=1);

namespace Irios\Media\Model\Config\Source;

use Magento\Catalog\Model\ResourceModel\Category\CollectionFactory as CategoryCollectionFactory;
use Magento\Framework\Data\OptionSourceInterface;

/**
 * Every category of every root catalog, as a tree (each one after its parent, indented by its depth, siblings in
 * their order), for "Sensitive categories". The tree root (level 0), which no one sees, is left out.
 */
class Categories implements OptionSourceInterface
{
    private const INDENT = "\u{00A0}\u{00A0}\u{00A0}\u{00A0}";

    public function __construct(private readonly CategoryCollectionFactory $categories)
    {
    }

    public function toOptionArray(): array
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
        return self::tree($rows);
    }

    /**
     * @param list<array{id: int, parent: int, level: int, position: int, name: string}> $rows
     * @return list<array{value: string, label: string}>
     */
    public static function tree(array $rows): array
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
        $options = [];
        $walk = function (int $parent, int $depth) use (&$walk, &$options, $children): void {
            foreach ($children[$parent] ?? [] as $row) {
                $name = trim($row['name']) !== '' ? trim($row['name']) : (string) __('Category %1', $row['id']);
                $options[] = [
                    'value' => (string) $row['id'],
                    'label' => str_repeat(self::INDENT, $depth) . $name . ' (ID ' . $row['id'] . ')',
                ];
                $walk($row['id'], $depth + 1);
            }
        };
        $walk(0, 0);
        return $options;
    }
}
