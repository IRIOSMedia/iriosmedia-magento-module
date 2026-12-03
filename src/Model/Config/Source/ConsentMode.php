<?php
declare(strict_types=1);

namespace Irios\Media\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

/** How shopper consent for IRIOS Media is known. */
class ConsentMode implements OptionSourceInterface
{
    public const COOKIE_RESTRICTION = 'cookie_restriction';
    public const EXTERNAL = 'external';
    public const ALWAYS = 'always';
    /** The store's cookie banner sets Google Consent Mode v2; the storefront JS reads it (consent.mjs) */
    public const GOOGLE = 'google_consent_mode';

    public function toOptionArray(): array
    {
        return [
            ['value' => self::COOKIE_RESTRICTION, 'label' => __('Magento cookie restriction notice')],
            ['value' => self::EXTERNAL, 'label' => __('External consent platform (it calls window.IriosMagento.setConsent(true | false))')],
            ['value' => self::GOOGLE, 'label' => __('Google Consent Mode v2 (any cookie banner that sets it)')],
            ['value' => self::ALWAYS, 'label' => __('Always (consent handled elsewhere)')],
        ];
    }
}
