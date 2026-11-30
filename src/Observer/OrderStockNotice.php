<?php
declare(strict_types=1);

namespace Irios\Media\Observer;

use Irios\Media\Model\StockNotice;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Sales\Model\Order;

/**
 * Once the order is placed (checkout_submit_all_after: storefront, REST and GraphQL checkouts, multishipping and orders
 * created in the admin), tells the IRIOS Media sync service which products' stock it took (StockNotice), with or
 * without the shopper's consent: it is catalog data, not the shopper's. Never breaks the checkout.
 */
class OrderStockNotice implements ObserverInterface
{
    public function __construct(private readonly StockNotice $notice)
    {
    }

    public function execute(Observer $observer): void
    {
        $event = $observer->getEvent();
        $orders = $event->getData('orders');
        if (!is_array($orders)) {
            $orders = [$event->getData('order')];
        }
        foreach ($orders as $order) {
            if ($order instanceof Order) {
                $this->notice->send($order);
            }
        }
    }
}
