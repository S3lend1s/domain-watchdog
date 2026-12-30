<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261222000001 extends AbstractMigration
{
    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE watchlist ALTER COLUMN notification_email TYPE TEXT');
    }

    public function down(Schema $schema): void
    {
        $this->abortIf((bool) $this->connection->fetchOne("SELECT 1 FROM watchlist WHERE notification_email LIKE '%,%' LIMIT 1"), '请先将各列表的收件邮箱减少到一个，再回退版本。');
        $this->addSql('ALTER TABLE watchlist ALTER COLUMN notification_email TYPE VARCHAR(255)');
    }
}
