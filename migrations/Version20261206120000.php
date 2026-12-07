<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Intégrité de la base : passage des tables en InnoDB (transactions, verrous par ligne)
 * et ajout des clés étrangères, absentes tant que les tables étaient en MyISAM.
 */
final class Version20261206120000 extends AbstractMigration
{
    private const TABLES = [
        'club', 'club_member', 'club_team', 'club_team_player', 'doctrine_migration_versions',
        'game', 'game_player', 'manche', 'messenger_messages', 'player', 'point', 'team', '`user`',
    ];

    private const FOREIGN_KEYS = [
        'club_member'      => [
            'FK_552B46F261190A32' => 'FOREIGN KEY (club_id) REFERENCES club (id)',
            'FK_552B46F2A76ED395' => 'FOREIGN KEY (user_id) REFERENCES `user` (id)',
            'FK_552B46F299E6F5DF' => 'FOREIGN KEY (player_id) REFERENCES player (id) ON DELETE SET NULL',
        ],
        'club_team'        => [
            'FK_A0286CFF61190A32' => 'FOREIGN KEY (club_id) REFERENCES club (id)',
        ],
        'club_team_player' => [
            'FK_30F0653724247D2C' => 'FOREIGN KEY (club_team_id) REFERENCES club_team (id) ON DELETE CASCADE',
            'FK_30F0653799E6F5DF' => 'FOREIGN KEY (player_id) REFERENCES player (id) ON DELETE CASCADE',
        ],
        'game'             => [
            'FK_232B318CC5237001' => 'FOREIGN KEY (winner_team_id) REFERENCES team (id)',
            'FK_232B318CE6E88A32' => 'FOREIGN KEY (service_team_id) REFERENCES team (id)',
            'FK_232B318C61190A32' => 'FOREIGN KEY (club_id) REFERENCES club (id)',
        ],
        'game_player'      => [
            'FK_E52CD7ADE48FD905' => 'FOREIGN KEY (game_id) REFERENCES game (id)',
            'FK_E52CD7AD99E6F5DF' => 'FOREIGN KEY (player_id) REFERENCES player (id)',
            'FK_E52CD7AD296CD8AE' => 'FOREIGN KEY (team_id) REFERENCES team (id)',
        ],
        'manche'           => [
            'FK_A06E62EBE48FD905' => 'FOREIGN KEY (game_id) REFERENCES game (id)',
            'FK_A06E62EBC5237001' => 'FOREIGN KEY (winner_team_id) REFERENCES team (id)',
            'FK_A06E62EB2DB6E466' => 'FOREIGN KEY (starting_service_team_id) REFERENCES team (id)',
        ],
        'player'           => [
            'FK_98197A6561190A32' => 'FOREIGN KEY (club_id) REFERENCES club (id)',
        ],
        'point'            => [
            'FK_B7A5F3243E37BFAB' => 'FOREIGN KEY (manche_id) REFERENCES manche (id)',
            'FK_B7A5F324296CD8AE' => 'FOREIGN KEY (team_id) REFERENCES team (id)',
            'FK_B7A5F32499E6F5DF' => 'FOREIGN KEY (player_id) REFERENCES player (id)',
            'FK_B7A5F3241844E6B7' => 'FOREIGN KEY (server_id) REFERENCES player (id)',
        ],
        'team'             => [
            'FK_C4E0A61FE48FD905' => 'FOREIGN KEY (game_id) REFERENCES game (id)',
            'FK_C4E0A61F24247D2C' => 'FOREIGN KEY (club_team_id) REFERENCES club_team (id) ON DELETE SET NULL',
        ],
    ];

    public function getDescription(): string
    {
        return 'Tables en InnoDB et clés étrangères (intégrité référentielle)';
    }

    // Les ALTER TABLE de MySQL valident implicitement toute transaction en cours
    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform, 'Migration prévue pour MySQL / MariaDB.');

        foreach (self::TABLES as $table) {
            $this->addSql("ALTER TABLE $table ENGINE = InnoDB");
        }

        // Références vers des équipes supprimées : le service sera redemandé à l'ouverture du match
        $this->addSql('UPDATE game SET service_team_id = NULL WHERE service_team_id IS NOT NULL AND service_team_id NOT IN (SELECT id FROM team)');

        // Une base déjà en InnoDB a pu créer certaines clés avec les migrations précédentes : on n'ajoute que les manquantes
        $existing = $this->existingForeignKeys();
        foreach (self::FOREIGN_KEYS as $table => $keys) {
            foreach ($keys as $name => $definition) {
                if (!in_array($name, $existing, true)) {
                    $this->addSql("ALTER TABLE $table ADD CONSTRAINT $name $definition");
                }
            }
        }
    }

    /**
     * @return list<string> noms des clés étrangères déjà présentes dans la base
     */
    private function existingForeignKeys(): array
    {
        return $this->connection->fetchFirstColumn(
            "SELECT CONSTRAINT_NAME FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND CONSTRAINT_TYPE = 'FOREIGN KEY'",
        );
    }

    public function down(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform, 'Migration prévue pour MySQL / MariaDB.');

        $existing = $this->existingForeignKeys();
        foreach (self::FOREIGN_KEYS as $table => $keys) {
            foreach (array_keys($keys) as $name) {
                if (in_array($name, $existing, true)) {
                    $this->addSql("ALTER TABLE $table DROP FOREIGN KEY $name");
                }
            }
        }
    }
}
