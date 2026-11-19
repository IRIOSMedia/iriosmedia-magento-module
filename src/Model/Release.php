<?php
declare(strict_types=1);

namespace Irios\Media\Model;

/**
 * Releases of the module on GitHub (the IRIOS Media standard for new version notices). Pure, so it can be tested.
 */
class Release
{
    public const REPOSITORY = 'IRIOSMedia/iriosmedia-magento-module';

    /**
     * Published GitHub release (`GET /repos/{repo}/releases/latest`) → version and release page; null if it is a draft
     * or a pre-release, its tag is not an X.Y.Z version or its page is not on github.com.
     *
     * @param mixed $data decoded response
     * @return array{version: string, url: string}|null
     */
    public static function parse(mixed $data): ?array
    {
        if (!is_array($data) || !empty($data['draft']) || !empty($data['prerelease'])) {
            return null;
        }
        $version = ltrim((string) ($data['tag_name'] ?? ''), 'v');
        $url = (string) ($data['html_url'] ?? '');
        if (preg_match('/^\d+\.\d+\.\d+$/', $version) !== 1 || !str_starts_with($url, 'https://github.com/')) {
            return null;
        }
        return ['version' => $version, 'url' => $url];
    }

    /** Whether $latest is newer than the installed version. Development builds (not X.Y.Z) are never told to update. */
    public static function isNewer(string $latest, string $installed): bool
    {
        return preg_match('/^\d+\.\d+\.\d+$/', $installed) === 1
            && preg_match('/^\d+\.\d+\.\d+$/', $latest) === 1
            && version_compare($latest, $installed, '>');
    }
}
