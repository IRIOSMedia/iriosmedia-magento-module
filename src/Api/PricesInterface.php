<?php
declare(strict_types=1);

namespace Irios\Media\Api;

/**
 * Read-only API for the IRIOS Media sync service (REST, resource Irios_Media::feed), scoped to the store view of the
 * URL (/rest/<store code>/V1/irios-media/v1/prices).
 *
 * The standard catalog API gives each product's price as it was entered in the admin: with tax when the store enters
 * prices including tax, without it otherwise. IRIOS Media wants the price the shopper sees in the catalog. This API
 * gives what the sync service needs to turn one into the other, computed by Magento's own tax calculation: the store
 * view's tax settings and the rate of each product tax class.
 */
interface PricesInterface
{
    /**
     * Tax settings of the store view and the rate of each product tax class, wrapped in a one-element list:
     * [{price_includes_tax, display, shown_with_tax, cross_border_trade, destination: {country, region_id, postcode},
     * rates: [{tax_class_id, name, rate, store_rate}]}].
     *
     * @return mixed
     */
    public function prices();
}
