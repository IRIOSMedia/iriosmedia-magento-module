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
 * A line is removed from the cart (sales_quote_remove_item): remove-from-cart with its whole quantity. Not for a
 * sensitive product (Sensitivity).
 */
class CartItemRemoved implements ObserverInterface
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
        $item = $observer->getEvent()->getData('quote_item');
        if (!$item instanceof Item || $item->getParentItemId() || $item->getParentItem()
            || !$this->settings->isConfigured() || !$this->consent->granted()
            || $this->sensitivity->isQuoteItemSensitive($item)) {
            return;
        }
        $this->pending->add(Events::cartChange(Events::itemLine($item, 1), (float) $item->getQty(), 0.0));
    }
}
