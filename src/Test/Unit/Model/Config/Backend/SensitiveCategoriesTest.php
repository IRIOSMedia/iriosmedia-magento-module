<?php
declare(strict_types=1);

namespace Irios\Media\Test\Unit\Model\Config\Backend;

use Irios\Media\Model\Config\Backend\SensitiveCategories;
use Magento\Framework\Exception\LocalizedException;
use PHPUnit\Framework\TestCase;

/** Sensitive categories are stored as comma-separated ids of categories of the catalog, or empty. */
class SensitiveCategoriesTest extends TestCase
{
    public function testTheCheckedIdsAreStoredCommaSeparatedOnceEach(): void
    {
        $this->assertSame('5,8', SensitiveCategories::normalize(['5', '8', '5'], [2, 5, 8]));
        $this->assertSame('5,8', SensitiveCategories::normalize('5, 8', [2, 5, 8]));
    }

    public function testNothingCheckedClearsTheValue(): void
    {
        $this->assertSame('', SensitiveCategories::normalize('', [2, 5]));
        $this->assertSame('', SensitiveCategories::normalize(null, [2, 5]));
        $this->assertSame('', SensitiveCategories::normalize([''], [2, 5]));
    }

    /** @dataProvider unknown */
    public function testAnIdThatIsNotACategoryIsRejected(mixed $submitted): void
    {
        $this->expectException(LocalizedException::class);
        SensitiveCategories::normalize($submitted, [2, 5]);
    }

    public static function unknown(): array
    {
        return [[['5', '99']], ['abc'], [['-5']], [['5.0']]];
    }
}
