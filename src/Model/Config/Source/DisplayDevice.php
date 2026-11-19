<?php
declare(strict_types=1);

namespace Irios\Media\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

/**
 * Device a Display placement is shown on: the same spot can have one row per device, with ad units of different
 * sizes (e.g. 970×250 on desktop and 300×250 on mobile). Desktop: from 768 px wide.
 */
class DisplayDevice implements OptionSourceInterface
{
    public const ALL = 'all';
    public const DESKTOP = 'desktop';
    public const MOBILE = 'mobile';
    public const DEVICES = [self::ALL, self::DESKTOP, self::MOBILE];

    public function toOptionArray(): array
    {
        return [
            ['value' => self::ALL, 'label' => __('All')],
            ['value' => self::DESKTOP, 'label' => __('Desktop')],
            ['value' => self::MOBILE, 'label' => __('Mobile')],
        ];
    }
}
