<?php
declare(strict_types=1);

namespace Irios\Media\Cron;

use Irios\Media\Model\UpdateChecker;

/**
 * Asks GitHub whether there is a newer version of the module, twice a day (crontab.xml), so that no admin page waits
 * for GitHub.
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
