<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261222000002 extends AbstractMigration
{
    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE watchlist ADD cloud_auto_buy BOOLEAN DEFAULT FALSE NOT NULL');
        $this->addSql('CREATE TABLE cloud_availability (
            watchlist_token UUID NOT NULL REFERENCES watchlist(token) ON DELETE CASCADE,
            connector_id UUID NOT NULL REFERENCES connector(id) ON DELETE CASCADE,
            domain VARCHAR(255) NOT NULL, available SMALLINT NOT NULL,
            PRIMARY KEY (watchlist_token, connector_id, domain))');
        $this->addSql('CREATE TABLE cloud_registration (
            connector_id UUID NOT NULL REFERENCES connector(id) ON DELETE CASCADE,
            domain VARCHAR(255) NOT NULL, task_id TEXT, status VARCHAR(16) NOT NULL,
            created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), PRIMARY KEY (connector_id, domain))');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE cloud_registration, cloud_availability');
        $this->addSql('ALTER TABLE watchlist DROP cloud_auto_buy');
    }
}
