<?php
declare(strict_types=1);

namespace Irios\Media\Block\Adminhtml\System\Config;

use Magento\Config\Block\System\Config\Form\Field\FieldArray\AbstractFieldArray;

/** Admin table of Sponsored Products slots: position, ad unit id and auth. */
class SponsoredSlots extends AbstractFieldArray
{
    protected function _prepareToRender(): void
    {
        $this->addColumn('position', ['label' => __('Position'), 'class' => 'required-entry validate-digits', 'style' => 'width:70px']);
        $this->addColumn('ad_unit', ['label' => __('Ad unit ID'), 'class' => 'required-entry validate-digits']);
        $this->addColumn('auth', ['label' => __('Auth'), 'class' => 'required-entry']);
        $this->_addAfter = false;
        $this->_addButtonLabel = __('Add position');
    }
}
