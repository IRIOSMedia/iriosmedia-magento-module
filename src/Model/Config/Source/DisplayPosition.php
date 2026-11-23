<?php
declare(strict_types=1);

namespace Irios\Media\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

/**
 * Automatic positions of a Display placement: the common catalog of every IRIOS Media integration. Any placement can
 * also be placed by hand with the "IRIOS Media Display" widget, whatever its position. The home page has none: every
 * home page is different, so its placements (home-main, home-secondary) are always placed by hand with the widget.
 *
 * Each position has a name, the same in every integration: the ad unit of that spot in IRIOS Media is named like
 * it (plp-top), and the one for mobile adds -mobile (plp-top-mobile).
 */
class DisplayPosition implements OptionSourceInterface
{
    public const POSITIONS = ['', 'category_before_products', 'category_in_grid', 'category_after_products',
        'category_sidebar', 'product_before_description', 'product_before_related'];

    /** Name of each automatic position in the common catalog, and of its ad unit in IRIOS Media. */
    public const AD_UNIT_NAMES = [
        'category_before_products' => 'plp-top',
        'category_in_grid' => 'plp-in-grid',
        'category_after_products' => 'plp-bottom',
        'category_sidebar' => 'plp-sidebar',
        'product_before_description' => 'pdp-main',
        'product_before_related' => 'pdp-secondary',
    ];

    public function toOptionArray(): array
    {
        $labels = [
            '' => __('Manual only'),
            'category_before_products' => __('Category: top'),
            'category_in_grid' => __('Category: in grid'),
            'category_after_products' => __('Category: bottom'),
            'category_sidebar' => __('Category: sidebar'),
            'product_before_description' => __('Product: description'),
            'product_before_related' => __('Product: related'),
        ];
        $options = [];
        foreach (self::POSITIONS as $value) {
            $label = $labels[$value];
            if (isset(self::AD_UNIT_NAMES[$value])) {
                $label = __('%1 (%2)', $label, self::AD_UNIT_NAMES[$value]);
            }
            $options[] = ['value' => $value, 'label' => $label];
        }
        return $options;
    }
}
