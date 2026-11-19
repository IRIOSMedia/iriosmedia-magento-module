<?php
declare(strict_types=1);

namespace Irios\Media\Test\Unit\Model;

use Irios\Media\Model\Identity;
use Irios\Media\Model\PageContext;
use PHPUnit\Framework\TestCase;

class PageContextTest extends TestCase
{
    public function testATypeWithoutWhatItRequiresGetsNoTypeNeverAnotherOne(): void
    {
        $this->assertSame(['pageType' => 'CATEGORY', 'category' => ['Gear', 'Bags']], PageContext::context('CATEGORY', ['category' => ['Gear', ' Bags ']]));
        $this->assertSame(['pageType' => ''], PageContext::context('CATEGORY', ['category' => []]));
        $this->assertSame(['pageType' => ''], PageContext::context('PRODUCT_DETAIL'));
        $this->assertSame(['pageType' => 'SEARCH', 'searchQuery' => 'bag'], PageContext::context('SEARCH', ['searchQuery' => ' bag ']));
        $this->assertSame(['pageType' => ''], PageContext::context('SEARCH', ['searchQuery' => ' ']));
        $this->assertSame(['pageType' => 'HOMEPAGE'], PageContext::context('HOMEPAGE', ['category' => ['x'], 'searchQuery' => 'y']));
        $this->assertSame(['pageType' => ''], PageContext::context('NOPE'));
        $this->assertSame(255, mb_strlen(PageContext::context('SEARCH', ['searchQuery' => str_repeat('á', 300)])['searchQuery']));
    }

    public function testDeepestCategoryLowestIdOnATie(): void
    {
        $this->assertSame(12, PageContext::deepest([3 => 2, 12 => 4, 9 => 3]));
        $this->assertSame(5, PageContext::deepest([8 => 3, 5 => 3]));
        $this->assertNull(PageContext::deepest([]));
    }

    public function testUidsOfALoggedInCustomer(): void
    {
        $this->assertSame([
            ['namespace' => 'CRM', 'uid' => '7'],
            ['namespace' => 'EMAIL_SHA_256', 'uid' => hash('sha256', 'ana@example.com')],
        ], Identity::uids(7, ' Ana@Example.COM '));
        $this->assertSame([], Identity::uids(null, null));
    }
}
