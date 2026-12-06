<?php

namespace App\Service;

use App\Entity\Game;
use App\Entity\Point;
use Doctrine\ORM\EntityManagerInterface;

// Statistiques d'un match, par équipe et par joueur (points non annulés de ce match uniquement)
final class GameStats
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    /**
     * @return list<array{team_name: string, players: list<array<string, mixed>>, faults: int, faults_service: int, faults_attack: int}>
     */
    public function forGame(Game $game): array
    {
        // Une seule requête : nombre de points par joueur et par type, dans ce match
        $counts = [];
        $rows = $this->entityManager->createQueryBuilder()
            ->from(Point::class, 'pt')
            ->join('pt.manche', 'm')
            ->select('IDENTITY(pt.player) AS pid, pt.type AS type, COUNT(pt.id) AS n')
            ->where('m.game = :game AND pt.is_cancelled = false AND pt.player IS NOT NULL')
            ->groupBy('pt.player, pt.type')
            ->setParameter('game', $game)
            ->getQuery()->getArrayResult();
        foreach ($rows as $row) {
            $counts[(int) $row['pid']][$row['type']] = (int) $row['n'];
        }

        $result = [];
        foreach ([$game->getTeam1(), $game->getTeam2()] as $team) {
            if (!$team) {
                continue;
            }
            $teamData = ['team_name' => $team->getName(), 'players' => [], 'faults' => 0, 'faults_service' => 0, 'faults_attack' => 0];

            foreach ($game->getGamePlayers() as $gamePlayer) {
                if ($gamePlayer->getTeam() !== $team) {
                    continue;
                }
                $player = $gamePlayer->getPlayer();
                $line = ['name' => $player->getName()];
                foreach (Point::TYPES as $type) {
                    $line[$type] = $counts[$player->getId()][$type] ?? 0;
                }
                $line['total'] = array_sum(array_map(fn($t) => $line[$t], Point::SCORING_TYPES));
                $totalFaults = array_sum(array_map(fn($t) => $line[$t], Point::FAULT_TYPES));

                if ($line['total'] > 0 || $totalFaults > 0) {
                    $teamData['players'][] = $line;
                }
                $teamData['faults']         += $line['fault'];
                $teamData['faults_service'] += $line['fault_service'];
                $teamData['faults_attack']  += $line['fault_attack'];
            }

            $result[] = $teamData;
        }

        return $result;
    }
}
