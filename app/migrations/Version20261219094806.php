<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261219094806 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE checklist (id INT AUTO_INCREMENT NOT NULL, title VARCHAR(255) NOT NULL, share_token VARCHAR(64) NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, owner_id INT NOT NULL, UNIQUE INDEX UNIQ_5C696D2FD6594DD6 (share_token), INDEX IDX_5C696D2F7E3C61F9 (owner_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE checklist_access (id INT AUTO_INCREMENT NOT NULL, last_seen_at DATETIME NOT NULL, checklist_id INT NOT NULL, user_id INT NOT NULL, INDEX IDX_673C3C00B16D08A7 (checklist_id), INDEX IDX_673C3C00A76ED395 (user_id), UNIQUE INDEX uniq_checklist_user (checklist_id, user_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE checklist_item (id INT AUTO_INCREMENT NOT NULL, label VARCHAR(255) NOT NULL, added_by VARCHAR(100) NOT NULL, checked TINYINT NOT NULL, checked_by VARCHAR(100) DEFAULT NULL, assigned_to VARCHAR(100) DEFAULT NULL, position INT DEFAULT 0 NOT NULL, deleted_at DATETIME DEFAULT NULL, deleted_by VARCHAR(100) DEFAULT NULL, checked_at DATETIME DEFAULT NULL, created_at DATETIME NOT NULL, checklist_id INT NOT NULL, parent_id INT DEFAULT NULL, INDEX IDX_99EB20F9B16D08A7 (checklist_id), INDEX IDX_99EB20F9727ACA70 (parent_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE note (id INT AUTO_INCREMENT NOT NULL, title VARCHAR(255) NOT NULL, text_content LONGTEXT DEFAULT NULL, canvas_data JSON DEFAULT NULL, type VARCHAR(20) NOT NULL, version INT DEFAULT 0 NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, owner_id INT NOT NULL, INDEX IDX_CFBDFA147E3C61F9 (owner_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE note_share (id INT AUTO_INCREMENT NOT NULL, email VARCHAR(180) NOT NULL, token VARCHAR(64) NOT NULL, created_at DATETIME NOT NULL, accepted_at DATETIME DEFAULT NULL, last_seen_at DATETIME DEFAULT NULL, note_id INT NOT NULL, user_id INT DEFAULT NULL, UNIQUE INDEX UNIQ_8A163E8D5F37A13B (token), INDEX IDX_8A163E8D26ED0855 (note_id), INDEX IDX_8A163E8DA76ED395 (user_id), UNIQUE INDEX uniq_note_email (note_id, email), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE `user` (id INT AUTO_INCREMENT NOT NULL, email VARCHAR(180) NOT NULL, display_name VARCHAR(100) NOT NULL, roles JSON NOT NULL, password VARCHAR(255) NOT NULL, created_at DATETIME DEFAULT NULL, last_login_at DATETIME DEFAULT NULL, UNIQUE INDEX UNIQ_8D93D649E7927C74 (email), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE checklist ADD CONSTRAINT FK_5C696D2F7E3C61F9 FOREIGN KEY (owner_id) REFERENCES `user` (id)');
        $this->addSql('ALTER TABLE checklist_access ADD CONSTRAINT FK_673C3C00B16D08A7 FOREIGN KEY (checklist_id) REFERENCES checklist (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE checklist_access ADD CONSTRAINT FK_673C3C00A76ED395 FOREIGN KEY (user_id) REFERENCES `user` (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE checklist_item ADD CONSTRAINT FK_99EB20F9B16D08A7 FOREIGN KEY (checklist_id) REFERENCES checklist (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE checklist_item ADD CONSTRAINT FK_99EB20F9727ACA70 FOREIGN KEY (parent_id) REFERENCES checklist_item (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE note ADD CONSTRAINT FK_CFBDFA147E3C61F9 FOREIGN KEY (owner_id) REFERENCES `user` (id)');
        $this->addSql('ALTER TABLE note_share ADD CONSTRAINT FK_8A163E8D26ED0855 FOREIGN KEY (note_id) REFERENCES note (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE note_share ADD CONSTRAINT FK_8A163E8DA76ED395 FOREIGN KEY (user_id) REFERENCES `user` (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE checklist DROP FOREIGN KEY FK_5C696D2F7E3C61F9');
        $this->addSql('ALTER TABLE checklist_access DROP FOREIGN KEY FK_673C3C00B16D08A7');
        $this->addSql('ALTER TABLE checklist_access DROP FOREIGN KEY FK_673C3C00A76ED395');
        $this->addSql('ALTER TABLE checklist_item DROP FOREIGN KEY FK_99EB20F9B16D08A7');
        $this->addSql('ALTER TABLE checklist_item DROP FOREIGN KEY FK_99EB20F9727ACA70');
        $this->addSql('ALTER TABLE note DROP FOREIGN KEY FK_CFBDFA147E3C61F9');
        $this->addSql('ALTER TABLE note_share DROP FOREIGN KEY FK_8A163E8D26ED0855');
        $this->addSql('ALTER TABLE note_share DROP FOREIGN KEY FK_8A163E8DA76ED395');
        $this->addSql('DROP TABLE checklist');
        $this->addSql('DROP TABLE checklist_access');
        $this->addSql('DROP TABLE checklist_item');
        $this->addSql('DROP TABLE note');
        $this->addSql('DROP TABLE note_share');
        $this->addSql('DROP TABLE `user`');
    }
}
