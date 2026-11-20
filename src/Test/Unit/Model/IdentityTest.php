<?php
declare(strict_types=1);

namespace Irios\Media\Test\Unit\Model;

use Irios\Media\Model\Identity;
use PHPUnit\Framework\TestCase;

/** The shopper's uids are hashed in the store, with the same normalization as every IRIOS Media integration. */
class IdentityTest extends TestCase
{
    private const UID = '3f2b1c9e-8a7d-4e6f-9b0a-1c2d3e4f5a6b';

    public function testTheEmailIsTrimmedAndLowercasedBeforeHashing(): void
    {
        $this->assertSame(
            [['namespace' => 'EMAIL_SHA_256', 'uid' => hash('sha256', 'ana@example.com')]],
            Identity::uids(null, "  Ana@Example.COM\n")
        );
    }

    /** Anything without an "@" is not an email: hashing it would give a uid that matches no shopper. */
    public function testAValueWithoutAtSignIsNotHashedAsAnEmail(): void
    {
        $this->assertSame([], Identity::uids(null, 'ana.example.com'));
        $this->assertSame([], Identity::uids(null, '   '));
        $this->assertSame([], Identity::uids(null, null));
        $this->assertSame([['namespace' => 'CRM', 'uid' => '7']], Identity::uids(7, 'guest'));
    }

    public function testOnlyAPhoneInE164IsHashed(): void
    {
        $this->assertSame('PHONE_SHA_256', Identity::uids(null, null, '+34600112233')[0]['namespace']);
        $this->assertSame([], Identity::uids(null, null, '600112233'));
    }

    public function testTheSyncApiKeysTheUidsAndKeepsOnlyAValidBrowserId(): void
    {
        $uids = Identity::uids(7, 'ana@example.com', '+34600112233');

        $this->assertSame([
            'crm' => '7',
            'email_sha256' => hash('sha256', 'ana@example.com'),
            'phone_sha256' => hash('sha256', '+34600112233'),
            'browser_id' => self::UID,
        ], Identity::keyed($uids, self::UID));
        $this->assertSame([], Identity::keyed([], 'fc:' . self::UID));
        $this->assertSame([], Identity::keyed([], str_repeat('-', 36)));
        $this->assertSame([], Identity::keyed([], null));
    }

    public function testTheBrowserIdComesFromTheIrs1PCookieOnly(): void
    {
        $this->assertSame(self::UID, Identity::browserUid('fc:' . strtoupper(self::UID)));
        $this->assertNull(Identity::browserUid(self::UID));
        $this->assertNull(Identity::browserUid('fc:not-a-uuid'));
        $this->assertNull(Identity::browserUid(null));
    }
}
