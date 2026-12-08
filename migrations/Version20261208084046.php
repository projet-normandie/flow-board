<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261208084046 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add card_attachment table (files attached to cards)';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE card_attachment (id INT AUTO_INCREMENT NOT NULL, original_name VARCHAR(255) NOT NULL, path VARCHAR(255) NOT NULL, mime_type VARCHAR(127) NOT NULL, size INT NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, author_id INT NOT NULL, card_id INT NOT NULL, UNIQUE INDEX UNIQ_152D44B5B548B0F (path), INDEX IDX_152D44B5F675F31B (author_id), INDEX IDX_152D44B54ACC9A20 (card_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE card_attachment ADD CONSTRAINT FK_152D44B5F675F31B FOREIGN KEY (author_id) REFERENCES `user` (id)');
        $this->addSql('ALTER TABLE card_attachment ADD CONSTRAINT FK_152D44B54ACC9A20 FOREIGN KEY (card_id) REFERENCES card (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE card_attachment DROP FOREIGN KEY FK_152D44B5F675F31B');
        $this->addSql('ALTER TABLE card_attachment DROP FOREIGN KEY FK_152D44B54ACC9A20');
        $this->addSql('DROP TABLE card_attachment');
    }
}
