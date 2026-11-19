<?php
declare(strict_types=1);

namespace Irios\Media\Observer;

use Irios\Media\Model\Consent;
use Irios\Media\Model\Events;
use Irios\Media\Model\PendingEvents;
use Irios\Media\Model\Sensitivity;
use Irios\Media\Model\Settings;
use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;

/** The cart page is opened: cart-view with its lines, without the sensitive ones (Sensitivity); none left, no event. */
class CartViewed implements ObserverInterface
{
    public function __construct(
        private readonly Settings $settings,
        private readonly Consent $consent,
        private readonly PendingEvents $pending,
        private readonly CheckoutSession $checkout,
        private readonly Sensitivity $sensitivity
    ) {
    }

    public function execute(Observer $observer): void
    {
        if (!$this->settings->isConfigured() || !$this->consent->granted()) {
            return;
        }
        $lines = [];
        foreach ($this->checkout->getQuote()->getAllVisibleItems() as $item) {
            $line = Events::itemLine($item);
            if ($line && !$this->sensitivity->isQuoteItemSensitive($item)) {
                $lines[] = $line;
            }
        }
        if ($lines) {
            $this->pending->add(['id' => 'cart-view', 'products' => $lines]);
        }
    }
}
