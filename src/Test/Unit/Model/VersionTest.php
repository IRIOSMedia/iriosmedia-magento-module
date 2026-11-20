<?php
declare(strict_types=1);

namespace Irios\Media\Test\Unit\Model;

use Irios\Media\Model\Version;
use Magento\Framework\Component\ComponentRegistrarInterface;
use Magento\Framework\Exception\FileSystemException;
use Magento\Framework\Filesystem\Driver\File;
use PHPUnit\Framework\TestCase;

/** Copied to app/code (not installed with Composer), the version comes from the module's own composer.json. */
class VersionTest extends TestCase
{
    public function testTheReleaseZipCarriesItsVersionInItsComposerJson(): void
    {
        $file = $this->createMock(File::class);
        $file->method('fileGetContents')->with('/app/code/Irios/Media/composer.json')
            ->willReturn('{"name": "iriosmedia/module-irios-media", "version": "1.2.0"}');
        $this->assertSame('1.2.0', $this->version($file)->installed());
    }

    public function testWithoutAVersionItIsADevelopmentBuild(): void
    {
        $file = $this->createMock(File::class);
        $file->method('fileGetContents')->willReturn('{"name": "iriosmedia/module-irios-media"}');
        $this->assertSame('dev', $this->version($file)->installed());

        $unreadable = $this->createMock(File::class);
        $unreadable->method('fileGetContents')->willThrowException(new FileSystemException(__('Cannot read')));
        $this->assertSame('dev', $this->version($unreadable)->installed());
    }

    /**
     * The module, at app/code/Irios/Media.
     *
     * @param File $file
     * @return Version
     */
    private function version(File $file): Version
    {
        $components = $this->createMock(ComponentRegistrarInterface::class);
        $components->method('getPath')->willReturn('/app/code/Irios/Media');
        return new Version($components, $file);
    }
}
