<?php
declare(strict_types=1);

namespace Irios\Media\Model;

use Irios\Media\Model\Config\Source\DisplayDevice;
use Irios\Media\Model\Config\Source\DisplayFormat;
use Irios\Media\Model\Config\Source\DisplayPosition;

/**
 * Validation of the IRIOS Media settings, with the same rules as the IRIOS Media plugin for WooCommerce. Pure (no
 * Magento classes) so it can be tested on its own. Used when saving the configuration (errors shown in the admin)
 * and when reading it (an invalid row is left out, never breaks the storefront).
 */
class Validator
{
    public const MAX_SLOTS = 50;

    /** Domain without scheme or path (`example.iriosmedia.online`); '' if invalid. */
    public static function normalizeDomain(?string $value): string
    {
        $domain = strtolower(trim((string) $value));
        $domain = (string) preg_replace('#^https?://#', '', $domain);
        $domain = rtrim($domain, '/');
        return preg_match('/^(?=.{1,253}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,}$/', $domain) === 1 ? $domain : '';
    }

    public static function isPositiveInt(mixed $value): bool
    {
        return is_scalar($value) && preg_match('/^[1-9][0-9]{0,9}$/', trim((string) $value)) === 1;
    }

    /**
     * Sponsored Products slots: unique position 1…50, numeric ad unit id and its auth. Sorted by position; empty rows
     * are ignored and invalid ones dropped with their error.
     *
     * @param array<mixed> $rows [{position, ad_unit, auth}]
     * @return array{slots: list<array{position:int,id:int,auth:string}>, errors: list<string>}
     */
    public static function sponsoredSlots(array $rows): array
    {
        $slots = [];
        $errors = [];
        foreach ($rows as $row) {
            $row = is_array($row) ? $row : [];
            $position = trim((string) ($row['position'] ?? ''));
            $id = trim((string) ($row['ad_unit'] ?? ''));
            $auth = trim((string) ($row['auth'] ?? ''));
            if ($position === '' && $id === '' && $auth === '') {
                continue;
            }
            if (!self::isPositiveInt($position) || (int) $position > self::MAX_SLOTS) {
                $errors[] = sprintf('Invalid position "%s": a number from 1 to %d', $position, self::MAX_SLOTS);
            } elseif (isset($slots[(int) $position])) {
                $errors[] = sprintf('Duplicate position %d', (int) $position);
            } elseif (!self::isPositiveInt($id) || $auth === '') {
                $errors[] = sprintf('Position %d: the numeric ad unit id or its auth is missing', (int) $position);
            } else {
                $slots[(int) $position] = ['position' => (int) $position, 'id' => (int) $id, 'auth' => $auth];
            }
        }
        ksort($slots);
        return ['slots' => array_values($slots), 'errors' => $errors];
    }

    /**
     * Slots grouped by ad unit, for the auction: each ad unit requests as many ads as it has positions.
     *
     * @param list<array{position:int,id:int,auth:string}> $slots
     * @return list<array{adUnit:int,auth:string,positions:list<int>}>
     */
    public static function sponsoredUnits(array $slots): array
    {
        $units = [];
        foreach ($slots as $slot) {
            $units[$slot['id']] ??= ['adUnit' => $slot['id'], 'auth' => $slot['auth'], 'positions' => []];
            $units[$slot['id']]['positions'][] = $slot['position'];
        }
        return array_values($units);
    }

    /**
     * Display placements (image or video): unique tag (a-z, 0-9, - and _, up to 40), format, device, numeric ad unit
     * id and auth, optional automatic position (common catalog). A row without a format is an image and one without a
     * device is for all devices. The category sidebar is a desktop-only spot (on phones it is far below the products,
     * or a filter panel in some themes): a sidebar row is for desktop. When saving, any other device is an error; a
     * stored row for all devices (e.g. from app/etc/config.php) is read as desktop.
     *
     * @param array<mixed> $rows [{tag, format, device, ad_unit, auth, position}]
     * @param bool $forSave Validating what is about to be saved
     * @return array{display: list<array{tag:string,format:string,type:string,device:string,id:int,auth:string,
     *     position:string}>, errors: list<string>}
     */
    public static function display(array $rows, bool $forSave = false): array
    {
        $placements = [];
        $errors = [];
        foreach ($rows as $row) {
            $row = is_array($row) ? $row : [];
            $tag = strtolower(trim((string) ($row['tag'] ?? '')));
            $format = trim((string) ($row['format'] ?? '')) ?: DisplayFormat::IMAGE;
            $device = trim((string) ($row['device'] ?? '')) ?: DisplayDevice::ALL;
            $id = trim((string) ($row['ad_unit'] ?? ''));
            $auth = trim((string) ($row['auth'] ?? ''));
            $position = trim((string) ($row['position'] ?? ''));
            if ($tag === '' && $id === '' && $auth === '') {
                continue;
            }
            if (preg_match('/^[a-z0-9_-]{1,40}$/', $tag) !== 1) {
                $errors[] = sprintf('Invalid tag "%s": use lowercase letters, numbers, - or _', $tag);
            } elseif (isset($placements[$tag])) {
                $errors[] = sprintf('Duplicate tag "%s"', $tag);
            } elseif (!isset(DisplayFormat::AD_UNIT_TYPE[$format])) {
                $errors[] = sprintf('Placement "%s": unknown format "%s"', $tag, $format);
            } elseif (!in_array($device, DisplayDevice::DEVICES, true)) {
                $errors[] = sprintf('Placement "%s": unknown device "%s"', $tag, $device);
            } elseif (!self::isPositiveInt($id) || $auth === '') {
                $errors[] = sprintf('Placement "%s": the numeric ad unit id or its auth is missing', $tag);
            } elseif (!in_array($position, DisplayPosition::POSITIONS, true)) {
                $errors[] = sprintf('Placement "%s": unknown position "%s"', $tag, $position);
            } elseif ($position === 'category_sidebar' && $device !== DisplayDevice::DESKTOP
                && ($forSave || $device === DisplayDevice::MOBILE)) {
                $errors[] = sprintf(
                    'Placement "%s": the category sidebar is only shown on desktop, set its device to Desktop',
                    $tag
                );
            } else {
                $placements[$tag] = [
                    'tag' => $tag,
                    'format' => $format,
                    'type' => DisplayFormat::AD_UNIT_TYPE[$format],
                    'device' => $position === 'category_sidebar' ? DisplayDevice::DESKTOP : $device,
                    'id' => (int) $id,
                    'auth' => $auth,
                    'position' => $position,
                ];
            }
        }
        return ['display' => array_values($placements), 'errors' => $errors];
    }
}
