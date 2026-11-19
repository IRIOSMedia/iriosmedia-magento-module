<?php
declare(strict_types=1);

namespace Irios\Media\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

/** When the push permission prompt may be shown (always with consent). */
class PushTrigger implements OptionSourceInterface
{
    public const AFTER_PURCHASE = 'after_purchase';
    public const AFTER_PAGES = 'after_pages';

    public function toOptionArray(): array
    {
        return [
            ['value' => self::AFTER_PURCHASE, 'label' => __('After a purchase')],
            ['value' => self::AFTER_PAGES, 'label' => __('After a number of pages')],
        ];
    }
}
