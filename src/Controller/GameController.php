<?php

namespace App\Controller;

use App\Entity\Game;
use App\Entity\User;
use App\EventSubscriber\SecurityHeadersSubscriber;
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

        return $this->redirectToRoute('app_game_view', ['publicId' => $game->getPublicId()]);
    }

    #[Route('/game/{publicId}', name: 'app_game_view', methods: ['GET'])]
    public function view(string $publicId): Response
    {
        $game = $this->findGame($publicId);
        $readOnly = $this->isReadOnly($game);

        $response = $this->render('game/view.html.twig', [
            'game'          => $game,
            'team1'         => $game->getTeam1(),
            'team2'         => $game->getTeam2(),
            'currentManche' => $game->getDisplayedManche(),
            'setsTeam1'     => $game->countSetsWon($game->getTeam1()),
            'setsTeam2'     => $game->countSetsWon($game->getTeam2()),
            'readOnly'      => $readOnly,
            'scoreboard'    => $this->scoreboardData($game, $readOnly),
        ]);

        // Aucun script inline sur cette page (tout est dans public/js/scoreboard.js) : politique stricte
        $response->headers->set('Content-Security-Policy', str_replace(
            "script-src 'self' 'unsafe-inline'", "script-src 'self'", SecurityHeadersSubscriber::CONTENT_SECURITY_POLICY,
        ));

        return $response;
    }

    // Équipe qui sert en premier
    #[Route('/game/{publicId}/service', name: 'app_game_service', methods: ['POST'])]
    public function setService(string $publicId, Request $request, ScoreKeeper $scoreKeeper): JsonResponse
    {
        $data = $this->jsonBody($request);
        $game = $this->findGame($publicId);
        $team = $this->requireTeam($game, $data['service_team_id'] ?? null);

        $scoreKeeper->setStartingService($game, $team);

        return new JsonResponse(['service_team_id' => $team->getId()]);
    }

    #[Route('/game/{publicId}/continue', name: 'app_game_continue', methods: ['POST'])]
    public function continue(string $publicId, Request $request, ScoreKeeper $scoreKeeper): JsonResponse
    {
        $this->jsonBody($request);
        $game = $this->findGame($publicId);
        if (!$game->isFinished()) {
            return new JsonResponse(['error' => 'Le match est encore en cours'], 409);
        }

        $scoreKeeper->continueGame($game);

        return new JsonResponse($scoreKeeper->state($game));
    }

    #[Route('/game/{publicId}/end', name: 'app_game_end', methods: ['POST'])]
    public function end(string $publicId, Request $request, ScoreKeeper $scoreKeeper): JsonResponse
    {
        $this->jsonBody($request);
        $game = $this->findGame($publicId);
        $scoreKeeper->endGame($game);

        return new JsonResponse($scoreKeeper->state($game));
    }

    // Compte joueur du club de ce match : consultation seule (la saisie est aussi refusée côté serveur)
    private function isReadOnly(Game $game): bool
    {
        $user = $this->getUser();
        if (!$game->getClub() || !$user instanceof User) {
            return false;
        }
        $membership = $user->getMemberships()->filter(fn($m) => $m->getClub() === $game->getClub())->first() ?: null;

        return $membership !== null && !$membership->canManage();
    }

    /**
     * État initial du tableau de marque, transmis en JSON au script public/js/scoreboard.js
     *
     * @return array<string, mixed>
     */
    private function scoreboardData(Game $game, bool $readOnly): array
    {
        $manche = $game->getDisplayedManche();
        $teams = [1 => $game->getTeam1(), 2 => $game->getTeam2()];

        $data = [
            'publicId'     => $game->getPublicId(),
            'mancheId'     => $manche?->getId(),
            'readOnly'     => $readOnly,
            'serviceTeam'  => $game->getServiceTeam()?->getId(),
            'teams'        => [],
            'players'      => [1 => [], 2 => []],
            'finished'     => null,
            // Composition à faire au chargement : nouveau set (après le 1er) ou match du club, avant le premier point
            'lineupOnLoad' => !$readOnly && !$game->isFinished() && $manche !== null
                && ($manche->getNumber() > 1 || $game->getClub() !== null) && $manche->getActivePoints()->isEmpty(),
        ];
        foreach ($teams as $n => $team) {
            $data['teams'][$n] = ['id' => $team->getId(), 'name' => $team->getName(), 'courtSize' => $team->getCourtSize()];
        }
        foreach ($game->getGamePlayers() as $gamePlayer) {
            $n = array_search($gamePlayer->getTeam(), $teams, true);
            $data['players'][$n][] = [
                'id'       => $gamePlayer->getPlayer()->getId(),
                'name'     => $gamePlayer->getPlayer()->getName(),
                'onCourt'  => (bool) $gamePlayer->isOnCourt(),
                'position' => $gamePlayer->getPosition(),
            ];
        }
        if ($game->isFinished()) {
            $data['finished'] = [
                'winner' => $game->getWinnerTeam()?->getName() ?? '-',
                'sets'   => [$game->countSetsWon($teams[1]), $game->countSetsWon($teams[2])],
            ];
        }

        return $data;
    }

    // Nom saisi, ou « Équipe N » s'il est vide ; 255 caractères au plus
    private function teamName(Request $request, int $n): string
    {
        $name = mb_substr(trim((string) $request->request->get("team{$n}_name", '')), 0, 255);

        return $name !== '' ? $name : "Équipe $n";
    }
}
