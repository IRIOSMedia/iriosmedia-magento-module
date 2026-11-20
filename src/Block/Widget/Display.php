<?php
declare(strict_types=1);

namespace Irios\Media\Block\Widget;

use Irios\Media\Model\PageContext;
use Irios\Media\Model\Settings;
use Magento\Framework\View\Element\Template;
use Magento\Widget\Block\BlockInterface;

/**
 * "IRIOS Media Display" widget: an empty slot with the placement's tag (and the page type, for pages the module does
 * not classify). The storefront JS resolves the tag with the configuration and requests the ad, so the slot can be
 * cached with the page or the CMS block.
 */
class Display extends Template implements BlockInterface
{
    /** @var string */
    protected $_template = 'Irios_Media::widget/display.phtml';

    public function __construct(Template\Context $context, private readonly Settings $settings, array $data = [])
    {
        parent::__construct($context, $data);
    }

    public function tag(): string
    {
        $tag = trim((string) $this->getData('tag'));
        return preg_match('/^[a-z0-9_-]{1,40}$/', $tag) === 1 ? $tag : '';
    }

    public function pageType(): string
    {
        $type = (string) $this->getData('page_type');
        return in_array($type, PageContext::DISPLAY_PAGE_TYPES, true) ? $type : '';
    }

    protected function _toHtml()
    {
        return $this->settings->isConfigured() && $this->tag() !== '' ? parent::_toHtml() : '';
    }
}
