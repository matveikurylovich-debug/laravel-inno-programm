<?php

declare(strict_types=1);

namespace App\Service;

use Doctrine\DBAL\Connection;
use Throwable;

class CatalogInbox
{
    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * @param callable(): void $work
     */
    public function process(string $eventId, callable $work): void
    {
        $this->connection->beginTransaction();

        try {
            $inserted = (int) $this->connection->executeStatement(
                'INSERT INTO inbox_messages (event_id, processed_at) VALUES (:event_id, CURRENT_TIMESTAMP) ON CONFLICT (event_id) DO NOTHING',
                ['event_id' => $eventId],
            );
            if (0 === $inserted) {
                $this->connection->commit();

                return;
            }

            $work();
            $this->connection->commit();
        } catch (Throwable $exception) {
            $this->connection->rollBack();

            throw $exception;
        }
    }
}
