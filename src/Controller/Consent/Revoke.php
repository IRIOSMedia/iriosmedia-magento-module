<?php
declare(strict_types=1);

namespace Irios\Media\Controller\Consent;

use Irios\Media\Model\Consent;
use Irios\Media\Model\CustomerUids;
use Irios\Media\Model\Identity;
use Irios\Media\Model\Revocations;
use Irios\Media\Model\Settings;
use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\CsrfAwareActionInterface;
use Magento\Framework\App\Request\InvalidRequestException;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Stdlib\CookieManagerInterface;
use Magento\Store\Model\StoreManagerInterface;
use Psr\Log\LoggerInterface;

/**
 * The shopper withdrew consent: POST /irios/consent/revoke (form_key in the body, as every storefront POST) →
 * {"recorded": bool}. Sent by the storefront JS before it clears the irs1P cookie: the IRIOS browser id is read from
 * this request's own cookie, never from its body. For a logged-in customer the revocation also carries their hashed
 * uids and makes "no" their last answer. Recorded only when the store no longer has consent (Consent), so a stray
 * request cannot erase a shopper who still consents. A POST is never cached by the Full Page Cache.
 */
class Revoke implements HttpPostActionInterface, CsrfAwareActionInterface
{
    public function __construct(
        private readonly JsonFactory $json,
        private readonly Settings $settings,
        private readonly Consent $consent,
        private readonly CookieManagerInterface $cookies,
        private readonly CustomerSession $customerSession,
        private readonly CustomerUids $customerUids,
        private readonly Revocations $revocations,
        private readonly StoreManagerInterface $storeManager,
        private readonly LoggerInterface $logger
    ) {
    }

    public function execute(): Json
    {
        $recorded = false;
        try {
            if ($this->settings->isConfigured() && !$this->consent->granted()) {
                $customerId = null;
                $uids = [];
                if ($this->customerSession->isLoggedIn()) {
                    $customer = $this->customerSession->getCustomerData();
                    $customerId = (int) $customer->getId();
                    $uids = Identity::keyed($this->customerUids->of($customer));
                }
                $recorded = $this->revocations->record(
                    (int) $this->storeManager->getStore()->getId(),
                    $customerId,
                    $uids,
                    Identity::browserUid($this->cookies->getCookie('irs1P'))
                );
            }
        } catch (\Throwable $e) {
            $this->logger->error('IRIOS Media: the consent revocation could not be recorded: ' . $e->getMessage());
        }
        return $this->result(['recorded' => $recorded]);
    }

    /** Without a valid form key: a JSON 403, never Magento's "Invalid Form Key" message on the shopper's next page. */
    public function createCsrfValidationException(RequestInterface $request): ?InvalidRequestException
    {
        return new InvalidRequestException($this->result(['recorded' => false])->setHttpResponseCode(403));
    }

    /** null: Magento's own form key validation. */
    public function validateForCsrf(RequestInterface $request): ?bool
    {
        return null;
    }

    private function result(array $data): Json
    {
        return $this->json->create()
            ->setHeader('Cache-Control', 'no-store, private, max-age=0', true)
            ->setData($data);
    }
}
