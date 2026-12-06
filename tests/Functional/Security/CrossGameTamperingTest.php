<?php

namespace App\Tests\Functional\Security;

use App\Entity\ClubMember;
use App\Entity\Game;
use App\Tests\Functional\FunctionalTestCase;

/**
 * Un match rapide est public : on vérifie qu'il ne peut pas servir de porte d'entrée
 * pour modifier un autre match (notamment un match de club) en envoyant les identifiants
 * d'un set, d'une équipe ou d'un joueur qui ne lui appartiennent pas.
 */
final class CrossGameTamperingTest extends FunctionalTestCase
{
    private Game $publicGame;
    private Game $clubGame;

    protected function setUp(): void
    {
        parent::setUp();
        $this->publicGame = $this->createGame();
        $this->clubGame = $this->createGame($this->createClub());
    }

    public function testCannotScoreInAnotherGamesSet(): void
    {
        $this->postJson("/game/{$this->publicGame->getPublicId()}/add-point", [
            'manche_id' => $this->clubGame->getCurrentManche()->getId(),
            'team_id'   => $this->publicGame->getTeam1()->getId(),
            'type'      => 'ace',
        ]);
        $this->assertStatus(404);
        $this->assertClubGameUntouched();
    }

    public function testCannotScoreForAnotherGamesTeam(): void
    {
        $this->postJson("/game/{$this->publicGame->getPublicId()}/add-point", [
            'manche_id' => $this->publicGame->getCurrentManche()->getId(),
            'team_id'   => $this->clubGame->getTeam1()->getId(),
            'type'      => 'ace',
        ]);
        $this->assertStatus(404);
        $this->assertClubGameUntouched();
    }

    public function testCannotCreditAPlayerOfAnotherGame(): void
    {
        $foreignPlayer = $this->clubGame->getGamePlayers()->first()->getPlayer();
        foreach (['player_id', 'server_id'] as $field) {
            $this->postJson("/game/{$this->publicGame->getPublicId()}/add-point", [
                'manche_id' => $this->publicGame->getCurrentManche()->getId(),
                'team_id'   => $this->publicGame->getTeam1()->getId(),
                'type'      => 'ace',
                $field      => $foreignPlayer->getId(),
            ]);
            $this->assertStatus(404);
        }
        self::assertSame(0, $this->reload($this->publicGame)->getCurrentManche()->getScoreTeam1());
    }

    public function testScoringPlayerMustBelongToTheRightSide(): void
    {
        $game = $this->publicGame;
        $team2Player = $game->getTeam2()->getGamePlayers()->first()->getPlayer();

        // Un ace de l'équipe 1 ne peut pas être attribué à un joueur de l'équipe 2…
        $this->postJson("/game/{$game->getPublicId()}/add-point", [
            'manche_id' => $game->getCurrentManche()->getId(), 'team_id' => $game->getTeam1()->getId(),
            'type' => 'ace', 'player_id' => $team2Player->getId(),
        ]);
        $this->assertStatus(404);

        // …mais une faute de l'équipe 2 qui donne le point à l'équipe 1, oui
        $this->postJson("/game/{$game->getPublicId()}/add-point", [
            'manche_id' => $game->getCurrentManche()->getId(), 'team_id' => $game->getTeam1()->getId(),
            'type' => 'fault', 'player_id' => $team2Player->getId(),
        ]);
        $this->assertStatus(200);
    }

    public function testCannotSetServiceToAnotherGamesTeam(): void
    {
        $this->postJson("/game/{$this->publicGame->getPublicId()}/service", [
            'service_team_id' => $this->clubGame->getTeam1()->getId(),
        ]);
        $this->assertStatus(404);
        self::assertNull($this->reload($this->publicGame)->getServiceTeam());
    }

    public function testCannotMoveOrSubstitutePlayersOfAnotherGame(): void
    {
        $foreignTeam = $this->clubGame->getTeam1();
        $foreignPlayers = $foreignTeam->getGamePlayers()->getValues();
        $id = $this->publicGame->getPublicId();

        $this->postJson("/game/$id/positions", ['team_id' => $foreignTeam->getId(), 'positions' => [
            ['player_id' => $foreignPlayers[0]->getPlayer()->getId(), 'position' => 2],
        ]]);
        $this->assertStatus(404);

        $this->postJson("/game/$id/substitution", [
            'team_id' => $foreignTeam->getId(),
            'player_out_id' => $foreignPlayers[0]->getPlayer()->getId(),
            'player_in_id' => $foreignPlayers[2]->getPlayer()->getId(),
        ]);
        $this->assertStatus(404);

        $this->postJson("/game/$id/lineup", ['team_id' => $foreignTeam->getId(), 'positions' => []]);
        $this->assertStatus(404);

        $this->postJson("/game/$id/player/{$foreignPlayers[0]->getPlayer()->getId()}/rename", ['name' => 'Piraté']);
        $this->assertStatus(404);

        $this->em->clear();
        $positions = array_map(fn($gp) => $gp->getPosition(), $this->reload($this->clubGame)->getTeam1()->getGamePlayers()->getValues());
        self::assertSame([1, 2, null], $positions);
        self::assertStringStartsWith('J0-', $this->em->find(\App\Entity\Player::class, $foreignPlayers[0]->getPlayer()->getId())->getName());
    }

    public function testPositionsAreValidated(): void
    {
        $game = $this->publicGame;
        $team = $game->getTeam1();
        $onCourt = $team->getGamePlayers()->first()->getPlayer()->getId();
        $bench = $team->getGamePlayers()->last()->getPlayer()->getId();

        foreach ([
            [['player_id' => $onCourt, 'position' => 99]],   // hors du terrain
            [['player_id' => $onCourt, 'position' => 0]],
            [['player_id' => $bench, 'position' => 1]],      // remplaçant
            [['player_id' => "$onCourt", 'position' => 1]],  // types incorrects
            'pas un tableau',
        ] as $positions) {
            $this->postJson("/game/{$game->getPublicId()}/positions", ['team_id' => $team->getId(), 'positions' => $positions]);
            $this->assertStatus(400);
        }
    }

    public function testFinishedGameRejectsNewPoints(): void
    {
        $game = $this->publicGame;
        $this->postJson("/game/{$game->getPublicId()}/end");
        $this->assertStatus(200);

        $this->scorePoint($game, 1);
        $this->assertStatus(409);
    }

    private function assertClubGameUntouched(): void
    {
        $this->em->clear();
        $clubGame = $this->em->find(Game::class, $this->clubGame->getId());
        self::assertSame(0, $clubGame->getCurrentManche()->getPoints()->count());
        self::assertSame(0, $this->em->find(Game::class, $this->publicGame->getId())->getCurrentManche()->getPoints()->count());
    }
}
