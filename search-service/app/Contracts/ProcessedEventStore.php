<?php

declare(strict_types=1);

namespace App\Contracts;

interface ProcessedEventStore
{
    /**
     * Занимает event_id. false — событие уже обработано.
     */
    public function claim(string $eventId): bool;

    public function release(string $eventId): void;
}
