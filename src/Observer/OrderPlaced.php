<?php
declare(strict_types=1);

namespace Irios\Media\Observer;

use Irios\Media\Model\Consent;
use Irios\Media\Model\Identity;
use Irios\Media\Model\Settings;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\Stdlib\CookieManagerInterface;
use Magento\Sales\Model\Order;
use Psr\Log\LoggerInterface;

/**
 * The purchase is not sent by the module: the IRIOS Media sync service reads the orders with the Magento REST API and
 * sends each one once. When the order is placed from the checkout (sales_model_service_quote_submit_before), the
 * consent and, only with consent, the IRIOS browser id (irs1P cookie) are noted on the order object; OrderSaved writes
 * them to the module's table once the order has its ID. Never breaks the checkout.
 */
class OrderPlaced implements ObserverInterface
{
    /** Key of the attribution noted on the order object (not a column: Magento does not save it) */
    public const PENDING = 'irios_media_attribution';

    public function __construct(
        private readonly Settings $settings,
        private readonly Consent $consent,
        private readonly CookieManagerInterface $cookies,
        private readonly LoggerInterface $logger
    ) {
    }

    public function execute(Observer $observer): void
    {
        $order = $observer->getEvent()->getData('order');
        if (!$order instanceof Order) {
            return;
        }
        try {
            if (!$this->settings->isConfigured((int) $order->getStoreId())) {
                return;
            }
            $granted = $this->consent->granted((int) $order->getStoreId());
            $order->setData(self::PENDING, [
                'consent' => $granted,
                'uid' => $granted ? Identity::browserUid($this->cookies->getCookie('irs1P')) : null,
            ]);
        } catch (\Throwable $e) {
            $this->logger->error('IRIOS Media: the IRIOS uid could not be kept on the order: ' . $e->getMessage());
        }
    }
}
