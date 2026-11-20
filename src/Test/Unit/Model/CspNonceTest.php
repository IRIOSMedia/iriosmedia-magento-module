<?php
declare(strict_types=1);

namespace Irios\Media\Test\Unit\Model;

use Irios\Media\Model\CspNonce;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\ObjectManagerInterface;
use PHPUnit\Framework\TestCase;

/** A nonce only when the storefront enforces its Content Security Policy, and only where Magento can make one. */
class CspNonceTest extends TestCase
{
    public function testInReportOnlyModeThereIsNoNonce(): void
    {
        $objectManager = $this->createMock(ObjectManagerInterface::class);
        $objectManager->expects($this->never())->method('get');
        $this->assertNull($this->nonce(true, $objectManager)->value());
    }

    public function testAnEnforcedPolicyGetsTheNonceOfThisResponse(): void
    {
        if (!class_exists(\Magento\Csp\Helper\CspNonceProvider::class)) {
            $this->markTestSkipped('Magento 2.4.6 has no CSP nonce provider');
        }
        $provider = $this->createMock(\Magento\Csp\Helper\CspNonceProvider::class);
        $provider->method('generateNonce')->willReturn('n0nce');
        $objectManager = $this->createMock(ObjectManagerInterface::class);
        $objectManager->method('get')->willReturn($provider);
        $this->assertSame('n0nce', $this->nonce(false, $objectManager)->value());
    }

    public function testAFailingProviderGivesNoNonceInsteadOfAnError(): void
    {
        if (!class_exists(\Magento\Csp\Helper\CspNonceProvider::class)) {
            $this->markTestSkipped('Magento 2.4.6 has no CSP nonce provider');
        }
        $objectManager = $this->createMock(ObjectManagerInterface::class);
        $objectManager->method('get')->willThrowException(new \RuntimeException('no nonce'));
        $this->assertNull($this->nonce(false, $objectManager)->value());
    }

    /**
     * CspNonce of a storefront in report-only mode or not.
     *
     * @param bool $reportOnly
     * @param ObjectManagerInterface $objectManager
     * @return CspNonce
     */
    private function nonce(bool $reportOnly, ObjectManagerInterface $objectManager): CspNonce
    {
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->method('isSetFlag')->with('csp/mode/storefront/report_only')->willReturn($reportOnly);
        return new CspNonce($scopeConfig, $objectManager);
    }
}
