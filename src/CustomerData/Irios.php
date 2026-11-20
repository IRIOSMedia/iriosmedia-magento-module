<?php
declare(strict_types=1);

namespace Irios\Media\CustomerData;

use Irios\Media\Model\Consent;
use Irios\Media\Model\CspNonce;
use Irios\Media\Model\CustomerConsent;
use Irios\Media\Model\CustomerUids;
use Irios\Media\Model\PendingEvents;
use Irios\Media\Model\Settings;
use Magento\Customer\CustomerData\SectionSourceInterface;
use Magento\Customer\Model\Session as CustomerSession;
use Psr\Log\LoggerInterface;

/**
 * Private content section `irios` (customer/section/load/?sections=irios): what cached pages cannot carry because it
 * depends on the visitor: whether there is consent and, with it, the uids of the logged-in customer and the cart
 * events waiting to be sent (PendingEvents). A logged-in customer with consent has "yes" as their last answer
 * (CustomerConsent).
 */
class Irios implements SectionSourceInterface
{
    public function __construct(
        private readonly Settings $settings,
        private readonly Consent $consent,
        private readonly CustomerSession $customerSession,
        private readonly PendingEvents $pending,
        private readonly CustomerUids $customerUids,
        private readonly CspNonce $cspNonce,
        private readonly CustomerConsent $customerConsent,
        private readonly LoggerInterface $logger
    ) {
    }

    public function getSectionData(): array
    {
        // The nonce is valid for one response, so it travels here and not in the page, which is cached
        $nonce = $this->cspNonce->value();
        if (!$this->settings->isConfigured() || !$this->consent->granted()) {
            return ['consent' => false, 'uids' => [], 'events' => [], 'cspNonce' => $nonce];
        }
        $uids = [];
        if ($this->customerSession->isLoggedIn()) {
            $customer = $this->customerSession->getCustomerData();
            $uids = $this->customerUids->of($customer);
            try {
                $this->customerConsent->remember((int) $customer->getId(), true, CustomerConsent::SOURCE_STOREFRONT);
            } catch (\Throwable $e) {
                $this->logger->error('IRIOS Media: the customer\'s consent could not be kept: ' . $e->getMessage());
            }
        }
        return [
            'consent' => true,
            'uids' => $uids,
            'events' => $this->pending->forBrowser(),
            'cspNonce' => $nonce,
        ];
    }
}
