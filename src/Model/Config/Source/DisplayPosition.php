<?php
declare(strict_types=1);

namespace Irios\Media\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

/**
 * Automatic positions of a Display placement: the common catalog of every IRIOS Media integration. Any placement can
 * also be placed by hand with the "IRIOS Media Display" widget (home page, CMS pages…), whatever its position.
 */
class DisplayPosition implements OptionSourceInterface
{
    public const POSITIONS = ['', 'category_sidebar', 'category_before_products', 'category_in_grid', 'category_after_products',
        'product_before_description', 'product_before_related'];

    public function toOptionArray(): array
    {
        return [
            ['value' => '', 'label' => __('Manual only')],
            ['value' => 'category_sidebar', 'label' => __('Category: sidebar')],
            ['value' => 'category_before_products', 'label' => __('Category: top')],
            ['value' => 'category_in_grid', 'label' => __('Category: in grid')],
            ['value' => 'category_after_products', 'label' => __('Category: bottom')],
            ['value' => 'product_before_description', 'label' => __('Product: description')],
            ['value' => 'product_before_related', 'label' => __('Product: related')],
        ];
    }
}
