<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261116171947 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Format du match (joueurs sur le terrain par équipe) et règles de score réglables';
    }

    public function up(Schema $schema): void
    {
        // Les valeurs par défaut reprennent les règles de la V1 : les matchs existants ne changent pas
        $this->addSql('ALTER TABLE game ADD set_points INT DEFAULT 25 NOT NULL, ADD decisive_set_points INT DEFAULT 15 NOT NULL, ADD sets_to_win INT DEFAULT 3 NOT NULL');
        $this->addSql('ALTER TABLE team ADD court_size INT DEFAULT 6 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE game DROP set_points, DROP decisive_set_points, DROP sets_to_win');
        $this->addSql('ALTER TABLE team DROP court_size');
    }
}
