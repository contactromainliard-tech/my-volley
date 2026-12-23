<?php

namespace App\Controller\Club;

use App\Entity\Club;
use App\Entity\ClubTeam;
use App\Entity\Player;
use App\Service\GameFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

// Matchs du club : création à partir des équipes du club et historique
final class ClubMatchController extends AbstractClubController
{
    #[Route('/club/match/new', name: 'app_club_match_new', methods: ['GET'])]
    public function new(): Response
    {
        $club = $this->requireCoach()->getClub();

        // Le match interne n'a besoin que de joueurs ; le match contre une équipe, d'une équipe du club
        if ($club->getPlayers()->isEmpty() && $club->getTeams()->isEmpty()) {
            $this->addFlash('error', 'Ajoute d\'abord des joueurs ou une équipe dans ton club.');

            return $this->redirectToRoute('app_club');
        }

        // Effectif de chaque équipe, pour cocher automatiquement les joueurs dans le formulaire
        $rosters = [];
        foreach ($club->getTeams() as $team) {
            $rosters[$team->getId()] = $team->getPlayers()->map(fn(Player $p) => $p->getId())->getValues();
        }

        return $this->render('club/match_new.html.twig', [
            'club'    => $club,
            'rosters' => $rosters,
        ]);
    }

    #[Route('/club/match/new', name: 'app_club_match_create', methods: ['POST'])]
    public function create(Request $request, EntityManagerInterface $entityManager, GameFactory $gameFactory): Response
    {
        $this->requireCsrf($request);
        $club = $this->requireCoach()->getClub();

        if ($request->request->get('match_mode') === 'internal') {
            return $this->createInternal($request, $club, $gameFactory);
        }

        $ourTeam = $this->findTeam($entityManager, $club, $request->request->getInt('team_id'));
        $ourPlayers = $this->findPlayers($club, $request->request->all('player_ids'));

        $opponentIsClub = $request->request->get('opponent_mode') === 'club';
        if ($opponentIsClub) {
            $opponentTeam = $this->findTeam($entityManager, $club, $request->request->getInt('opponent_team_id'));
            $opponentPlayers = $this->findPlayers($club, $request->request->all('opponent_player_ids'));
            $opponentName = $opponentTeam->getName();

            // Un joueur ne peut pas jouer des deux côtés
            if ($opponentTeam === $ourTeam || array_intersect(array_keys($ourPlayers), array_keys($opponentPlayers))) {
                $this->addFlash('error', 'Les deux équipes doivent être différentes et ne pas partager de joueur.');

                return $this->redirectToRoute('app_club_match_new');
            }
        } else {
            $opponentTeam = null;
            $opponentName = $this->cleanName($request, 'opponent_name');
            if (!$opponentName) {
                $this->addFlash('error', "Le nom de l'équipe adverse est obligatoire.");

                return $this->redirectToRoute('app_club_match_new');
            }
            $names = array_filter(array_map('trim', $request->request->all('opponent_players')), fn($n) => $n !== '' && mb_strlen($n) <= 255);
            // Complétée par des joueurs « IC » si l'adversaire n'est pas entièrement renseigné
            $opponentPlayers = $gameFactory->playersFromNames(array_values($names), max(1, min(6, $request->request->getInt('team2_court_size', 6))));
        }

        $game = $gameFactory->createGame($request, $club);
        $team1 = $gameFactory->addTeam($game, $ourTeam->getName(), $request->request->getInt('team1_court_size', 6), $ourTeam);
        $team2 = $gameFactory->addTeam($game, $opponentName, $request->request->getInt('team2_court_size', 6), $opponentTeam);
        $gameFactory->addPlayers($game, $team1, $ourPlayers);
        $gameFactory->addPlayers($game, $team2, $opponentPlayers);
        $gameFactory->start($game);

        return $this->redirectToRoute('app_game_view', ['publicId' => $game->getPublicId()]);
    }

    // Match interne : les joueurs présents du club sont répartis en deux équipes le jour même
    private function createInternal(Request $request, Club $club, GameFactory $gameFactory): Response
    {
        // side[id joueur] = 'a' | 'b' | '' (absent)
        $sides = $request->request->all('side');
        $idsBySide = ['a' => [], 'b' => []];
        foreach ($sides as $playerId => $side) {
            if (isset($idsBySide[$side])) {
                $idsBySide[$side][] = $playerId;
            }
        }
        $playersA = array_values($this->findPlayers($club, $idsBySide['a']));
        $playersB = array_values($this->findPlayers($club, $idsBySide['b']));

        // Extérieurs : guests[i] = {name, side}, joueurs saisis à la main et non rattachés au club
        foreach ($request->request->all('guests') as $guest) {
            $name = is_array($guest) ? trim((string) ($guest['name'] ?? '')) : '';
            $side = is_array($guest) ? ($guest['side'] ?? '') : '';
            if ($name === '' || mb_strlen($name) > 255 || !in_array($side, ['a', 'b'], true)) {
                continue;
            }
            $player = (new Player())->setName($name);
            if ($side === 'a') {
                $playersA[] = $player;
            } else {
                $playersB[] = $player;
            }
        }

        if (!$playersA || !$playersB) {
            $this->addFlash('error', 'Place au moins un joueur dans chaque équipe.');

            return $this->redirectToRoute('app_club_match_new');
        }

        $game = $gameFactory->createGame($request, $club);
        $teamA = $gameFactory->addTeam($game, $this->cleanName($request, 'team_a_name') ?? 'Équipe A', $request->request->getInt('team1_court_size', 6));
        $teamB = $gameFactory->addTeam($game, $this->cleanName($request, 'team_b_name') ?? 'Équipe B', $request->request->getInt('team2_court_size', 6));
        $gameFactory->addPlayers($game, $teamA, $playersA);
        $gameFactory->addPlayers($game, $teamB, $playersB);
        $gameFactory->start($game);

        return $this->redirectToRoute('app_game_view', ['publicId' => $game->getPublicId()]);
    }

    #[Route('/club/matches', name: 'app_club_matches', methods: ['GET'])]
    public function history(): Response
    {
        $club = $this->requireMembership()->getClub();

        return $this->render('club/matches.html.twig', [
            'club' => $club,
        ]);
    }

    private function findTeam(EntityManagerInterface $entityManager, Club $club, int $id): ClubTeam
    {
        return $this->requireInClub($entityManager->getRepository(ClubTeam::class)->find($id), $club);
    }

    /**
     * Joueurs du club choisis dans le formulaire, indexés par id, dans l'ordre alphabétique du club
     *
     * @return array<int, Player>
     */
    private function findPlayers(Club $club, array $ids): array
    {
        $ids = array_map('intval', $ids);
        $players = [];
        foreach ($club->getPlayers() as $player) {
            if (in_array($player->getId(), $ids, true)) {
                $players[$player->getId()] = $player;
            }
        }

        return $players;
    }
}
