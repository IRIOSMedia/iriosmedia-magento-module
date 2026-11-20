<?php
declare(strict_types=1);

namespace Irios\Media\Model;

use Irios\Media\Api\PricesInterface;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Tax\Model\Calculation;
use Magento\Tax\Model\Config as TaxConfig;
use Magento\Tax\Model\TaxClass\Source\Product as ProductTaxClasses;

/**
 * How the store view shows its catalog prices (see PricesInterface).
 *
 * Each product tax class has two rates, both from Magento's own tax calculation (tax rules, rates and zones):
 *
 * - `rate`: the one a shopper who is not logged in pays at the default tax destination (Stores → Configuration →
 *   Sales → Tax → Default Tax Destination Calculation). It is the rate Magento uses for the catalog prices it shows.
 * - `store_rate`: the one at the store's shipping origin. When prices are entered including tax and cross-border trade
 *   is off, Magento takes this rate out of the entered price to get the price without tax.
 *
 * Classes with no rate at the destination or at the origin are listed with 0.
 */
class Prices implements PricesInterface
{
    public const DISPLAY = [
        TaxConfig::DISPLAY_TYPE_EXCLUDING_TAX => 'excl',
        TaxConfig::DISPLAY_TYPE_INCLUDING_TAX => 'incl',
        TaxConfig::DISPLAY_TYPE_BOTH => 'both',
    ];

    /**
     * @param StoreManagerInterface $storeManager
     * @param TaxConfig $taxConfig
     * @param Calculation $calculation
     * @param ProductTaxClasses $productTaxClasses
     */
    public function __construct(
        private readonly StoreManagerInterface $storeManager,
        private readonly TaxConfig $taxConfig,
        private readonly Calculation $calculation,
        private readonly ProductTaxClasses $productTaxClasses
    ) {
    }

    /**
     * @inheritdoc
     */
    public function prices()
    {
        $store = $this->storeManager->getStore();
        $display = self::DISPLAY[(int) $this->taxConfig->getPriceDisplayType($store)] ?? 'excl';
        // No addresses and no customer: the default tax destination and the tax class of "NOT LOGGED IN"
        $request = $this->calculation->getRateRequest(null, null, null, $store);
        $rates = [];
        foreach ($this->productTaxClasses->getAllOptions(false) as $option) {
            $classId = (int) $option['value'];
            if ($classId <= 0) {
                continue;
            }
            $request->setProductClassId($classId);
            $rates[] = [
                'tax_class_id' => (string) $classId,
                'name' => (string) $option['label'],
                'rate' => (float) $this->calculation->getRate(clone $request),
                'store_rate' => (float) $this->calculation->getStoreRate(clone $request, $store),
            ];
        }
        // Magento's REST output drops the keys of a top-level associative array: wrapped in a list, it is an object
        return [[
            'price_includes_tax' => (bool) $this->taxConfig->priceIncludesTax($store),
            'display' => $display,
            // "Including and Excluding Tax" shows the price with tax as the main one
            'shown_with_tax' => $display !== 'excl',
            'cross_border_trade' => (bool) $this->taxConfig->crossBorderTradeEnabled($store),
            'destination' => [
                'country' => $request->getCountryId() ?: null,
                'region_id' => $request->getRegionId() ? (string) $request->getRegionId() : null,
                'postcode' => $request->getPostcode() ? (string) $request->getPostcode() : null,
            ],
            'rates' => $rates,
        ]];
    }
}
