<?php
declare(strict_types=1);

namespace Irios\Media\Model;

use Magento\Customer\Api\AddressRepositoryInterface;
use Magento\Customer\Api\Data\CustomerInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;

/**
 * IRIOS Media uids of a registered customer (Identity): customer ID, email and the phone of their default billing
 * address in E.164 (its country, else the store's). For the private content section and for a revocation.
 */
class CustomerUids
{
    public function __construct(
        private readonly AddressRepositoryInterface $addresses,
        private readonly ScopeConfigInterface $scopeConfig
    ) {
    }

    /** @return list<array{namespace: string, uid: string}> */
    public function of(CustomerInterface $customer): array
    {
        return Identity::uids((int) $customer->getId(), (string) $customer->getEmail(), $this->phone($customer));
    }

    private function phone(CustomerInterface $customer): ?string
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
