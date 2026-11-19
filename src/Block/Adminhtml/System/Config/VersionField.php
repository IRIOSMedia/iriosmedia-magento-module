<?php
declare(strict_types=1);

namespace Irios\Media\Block\Adminhtml\System\Config;

use Irios\Media\Model\Release;
use Irios\Media\Model\UpdateChecker;
use Irios\Media\Model\Version;
use Magento\Backend\Block\Template\Context;
use Magento\Config\Block\System\Config\Form\Field;
use Magento\Framework\Data\Form\Element\AbstractElement;

/** "Version" (General): the installed version and, if the last check found one, the newer version with its notes. */
class VersionField extends Field
{
    public function __construct(
        Context $context,
        private readonly Version $version,
        private readonly UpdateChecker $updates,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    protected function _getElementHtml(AbstractElement $element): string
    {
        $installed = $this->version->installed();
        $html = '<strong>' . $this->escapeHtml($installed) . '</strong>';
        $latest = $this->updates->latest();
        if ($latest && Release::isNewer($latest['version'], $installed)) {
            $html .= ' — ' . $this->escapeHtml(__('version %1 is available', $latest['version']))
                . ' (<a href="' . $this->escapeUrl($latest['url']) . '" target="_blank" rel="noopener">'
                . $this->escapeHtml(__('release notes')) . '</a>)';
        }
        return '<div style="padding-top:7px">' . $html . '</div>';
    }

    /** Read only: no "Use Default" checkbox. */
    protected function _isInheritCheckboxRequired(AbstractElement $element): bool
    {
        return false;
    }
}
