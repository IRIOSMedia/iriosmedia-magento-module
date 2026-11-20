<?php
declare(strict_types=1);

namespace Irios\Media\Test\Unit\CustomerData;

use Irios\Media\CustomerData\Irios;
use Irios\Media\Model\Consent;
use Irios\Media\Model\CspNonce;
use Irios\Media\Model\CustomerConsent;
use Irios\Media\Model\CustomerUids;
use Irios\Media\Model\PendingEvents;
use Irios\Media\Model\Settings;
use Magento\Customer\Api\AddressRepositoryInterface;
use Magento\Customer\Api\Data\AddressInterface;
use Magento\Customer\Api\Data\CustomerInterface;
use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * The private content section: everything a cached page cannot carry. The nonce travels here because it is valid for
 * one response only, and the identifiers only travel at all when the shopper consented.
 */
class IriosTest extends TestCase
{
    private const EVENTS = [['key' => 'a1b2', 'id' => 'add-to-cart', 'products' => [['id' => '12', 'quantity' => 1]]]];

    /** @var array Answers kept with CustomerConsent::remember: [customer ID, consent, source] */
    private array $remembered = [];

    private function customerConsent(): CustomerConsent
    {
        $customerConsent = $this->createMock(CustomerConsent::class);
        $customerConsent->method('remember')->willReturnCallback(function (int $id, bool $consent, string $source) {
            $this->remembered[] = [$id, $consent, $source];
        });
        return $customerConsent;
    }

    /**
     * @param array{configured?: bool, consent?: bool, customer?: ?CustomerInterface, phone?: ?string,
     *     country?: ?string, nonce?: ?string} $store
     */
    private function section(array $store = []): array
    {
        $settings = $this->createMock(Settings::class);
        $settings->method('isConfigured')->willReturn($store['configured'] ?? true);
        $consent = $this->createMock(Consent::class);
        $consent->method('granted')->willReturn($store['consent'] ?? true);

        $customer = $store['customer'] ?? null;
        $session = $this->createMock(CustomerSession::class);
        $session->method('isLoggedIn')->willReturn($customer !== null);
        $session->method('getCustomerData')->willReturn($customer);

        $pending = $this->createMock(PendingEvents::class);
        $pending->method('forBrowser')->willReturn(self::EVENTS);

        $address = $this->createMock(AddressInterface::class);
        $address->method('getTelephone')->willReturn($store['phone'] ?? null);
        $address->method('getCountryId')->willReturn($store['country'] ?? 'ES');
        $addresses = $this->createMock(AddressRepositoryInterface::class);
        $addresses->method('getById')->willReturn($address);

        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturn('ES');

        $cspNonce = $this->createMock(CspNonce::class);
        $cspNonce->method('value')->willReturn(array_key_exists('nonce', $store) ? $store['nonce'] : 'bm9uY2U');

        return (new Irios(
            $settings,
            $consent,
            $session,
            $pending,
            new CustomerUids($addresses, $scopeConfig),
            $cspNonce,
            $this->customerConsent(),
            new NullLogger()
        ))->getSectionData();
    }

    private function customer(?string $billingId = '3'): CustomerInterface
    {
        $customer = $this->createMock(CustomerInterface::class);
        $customer->method('getId')->willReturn(7);
        $customer->method('getEmail')->willReturn(' Ana@Example.COM ');
        $customer->method('getDefaultBilling')->willReturn($billingId);
        return $customer;
    }

    public function testALoggedInShopperWithConsentGetsTheirHashedIdentifiers(): void
    {
        $section = $this->section(['customer' => $this->customer(), 'phone' => '600 11 22 33']);

        $this->assertTrue($section['consent']);
        $this->assertSame([
            ['namespace' => 'CRM', 'uid' => '7'],
            ['namespace' => 'EMAIL_SHA_256', 'uid' => hash('sha256', 'ana@example.com')],
            ['namespace' => 'PHONE_SHA_256', 'uid' => hash('sha256', '+34600112233')],
        ], $section['uids']);

        $json = json_encode($section);
        $this->assertStringNotContainsStringIgnoringCase('example.com', $json);
        $this->assertStringNotContainsString('600 11 22 33', $json);
    }

    public function testWithoutConsentThereAreNoIdentifiersAndNoEvents(): void
    {
        $section = $this->section(['consent' => false, 'customer' => $this->customer(), 'phone' => '600 11 22 33']);

        $this->assertFalse($section['consent']);
        $this->assertSame([], $section['uids']);
        $this->assertSame([], $section['events']);
    }

    public function testAStoreThatIsNotConfiguredSendsNothingEitherWay(): void
    {
        $section = $this->section(['configured' => false, 'customer' => $this->customer()]);

        $this->assertFalse($section['consent']);
        $this->assertSame([], $section['uids']);
        $this->assertSame([], $section['events']);
    }

    public function testAGuestWithConsentGetsTheirCartEventsButNoIdentifiers(): void
    {
        $section = $this->section(['customer' => null]);

        $this->assertTrue($section['consent']);
        $this->assertSame([], $section['uids']);
        $this->assertSame(self::EVENTS, $section['events']);
    }

    /**
     * The nonce is valid for one response, so it cannot travel in the page, which is cached: without it here the
     * scripts of the Display placements and the push prompt are blocked by the policy.
     */
    public function testTheSectionCarriesTheNonceOfThisResponseEvenWithoutConsent(): void
    {
        $this->assertSame('bm9uY2U', $this->section(['customer' => $this->customer()])['cspNonce']);
        $this->assertSame('bm9uY2U', $this->section(['consent' => false])['cspNonce']);
        $this->assertSame('bm9uY2U', $this->section(['configured' => false])['cspNonce']);
    }

    /** Without an enforced policy there is no nonce, and the section says so rather than leaving the key out. */
    public function testWithoutAnEnforcedPolicyTheNonceIsNull(): void
    {
        $section = $this->section(['nonce' => null, 'customer' => $this->customer()]);

        $this->assertArrayHasKey('cspNonce', $section);
        $this->assertNull($section['cspNonce']);
    }

    /** A customer with no billing address still gets the uids that do not depend on it. */
    public function testACustomerWithoutABillingAddressStillGetsTheirOtherIdentifiers(): void
    {
        $uids = $this->section(['customer' => $this->customer(null)])['uids'];

        $this->assertSame(['CRM', 'EMAIL_SHA_256'], array_column($uids, 'namespace'));
    }

    public function testAnAddressThatCannotBeReadIsNotAnError(): void
    {
        $settings = $this->createMock(Settings::class);
        $settings->method('isConfigured')->willReturn(true);
        $consent = $this->createMock(Consent::class);
        $consent->method('granted')->willReturn(true);
        $session = $this->createMock(CustomerSession::class);
        $session->method('isLoggedIn')->willReturn(true);
        $session->method('getCustomerData')->willReturn($this->customer());
        $pending = $this->createMock(PendingEvents::class);
        $pending->method('forBrowser')->willReturn([]);
        $addresses = $this->createMock(AddressRepositoryInterface::class);
        $addresses->method('getById')->willThrowException(new NoSuchEntityException(__('gone')));
        $cspNonce = $this->createMock(CspNonce::class);
        $cspNonce->method('value')->willReturn(null);

        $section = (new Irios(
            $settings,
            $consent,
            $session,
            $pending,
            new CustomerUids($addresses, $this->createMock(ScopeConfigInterface::class)),
            $cspNonce,
            $this->customerConsent(),
            new NullLogger()
        ))->getSectionData();

        $this->assertSame(['CRM', 'EMAIL_SHA_256'], array_column($section['uids'], 'namespace'));
    }

    /** A logged-in customer with consent: "yes" is their last answer, which sends them to IRIOS Media as a customer. */
    public function testALoggedInCustomerWithConsentHasYesAsTheirLastAnswer(): void
    {
        $this->section(['customer' => $this->customer()]);

        $this->assertSame([[7, true, CustomerConsent::SOURCE_STOREFRONT]], $this->remembered);
    }

    /** No consent in the section is not an answer: only a revocation or an order says "no". */
    public function testNoAnswerIsKeptWithoutConsentOrForAGuest(): void
    {
        $this->section(['customer' => $this->customer(), 'consent' => false]);
        $this->section([]);

        $this->assertSame([], $this->remembered);
    }

    /** An email that is not one (no "@") gives no uid. */
    public function testAnEmailWithoutAtSignIsNotHashed(): void
    {
        $customer = $this->createMock(CustomerInterface::class);
        $customer->method('getId')->willReturn(7);
        $customer->method('getEmail')->willReturn('not-an-email');
        $customer->method('getDefaultBilling')->willReturn(null);

        $this->assertSame([['namespace' => 'CRM', 'uid' => '7']], $this->section(['customer' => $customer])['uids']);
    }
}
