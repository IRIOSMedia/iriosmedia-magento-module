<?php
declare(strict_types=1);

namespace Irios\Media\Test\Unit\Model;

use Irios\Media\Model\Events;
use Irios\Media\Model\Identity;
use PHPUnit\Framework\TestCase;

class EventsTest extends TestCase
{
    public function testProductLineStringIdPriceRoundedQuantityAtLeastOne(): void
    {
        $this->assertSame(['id' => '12', 'quantity' => 1, 'price' => 10.0], Events::line(12, 9.999, 0));
        $this->assertSame(['id' => '12', 'quantity' => 3], Events::line('12', null, 3));
        $this->assertNull(Events::line('', 1, 1));
    }

    public function testAQuantityChangeIsTheDifferenceAsAddOrRemove(): void
    {
        $line = ['id' => '7', 'quantity' => 1, 'price' => 5.0];
        $this->assertSame(['id' => 'add-to-cart', 'products' => [['id' => '7', 'quantity' => 3, 'price' => 5.0]]], Events::cartChange($line, 1, 4));
        $this->assertSame(['id' => 'remove-from-cart', 'products' => [['id' => '7', 'quantity' => 2, 'price' => 5.0]]], Events::cartChange($line, 2, 0));
        $this->assertNull(Events::cartChange($line, 2, 2));
        $this->assertNull(Events::cartChange(null, 0, 1));
    }

    public function testPhoneInE164AndItsHash(): void
    {
        $this->assertSame('+34600112233', Identity::e164('600 11 22 33', 'ES'));
        $this->assertSame('+34600112233', Identity::e164('+34 600 11 22 33', 'US'));
        $this->assertNull(Identity::e164('123', 'ES'));
        $uids = Identity::uids(7, 'ana@example.com', '+34600112233');
        $this->assertSame(['namespace' => 'PHONE_SHA_256', 'uid' => hash('sha256', '+34600112233')], $uids[2]);
    }

    public function testBrowserIdFromTheIrs1pCookie(): void
    {
        $this->assertSame('0f8fad5b-d9cb-469f-a165-70867728950e', Identity::browserUid('fc:0F8FAD5B-D9CB-469F-A165-70867728950E'));
        $this->assertNull(Identity::browserUid('0f8fad5b-d9cb-469f-a165-70867728950e'));
        $this->assertNull(Identity::browserUid('fc:<script>'));
        $this->assertNull(Identity::browserUid(null));
    }
}
