<?php
declare(strict_types=1);

namespace Irios\Media\Block\Adminhtml\System\Config;

use Irios\Media\Model\Config\Source\DisplayDevice;
use Irios\Media\Model\Config\Source\DisplayFormat;
use Irios\Media\Model\Config\Source\DisplayPosition;
use Magento\Backend\Block\Template\Context;
use Magento\Config\Block\System\Config\Form\Field\FieldArray\AbstractFieldArray;
use Magento\Framework\DataObject;

/**
 * Admin table of Display placements: tag, format (image or video), device, ad unit id, auth and automatic position.
 * Each position shows its name in the common catalog (plp-top), which is also the name of its ad unit in IRIOS
 * Media; the admin JS (Irios_Media/js/display-tags) puts it in an empty Tag when a position is chosen.
 */
class Display extends AbstractFieldArray
{
    /** @var array<string, OptionsSelect> */
    private array $selects = [];

    public function __construct(
        Context $context,
        private readonly DisplayFormat $formats,
        private readonly DisplayDevice $devices,
        private readonly DisplayPosition $positions,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    protected function _prepareToRender(): void
    {
        $this->addColumn('tag', ['label' => __('Tag'), 'class' => 'required-entry']);
        $this->addColumn('format', ['label' => __('Format'), 'renderer' => $this->select('format')]);
        $this->addColumn('device', ['label' => __('Device'), 'renderer' => $this->select('device')]);
        $this->addColumn('ad_unit', ['label' => __('Ad unit ID'), 'class' => 'required-entry validate-digits']);
        $this->addColumn('auth', ['label' => __('Auth'), 'class' => 'required-entry']);
        $this->addColumn('position', ['label' => __('Position'), 'renderer' => $this->select('position')]);
        $this->_addAfter = false;
        $this->_addButtonLabel = __('Add placement');
    }

    protected function _prepareArrayRow(DataObject $row): void
    {
        $selected = [];
        $format = (string) ($row->getData('format') ?: DisplayFormat::IMAGE);
        $selected['option_' . $this->select('format')->calcOptionHash($format)] = 'selected="selected"';
        $device = (string) ($row->getData('device') ?: DisplayDevice::ALL);
        $selected['option_' . $this->select('device')->calcOptionHash($device)] = 'selected="selected"';
        $position = (string) $row->getData('position');
        $selected['option_' . $this->select('position')->calcOptionHash($position)] = 'selected="selected"';
        $row->setData('option_extra_attrs', $selected);
    }

    /** The table, inside the element that starts the admin JS with the name of each position. */
    protected function _toHtml(): string
    {
        $init = (string) json_encode(['Irios_Media/js/display-tags' => ['names' => DisplayPosition::AD_UNIT_NAMES]]);
        return '<div class="irios-display-placements" data-mage-init="' . $this->_escaper->escapeHtmlAttr($init) . '">'
            . parent::_toHtml() . '</div>';
    }

    private function select(string $column): OptionsSelect
    {
        if (!isset($this->selects[$column])) {
            /** @var OptionsSelect $select */
            $select = $this->getLayout()->createBlock(OptionsSelect::class, '', ['data' => ['is_render_to_js_template' => true]]);
            $source = ['format' => $this->formats, 'device' => $this->devices, 'position' => $this->positions][$column];
            $select->setOptions($source->toOptionArray());
            $this->selects[$column] = $select;
        }
        return $this->selects[$column];
    }
}
