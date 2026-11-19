<?php
declare(strict_types=1);

namespace Irios\Media\Observer;

use Irios\Media\Model\Consent;
use Irios\Media\Model\Events;
use Irios\Media\Model\PendingEvents;
use Irios\Media\Model\Sensitivity;
use Irios\Media\Model\Settings;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Quote\Model\Quote\Item;

/**
 * A cart line is saved (sales_quote_item_save_before): a new line is an add-to-cart and a changed quantity the
 * difference, wherever it happens (product page, cart page, mini cart). Only the parent line of a configurable. Not
 * for a sensitive product (Sensitivity).
 */
class CartItemSaved implements ObserverInterface
{
    public function __construct(
        private readonly Settings $settings,
        private readonly Consent $consent,
        private readonly PendingEvents $pending,
        private readonly Sensitivity $sensitivity
    ) {
    }

    public function execute(Observer $observer): void
    {
        $item = $observer->getEvent()->getData('item');
        if (!$item instanceof Item || $item->getParentItemId() || $item->getParentItem() || $item->isDeleted()) {
            return;
        }
        $before = $item->isObjectNew() || !$item->getId() ? 0.0 : (float) $item->getOrigData('qty');
        $after = (float) $item->getQty();
        if ($before === $after || !$this->settings->isConfigured() || !$this->consent->granted()
            || $this->sensitivity->isQuoteItemSensitive($item)) {
            return;
        }
        $this->pending->add(Events::cartChange(Events::itemLine($item, 1), $before, $after));
    }
}
