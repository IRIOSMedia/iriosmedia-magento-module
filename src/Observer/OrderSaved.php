<?php
declare(strict_types=1);

namespace Irios\Media\Observer;

use Irios\Media\Model\OrderAttribution;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Sales\Model\Order;
use Psr\Log\LoggerInterface;

/**
 * After the order is saved (sales_order_save_after), writes the attribution noted by OrderPlaced to the module's table
 * irios_media_order, once. Never breaks the checkout.
 */
class OrderSaved implements ObserverInterface
{
    public function __construct(
        private readonly OrderAttribution $attribution,
        private readonly LoggerInterface $logger
    ) {
    }

    public function execute(Observer $observer): void
    {
        $order = $observer->getEvent()->getData('order');
        if (!$order instanceof Order) {
            return;
        }
        $pending = $order->getData(OrderPlaced::PENDING);
        if (!is_array($pending) || !$order->getEntityId()) {
            return;
        }
        $order->unsetData(OrderPlaced::PENDING);
        try {
            $this->attribution->save((int) $order->getEntityId(), (bool) $pending['consent'], $pending['uid'] ?? null);
        } catch (\Throwable $e) {
            $this->logger->error('IRIOS Media: the IRIOS uid could not be kept for the order: ' . $e->getMessage());
        }
    }
}
