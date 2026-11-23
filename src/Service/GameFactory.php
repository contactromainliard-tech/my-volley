<?php

namespace App\Service;

use App\Entity\Club;
use App\Entity\ClubTeam;
use App\Entity\Game;
use App\Entity\GamePlayer;
use App\Entity\Manche;
use App\Entity\Player;
use App\Entity\Team;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;

// Création d'un match (rapide ou du club) : règles, équipes, joueurs et premier set
final class GameFactory
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    // Les règles viennent du formulaire (bornées pour rester jouables)
    public function createGame(Request $request, ?Club $club = null): Game
    {
        $game = new Game();
        $game->setCreatedAt(new \DateTime());
        $game->setStatus('in_progress');
        $game->setClub($club);
        $game->setSetPoints(max(1, min(99, $request->request->getInt('set_points', 25))));
        $game->setDecisiveSetPoints(max(1, min(99, $request->request->getInt('decisive_set_points', 15))));
        $game->setSetsToWin(max(1, min(5, $request->request->getInt('sets_to_win', 3))));
        $this->entityManager->persist($game);

        return $game;
    }

    // À appeler dans l'ordre : la première équipe ajoutée est l'équipe 1
    public function addTeam(Game $game, string $name, int $courtSize, ?ClubTeam $clubTeam = null): Team
    {
        $team = new Team();
        $team->setName($name);
        $team->setGame($game);
        $team->setCourtSize(max(1, min(6, $courtSize)));
        $team->setClubTeam($clubTeam);
        $this->entityManager->persist($team);
        $game->getTeams()->add($team);

        return $team;
    }

    /**
     * Les premiers joueurs (autant que de places) commencent sur le terrain, aux postes 1 à N
     *
     * @param Player[] $players
     */
    public function addPlayers(Game $game, Team $team, array $players): void
    {
        foreach (array_values($players) as $index => $player) {
            $this->entityManager->persist($player);

            $gamePlayer = new GamePlayer();
            $gamePlayer->setGame($game);
            $gamePlayer->setTeam($team);
            $gamePlayer->setPlayer($player);
            $gamePlayer->setIsOnCourt($index < $team->getCourtSize());
            $gamePlayer->setPosition($index < $team->getCourtSize() ? $index + 1 : null);
            $this->entityManager->persist($gamePlayer);
        }
    }

    /**
     * Joueurs saisis à la main (match rapide ou adversaire extérieur).
     * Les noms restent facultatifs : un joueur sans nom devient « IC » + son numéro,
     * et l'équipe est complétée jusqu'à remplir le terrain pour que chaque serveur reste identifiable
     *
     * @param string[] $names
     * @return Player[]
     */
    public function playersFromNames(array $names, int $courtSize): array
    {
        $names = array_values(array_map(fn($name) => mb_substr(trim((string) $name), 0, 255), $names));
        foreach ($names as $index => $name) {
            if ($name === '') {
                $names[$index] = 'IC' . ($index + 1);
            }
        }
        for ($index = count($names); $index < $courtSize; $index++) {
            $names[] = 'IC' . ($index + 1);
        }

        return array_map(function (string $name) {
            $player = new Player();
            $player->setName($name);

            return $player;
        }, $names);
    }

    // Crée le premier set et enregistre le tout
    public function start(Game $game): void
    {
        $manche = new Manche();
        $manche->setGame($game);
        $manche->setNumber(1);
        $manche->setScoreTeam1(0);
        $manche->setScoreTeam2(0);
        $manche->setStatus('in_progress');
        $this->entityManager->persist($manche);

        $this->entityManager->flush();
    }
}
