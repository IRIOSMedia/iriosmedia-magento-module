<?php
declare(strict_types=1);

namespace Irios\Media\Model\Config\Backend;

use Irios\Media\Model\Validator;

/** Sponsored Products positions (sponsored/slots), validated when saving. */
class SponsoredSlots extends AbstractRows
{
    /**
     * @inheritdoc
     */
    protected function errors(array $rows): array
    {
        return Validator::sponsoredSlots($rows)['errors'];
    }
}
