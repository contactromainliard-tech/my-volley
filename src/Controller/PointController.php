<?php

namespace App\Controller;

use App\Entity\Point;
use App\Service\GameStats;
use App\Service\ScoreKeeper;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

// Saisie des points pendant le match, annulation et statistiques
final class PointController extends AbstractGameController
{
    #[Route('/game/{publicId}/add-point', name: 'app_add_point', methods: ['POST'])]
    public function add(string $publicId, Request $request, ScoreKeeper $scoreKeeper): JsonResponse
    {
        $data = $this->jsonBody($request);
        $game = $this->findGame($publicId);

        // Tout ce qui est reçu doit appartenir à ce match, et le set doit être celui en cours
        $manche = $this->requireManche($game, $data['manche_id'] ?? null);
        if ($game->isFinished() || $manche !== $game->getCurrentManche()) {
            return new JsonResponse(['error' => 'Ce set est terminé'], 409);
        }
        $team = $this->requireTeam($game, $data['team_id'] ?? null);
        $type = $data['type'] ?? null;
        if (!is_string($type) || !in_array($type, Point::TYPES, true)) {
            return new JsonResponse(['error' => 'Type de point invalide'], 400);
        }

        // Point gagnant : joueur de l'équipe qui marque ; faute : joueur adverse
        $playerTeam = Point::isFaultType($type) ? ($team === $game->getTeam1() ? $game->getTeam2() : $game->getTeam1()) : $team;
        $player = $this->optionalPlayer($game, $data['player_id'] ?? null, $playerTeam);
        $server = $this->optionalPlayer($game, $data['server_id'] ?? null);

        $point = $scoreKeeper->addPoint($game, $manche, $team, $player, $server, $type);

        return new JsonResponse(['point_id' => $point->getId()] + $scoreKeeper->state($game));
    }

    #[Route('/game/{publicId}/rollback', name: 'app_rollback', methods: ['POST'])]
    public function rollback(string $publicId, Request $request, ScoreKeeper $scoreKeeper): JsonResponse
    {
        $this->jsonBody($request);
        $game = $this->findGame($publicId);

        $point = $scoreKeeper->rollback($game);
        if (!$point) {
            return new JsonResponse(['error' => 'Aucun point à annuler'], 404);
        }

        return new JsonResponse(['point_id' => $point->getId()] + $scoreKeeper->state($game));
    }

    #[Route('/game/{publicId}/stats', name: 'app_stats', methods: ['GET'])]
    public function stats(string $publicId, GameStats $gameStats): JsonResponse
    {
        return new JsonResponse($gameStats->forGame($this->findGame($publicId)));
    }
}
