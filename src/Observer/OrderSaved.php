<?php
declare(strict_types=1);

namespace Irios\Media\Observer;

use Irios\Media\Model\CustomerConsent;
use Irios\Media\Model\CustomerUids;
use Irios\Media\Model\Identity;
use Irios\Media\Model\OrderAttribution;
use Irios\Media\Model\Revocations;
use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Sales\Model\Order;
use Psr\Log\LoggerInterface;

/**
 * After the order is saved (sales_order_save_after), writes the attribution noted by OrderPlaced to the module's table
 * irios_media_order, once. For a registered customer, the order's answer becomes their last answer (CustomerConsent).
 * An order without consent from a customer who counted as consenting is a withdrawal (Revocations): they were sent to
 * IRIOS Media with their "yes", and IRIOS Media is asked to erase them. Never breaks the checkout.
 */
class OrderSaved implements ObserverInterface
{
    public function __construct(
        private readonly OrderAttribution $attribution,
        private readonly CustomerConsent $customerConsent,
        private readonly Revocations $revocations,
        private readonly CustomerUids $customerUids,
        private readonly CustomerRepositoryInterface $customers,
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
        $consent = (bool) $pending['consent'];
        $customerId = $order->getCustomerId() && !$order->getCustomerIsGuest() ? (int) $order->getCustomerId() : 0;
        // Read before this order's attribution is saved: with no answer of their own, the customer counts with their
        // last order
        $withdraws = false;
        if ($customerId > 0 && !$consent) {
            try {
                $withdraws = $this->customerConsent->given($customerId, (int) $order->getEntityId());
            } catch (\Throwable $e) {
                $this->logger->error('IRIOS Media: the customer\'s consent could not be read: ' . $e->getMessage());
            }
        }
        try {
            $this->attribution->save((int) $order->getEntityId(), $consent, $pending['uid'] ?? null);
        } catch (\Throwable $e) {
            $this->logger->error('IRIOS Media: the IRIOS uid could not be kept for the order: ' . $e->getMessage());
        }
        if ($customerId <= 0) {
            return;
        }
        if ($withdraws && $this->withdraw($order, $customerId)) {
            return;
        }
        try {
            $this->customerConsent->remember($customerId, $consent, CustomerConsent::SOURCE_ORDER);
        } catch (\Throwable $e) {
            $this->logger->error('IRIOS Media: the customer\'s consent could not be kept: ' . $e->getMessage());
        }
    }

    /**
     * Records the withdrawal of a customer who ordered without consent after a "yes", as withdrawing consent on the
     * storefront does: their hashed uids and no browser id (without consent there is none). It also makes "no" their
     * last answer. False if it could not be recorded.
     */
    private function withdraw(Order $order, int $customerId): bool
    {
        try {
            $uids = Identity::keyed($this->customerUids->of($this->customers->getById($customerId)));
            $this->revocations->record((int) $order->getStoreId(), $customerId, $uids, null);
            return true;
        } catch (\Throwable $e) {
            $this->logger->error(
                'IRIOS Media: the consent withdrawal of the order could not be recorded: ' . $e->getMessage()
            );
            return false;
        }
    }
}
