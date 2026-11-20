<?php
declare(strict_types=1);

namespace Irios\Media\Test\Unit\Cron;

use Irios\Media\Cron\PurgeRevocations;
use Irios\Media\Model\Revocations;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/** The daily cron job empties the revocations mailbox of what the sync service read long ago. */
class PurgeRevocationsTest extends TestCase
{
    public function testItPurgesTheRevocationsAndSaysHowMany(): void
    {
        $revocations = $this->createMock(Revocations::class);
        $revocations->expects($this->once())->method('purge')->willReturn(3);
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('info')->with($this->stringContains('3 old consent revocations'));

        (new PurgeRevocations($revocations, $logger))->execute();
    }

    public function testNothingIsLoggedWhenThereIsNothingToDelete(): void
    {
        $revocations = $this->createMock(Revocations::class);
        $revocations->method('purge')->willReturn(0);
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->never())->method('info');

        (new PurgeRevocations($revocations, $logger))->execute();
    }
}
