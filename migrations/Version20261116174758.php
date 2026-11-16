<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261116174758 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Comptes, clubs, membres, équipes et joueurs permanents';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE club (id INT AUTO_INCREMENT NOT NULL, name VARCHAR(255) NOT NULL, invite_code VARCHAR(12) NOT NULL, created_at DATETIME NOT NULL, UNIQUE INDEX UNIQ_CLUB_INVITE_CODE (invite_code), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE club_member (id INT AUTO_INCREMENT NOT NULL, role VARCHAR(20) NOT NULL, joined_at DATETIME NOT NULL, club_id INT NOT NULL, user_id INT NOT NULL, UNIQUE INDEX UNIQ_CLUB_MEMBER (club_id, user_id), INDEX IDX_552B46F261190A32 (club_id), INDEX IDX_552B46F2A76ED395 (user_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE club_team (id INT AUTO_INCREMENT NOT NULL, name VARCHAR(255) NOT NULL, club_id INT NOT NULL, INDEX IDX_A0286CFF61190A32 (club_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE club_team_player (club_team_id INT NOT NULL, player_id INT NOT NULL, INDEX IDX_30F0653724247D2C (club_team_id), INDEX IDX_30F0653799E6F5DF (player_id), PRIMARY KEY (club_team_id, player_id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE `user` (id INT AUTO_INCREMENT NOT NULL, email VARCHAR(180) NOT NULL, display_name VARCHAR(100) NOT NULL, roles JSON NOT NULL, password VARCHAR(255) NOT NULL, created_at DATETIME NOT NULL, UNIQUE INDEX UNIQ_USER_EMAIL (email), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE club_member ADD CONSTRAINT FK_552B46F261190A32 FOREIGN KEY (club_id) REFERENCES club (id)');
        $this->addSql('ALTER TABLE club_member ADD CONSTRAINT FK_552B46F2A76ED395 FOREIGN KEY (user_id) REFERENCES `user` (id)');
        $this->addSql('ALTER TABLE club_team ADD CONSTRAINT FK_A0286CFF61190A32 FOREIGN KEY (club_id) REFERENCES club (id)');
        $this->addSql('ALTER TABLE club_team_player ADD CONSTRAINT FK_30F0653724247D2C FOREIGN KEY (club_team_id) REFERENCES club_team (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE club_team_player ADD CONSTRAINT FK_30F0653799E6F5DF FOREIGN KEY (player_id) REFERENCES player (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE player ADD number INT DEFAULT NULL, ADD club_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE player ADD CONSTRAINT FK_98197A6561190A32 FOREIGN KEY (club_id) REFERENCES club (id)');
        $this->addSql('CREATE INDEX IDX_98197A6561190A32 ON player (club_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE player DROP FOREIGN KEY FK_98197A6561190A32');
        $this->addSql('DROP INDEX IDX_98197A6561190A32 ON player');
        $this->addSql('ALTER TABLE player DROP number, DROP club_id');
        $this->addSql('ALTER TABLE club_member DROP FOREIGN KEY FK_552B46F261190A32');
        $this->addSql('ALTER TABLE club_member DROP FOREIGN KEY FK_552B46F2A76ED395');
        $this->addSql('ALTER TABLE club_team DROP FOREIGN KEY FK_A0286CFF61190A32');
        $this->addSql('ALTER TABLE club_team_player DROP FOREIGN KEY FK_30F0653724247D2C');
        $this->addSql('ALTER TABLE club_team_player DROP FOREIGN KEY FK_30F0653799E6F5DF');
        $this->addSql('DROP TABLE club');
        $this->addSql('DROP TABLE club_member');
        $this->addSql('DROP TABLE club_team');
        $this->addSql('DROP TABLE club_team_player');
        $this->addSql('DROP TABLE `user`');
    }
}
