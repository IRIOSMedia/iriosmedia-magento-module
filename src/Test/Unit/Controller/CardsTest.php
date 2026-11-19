<?php
declare(strict_types=1);

namespace Irios\Media\Test\Unit\Controller;

use Irios\Media\Controller\Ads\Cards;
use PHPUnit\Framework\TestCase;

class CardsTest extends TestCase
{
    public function testIdsAreUniquePositiveIntegersAndAtMostTwenty(): void
    {
        $this->assertSame([47, 1, 5], Cards::ids(' 47,1,abc,-3,0,47, 5,1.5'));
        $this->assertSame([], Cards::ids(''));
        $this->assertCount(20, Cards::ids(implode(',', range(1, 30))));
    }
}
