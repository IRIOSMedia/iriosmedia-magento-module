<?php
declare(strict_types=1);

namespace Irios\Media\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\ObjectManagerInterface;
use Magento\Store\Model\ScopeInterface;

/**
 * Nonce of the response's Content Security Policy, for the scripts that render each Display placement and the push
 * prompt. Only when the storefront enforces CSP (restrict mode): in report-only mode inline scripts are allowed, and a
 * nonce would make the browser report every inline script of the store. Null otherwise.
 *
 * A nonce is valid for one response only, so it never travels in a cached page: it goes in the private content section
 * `irios` (CustomerData\Irios), which is never cached.
 *
 * Magento's CspNonceProvider only exists from 2.4.7, and dependency injection cannot leave out an argument whose class
 * is missing, so it is resolved here, when it exists, instead of being a constructor dependency.
 */
class CspNonce
{
    private const PROVIDER = \Magento\Csp\Helper\CspNonceProvider::class;

    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly ObjectManagerInterface $objectManager
    ) {
    }

    public function value(): ?string
    {
        if (!class_exists(self::PROVIDER) || !$this->enforced()) {
            return null;
        }
        try {
            return (string) $this->objectManager->get(self::PROVIDER)->generateNonce();
        } catch (\Throwable) {
            return null;
        }
    }

    /** The storefront blocks what the policy does not allow, instead of only reporting it. */
    private function enforced(): bool
    {
        return !$this->scopeConfig->isSetFlag('csp/mode/storefront/report_only', ScopeInterface::SCOPE_STORE);
    }
}
