<?php
declare(strict_types=1);

namespace Irios\Media\Model\Config\Backend;

use Irios\Media\Model\Validator;
use Magento\Config\Model\Config\Backend\Serialized\ArraySerialized;
use Magento\Framework\Exception\LocalizedException;

/** Rows of the admin table, validated when saving: with any invalid row nothing is saved and the errors are shown. */
class SponsoredSlots extends ArraySerialized
{
    public function beforeSave()
    {
        $rows = $this->getValue();
        if (is_string($rows) && trim($rows) !== '') {
            // From bin/magento config:set (JSON text) instead of the admin table
            $rows = json_decode($rows, true);
            if (!is_array($rows)) {
                throw new LocalizedException(__('Not a JSON list of rows'));
            }
        }
        $rows = is_array($rows) ? $rows : [];
        unset($rows['__empty']);
        // The admin table identifies each row by a text key ("_1730…"): rows given as a JSON list get one, otherwise
        // the first row (key 0) would show empty in the table
        if (array_is_list($rows)) {
            $keyed = [];
            foreach ($rows as $i => $row) {
                $keyed['_' . $i . substr(sha1((string) json_encode($row)), 0, 12)] = $row;
            }
            $rows = $keyed;
            $this->setValue($rows);
        }
        $result = Validator::sponsoredSlots($rows);
        if ($result['errors'] !== []) {
            throw new LocalizedException(__(implode('; ', $result['errors'])));
        }
        return parent::beforeSave();
    }
}
