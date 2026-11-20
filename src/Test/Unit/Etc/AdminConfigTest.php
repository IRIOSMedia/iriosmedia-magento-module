<?php
declare(strict_types=1);

namespace Irios\Media\Test\Unit\Etc;

use PHPUnit\Framework\TestCase;

/**
 * The admin pages (etc/adminhtml/system.xml), the admin menu (etc/adminhtml/menu.xml) and their ACL (etc/acl.xml):
 * four pages, as in the other IRIOS Media integrations, each with its own ACL resource, and every setting stored at
 * the same path as when they were one page, so the stores keep their settings.
 */
class AdminConfigTest extends TestCase
{
    /** Every stored setting, as stored before the split into four pages (plus the read-only Version). */
    private const PATHS = [
        'irios_media/general/version',
        'irios_media/general/enabled',
        'irios_media/general/js_domain',
        'irios_media/general/store_id',
        'irios_media/general/check_updates',
        'irios_media/general/consent_mode',
        'irios_media/sensitive/categories',
        'irios_media/sensitive/searches',
        'irios_media/sponsored/enabled',
        'irios_media/sponsored/slots',
        'irios_media/sponsored/label',
        'irios_media/display/enabled',
        'irios_media/display/list',
        'irios_media/display/in_grid_after',
        'irios_media/push/enabled',
        'irios_media/push/ad_unit',
        'irios_media/push/auth',
        'irios_media/push/trigger',
        'irios_media/push/after_pages',
        'irios_media/push/repeat_days',
    ];

    /** Pages in menu order: config section => ACL resource. */
    private const PAGES = [
        'irios_media_general' => 'Irios_Media::config_general',
        'irios_media_sponsored' => 'Irios_Media::config_sponsored',
        'irios_media_display' => 'Irios_Media::config_display',
        'irios_media_push' => 'Irios_Media::config_push',
    ];

    private function xml(string $file): \SimpleXMLElement
    {
        $xml = simplexml_load_file(__DIR__ . '/../../../etc/' . $file);
        $this->assertNotFalse($xml, $file);
        return $xml;
    }

    public function testEveryFieldKeepsItsStoredPath(): void
    {
        $paths = [];
        foreach ($this->xml('adminhtml/system.xml')->xpath('//section/group/field') as $field) {
            $this->assertNotSame('', (string) $field->config_path, 'field ' . $field['id'] . ' has no config_path');
            // The field id stays the last part of its path (Magento's depends and the element ids use it)
            $this->assertStringEndsWith('/' . $field['id'], (string) $field->config_path);
            $paths[] = (string) $field->config_path;
        }
        $this->assertSame(array_unique($paths), $paths, 'a path is shown twice');
        sort($paths);
        $expected = self::PATHS;
        sort($expected);
        $this->assertSame($expected, $paths);
    }

    public function testEveryDefaultHasItsField(): void
    {
        $fields = array_map('strval', $this->xml('adminhtml/system.xml')->xpath('//field/config_path'));
        foreach ($this->xml('config.xml')->default->irios_media->children() as $group) {
            foreach ($group->children() as $setting) {
                $this->assertContains('irios_media/' . $group->getName() . '/' . $setting->getName(), $fields);
            }
        }
    }

    public function testFourPagesUnderTheIriosTabEachWithItsAclResource(): void
    {
        $system = $this->xml('adminhtml/system.xml');
        $sections = [];
        foreach ($system->system->section as $section) {
            $this->assertSame('irios', (string) $section->tab);
            $sections[(int) $section['sortOrder']] = [(string) $section['id'] => (string) $section->resource];
        }
        ksort($sections);
        $this->assertSame(self::PAGES, array_merge(...array_values($sections)));

        $acl = $this->xml('acl.xml');
        $config = $acl->xpath('//resource[@id="Magento_Config::config"]/resource[@id="Irios_Media::config"]');
        $this->assertCount(1, $config);
        $children = array_map(static fn ($r) => (string) $r['id'], $config[0]->xpath('resource'));
        $this->assertSame(array_values(self::PAGES), $children);
        $this->assertCount(1, $acl->xpath('//resource[@id="Irios_Media::feed"]'));
    }

    public function testTheMenuOpensEachPageWithItsAclResource(): void
    {
        $items = iterator_to_array($this->xml('adminhtml/menu.xml')->menu->add, false);
        $top = array_shift($items);
        $this->assertSame('Irios_Media::irios', (string) $top['id']);
        $this->assertSame('Irios_Media::config', (string) $top['resource']);
        $this->assertNull($top['parent']);

        $pages = [];
        foreach ($items as $item) {
            $this->assertSame('Irios_Media::irios', (string) $item['parent']);
            $this->assertMatchesRegularExpression(
                '#^adminhtml/system_config/edit/section/(\w+)$#',
                (string) $item['action']
            );
            $section = substr((string) $item['action'], strlen('adminhtml/system_config/edit/section/'));
            $pages[(int) $item['sortOrder']] = [$section => (string) $item['resource']];
        }
        ksort($pages);
        $this->assertSame(self::PAGES, array_merge(...array_values($pages)));
    }
}
