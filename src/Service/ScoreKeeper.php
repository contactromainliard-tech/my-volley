<?php

namespace App\Service;

use App\Entity\Game;
use App\Entity\Manche;
use App\Entity\Player;
use App\Entity\Point;
use App\Entity\Team;
use Doctrine\ORM\EntityManagerInterface;

// Tenue du score d'un match : points, rotation, sets et fin de match (une seule écriture par action)
final class ScoreKeeper
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    // Équipe qui sert en premier (au premier set)
    public function setStartingService(Game $game, Team $team): void
    {
        $game->setServiceTeam($team);
        $game->getManches()->first()?->setStartingServiceTeam($team);
        $this->entityManager->flush();
    }

    /**
     * Ajoute un point au set en cours, puis gère service, rotation, fin de set et fin de match.
     * Les entités doivent avoir été vérifiées comme appartenant au match.
     */
    public function addPoint(Game $game, Manche $manche, Team $team, ?Player $player, ?Player $server, string $type): Point
    {
        $point = (new Point())
            ->setTeam($team)
            ->setPlayer($player)
            ->setServer($server)
            ->setType($type)
            ->setIsCancelled(false)
            ->setCreatedAt(new \DateTime())
            ->setSequenceNumber($manche->getActivePoints()->count() + 1);
        $manche->addPoint($point);
        $this->entityManager->persist($point);

        // L'équipe qui marque récupère le service : ses joueurs tournent
        if ($game->getServiceTeam() !== $team) {
            $game->setServiceTeam($team);
            $this->rotate($game, $team);
        }

        $this->recount($game, $manche);
        $this->closeSetIfWon($game, $manche);
        $this->entityManager->flush();

        return $point;
    }

    // Annule le dernier point du set en cours ; null s'il n'y a rien à annuler
    public function rollback(Game $game): ?Point
    {
        $manche = $game->getCurrentManche();
        $point = $manche?->getLastActivePoint();
        if (!$point) {
            return null;
        }

        $point->cancel();
        $this->recount($game, $manche);
        $this->entityManager->flush();

        return $point;
    }

    // Rejoue un set après la fin du match (bouton « Ajouter un set »)
    public function continueGame(Game $game): Manche
    {
        $game->setStatus(Game::STATUS_IN_PROGRESS);
        $game->setWinnerTeam(null);
        $manche = $this->openNextManche($game, $game->getManches()->last() ?: null);
        $this->entityManager->flush();

        return $manche;
    }

    public function endGame(Game $game): void
    {
        $game->setStatus(Game::STATUS_FINISHED);
        $this->entityManager->flush();
    }

    /**
     * État du match renvoyé au tableau de marque après chaque action
     *
     * @return array<string, mixed>
     */
    public function state(Game $game): array
    {
        $manche = $game->getDisplayedManche();

        return [
            'manche_id'     => $manche?->getId(),
            'manche_number' => $manche?->getNumber(),
            'score_team1'   => $manche?->getScoreTeam1() ?? 0,
            'score_team2'   => $manche?->getScoreTeam2() ?? 0,
            'sets_team1'    => $game->countSetsWon($game->getTeam1()),
            'sets_team2'    => $game->countSetsWon($game->getTeam2()),
            'service_team'  => $game->getServiceTeam()?->getId(),
            'game_status'   => $game->getStatus(),
            'winner_name'   => $game->getWinnerTeam()?->getName(),
        ];
    }

    private function rotate(Game $game, Team $team): void
    {
        foreach ($game->getGamePlayers() as $gamePlayer) {
            if ($gamePlayer->getTeam() === $team && $gamePlayer->isOnCourt() && $gamePlayer->getPosition() !== null) {
                $gamePlayer->setPosition(ScoreRules::rotate($gamePlayer->getPosition(), $team->getCourtSize()));
            }
        }
    }

    // Score du set recalculé à partir des points non annulés
    private function recount(Game $game, Manche $manche): void
    {
        $manche->setScoreTeam1($manche->countPointsFor($game->getTeam1()));
        $manche->setScoreTeam2($manche->countPointsFor($game->getTeam2()));
    }

    private function closeSetIfWon(Game $game, Manche $manche): void
    {
        $team1 = $game->getTeam1();
        $team2 = $game->getTeam2();
        $target = ScoreRules::targetPoints(
            $game->getSetsToWin(), $game->getSetPoints(), $game->getDecisiveSetPoints(),
            $game->countSetsWon($team1), $game->countSetsWon($team2),
        );

        $setWinner = ScoreRules::setWinner($manche->getScoreTeam1(), $manche->getScoreTeam2(), $target);
        if (!$setWinner) {
            return;
        }
        $manche->setWinnerTeam($setWinner === 1 ? $team1 : $team2);
        $manche->setStatus(Manche::STATUS_FINISHED);

        $matchWinner = ScoreRules::matchWinner($game->countSetsWon($team1), $game->countSetsWon($team2), $game->getSetsToWin());
        if ($matchWinner) {
            $game->setStatus(Game::STATUS_FINISHED);
            $game->setWinnerTeam($matchWinner === 1 ? $team1 : $team2);
        } else {
            $this->openNextManche($game, $manche);
        }
    }

    // Set suivant : le service de départ alterne d'un set à l'autre
    private function openNextManche(Game $game, ?Manche $previous): Manche
    {
        $starting = $previous?->getStartingServiceTeam() === $game->getTeam1() ? $game->getTeam2() : $game->getTeam1();
        $manche = Manche::start($game, $game->getManches()->count() + 1, $starting);
        $game->setServiceTeam($starting);
        $this->entityManager->persist($manche);

        return $manche;
    }
}
