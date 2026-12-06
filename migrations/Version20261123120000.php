<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261123120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Rôles admin / coach / joueur, code d\'invitation joueur, lien compte-fiche joueur, nom de club unique';
    }

    public function up(Schema $schema): void
    {
        // Code joueur pour les clubs existants (le code actuel devient le code coach)
        $this->addSql('ALTER TABLE club ADD player_invite_code VARCHAR(12) DEFAULT NULL');
        $this->addSql("UPDATE club SET player_invite_code = UPPER(LEFT(MD5(CONCAT(id, RAND(), NOW())), 8))");
        $this->addSql('ALTER TABLE club MODIFY player_invite_code VARCHAR(12) NOT NULL');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_CLUB_PLAYER_INVITE_CODE ON club (player_invite_code)');
        // Nom limité à 150 caractères : un index unique MyISAM est limité à 1000 octets (255 car. utf8mb4 = 1020)
        $this->addSql('ALTER TABLE club MODIFY name VARCHAR(150) NOT NULL');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_CLUB_NAME ON club (name)');

        // Compte joueur relié à sa fiche
        $this->addSql('ALTER TABLE club_member ADD player_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE club_member ADD CONSTRAINT FK_552B46F299E6F5DF FOREIGN KEY (player_id) REFERENCES player (id) ON DELETE SET NULL');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_CLUB_MEMBER_PLAYER ON club_member (player_id)');

        // Les anciens « membres » avaient les droits d'un coach
        $this->addSql("UPDATE club_member SET role = 'coach' WHERE role = 'member'");
    }

    public function down(Schema $schema): void
    {
        $this->addSql("UPDATE club_member SET role = 'member' WHERE role IN ('coach', 'player')");
        $this->addSql('ALTER TABLE club_member DROP FOREIGN KEY FK_552B46F299E6F5DF');
        $this->addSql('DROP INDEX UNIQ_CLUB_MEMBER_PLAYER ON club_member');
        $this->addSql('ALTER TABLE club_member DROP player_id');
        $this->addSql('DROP INDEX UNIQ_CLUB_NAME ON club');
        $this->addSql('ALTER TABLE club MODIFY name VARCHAR(255) NOT NULL');
        $this->addSql('DROP INDEX UNIQ_CLUB_PLAYER_INVITE_CODE ON club');
        $this->addSql('ALTER TABLE club DROP player_invite_code');
    }
}
