<?php
declare(strict_types=1);

namespace Irios\Media\Model;

use Composer\InstalledVersions;
use Magento\Framework\Component\ComponentRegistrar;
use Magento\Framework\Component\ComponentRegistrarInterface;
use Magento\Framework\Filesystem\Driver\File;

/**
 * Installed version of the module: the one Composer installed (`composer require iriosmedia/module-irios-media`) or,
 * if the module was copied to app/code, the one in its composer.json (set by bin/package.sh). "dev" otherwise.
 */
class Version
{
    public const PACKAGE = 'iriosmedia/module-irios-media';

    /**
     * @param ComponentRegistrarInterface $components
     * @param File $file
     */
    public function __construct(
        private readonly ComponentRegistrarInterface $components,
        private readonly File $file
    ) {
    }

    /**
     * The installed version, without a leading "v".
     *
     * @return string
     */
    public function installed(): string
    {
        $version = $this->fromComposer() ?? $this->fromComposerJson();
        return $version !== null && $version !== '' ? $version : 'dev';
    }

    /**
     * The version Composer installed, or null if the module was not installed with Composer.
     *
     * @return string|null
     */
    private function fromComposer(): ?string
    {
        try {
            return class_exists(InstalledVersions::class) && InstalledVersions::isInstalled(self::PACKAGE)
                ? ltrim((string) InstalledVersions::getPrettyVersion(self::PACKAGE), 'v')
                : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * The version in the module's own composer.json (release zip), or null.
     *
     * @return string|null
     */
    private function fromComposerJson(): ?string
    {
        $path = $this->components->getPath(ComponentRegistrar::MODULE, 'Irios_Media');
        if (!$path) {
            return null;
        }
        try {
            $data = json_decode($this->file->fileGetContents($path . '/composer.json'), true);
        } catch (\Throwable) {
            return null;
        }
        return is_array($data) && isset($data['version']) ? (string) $data['version'] : null;
    }
}
