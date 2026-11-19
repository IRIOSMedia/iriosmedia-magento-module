<?php
declare(strict_types=1);

namespace Irios\Media\Cron;

use Irios\Media\Model\UpdateChecker;

/**
 * Asks GitHub whether there is a newer version of the module, on its own schedule. Hanging it off every admin page
 * load meant that the first request after the cached answer expired waited for GitHub before rendering.
 */
class CheckForUpdates
{
    public function __construct(private readonly UpdateChecker $checker)
    {
    }

    public function execute(): void
    {
        $this->checker->check();
    }
}
