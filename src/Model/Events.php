<?php
declare(strict_types=1);

namespace Irios\Media\Model;

use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Catalog\Model\Product;
use Magento\Quote\Model\Quote\Item as QuoteItem;

/**
 * IRIOS Media shopper events built on the server (product lines and cart changes), with the same rules as every IRIOS
 * Media integration: the product ID is the catalog entity ID of the variant (the simple product of a configurable),
 * the unit price as shown, rounded to 2 decimals, and the quantity ≥ 1.
 */
class Events
{
    /** @return array{id: string, price?: float, quantity: int}|null */
    public static function line(mixed $id, mixed $price, mixed $quantity = 1): ?array
    {
        if ($id === null || $id === '' || $id === 0) {
            return null;
        }
        $line = ['id' => (string) $id, 'quantity' => max(1, (int) round((float) $quantity))];
        if (is_numeric($price)) {
            $line['price'] = round((float) $price, 2);
        }
        return $line;
    }

    /** Event of a quantity change: the difference as add-to-cart or remove-from-cart; null without a change. */
    public static function cartChange(?array $line, float $before, float $after): ?array
    {
        $diff = (int) round($after - $before);
        if (!$line || $diff === 0) {
            return null;
        }
        $line['quantity'] = abs($diff);
        return ['id' => $diff > 0 ? 'add-to-cart' : 'remove-from-cart', 'products' => [$line]];
    }

    /** Price a product is shown at (its final price). */
    public static function shownPrice(ProductInterface $product): ?float
    {
        try {
            /** @var Product $product */
            return (float) $product->getPriceInfo()->getPrice('final_price')->getAmount()->getValue();
        } catch (\Throwable) {
            return null;
        }
    }

    /** Line of a cart item: the variant for a configurable (its simple product), unit price before cart discounts. */
    public static function itemLine(QuoteItem $item, ?float $quantity = null): ?array
    {
        $option = $item->getOptionByCode('simple_product');
        $product = $option && $option->getProduct() ? $option->getProduct() : $item->getProduct();
        if (!$product) {
            return null;
        }
        $price = $item->getConvertedPrice() ?: $item->getPrice() ?: self::shownPrice($product);
        return self::line($product->getId(), $price, $quantity ?? $item->getQty());
    }
}
