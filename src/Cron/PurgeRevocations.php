<?php
declare(strict_types=1);

namespace Irios\Media\Cron;

use Irios\Media\Model\Revocations;
use Psr\Log\LoggerInterface;

/**
 * Once a day, deletes the consent revocations the storefront has not sent for 90 days. They are a mailbox for the
 * IRIOS Media sync service, which reads them every few minutes; nothing needs them after that.
 */
class PurgeRevocations
{
    public function __construct(
        private readonly Revocations $revocations,
        private readonly LoggerInterface $logger
    ) {
    }

    public function execute(): void
    {
        $deleted = $this->revocations->purge();
        if ($deleted > 0) {
            $this->logger->info(sprintf('IRIOS Media: %d old consent revocations deleted.', $deleted));
        }
    }
}
