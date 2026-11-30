<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Service\CatalogInbox;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class CatalogInboxTest extends TestCase
{
    public function testDuplicateEventDoesNotRunTheWork(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->expects($this->once())->method('beginTransaction');
        $connection->expects($this->once())->method('executeStatement')->willReturn(0);
        $connection->expects($this->once())->method('commit');
        $connection->expects($this->never())->method('rollBack');

        $ran = false;
        new CatalogInbox($connection)->process('evt-1', static function () use (&$ran): void {
            $ran = true;
        });

        $this->assertFalse($ran);
    }

    public function testNewEventRunsTheWorkInsideTheTransaction(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->expects($this->once())->method('beginTransaction');
        $connection->expects($this->once())->method('executeStatement')->willReturn(1);
        $connection->expects($this->once())->method('commit');

        $ran = false;
        new CatalogInbox($connection)->process('evt-2', static function () use (&$ran): void {
            $ran = true;
        });

        $this->assertTrue($ran);
    }

    public function testFailedWorkRollsTheInboxBack(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->expects($this->once())->method('beginTransaction');
        $connection->expects($this->once())->method('executeStatement')->willReturn(1);
        $connection->expects($this->once())->method('rollBack');
        $connection->expects($this->never())->method('commit');

        $this->expectException(RuntimeException::class);

        new CatalogInbox($connection)->process('evt-3', static function (): never {
            throw new RuntimeException('projection failed');
        });
    }
}
