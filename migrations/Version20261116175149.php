<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261116175149 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Matchs rattachés à un club, équipes de match liées à une équipe du club';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE game ADD club_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE game ADD CONSTRAINT FK_232B318C61190A32 FOREIGN KEY (club_id) REFERENCES club (id)');
        $this->addSql('CREATE INDEX IDX_232B318C61190A32 ON game (club_id)');
        $this->addSql('ALTER TABLE team ADD club_team_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE team ADD CONSTRAINT FK_C4E0A61F24247D2C FOREIGN KEY (club_team_id) REFERENCES club_team (id) ON DELETE SET NULL');
        $this->addSql('CREATE INDEX IDX_C4E0A61F24247D2C ON team (club_team_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE game DROP FOREIGN KEY FK_232B318C61190A32');
        $this->addSql('DROP INDEX IDX_232B318C61190A32 ON game');
        $this->addSql('ALTER TABLE game DROP club_id');
        $this->addSql('ALTER TABLE team DROP FOREIGN KEY FK_C4E0A61F24247D2C');
        $this->addSql('DROP INDEX IDX_C4E0A61F24247D2C ON team');
        $this->addSql('ALTER TABLE team DROP club_team_id');
    }
}
