<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Adresses des parties non devinables : identifiant public aléatoire (96 bits)
 * à la place de l'identifiant numérique séquentiel dans les URL.
 */
final class Version20261206150000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Identifiant public aléatoire des parties (game.public_id)';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform, 'Migration prévue pour MySQL / MariaDB.');

        $this->addSql('ALTER TABLE game ADD public_id VARCHAR(24) DEFAULT NULL');
        // Parties existantes : identifiant tiré en PHP (comme Game::__construct), compatible MySQL et toutes versions de MariaDB
        foreach ($this->connection->fetchFirstColumn('SELECT id FROM game') as $id) {
            $this->addSql('UPDATE game SET public_id = ? WHERE id = ?', [bin2hex(random_bytes(12)), (int) $id]);
        }
        $this->addSql('ALTER TABLE game MODIFY public_id VARCHAR(24) NOT NULL');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_232B318CB5B48B91 ON game (public_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX UNIQ_232B318CB5B48B91 ON game');
        $this->addSql('ALTER TABLE game DROP public_id');
    }
}
