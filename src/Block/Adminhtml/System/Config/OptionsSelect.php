<?php
declare(strict_types=1);

namespace Irios\Media\Block\Adminhtml\System\Config;

use Magento\Framework\View\Element\Html\Select;

/** Select column of an admin table; its options are set by the table. */
class OptionsSelect extends Select
{
    public function setInputName(string $value): self
    {
        return $this->setName($value);
    }
}
