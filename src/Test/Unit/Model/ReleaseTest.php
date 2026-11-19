<?php
declare(strict_types=1);

namespace Irios\Media\Test\Unit\Model;

use Irios\Media\Model\Release;
use PHPUnit\Framework\TestCase;

class ReleaseTest extends TestCase
{
    public function testPublishedReleaseWithAnXyzTagOnGithub(): void
    {
        $this->assertSame(
            ['version' => '1.2.0', 'url' => 'https://github.com/IRIOSMedia/iriosmedia-magento-module/releases/tag/1.2.0'],
            Release::parse(['tag_name' => '1.2.0', 'html_url' => 'https://github.com/IRIOSMedia/iriosmedia-magento-module/releases/tag/1.2.0'])
        );
        $this->assertSame('1.2.0', Release::parse(['tag_name' => 'v1.2.0', 'html_url' => 'https://github.com/x'])['version']);
        $this->assertNull(Release::parse(['tag_name' => '1.2.0', 'html_url' => 'https://example.com/x']));
        $this->assertNull(Release::parse(['tag_name' => '1.2', 'html_url' => 'https://github.com/x']));
        $this->assertNull(Release::parse(['tag_name' => '1.2.0', 'html_url' => 'https://github.com/x', 'prerelease' => true]));
        $this->assertNull(Release::parse('not an array'));
    }

    public function testOnlyANewerVersionOfAReleasedBuildIsNotified(): void
    {
        $this->assertTrue(Release::isNewer('1.10.0', '1.9.3'));
        $this->assertFalse(Release::isNewer('1.2.0', '1.2.0'));
        $this->assertFalse(Release::isNewer('1.1.0', '1.2.0'));
        $this->assertFalse(Release::isNewer('9.9.9', 'dev')); // development builds are never told to update
    }
}
