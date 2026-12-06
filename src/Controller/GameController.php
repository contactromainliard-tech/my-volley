<?php

namespace App\Controller;

use App\Service\GameFactory;
use App\Service\ScoreKeeper;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

// Pages publiques (accueil, match rapide) et cycle de vie d'un match
final class GameController extends AbstractGameController
{
    // Page d'accueil : présentation de l'app et accès au match rapide / à l'espace club
    #[Route('/', name: 'app_home', methods: ['GET'])]
    public function home(): Response
    {
        return $this->render('home/index.html.twig');
    }

    // Match rapide : formulaire de création sans compte
    #[Route('/match/nouveau', name: 'app_game_new', methods: ['GET'])]
    public function new(): Response
    {
        return $this->render('game/index.html.twig');
    }

    #[Route('/game/create', name: 'app_game_create', methods: ['POST'])]
    public function create(Request $request, GameFactory $gameFactory): Response
    {
        if (!$this->isCsrfTokenValid('game_create', $request->request->get('_token'))) {
            $this->addFlash('error', 'Le formulaire a expiré, merci de réessayer.');

            return $this->redirectToRoute('app_game_new');
        }

        // Match rapide : équipes et joueurs saisis à la main
        $game = $gameFactory->createGame($request);
        foreach ([1, 2] as $n) {
            $team = $gameFactory->addTeam($game, $this->teamName($request, $n), $request->request->getInt("team{$n}_court_size", 6));
            $gameFactory->addPlayers($game, $team, $gameFactory->playersFromNames($request->request->all("team{$n}_players"), $team->getCourtSize()));
        }
        $gameFactory->start($game);

        return $this->redirectToRoute('app_game_view', ['id' => $game->getId()]);
    }

    #[Route('/game/{id}', name: 'app_game_view', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function view(int $id): Response
    {
        $game = $this->findGame($id);

        return $this->render('game/view.html.twig', [
            'game'          => $game,
            'team1'         => $game->getTeam1(),
            'team2'         => $game->getTeam2(),
            'currentManche' => $game->getDisplayedManche(),
            'setsTeam1'     => $game->countSetsWon($game->getTeam1()),
            'setsTeam2'     => $game->countSetsWon($game->getTeam2()),
        ]);
    }

    // Équipe qui sert en premier (le match est désigné dans le corps : voir GameAccessSubscriber)
    #[Route('/game/service', name: 'app_game_service', methods: ['POST'])]
    public function setService(Request $request, ScoreKeeper $scoreKeeper): JsonResponse
    {
        $data = $this->jsonBody($request);
        $game = $this->findGame((int) ($data['game_id'] ?? 0));
        $team = $this->requireTeam($game, $data['service_team_id'] ?? null);

        $scoreKeeper->setStartingService($game, $team);

        return new JsonResponse(['game_id' => $game->getId(), 'service_team_id' => $team->getId()]);
    }

    #[Route('/game/{gameId}/continue', name: 'app_game_continue', methods: ['POST'])]
    public function continue(int $gameId, Request $request, ScoreKeeper $scoreKeeper): JsonResponse
    {
        $this->jsonBody($request);
        $game = $this->findGame($gameId);
        if (!$game->isFinished()) {
            return new JsonResponse(['error' => 'Le match est encore en cours'], 409);
        }

        $scoreKeeper->continueGame($game);

        return new JsonResponse($scoreKeeper->state($game));
    }

    #[Route('/game/{gameId}/end', name: 'app_game_end', methods: ['POST'])]
    public function end(int $gameId, Request $request, ScoreKeeper $scoreKeeper): JsonResponse
    {
        $this->jsonBody($request);
        $game = $this->findGame($gameId);
        $scoreKeeper->endGame($game);

        return new JsonResponse($scoreKeeper->state($game));
    }

    // Nom saisi, ou « Équipe N » s'il est vide ; 255 caractères au plus
    private function teamName(Request $request, int $n): string
    {
        $name = mb_substr(trim((string) $request->request->get("team{$n}_name", '')), 0, 255);

        return $name !== '' ? $name : "Équipe $n";
    }
}
