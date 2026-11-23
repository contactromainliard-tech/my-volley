<?php

namespace App\Service;

use App\Entity\Club;
use App\Entity\ClubTeam;
use App\Entity\GamePlayer;
use App\Entity\Player;
use App\Entity\Point;
use App\Entity\Team;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;

// Statistiques cumulées sur tous les matchs d'un club (points non annulés uniquement)
final class ClubStats
{
    public const SCORING_TYPES = ['ace', 'attack', 'block'];
    public const FAULT_TYPES   = ['fault', 'fault_service', 'fault_attack'];

    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    /**
     * Bilan de chaque équipe du club : matchs, victoires, sets et points
     *
     * @return array<int, array<string, int>> indexé par id de ClubTeam
     */
    public function teamRecords(Club $club): array
    {
        $records = [];
        foreach ($club->getTeams() as $clubTeam) {
            $records[$clubTeam->getId()] = [
                'played' => 0, 'finished' => 0, 'wins' => 0, 'losses' => 0,
                'sets_won' => 0, 'sets_lost' => 0, 'points_for' => 0, 'points_against' => 0,
            ];
        }

        $games = $this->teamQuery($club)
            ->select('IDENTITY(t.clubTeam) AS ct, COUNT(t.id) AS played')
            ->addSelect("SUM(CASE WHEN g.status = 'finished' THEN 1 ELSE 0 END) AS finished")
            ->addSelect('SUM(CASE WHEN IDENTITY(g.winnerTeam) = t.id THEN 1 ELSE 0 END) AS wins')
            ->addSelect('SUM(CASE WHEN g.winnerTeam IS NOT NULL AND IDENTITY(g.winnerTeam) <> t.id THEN 1 ELSE 0 END) AS losses')
            ->getQuery()->getArrayResult();

        $sets = $this->teamQuery($club)
            ->join('g.manches', 'm')
            ->select('IDENTITY(t.clubTeam) AS ct')
            ->addSelect('SUM(CASE WHEN IDENTITY(m.winnerTeam) = t.id THEN 1 ELSE 0 END) AS sets_won')
            ->addSelect('SUM(CASE WHEN m.winnerTeam IS NOT NULL AND IDENTITY(m.winnerTeam) <> t.id THEN 1 ELSE 0 END) AS sets_lost')
            ->getQuery()->getArrayResult();

        $points = $this->teamQuery($club)
            ->join('g.manches', 'm')
            ->join('m.points', 'pt')
            ->andWhere('pt.is_cancelled = false')
            ->select('IDENTITY(t.clubTeam) AS ct')
            ->addSelect('SUM(CASE WHEN IDENTITY(pt.team) = t.id THEN 1 ELSE 0 END) AS points_for')
            ->addSelect('SUM(CASE WHEN IDENTITY(pt.team) <> t.id THEN 1 ELSE 0 END) AS points_against')
            ->getQuery()->getArrayResult();

        foreach ([$games, $sets, $points] as $rows) {
            foreach ($rows as $row) {
                if (!isset($records[$row['ct']])) {
                    continue;
                }
                foreach ($row as $key => $value) {
                    if ($key !== 'ct') {
                        $records[$row['ct']][$key] = (int) $value;
                    }
                }
            }
        }

        return $records;
    }

    /**
     * Statistiques de chaque joueur du club, éventuellement limitées aux matchs d'une équipe
     *
     * @return list<array<string, mixed>> trié par points marqués
     */
    public function playerTotals(Club $club, ?ClubTeam $clubTeam = null): array
    {
        $stats = [];
        foreach ($club->getPlayers() as $player) {
            $stats[$player->getId()] = $this->emptyLine($player);
        }

        // Matchs joués et victoires
        $qb = $this->entityManager->createQueryBuilder()
            ->from(GamePlayer::class, 'gp')
            ->join('gp.game', 'g')
            ->join('gp.team', 't')
            ->select('IDENTITY(gp.player) AS pid, COUNT(DISTINCT g.id) AS played')
            ->addSelect('SUM(CASE WHEN IDENTITY(g.winnerTeam) = t.id THEN 1 ELSE 0 END) AS wins')
            ->where('g.club = :club')
            ->groupBy('gp.player')
            ->setParameter('club', $club);
        $this->filterTeam($qb, $clubTeam);
        foreach ($qb->getQuery()->getArrayResult() as $row) {
            $this->merge($stats, $row['pid'], ['played' => $row['played'], 'wins' => $row['wins']]);
        }

        // Points marqués et fautes, par type
        $qb = $this->pointQuery($club, 'pt.player')
            ->select('IDENTITY(pt.player) AS pid, pt.type AS type, COUNT(pt.id) AS n')
            ->groupBy('pt.player, pt.type');
        $this->filterTeam($qb, $clubTeam);
        foreach ($qb->getQuery()->getArrayResult() as $row) {
            $this->merge($stats, $row['pid'], [$row['type'] => $row['n']]);
        }

        // Service : points joués au service et points gagnés sur son service
        $qb = $this->pointQuery($club, 'pt.server')
            ->select('IDENTITY(pt.server) AS pid, COUNT(pt.id) AS served')
            ->addSelect('SUM(CASE WHEN IDENTITY(pt.team) = t.id THEN 1 ELSE 0 END) AS serve_won')
            ->groupBy('pt.server');
        $this->filterTeam($qb, $clubTeam);
        foreach ($qb->getQuery()->getArrayResult() as $row) {
            $this->merge($stats, $row['pid'], ['served' => $row['served'], 'serve_won' => $row['serve_won']]);
        }

        $lines = array_map([$this, 'withTotals'], array_values($stats));

        // Avec un filtre d'équipe : seulement les joueurs de l'effectif ou ayant joué pour elle
        if ($clubTeam) {
            $lines = array_values(array_filter($lines, fn($l) => $l['played'] > 0 || $clubTeam->getPlayers()->contains($l['player'])));
        }

        usort($lines, fn($a, $b) => [$b['points'], $b['played']] <=> [$a['points'], $a['played']]);

        return $lines;
    }

    /**
     * Détail match par match d'un joueur du club (plus récent en premier)
     *
     * @return list<array<string, mixed>>
     */
    public function playerMatches(Player $player): array
    {
        $byGame = [];
        $rows = $this->entityManager->createQueryBuilder()
            ->from(Point::class, 'pt')
            ->join('pt.manche', 'm')
            ->select('IDENTITY(m.game) AS gid, pt.type AS type, COUNT(pt.id) AS n')
            ->where('pt.player = :player AND pt.is_cancelled = false')
            ->groupBy('m.game, pt.type')
            ->setParameter('player', $player)
            ->getQuery()->getArrayResult();
        foreach ($rows as $row) {
            $byGame[$row['gid']][$row['type']] = (int) $row['n'];
        }

        // Points gagnés par chacune des équipes du joueur dans ses matchs
        $teamPoints = [];
        $teams = $player->getGamePlayers()->map(fn(GamePlayer $gp) => $gp->getTeam())->getValues();
        if ($teams) {
            $rows = $this->entityManager->createQueryBuilder()
                ->from(Point::class, 'pt')
                ->select('IDENTITY(pt.team) AS tid, COUNT(pt.id) AS n')
                ->where('pt.team IN (:teams) AND pt.is_cancelled = false')
                ->groupBy('pt.team')
                ->setParameter('teams', $teams)
                ->getQuery()->getArrayResult();
            foreach ($rows as $row) {
                $teamPoints[$row['tid']] = (int) $row['n'];
            }
        }

        $matches = [];
        foreach ($player->getGamePlayers() as $gamePlayer) {
            $game = $gamePlayer->getGame();
            if ($game->getClub() !== $player->getClub()) {
                continue;
            }
            $team = $gamePlayer->getTeam();
            $opponent = $game->getTeams()->filter(fn(Team $t) => $t !== $team)->first() ?: null;

            $line = $this->withTotals(array_merge($this->emptyLine($player), $byGame[$game->getId()] ?? []));
            $line['game'] = $game;
            $line['team'] = $team;
            $line['opponent'] = $opponent;
            $line['won'] = $game->getWinnerTeam() ? $game->getWinnerTeam() === $team : null;
            $line['team_points'] = $teamPoints[$team->getId()] ?? 0;
            $line['team_share'] = self::percent($line['points'], $line['team_points']);
            $matches[] = $line;
        }

        usort($matches, fn($a, $b) => $b['game']->getCreatedAt() <=> $a['game']->getCreatedAt());

        return $matches;
    }

    // Équipes de match qui représentent une équipe du club
    private function teamQuery(Club $club): QueryBuilder
    {
        return $this->entityManager->createQueryBuilder()
            ->from(Team::class, 't')
            ->join('t.game', 'g')
            ->where('g.club = :club AND t.clubTeam IS NOT NULL')
            ->groupBy('t.clubTeam')
            ->setParameter('club', $club);
    }

    // Points d'un club, avec l'équipe (t) dans laquelle jouait le joueur visé ($playerField)
    private function pointQuery(Club $club, string $playerField): QueryBuilder
    {
        return $this->entityManager->createQueryBuilder()
            ->from(Point::class, 'pt')
            ->join('pt.manche', 'm')
            ->join('m.game', 'g')
            ->join(GamePlayer::class, 'gp', 'WITH', "gp.player = $playerField AND gp.game = g")
            ->join('gp.team', 't')
            ->where('g.club = :club AND pt.is_cancelled = false')
            ->setParameter('club', $club);
    }

    private function filterTeam(QueryBuilder $qb, ?ClubTeam $clubTeam): void
    {
        if ($clubTeam) {
            $qb->andWhere('t.clubTeam = :clubTeam')->setParameter('clubTeam', $clubTeam);
        }
    }

    private function emptyLine(Player $player): array
    {
        return array_merge(
            ['player' => $player, 'played' => 0, 'wins' => 0, 'served' => 0, 'serve_won' => 0],
            array_fill_keys([...self::SCORING_TYPES, ...self::FAULT_TYPES], 0),
        );
    }

    private function merge(array &$stats, int|string $playerId, array $values): void
    {
        if (!isset($stats[$playerId])) {
            return; // joueur hors du club (adversaire extérieur)
        }
        foreach ($values as $key => $value) {
            $stats[$playerId][$key] = (int) $value;
        }
    }

    private function withTotals(array $line): array
    {
        $line['points'] = array_sum(array_map(fn($t) => $line[$t], self::SCORING_TYPES));
        $line['faults'] = array_sum(array_map(fn($t) => $line[$t], self::FAULT_TYPES));
        $line['balance'] = $line['points'] - $line['faults'];
        $line['serve_rate'] = self::percent($line['serve_won'], $line['served']);
        // Part des actions décisives du joueur qui ont rapporté un point plutôt qu'une faute
        $line['efficiency'] = self::percent($line['points'], $line['points'] + $line['faults']);

        return $line;
    }

    // Pourcentage arrondi, ou null quand il n'y a rien à mesurer
    public static function percent(int $part, int $whole): ?int
    {
        return $whole > 0 ? (int) round(100 * $part / $whole) : null;
    }
}
