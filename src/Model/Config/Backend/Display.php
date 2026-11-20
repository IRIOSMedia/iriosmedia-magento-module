<?php
declare(strict_types=1);

namespace Irios\Media\Model\Config\Backend;

use Irios\Media\Model\Validator;

/** Display placements (display/list), validated when saving. */
class Display extends AbstractRows
{
    /**
     * @inheritdoc
     */
    protected function errors(array $rows): array
    {
        return Validator::display($rows, true)['errors'];
    }
}
