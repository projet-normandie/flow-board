<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261207100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Drop checklist and checklist_item tables (checklists now live in the card description via Quill)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE checklist_item DROP FOREIGN KEY FK_99EB20F9B16D08A7');
        $this->addSql('ALTER TABLE checklist DROP FOREIGN KEY FK_5C696D2F4ACC9A20');
        $this->addSql('DROP TABLE checklist_item');
        $this->addSql('DROP TABLE checklist');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('CREATE TABLE checklist (id INT AUTO_INCREMENT NOT NULL, title VARCHAR(255) NOT NULL, position INT NOT NULL, card_id INT NOT NULL, INDEX IDX_5C696D2F4ACC9A20 (card_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE checklist_item (id INT AUTO_INCREMENT NOT NULL, title VARCHAR(255) NOT NULL, position INT NOT NULL, checked TINYINT NOT NULL, checklist_id INT NOT NULL, INDEX IDX_99EB20F9B16D08A7 (checklist_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE checklist ADD CONSTRAINT FK_5C696D2F4ACC9A20 FOREIGN KEY (card_id) REFERENCES card (id)');
        $this->addSql('ALTER TABLE checklist_item ADD CONSTRAINT FK_99EB20F9B16D08A7 FOREIGN KEY (checklist_id) REFERENCES checklist (id)');
    }
}
