<?php
declare(strict_types=1);

namespace Irios\Media\Test\Unit\Model\Config;

use Irios\Media\Model\Config\Source\DisplayPageType;
use Irios\Media\Model\PageContext;
use PHPUnit\Framework\TestCase;

class DisplayPageTypeTest extends TestCase
{
    public function testTheWidgetOffersTheTypesThatNeedNoSearchOrCategory(): void
    {
        $values = array_column((new DisplayPageType())->toOptionArray(), 'value');
        $this->assertSame(array_merge([''], PageContext::DISPLAY_PAGE_TYPES), $values);
        $this->assertNotContains('SEARCH', $values);
        $this->assertNotContains('CATEGORY', $values);
    }
}
