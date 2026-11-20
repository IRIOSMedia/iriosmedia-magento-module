<?php
declare(strict_types=1);

namespace Irios\Media\Block\Adminhtml\System\Config;

use Irios\Media\Model\Config\Source\Categories;
use Irios\Media\Model\Sensitivity;
use Magento\Backend\Block\Template\Context;
use Magento\Config\Block\System\Config\Form\Field;
use Magento\Framework\Data\Form\Element\AbstractElement;

/**
 * "Sensitive categories" as a folding tree of checkboxes instead of a multiselect (where a plain click silently drops
 * every previous selection). Closed by default behind a one-line summary; every branch folds on its own and opens if
 * it holds a marked category. A marked category covers its whole subtree, so its descendants show checked, disabled
 * and "included by" it. Only the explicitly marked categories are submitted (disabled checkboxes are not), as the
 * same comma-separated ids at the same path; a hidden empty input makes "nothing checked" clear the setting.
 * The admin JS (Irios_Media/js/category-tree) keeps all of this up to date as the admin clicks and filters.
 */
class SensitiveCategories extends Field
{
    /** @var string */
    protected $_template = 'Irios_Media::system/config/sensitive-categories.phtml';

    /** @var ?AbstractElement */
    private ?AbstractElement $element = null;

    /** @var list<array>|null */
    private ?array $tree = null;

    public function __construct(
        Context $context,
        private readonly Categories $categories,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /**
     * The tree instead of Magento's multiselect.
     *
     * @param AbstractElement $element
     * @return string
     */
    protected function _getElementHtml(AbstractElement $element)
    {
        $this->element = $element;
        $this->tree = null;
        return $this->_toHtml();
    }

    /** Id of the field (the field label points at it). */
    public function getFieldId(): string
    {
        return (string) $this->element?->getHtmlId();
    }

    /** Name of each checkbox: the field's, as a list ("groups[privacy][fields][categories][value][]"). */
    public function getInputName(): string
    {
        $name = (string) $this->element?->getName();
        return str_ends_with($name, '[]') ? $name : $name . '[]';
    }

    /** Name of the hidden empty input, so that nothing checked still submits the field (and clears it). */
    public function getEmptyName(): string
    {
        return substr($this->getInputName(), 0, -2);
    }

    /** Read-only (the value is locked in env.php or config.php): every checkbox disabled. */
    public function isReadOnly(): bool
    {
        return (bool) ($this->element?->getDisabled() || $this->element?->getReadonly());
    }

    /** @return list<int> ids stored now */
    public function getMarkedIds(): array
    {
        return Sensitivity::parseIds($this->element?->getValue());
    }

    /** @return list<array> the annotated tree (see annotate()) */
    public function getTree(): array
    {
        if ($this->tree === null) {
            $this->tree = self::annotate(Categories::nodes($this->categories->rows()), $this->getMarkedIds());
        }
        return $this->tree;
    }

    /** @return list<string> paths of the effectively marked categories, in catalog order */
    public function getSummaryPaths(): array
    {
        return self::summary($this->getTree());
    }

    /** One-line summary: "No sensitive categories", "1 category marked: …", "3 categories marked: …". */
    public function getSummaryText(): string
    {
        $paths = $this->getSummaryPaths();
        return match (count($paths)) {
            0 => (string) __('No sensitive categories'),
            1 => (string) __('1 category marked: %1', $paths[0]),
            default => (string) __('%1 categories marked: %2', count($paths), implode(', ', $paths)),
        };
    }

    /** Settings of the admin JS (data-mage-init): its texts, in the admin's language. */
    public function getInitConfig(): string
    {
        return (string) json_encode(['Irios_Media/js/category-tree' => ['texts' => [
            'none' => (string) __('No sensitive categories'),
            'one' => (string) __('1 category marked: %1'),
            'many' => (string) __('%1 categories marked: %2'),
            'includedBy' => (string) __('included by %1'),
            'show' => (string) __('Show categories'),
            'hide' => (string) __('Hide categories'),
            'matches' => (string) __('%1 categories match'),
            'oneMatch' => (string) __('1 category matches'),
            'noMatch' => (string) __('No category matches'),
        ]]], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * Each category with what the tree shows of it:
     * - own: marked by itself (stored);
     * - includedBy: name of the topmost marked category above it, if any (then it shows checked and disabled);
     * - checked: own or included;
     * - open: its branch starts unfolded because a category below it is marked;
     * - path: names from its root catalog down to it ("Default Category > Health > Vitamins").
     *
     * @param list<array> $nodes the category tree, as Categories::nodes() returns it ({id, name, children})
     * @param list<int> $marked ids of the marked categories
     * @return list<array{id: int, name: string, path: string, own: bool, checked: bool, includedBy: ?string,
     *     open: bool, children: list<array>}>
     */
    public static function annotate(array $nodes, array $marked): array
    {
        $marked = array_flip($marked);
        $walk = function (array $nodes, string $parentPath, ?string $includedBy) use (&$walk, $marked): array {
            $annotated = [];
            foreach ($nodes as $node) {
                $own = isset($marked[$node['id']]);
                $path = $parentPath === '' ? $node['name'] : $parentPath . ' > ' . $node['name'];
                $children = $walk(
                    $node['children'],
                    $path,
                    $includedBy ?? ($own ? $node['name'] : null)
                );
                $annotated[] = [
                    'id' => $node['id'],
                    'name' => $node['name'],
                    'path' => $path,
                    'own' => $own,
                    'checked' => $own || $includedBy !== null,
                    'includedBy' => $includedBy,
                    'open' => self::holdsMarked($children),
                    'children' => $children,
                ];
            }
            return $annotated;
        };
        return $walk($nodes, '', null);
    }

    /**
     * Paths of the categories that are marked and not already covered by a marked category above them.
     *
     * @param list<array> $tree as annotate() returns it
     * @return list<string>
     */
    public static function summary(array $tree): array
    {
        $paths = [];
        foreach ($tree as $node) {
            if ($node['own'] && $node['includedBy'] === null) {
                $paths[] = $node['path'];
            }
            array_push($paths, ...self::summary($node['children']));
        }
        return $paths;
    }

    /** @param list<array> $nodes */
    private static function holdsMarked(array $nodes): bool
    {
        foreach ($nodes as $node) {
            if ($node['own'] || self::holdsMarked($node['children'])) {
                return true;
            }
        }
        return false;
    }
}
