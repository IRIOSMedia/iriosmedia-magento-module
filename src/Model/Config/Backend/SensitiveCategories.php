<?php
declare(strict_types=1);

namespace Irios\Media\Model\Config\Backend;

use Irios\Media\Model\Config\Source\Categories;
use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Config\Value;
use Magento\Framework\Data\Collection\AbstractDb;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Model\Context;
use Magento\Framework\Model\ResourceModel\AbstractResource;
use Magento\Framework\Registry;

/**
 * Sensitive categories: stored as the comma-separated ids of the marked categories ("3,7,12"), each once, in the
 * order submitted; nothing marked stores an empty value. An id that is not a category of the catalog is rejected
 * (nothing is saved), so a tampered form cannot store what the tree never offered.
 */
class SensitiveCategories extends Value
{
    public function __construct(
        Context $context,
        Registry $registry,
        ScopeConfigInterface $config,
        TypeListInterface $cacheTypeList,
        private readonly Categories $categories,
        ?AbstractResource $resource = null,
        ?AbstractDb $resourceCollection = null,
        array $data = []
    ) {
        parent::__construct($context, $registry, $config, $cacheTypeList, $resource, $resourceCollection, $data);
    }

    /**
     * Normalizes the value and rejects unknown ids.
     *
     * @return $this
     * @throws LocalizedException
     */
    public function beforeSave()
    {
        $this->setValue(self::normalize($this->getValue(), array_column($this->categories->rows(), 'id')));
        return parent::beforeSave();
    }

    /**
     * The value to store from what was submitted (a list from the checkboxes, or a comma-separated string).
     *
     * @param mixed $submitted
     * @param list<int> $known ids of every category
     * @return string
     * @throws LocalizedException
     */
    public static function normalize(mixed $submitted, array $known): string
    {
        $values = is_array($submitted) ? $submitted : explode(',', (string) $submitted);
        $known = array_flip($known);
        $ids = [];
        foreach ($values as $value) {
            $value = trim((string) $value);
            if ($value === '') {
                continue;
            }
            if (!ctype_digit($value) || !isset($known[(int) $value])) {
                throw new LocalizedException(
                    __('Sensitive categories: "%1" is not a category of the catalog.', $value)
                );
            }
            $ids[(int) $value] = (int) $value;
        }
        return implode(',', $ids);
    }
}
