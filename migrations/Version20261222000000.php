<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261222000000 extends AbstractMigration
{
    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE watchlist ADD notification_email VARCHAR(255) DEFAULT NULL, ADD query_provider VARCHAR(16) DEFAULT 'auto' NOT NULL");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE watchlist DROP notification_email, DROP query_provider');
    }
}
