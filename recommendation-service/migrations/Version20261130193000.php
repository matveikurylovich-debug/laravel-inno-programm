<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261130193000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Inbox of catalog events already applied by recommendation-service';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE inbox_messages (event_id VARCHAR(255) NOT NULL, processed_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY (event_id))');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE inbox_messages');
    }
}
