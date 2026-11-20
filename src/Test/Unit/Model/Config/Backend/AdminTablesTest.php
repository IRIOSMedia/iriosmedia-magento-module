<?php
declare(strict_types=1);

namespace Irios\Media\Test\Unit\Model\Config\Backend;

use Irios\Media\Model\Config\Backend\Display;
use Irios\Media\Model\Config\Backend\SponsoredSlots;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;
use PHPUnit\Framework\TestCase;

/** The admin tables are validated when saved, from the admin or from bin/magento config:set (JSON text). */
class AdminTablesTest extends TestCase
{
    public function testValidRowsFromTheAdminTableAreSaved(): void
    {
        $model = $this->model(SponsoredSlots::class, [
            '_1' => ['position' => '1', 'ad_unit' => '7', 'auth' => 'a'],
            '__empty' => '',
        ]);
        $model->beforeSave();
        $this->assertSame(
            ['_1' => ['position' => '1', 'ad_unit' => '7', 'auth' => 'a']],
            json_decode((string) $model->getValue(), true)
        );
    }

    public function testAJsonListFromConfigSetGetsTheKeysOfTheAdminTable(): void
    {
        $model = $this->model(Display::class, (string) json_encode([
            ['tag' => 'top', 'format' => 'image', 'device' => 'all', 'ad_unit' => '9', 'auth' => 'b', 'position' => ''],
        ]));
        $model->beforeSave();
        $rows = json_decode((string) $model->getValue(), true);
        $this->assertCount(1, $rows);
        $this->assertMatchesRegularExpression('/^_0[0-9a-f]{12}$/', (string) array_key_first($rows));
        $this->assertSame('top', reset($rows)['tag']);
    }

    public function testAnInvalidRowSavesNothingAndSaysWhy(): void
    {
        $model = $this->model(SponsoredSlots::class, [
            '_1' => ['position' => '1', 'ad_unit' => '7', 'auth' => 'a'],
            '_2' => ['position' => '1', 'ad_unit' => '8', 'auth' => 'b'],
        ]);
        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('Duplicate position 1');
        $model->beforeSave();
    }

    public function testTextThatIsNotJsonIsRejected(): void
    {
        $this->expectException(LocalizedException::class);
        $this->model(Display::class, 'not json')->beforeSave();
    }

    public function testTheSidebarIsDesktopOnlyWhenSaving(): void
    {
        $model = $this->model(Display::class, [
            '_1' => ['tag' => 'side', 'format' => 'image', 'device' => 'all', 'ad_unit' => '9', 'auth' => 'b',
                'position' => 'category_sidebar'],
        ]);
        $this->expectException(LocalizedException::class);
        $model->beforeSave();
    }

    /**
     * A backend model of the given class holding the submitted value.
     *
     * @param class-string<SponsoredSlots|Display> $class
     * @param mixed $value
     * @return SponsoredSlots|Display
     */
    private function model(string $class, mixed $value): SponsoredSlots|Display
    {
        $model = (new ObjectManager($this))->getObject($class, ['serializer' => new Json()]);
        $model->setValue($value);
        return $model;
    }
}
