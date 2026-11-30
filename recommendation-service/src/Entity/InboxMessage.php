<?php

declare(strict_types=1);

namespace App\Entity;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'inbox_messages')]
class InboxMessage
{
    public function __construct(
        #[ORM\Id]
        #[ORM\Column(name: 'event_id', length: 255)]
        private string $eventId,
        #[ORM\Column(name: 'processed_at', type: Types::DATETIME_IMMUTABLE)]
        private DateTimeImmutable $processedAt,
    ) {
    }
}
