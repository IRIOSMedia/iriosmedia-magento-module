<?php
declare(strict_types=1);

namespace Irios\Media\Model\Config\Source;

use Irios\Media\Model\PageContext;
use Magento\Framework\Data\OptionSourceInterface;

/**
 * IRIOS page types a Display widget may set, for pages the module does not classify: those that need no search or
 * category (the search, category and product pages send their own).
 */
class DisplayPageType implements OptionSourceInterface
{
    private const LABELS = [
        'HOMEPAGE' => 'Home page',
        'MERCHANDISING' => 'Merchandising (landing, brand, selection)',
        'CHECKOUT' => 'Checkout',
        'CONFIRMATION' => 'Order confirmation',
        'AI_ASSISTANT' => 'AI assistant',
        'PROMOTIONS' => 'Promotions',
    ];

    public function toOptionArray(): array
    {
        $options = [['value' => '', 'label' => 'None (the page\'s own type)']];
        foreach (PageContext::DISPLAY_PAGE_TYPES as $type) {
            $options[] = ['value' => $type, 'label' => self::LABELS[$type] ?? $type];
        }
        return $options;
    }
}
