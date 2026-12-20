<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261220145915 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Make article_translation updated_by_id and updated_at nullable to match the entity.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE article_translation CHANGE updated_by_id updated_by_id INT DEFAULT NULL, CHANGE updated_at updated_at DATETIME DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE article_translation CHANGE updated_by_id updated_by_id INT NOT NULL, CHANGE updated_at updated_at DATETIME NOT NULL');
    }
}
