<?php
declare(strict_types=1);

namespace Irios\Media\Model\Csp;

use Irios\Media\Model\Settings;
use Magento\Csp\Api\PolicyCollectorInterface;
use Magento\Csp\Model\Policy\FetchPolicy;

/**
 * Content Security Policy: allows the IRIOS Media domain of the store view (its scripts, ad requests and creatives).
 * Magento enforces CSP on the checkout payment pages since 2.4.7 and reports it elsewhere; without this, the tracker
 * and the ads would be blocked there. The other policies are kept as they are (merged by Magento).
 */
class PolicyCollector implements PolicyCollectorInterface
{
    private const DIRECTIVES = ['script-src', 'connect-src', 'img-src', 'frame-src'];

    public function __construct(private readonly Settings $settings)
    {
    }

    public function collect(array $defaultPolicies = []): array
    {
        $settings = $this->settings->get();
        if (!$settings['configured']) {
            return $defaultPolicies;
        }
        $policies = $defaultPolicies;
        foreach (self::DIRECTIVES as $directive) {
            $policies[] = new FetchPolicy($directive, false, ['https://' . $settings['jsDomain']]);
        }
        return $policies;
    }
}
