<?php
declare(strict_types=1);

namespace Irios\Media\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

/**
 * Format of a Display placement: the type of its IRIOS Media ad unit, which tells the IRIOS loader how to render it
 * (an image banner or a video player). It must match the ad unit's format in IRIOS Media.
 */
class DisplayFormat implements OptionSourceInterface
{
    public const IMAGE = 'image';
    public const VIDEO = 'video';
    /** IRIOS ad unit type of each format */
    public const AD_UNIT_TYPE = [self::IMAGE => 'banner', self::VIDEO => 'video'];

    public function toOptionArray(): array
    {
        return [
            ['value' => self::IMAGE, 'label' => __('Image')],
            ['value' => self::VIDEO, 'label' => __('Video')],
        ];
    }
}
