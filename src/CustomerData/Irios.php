<?php
declare(strict_types=1);

namespace Irios\Media\CustomerData;

use Irios\Media\Model\Consent;
use Irios\Media\Model\CspNonce;
use Irios\Media\Model\Identity;
use Irios\Media\Model\PendingEvents;
use Irios\Media\Model\Settings;
use Magento\Customer\Api\AddressRepositoryInterface;
use Magento\Customer\CustomerData\SectionSourceInterface;
use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;

/**
 * Private content section `irios` (customer/section/load/?sections=irios): what cached pages cannot carry because it
 * depends on the visitor: whether there is consent and, with it, the uids of the logged-in customer and the cart
 * events waiting to be sent (PendingEvents).
 */
class Irios implements SectionSourceInterface
{
    public function __construct(
        private readonly Settings $settings,
        private readonly Consent $consent,
        private readonly CustomerSession $customerSession,
        private readonly PendingEvents $pending,
        private readonly AddressRepositoryInterface $addresses,
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly CspNonce $cspNonce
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
            $uids = Identity::uids((int) $customer->getId(), (string) $customer->getEmail(), $this->phone($customer));
        }
        return [
            'consent' => true,
            'uids' => $uids,
            'events' => $this->pending->forBrowser(),
            'cspNonce' => $nonce,
        ];
    }

    /** Phone of the default billing address in E.164 (its country, else the store's). */
    private function phone(\Magento\Customer\Api\Data\CustomerInterface $customer): ?string
    {
        try {
            $id = $customer->getDefaultBilling();
            if (!$id) {
                return null;
            }
            $address = $this->addresses->getById((int) $id);
            $country = $address->getCountryId()
                ?: (string) $this->scopeConfig->getValue('general/country/default', ScopeInterface::SCOPE_STORE);
            return Identity::e164($address->getTelephone(), $country);
        } catch (\Throwable) {
            return null;
        }
    }
}
