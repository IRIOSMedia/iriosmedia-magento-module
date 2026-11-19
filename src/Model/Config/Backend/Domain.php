<?php
declare(strict_types=1);

namespace Irios\Media\Model\Config\Backend;

use Irios\Media\Model\Validator;
use Magento\Framework\App\Config\Value;
use Magento\Framework\Exception\LocalizedException;

/** IRIOS Media domain: saved without scheme or trailing slash; an invalid value is not saved. */
class Domain extends Value
{
    public function beforeSave()
    {
        $raw = trim((string) $this->getValue());
        $domain = Validator::normalizeDomain($raw);
        if ($raw !== '' && $domain === '') {
            throw new LocalizedException(__('Invalid IRIOS Media domain "%1"', $raw));
        }
        $this->setValue($domain);
        return parent::beforeSave();
    }
}
