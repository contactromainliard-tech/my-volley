<?php

namespace App\Controller;

use App\Entity\Game;
use App\Entity\Team;
use App\Entity\Manche;
use App\Service\GameFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class GameController extends AbstractController
{

    // Page d'accueil : présentation de l'app et accès au match rapide / à l'espace club
    #[Route('/', name: 'app_home', methods: ['GET'])]
    public function home(): Response
    {
        return $this->render('home/index.html.twig');
    }

    // Match rapide : formulaire de création sans compte
    #[Route('/match/nouveau', name: 'app_game_new', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('game/index.html.twig');
    }
    #[Route('/game/create', name: 'app_game_create', methods: ['POST'])]
    public function createGame(Request $request, GameFactory $gameFactory): Response
    {
        // Match rapide : équipes et joueurs saisis à la main
        $game = $gameFactory->createGame($request);

        $team1 = $gameFactory->addTeam($game, (string) $request->request->get('team1_name'), $request->request->getInt('team1_court_size', 6));
        $team2 = $gameFactory->addTeam($game, (string) $request->request->get('team2_name'), $request->request->getInt('team2_court_size', 6));

        $gameFactory->addPlayers($game, $team1, $gameFactory->playersFromNames($request->request->all('team1_players'), $team1->getCourtSize()));
        $gameFactory->addPlayers($game, $team2, $gameFactory->playersFromNames($request->request->all('team2_players'), $team2->getCourtSize()));

        $gameFactory->start($game);

        return $this->redirectToRoute('app_game_view', ['id' => $game->getId()]);
    }

    #[Route('/game/service', name: 'app_game_service', methods: ['POST'])]
    public function setServiceTeam(Request $request, EntityManagerInterface $entityManager)
    {
        $data = json_decode($request->getContent(), true);
        $gameId = $data['game_id'] ?? null;
        $serviceTeamId = $data['service_team_id'] ?? null;

        if (!$gameId || !$serviceTeamId) {
            return new Response('Missing game_id or service_team_id', 400);
        }

        $game = $entityManager->getRepository(Game::class)->find($gameId);
        $serviceTeam = $entityManager->getRepository(Team::class)->find($serviceTeamId);

        if (!$game || !$serviceTeam) {
            return new Response('Game or Team not found', 404);
        }

        $game->setServiceTeam($serviceTeam);

        // Enregistre aussi sur la première manche
        $firstManche = $game->getManches()->first();
        if ($firstManche) {
            $firstManche->setStartingServiceTeam($serviceTeam);
            $entityManager->persist($firstManche);
        }

        $entityManager->persist($game);
        $entityManager->flush();

        return JsonResponse::fromJsonString(json_encode([
            'message' => 'Service team set successfully',
            'game_id' => $game->getId(),
            'service_team_id' => $serviceTeam->getId(),
        ]));
    }
    #[Route('/game/{gameId}/continue', name: 'app_game_continue', methods: ['POST'])]
    public function continueGame(int $gameId, EntityManagerInterface $entityManager): Response
    {
        $game = $entityManager->getRepository(Game::class)->find($gameId);

        if (!$game) {
            return new Response('Game not found', 404);
        }

        $game->setStatus('in_progress');
        $game->setWinnerTeam(null);
        $entityManager->persist($game);

        // Créer un nouveau set
        $manche = new Manche();
        $manche->setGame($game);
        $manche->setNumber($game->getManches()->count() + 1);
        $manche->setScoreTeam1(0);
        $manche->setScoreTeam2(0);
        $manche->setStatus('in_progress');
        $entityManager->persist($manche);

        $entityManager->flush();

        return JsonResponse::fromJsonString(json_encode([
            'message' => 'New set created successfully',
            'game_id' => $game->getId(),
            'manche_id' => $manche->getId(),
            'manche_number' => $manche->getNumber(),
            'service_team' => $game->getServiceTeam()?->getId(),
            'game_status' => $game->getStatus(),
            'winner_name' => $game->getWinnerTeam()?->getName(),
        ]));

    }
    #[Route('/game/{id}', name: 'app_game_view', methods: ['GET'])]
    public function game(Game $game): Response
    {
        $teams = $game->getTeams();
        $team1 = $teams->first() ?? null;
        $team2 = $teams->last() ?? null;
        $setsTeam1 = 0;
        $setsTeam2 = 0;
        
        foreach ($game->getManches() as $manche) {
            if ($manche->getWinnerTeam() === $team1) $setsTeam1++;
            if ($manche->getWinnerTeam() === $team2) $setsTeam2++;
        }

        $currentManche = null;
        foreach ($game->getManches() as $manche) {
            if ($manche->getStatus() === 'in_progress') {
                $currentManche = $manche;
                break;
            }
        }
        // Match terminé : plus de set en cours, on affiche le dernier set joué
        $currentManche ??= $game->getManches()->last() ?: null;

       return $this->render('game/view.html.twig', [
        'game'          => $game,
        'team1'         => $team1,
        'team2'         => $team2,
        'currentManche' => $currentManche,
        'setsTeam1'     => $setsTeam1,
        'setsTeam2'     => $setsTeam2,
        'serviceTeam'   => $game->getServiceTeam(),
    ]);
    }
    #[Route('/game/{gameId}/end', name: 'app_game_end', methods: ['POST'])]
public function endGame(int $gameId, EntityManagerInterface $entityManager): JsonResponse
{
    $game = $entityManager->getRepository(Game::class)->find($gameId);

    if (!$game) {
        return new JsonResponse(['error' => 'Game not found'], 404);
    }

    $game->setStatus('finished');
    $entityManager->persist($game);
    $entityManager->flush();

    $teams = $game->getTeams();
    $team1 = $teams->first();
    $team2 = $teams->last();

    $setsTeam1 = $game->getManches()->filter(fn($m) => $m->getWinnerTeam() === $team1)->count();
    $setsTeam2 = $game->getManches()->filter(fn($m) => $m->getWinnerTeam() === $team2)->count();

    return new JsonResponse([
        'message'    => 'Game ended',
        'sets_team1' => $setsTeam1,
        'sets_team2' => $setsTeam2,
        'winner_name' => $game->getWinnerTeam()?->getName(),
    ]);
}
}
