<?php

namespace App\Controller;

use App\Entity\Game;
use App\Entity\Team;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

// Joueurs d'un match : remplacements, noms, composition et positions sur le terrain
final class GamePlayerController extends AbstractGameController
{
    #[Route('/game/{publicId}/substitution', name: 'app_game_substitution', methods: ['POST'])]
    public function substitute(string $publicId, Request $request): JsonResponse
    {
        $data = $this->jsonBody($request);
        $game = $this->findGame($publicId);
        $team = $this->requireTeam($game, $data['team_id'] ?? null);
        $playerOut = $this->optionalPlayer($game, $data['player_out_id'] ?? null, $team);
        $playerIn  = $this->optionalPlayer($game, $data['player_in_id'] ?? null, $team);
        if (!$playerOut || !$playerIn || $playerOut === $playerIn) {
            return new JsonResponse(['error' => 'Deux joueurs différents de cette équipe sont attendus'], 400);
        }

        // Le joueur entrant reprend la position du sortant (nécessaire pour la rotation)
        $gamePlayerOut = $game->findGamePlayer($playerOut, $team);
        $gamePlayerIn  = $game->findGamePlayer($playerIn, $team);
        $gamePlayerIn->setIsOnCourt(true)->setPosition($gamePlayerOut->getPosition());
        $gamePlayerOut->setIsOnCourt(false)->setPosition(null);
        $this->entityManager->flush();

        return new JsonResponse(['player_out_id' => $playerOut->getId(), 'player_in_id' => $playerIn->getId()]);
    }

    #[Route('/game/{publicId}/player/{playerId}/rename', name: 'app_game_player_rename', methods: ['POST'])]
    public function rename(string $publicId, int $playerId, Request $request): JsonResponse
    {
        $data = $this->jsonBody($request);
        $name = trim((string) ($data['name'] ?? ''));
        if ($name === '' || mb_strlen($name) > 255) {
            return new JsonResponse(['error' => 'Nom invalide'], 400);
        }

        // Le joueur doit faire partie de ce match
        $player = $this->optionalPlayer($this->findGame($publicId), $playerId);
        $player->setName($name);
        $this->entityManager->flush();

        return new JsonResponse(['player_id' => $player->getId(), 'name' => $player->getName()]);
    }

    #[Route('/game/{publicId}/lineup', name: 'app_game_lineup', methods: ['GET'])]
    public function lineup(string $publicId): JsonResponse
    {
        // Joueurs de chaque équipe, indexés par id d'équipe
        $result = [];
        foreach ($this->findGame($publicId)->getGamePlayers() as $gamePlayer) {
            $result[$gamePlayer->getTeam()->getId()][] = [
                'id'       => $gamePlayer->getPlayer()->getId(),
                'name'     => $gamePlayer->getPlayer()->getName(),
                'on_court' => (bool) $gamePlayer->isOnCourt(),
                'position' => $gamePlayer->getPosition(),
            ];
        }

        return new JsonResponse($result);
    }

    // Composition complète d'une équipe (début de set) : autant de joueurs que de places, postes 1 à N
    #[Route('/game/{publicId}/lineup', name: 'app_game_lineup_save', methods: ['POST'])]
    public function saveLineup(string $publicId, Request $request): JsonResponse
    {
        $data = $this->jsonBody($request);
        $game = $this->findGame($publicId);
        $team = $this->requireTeam($game, $data['team_id'] ?? null);
        $courtSize = $team->getCourtSize();

        $positions = $this->positionsByPlayer($data['positions'] ?? null);
        $values = array_values($positions ?? []);
        sort($values);
        if ($positions === null || count($positions) !== $courtSize || $values !== range(1, $courtSize)) {
            return new JsonResponse(['error' => "Il faut $courtSize joueurs différents sur les positions 1 à $courtSize"], 400);
        }

        $gamePlayers = $this->teamPlayers($game, $team);
        if (array_diff(array_keys($positions), array_keys($gamePlayers))) {
            return new JsonResponse(['error' => 'Joueur absent de cette équipe'], 400);
        }

        foreach ($gamePlayers as $playerId => $gamePlayer) {
            $position = $positions[$playerId] ?? null;
            $gamePlayer->setIsOnCourt($position !== null)->setPosition($position);
        }
        $this->entityManager->flush();

        return new JsonResponse(['message' => 'Composition enregistrée']);
    }

    // Échange de postes entre joueurs déjà sur le terrain
    #[Route('/game/{publicId}/positions', name: 'app_game_positions', methods: ['POST'])]
    public function updatePositions(string $publicId, Request $request): JsonResponse
    {
        $data = $this->jsonBody($request);
        $game = $this->findGame($publicId);
        $team = $this->requireTeam($game, $data['team_id'] ?? null);

        $positions = $this->positionsByPlayer($data['positions'] ?? null);
        $gamePlayers = $this->teamPlayers($game, $team);
        foreach ($positions ?? [] as $playerId => $position) {
            $gamePlayer = $gamePlayers[$playerId] ?? null;
            if (!$gamePlayer || !$gamePlayer->isOnCourt() || $position < 1 || $position > $team->getCourtSize()) {
                return new JsonResponse(['error' => 'Position invalide'], 400);
            }
        }
        if ($positions === null) {
            return new JsonResponse(['error' => 'Positions invalides'], 400);
        }

        foreach ($positions as $playerId => $position) {
            $gamePlayers[$playerId]->setPosition($position);
        }
        $this->entityManager->flush();

        return new JsonResponse(['message' => 'Positions enregistrées']);
    }

    /**
     * [{player_id, position}, …] → [player_id => position] ; null si le format est invalide
     *
     * @return array<int, int>|null
     */
    private function positionsByPlayer(mixed $positions): ?array
    {
        if (!is_array($positions)) {
            return null;
        }
        $result = [];
        foreach ($positions as $entry) {
            if (!is_array($entry) || !is_int($entry['player_id'] ?? null) || !is_int($entry['position'] ?? null) || isset($result[$entry['player_id']])) {
                return null;
            }
            $result[$entry['player_id']] = $entry['position'];
        }

        return $result;
    }

    /**
     * @return array<int, \App\Entity\GamePlayer> indexé par id de joueur
     */
    private function teamPlayers(Game $game, Team $team): array
    {
        $result = [];
        foreach ($game->getGamePlayers() as $gamePlayer) {
            if ($gamePlayer->getTeam() === $team) {
                $result[$gamePlayer->getPlayer()->getId()] = $gamePlayer;
            }
        }

        return $result;
    }
}
