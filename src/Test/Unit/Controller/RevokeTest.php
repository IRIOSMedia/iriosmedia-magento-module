<?php
declare(strict_types=1);

namespace Irios\Media\Test\Unit\Controller;

use Irios\Media\Controller\Consent\Revoke;
use Irios\Media\Model\Consent;
use Irios\Media\Model\CustomerUids;
use Irios\Media\Model\Revocations;
use Irios\Media\Model\Settings;
use Magento\Customer\Api\Data\CustomerInterface;
use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Stdlib\CookieManagerInterface;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * POST /irios/consent/revoke: the browser id comes from the request's own irs1P cookie, the customer's uids leave
 * hashed, and nothing is recorded while the store still has consent.
 */
class RevokeTest extends TestCase
{
    private const UID = '3f2b1c9e-8a7d-4e6f-9b0a-1c2d3e4f5a6b';

    /** @var array Calls to Revocations::record: [store ID, customer ID, uids, browser id] */
    private array $recorded = [];

    /** @var array */
    private array $response = [];

    /**
     * @param array{consent?: bool, configured?: bool, cookie?: ?string, customer?: bool, throws?: bool} $case
     */
    private function revoke(array $case = []): Revoke
    {
        $json = $this->createMock(Json::class);
        $json->method('setHeader')->willReturnSelf();
        $json->method('setHttpResponseCode')->willReturnCallback(function (int $code) use ($json) {
            $this->response['code'] = $code;
            return $json;
        });
        $json->method('setData')->willReturnCallback(function (array $data) use ($json) {
            $this->response['data'] = $data;
            return $json;
        });
        $factory = $this->createMock(JsonFactory::class);
        $factory->method('create')->willReturn($json);

        $settings = $this->createMock(Settings::class);
        $settings->method('isConfigured')->willReturn($case['configured'] ?? true);
        $consent = $this->createMock(Consent::class);
        $consent->method('granted')->willReturn($case['consent'] ?? false);
        $cookies = $this->createMock(CookieManagerInterface::class);
        $cookie = $case['cookie'] ?? 'fc:' . self::UID;
        $cookies->method('getCookie')->willReturnCallback(static fn (string $name) => $name === 'irs1P' ? $cookie : null);

        $session = $this->createMock(CustomerSession::class);
        $session->method('isLoggedIn')->willReturn($case['customer'] ?? false);
        $customer = $this->createMock(CustomerInterface::class);
        $customer->method('getId')->willReturn(7);
        $session->method('getCustomerData')->willReturn($customer);
        $uids = $this->createMock(CustomerUids::class);
        $uids->method('of')->willReturn([
            ['namespace' => 'CRM', 'uid' => '7'],
            ['namespace' => 'EMAIL_SHA_256', 'uid' => hash('sha256', 'ana@example.com')],
        ]);

        $revocations = $this->createMock(Revocations::class);
        $revocations->method('record')->willReturnCallback(
            function (int $store, ?int $customerId, array $uids, ?string $browserId) use ($case) {
                if ($case['throws'] ?? false) {
                    throw new \RuntimeException('database down');
                }
                $this->recorded[] = [$store, $customerId, $uids, $browserId];
                return true;
            }
        );
        $store = $this->createMock(Store::class);
        $store->method('getId')->willReturn(2);
        $storeManager = $this->createMock(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);

        return new Revoke($factory, $settings, $consent, $cookies, $session, $uids, $revocations, $storeManager, new NullLogger());
    }

    public function testAnAnonymousShopperIsRecordedByTheBrowserIdOfTheirCookie(): void
    {
        $this->revoke(['cookie' => 'fc:' . strtoupper(self::UID)])->execute();

        $this->assertSame([[2, null, [], self::UID]], $this->recorded);
        $this->assertSame(['recorded' => true], $this->response['data']);
    }

    public function testALoggedInCustomerIsRecordedWithTheirHashedUids(): void
    {
        $this->revoke(['customer' => true])->execute();

        $this->assertSame(
            [[2, 7, ['crm' => '7', 'email_sha256' => hash('sha256', 'ana@example.com')], self::UID]],
            $this->recorded
        );
    }

    /** A cookie that is not an IRIOS browser id is not one: the customer (if any) is still recorded. */
    public function testATamperedCookieGivesNoBrowserId(): void
    {
        $this->revoke(['cookie' => 'fc:<script>', 'customer' => true])->execute();

        $this->assertNull($this->recorded[0][3]);
    }

    /** While the store still has consent (a stray request, consent given again), nothing is erased. */
    public function testNothingIsRecordedWhileTheStoreStillHasConsent(): void
    {
        $this->revoke(['consent' => true])->execute();
        $this->revoke(['configured' => false])->execute();

        $this->assertSame([], $this->recorded);
        $this->assertSame(['recorded' => false], $this->response['data']);
    }

    public function testAFailureIsNotAnErrorForTheShopper(): void
    {
        $this->revoke(['throws' => true])->execute();

        $this->assertSame(['recorded' => false], $this->response['data']);
    }

    /** Without a valid form key: a JSON 403, not Magento's "Invalid Form Key" message on the next page. */
    public function testAnInvalidFormKeyGetsAJson403(): void
    {
        $controller = $this->revoke();
        $request = $this->createMock(RequestInterface::class);

        $this->assertNull($controller->validateForCsrf($request));
        $this->assertNotNull($controller->createCsrfValidationException($request));
        $this->assertSame(403, $this->response['code']);
        $this->assertSame(['recorded' => false], $this->response['data']);
    }
}
