<?php
declare(strict_types=1);

namespace Irios\Media\Model;

use Composer\InstalledVersions;
use Magento\Framework\Component\ComponentRegistrar;
use Magento\Framework\Component\ComponentRegistrarInterface;

/**
 * Installed version of the module: the one Composer installed (`composer require iriosmedia/module-irios-media`) or,
 * if the module was copied to app/code, the one in its composer.json (set by bin/package.sh). "dev" otherwise.
 */
class Version
{
    public const PACKAGE = 'iriosmedia/module-irios-media';

    public function __construct(private readonly ComponentRegistrarInterface $components)
    {
    }

    public function installed(): string
    {
        try {
            if (class_exists(InstalledVersions::class) && InstalledVersions::isInstalled(self::PACKAGE)) {
                return ltrim((string) InstalledVersions::getPrettyVersion(self::PACKAGE), 'v');
            }
        } catch (\Throwable) {
            // fall back to composer.json
        }
        $path = $this->components->getPath(ComponentRegistrar::MODULE, 'Irios_Media');
        $file = $path ? $path . '/composer.json' : '';
        $data = $file && is_readable($file) ? json_decode((string) file_get_contents($file), true) : null;
        $version = is_array($data) ? (string) ($data['version'] ?? '') : '';
        return $version !== '' ? $version : 'dev';
    }
}
