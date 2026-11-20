<?php
declare(strict_types=1);

namespace Irios\Media\Test\Unit\Block\Adminhtml\System\Config;

use Irios\Media\Block\Adminhtml\System\Config\SensitiveCategories;
use Irios\Media\Model\Config\Source\Categories;
use Magento\Directory\Helper\Data as DirectoryHelper;
use Magento\Framework\Data\Form\Element\AbstractElement;
use Magento\Framework\Escaper;
use Magento\Framework\Json\Helper\Data as JsonHelper;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;
use Magento\Framework\Translate\InlineInterface;
use Magento\Framework\View\Helper\SecureHtmlRenderer;
use Magento\Framework\ZendEscaper;
use PHPUnit\Framework\TestCase;

/**
 * "Sensitive categories" as a folding tree of checkboxes: every category in catalog order, a marked one covers its
 * whole subtree (shown checked, disabled, "included by"), only the explicit marks are submitted, and nothing checked
 * still submits the field (empty).
 */
class SensitiveCategoriesTest extends TestCase
{
    private const ROWS = [
        ['id' => 2, 'parent' => 1, 'level' => 1, 'position' => 1, 'name' => 'Default Category'],
        ['id' => 5, 'parent' => 2, 'level' => 2, 'position' => 2, 'name' => 'Health'],
        ['id' => 4, 'parent' => 2, 'level' => 2, 'position' => 1, 'name' => 'Beauty'],
        ['id' => 8, 'parent' => 4, 'level' => 3, 'position' => 1, 'name' => 'Skin'],
        ['id' => 7, 'parent' => 5, 'level' => 3, 'position' => 2, 'name' => 'Vitamins'],
        ['id' => 9, 'parent' => 5, 'level' => 3, 'position' => 1, 'name' => 'First aid'],
        ['id' => 10, 'parent' => 9, 'level' => 4, 'position' => 1, 'name' => 'Bandages'],
        ['id' => 3, 'parent' => 1, 'level' => 1, 'position' => 2, 'name' => 'Second <Catalog> & "Co"'],
    ];

    /** @return array<int, array> each category by id, flattened */
    private static function byId(array $tree): array
    {
        $all = [];
        foreach ($tree as $node) {
            $all[$node['id']] = $node;
            $all += self::byId($node['children']);
        }
        return $all;
    }

    public function testEveryCategoryNestedInCatalogOrderWithItsPath(): void
    {
        $tree = SensitiveCategories::annotate(Categories::nodes(self::ROWS), []);

        $this->assertSame([2, 3], array_column($tree, 'id'));
        $this->assertSame([4, 5], array_column($tree[0]['children'], 'id'));
        $this->assertSame([9, 7], array_column($tree[0]['children'][1]['children'], 'id'));
        $all = self::byId($tree);
        $this->assertSame([2, 4, 8, 5, 9, 10, 7, 3], array_keys($all));
        $this->assertSame('Default Category > Health > First aid > Bandages', $all[10]['path']);
        foreach ($all as $node) {
            $this->assertFalse($node['checked']);
            $this->assertNull($node['includedBy']);
            $this->assertFalse($node['open'], 'nothing marked: every branch folded');
        }
        $this->assertSame([], SensitiveCategories::summary($tree));
    }

    public function testAMarkedCategoryIncludesItsWholeSubtreeAndUnfoldsTheBranchesAboveIt(): void
    {
        $all = self::byId(SensitiveCategories::annotate(Categories::nodes(self::ROWS), [5, 10, 8]));

        $this->assertTrue($all[5]['own'] && $all[5]['checked']);
        $this->assertNull($all[5]['includedBy']);
        foreach ([9, 7, 10] as $id) {
            $this->assertTrue($all[$id]['checked']);
            $this->assertSame('Health', $all[$id]['includedBy'], 'included by the topmost marked category');
        }
        // Bandages is also marked on its own (kept, shown as included while Health is marked)
        $this->assertTrue($all[10]['own']);
        $this->assertFalse($all[3]['checked']);
        $this->assertFalse($all[4]['own']);
        $this->assertNull($all[8]['includedBy']);

        $this->assertTrue($all[2]['open']);
        $this->assertTrue($all[4]['open']);
        $this->assertTrue($all[5]['open']);
        $this->assertTrue($all[9]['open']);
        $this->assertFalse($all[3]['open']);

        $tree = SensitiveCategories::annotate(Categories::nodes(self::ROWS), [5, 10, 8]);
        $this->assertSame(
            ['Default Category > Beauty > Skin', 'Default Category > Health'],
            SensitiveCategories::summary($tree),
            'what is covered by a marked category above it is not counted again'
        );
    }

    private function render(string $stored, bool $readOnly = false): string
    {
        $helper = new ObjectManager($this);
        $categories = $this->createMock(Categories::class);
        $categories->method('rows')->willReturn(self::ROWS);
        // Magento's blocks still take a few helpers from the global object manager
        $helper->prepareObjectManager([
            [JsonHelper::class, $this->createMock(JsonHelper::class)],
            [DirectoryHelper::class, $this->createMock(DirectoryHelper::class)],
            [SecureHtmlRenderer::class, $this->createMock(SecureHtmlRenderer::class)],
            [InlineInterface::class, $this->createMock(InlineInterface::class)],
            [ZendEscaper::class, new ZendEscaper()],
        ]);
        $block = $helper->getObject(SensitiveCategories::class, ['categories' => $categories]);
        $element = $this->getMockBuilder(AbstractElement::class)->disableOriginalConstructor()
            ->onlyMethods(['getHtmlId', 'getName', 'getReadonly'])->getMockForAbstractClass();
        $element->method('getHtmlId')->willReturn('irios_media_general_privacy_categories');
        $element->method('getName')->willReturn('groups[privacy][fields][categories][value][]');
        $element->method('getReadonly')->willReturn(false);
        $element->setData('value', $stored);
        $element->setData('disabled', $readOnly);
        (new \ReflectionProperty(SensitiveCategories::class, 'element'))->setValue($block, $element);

        $escaper = $helper->getObject(Escaper::class);
        $template = __DIR__ . '/../../../../../../view/adminhtml/templates/system/config/sensitive-categories.phtml';
        $render = static function () use ($block, $escaper, $template): string {
            ob_start();
            try {
                include $template;
            } finally {
                $html = (string) ob_get_clean();
            }
            return $html;
        };
        return $render();
    }

    private static function dom(string $html): \DOMXPath
    {
        $document = new \DOMDocument();
        libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="utf-8"?><div>' . $html . '</div>');
        libxml_clear_errors();
        return new \DOMXPath($document);
    }

    public function testTheTreeSubmitsOnlyTheExplicitMarksAndAnEmptyValueWhenNothingIsChecked(): void
    {
        $xpath = self::dom($this->render('5,8'));

        $hidden = $xpath->query('//input[@type="hidden"]');
        $this->assertSame(1, $hidden->length);
        $this->assertSame('groups[privacy][fields][categories][value]', $hidden->item(0)->getAttribute('name'));
        $this->assertSame('', $hidden->item(0)->getAttribute('value'));

        $boxes = $xpath->query('//input[@type="checkbox"]');
        $this->assertSame(8, $boxes->length);
        $state = [];
        foreach ($boxes as $box) {
            $this->assertSame('groups[privacy][fields][categories][value][]', $box->getAttribute('name'));
            $label = $xpath->query('//label[@for="' . $box->getAttribute('id') . '"]');
            $this->assertSame(1, $label->length, 'every checkbox has its label');
            $state[$label->item(0)->textContent] = ($box->hasAttribute('checked') ? 'checked' : '-')
                . ($box->hasAttribute('disabled') ? ' disabled' : '');
        }
        $this->assertSame([
            'Default Category' => '-',
            'Beauty' => '-',
            'Skin' => 'checked',
            'Health' => 'checked',
            'First aid' => 'checked disabled',
            'Bandages' => 'checked disabled',
            'Vitamins' => 'checked disabled',
            'Second <Catalog> & "Co"' => '-',
        ], $state);

        $included = $xpath->query('//span[@class="irios-tree__included"][not(@hidden)]');
        $this->assertSame(3, $included->length);
        $this->assertSame('included by Health', $included->item(0)->textContent);

        // Closed by default behind the one-line summary
        $this->assertSame(1, $xpath->query('//div[@class="irios-tree__panel"][@hidden]')->length);
        $this->assertSame(
            '2 categories marked: Default Category > Beauty > Skin, Default Category > Health',
            trim($xpath->query('//p[@class="irios-tree__summary"]')->item(0)->textContent)
        );
        // Branches above a marked category start unfolded, the others folded
        $folds = [];
        foreach ($xpath->query('//button[@class="irios-tree__fold"]') as $fold) {
            $group = $xpath->query('//ul[@id="' . $fold->getAttribute('aria-controls') . '"]')->item(0);
            $this->assertNotNull($group);
            $this->assertSame($fold->getAttribute('aria-expanded') === 'false', $group->hasAttribute('hidden'));
            $folds[$fold->getAttribute('aria-label')] = $fold->getAttribute('aria-expanded');
        }
        $this->assertSame([
            'Subcategories of Default Category' => 'true',
            'Subcategories of Beauty' => 'true',
            'Subcategories of Health' => 'false', // marked itself, nothing marked below it
            'Subcategories of First aid' => 'false',
        ], $folds);

        $init = json_decode($xpath->query('//div[@class="irios-tree"]')->item(0)->getAttribute('data-mage-init'), true);
        $this->assertSame('included by %1', $init['Irios_Media/js/category-tree']['texts']['includedBy']);
    }

    public function testNothingStoredShowsNoSensitiveCategoriesAndNothingChecked(): void
    {
        $html = $this->render('');
        $xpath = self::dom($html);
        $this->assertSame(0, $xpath->query('//input[@type="checkbox"][@checked]')->length);
        $summary = $xpath->query('//p[@class="irios-tree__summary"]')->item(0);
        $this->assertSame('No sensitive categories', trim($summary->textContent));
        $this->assertSame(0, $xpath->query('//ul[@class="irios-tree__group"][not(@hidden)]')->length);
    }

    public function testNamesAreEscaped(): void
    {
        $html = $this->render('3');
        $this->assertStringNotContainsString('<Catalog>', $html);
        $this->assertStringContainsString('Second &lt;Catalog&gt; &amp; &quot;Co&quot;', $html);
        $xpath = self::dom($html);
        $item = $xpath->query('//li[label]|//li[div/label[contains(., "Second")]]')->item(0);
        $this->assertSame('Second <Catalog> & "Co"', $item->getAttribute('data-name'));
        $this->assertSame(
            '1 category marked: Second <Catalog> & "Co"',
            $xpath->query('//p[@class="irios-tree__summary"]')->item(0)->getAttribute('title')
        );
    }

    public function testReadOnlyDisablesEveryCheckboxAndTheEmptyValue(): void
    {
        $xpath = self::dom($this->render('5', true));
        $this->assertSame(0, $xpath->query('//input[@type="checkbox"][not(@disabled)]')->length);
        $this->assertSame(1, $xpath->query('//input[@type="hidden"][@disabled]')->length);
    }
}
