<?php
declare(strict_types=1);

namespace Irios\Media\Model\Config\Backend;

use Magento\Config\Model\Config\Backend\Serialized\ArraySerialized;
use Magento\Framework\Exception\LocalizedException;

/**
 * Rows of an admin table (Sponsored Products positions, Display placements), validated when saving: with any invalid
 * row nothing is saved and the errors are shown. The rows can also come from bin/magento config:set, as JSON text.
 */
abstract class AbstractRows extends ArraySerialized
{
    /**
     * Normalizes and validates the rows before they are saved.
     *
     * @return $this
     * @throws LocalizedException
     */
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
        $errors = $this->errors($rows);
        if ($errors !== []) {
            throw new LocalizedException(__(implode('; ', $errors)));
        }
        return parent::beforeSave();
    }

    /**
     * What is wrong with the rows; empty if they can be saved.
     *
     * @param array $rows the rows, keyed as in the admin table
     * @return list<string>
     */
    abstract protected function errors(array $rows): array;
}
