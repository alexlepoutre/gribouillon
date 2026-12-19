<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261219112043 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE push_device (id INT AUTO_INCREMENT NOT NULL, platform VARCHAR(10) NOT NULL, token VARCHAR(255) NOT NULL, environment VARCHAR(12) DEFAULT \'production\' NOT NULL, created_at DATETIME NOT NULL, last_seen_at DATETIME NOT NULL, user_id INT NOT NULL, UNIQUE INDEX uniq_push_token (token), INDEX IDX_229567AEA76ED395 (user_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE push_device ADD CONSTRAINT FK_229567AEA76ED395 FOREIGN KEY (user_id) REFERENCES `user` (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE `user` ADD notifications_enabled TINYINT DEFAULT 1 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE push_device DROP FOREIGN KEY FK_229567AEA76ED395');
        $this->addSql('DROP TABLE push_device');
        $this->addSql('ALTER TABLE `user` DROP notifications_enabled');
    }
}
