<?php

namespace App\Tests\Functional;

use App\Entity\ClubMember;
use App\Entity\Game;
use App\Service\GameFactory;
use Symfony\Component\HttpFoundation\Request;

// Déroulé complet d'un match par les routes HTTP, comme le fait le tableau de marque
final class MatchFlowTest extends FunctionalTestCase
{
    public function testFullMatchThroughTheApi(): void
    {
        $game = $this->createGame(null, 2, ['set_points' => 3, 'decisive_set_points' => 2, 'sets_to_win' => 2]);
        $id = $game->getPublicId();

        $response = $this->postJson("/game/$id/service", ['service_team_id' => $game->getTeam1()->getId()]);
        $this->assertStatus(200);
        self::assertSame($game->getTeam1()->getId(), $response['service_team_id']);

        // Set 1 : 3-0 pour l'équipe 1
        foreach (range(1, 3) as $i) {
            $state = $this->scorePoint($game, 1);
        }
        self::assertSame([1, 0, 2], [$state['sets_team1'], $state['sets_team2'], $state['manche_number']]);
        self::assertSame([0, 0], [$state['score_team1'], $state['score_team2']]);
        self::assertSame($this->reload($game)->getTeam2()->getId(), $state['service_team'], 'le set 2 est servi par l\'autre équipe');

        // Set 2 : 3-0 pour l'équipe 1 → match gagné
        foreach (range(1, 3) as $i) {
            $state = $this->scorePoint($game, 1);
        }
        self::assertSame('finished', $state['game_status']);
        self::assertSame('Équipe 1', $state['winner_name']);

        // Un set de plus après la fin
        $state = $this->postJson("/game/$id/continue");
        $this->assertStatus(200);
        self::assertSame(['in_progress', 3], [$state['game_status'], $state['manche_number']]);
    }

    public function testRollbackCancelsTheLastPoint(): void
    {
        $game = $this->createGame();
        $this->scorePoint($game, 1);
        $this->scorePoint($game, 2);

        $state = $this->postJson("/game/{$game->getPublicId()}/rollback");
        $this->assertStatus(200);
        self::assertSame([1, 0], [$state['score_team1'], $state['score_team2']]);

        $this->postJson("/game/{$game->getPublicId()}/rollback");
        $state = $this->postJson("/game/{$game->getPublicId()}/rollback");
        $this->assertStatus(404);
    }

    public function testInvalidPointTypeIsRejected(): void
    {
        $game = $this->createGame();
        $this->scorePoint($game, 1, 'smash-imaginaire');
        $this->assertStatus(400);
    }

    public function testStatsOnlyCountThePointsOfThisGame(): void
    {
        // Le même joueur du club joue deux matchs : ses fautes du 1er match ne comptent pas dans le 2e
        $club = $this->createClub();
        $coach = $this->createUser();
        $this->addMember($club, $coach, ClubMember::ROLE_COACH);
        $player = $this->createClubPlayer($club, 'Léa');
        $factory = static::getContainer()->get(GameFactory::class);
        $games = [];
        foreach ([1, 2] as $n) {
            $game = $factory->createGame(new Request(), $club);
            $t1 = $factory->addTeam($game, 'Nous', 1);
            $t2 = $factory->addTeam($game, 'Eux', 1);
            $factory->addPlayers($game, $t1, [$player]);
            $factory->addPlayers($game, $t2, $factory->playersFromNames(['Adversaire'], 1));
            $factory->start($game);
            $games[$n] = $game;
        }
        $this->client->loginUser($coach);

        // Match 1 : Léa fait 2 fautes (points pour l'équipe adverse)
        foreach (range(1, 2) as $i) {
            $g = $this->reload($games[1]);
            $this->postJson("/game/{$g->getPublicId()}/add-point", [
                'manche_id' => $g->getCurrentManche()->getId(), 'team_id' => $g->getTeam2()->getId(),
                'type' => 'fault', 'player_id' => $player->getId(),
            ]);
            $this->assertStatus(200);
        }

        $stats = $this->getJson("/game/{$games[2]->getPublicId()}/stats");
        self::assertSame(0, $stats[0]['faults'], 'aucune faute dans le match 2');
        $stats = $this->getJson("/game/{$games[1]->getPublicId()}/stats");
        self::assertSame(2, $stats[0]['faults']);
        self::assertSame(2, $stats[0]['players'][0]['fault']);
    }

    public function testPdfIsGenerated(): void
    {
        $game = $this->createGame();
        $this->scorePoint($game, 1, 'ace');

        foreach (['1', '0'] as $spoil) {
            $this->client->request('GET', "/game/{$game->getPublicId()}/pdf?spoil=$spoil");
            $this->assertStatus(200);
            self::assertResponseHeaderSame('Content-Type', 'application/pdf');
            self::assertStringStartsWith('%PDF', (string) $this->client->getInternalResponse()->getContent());
        }
    }

    public function testLineupMustFillTheCourtWithDistinctPlayers(): void
    {
        $game = $this->createGame();
        $team = $game->getTeam1();
        [$a, $b, $c] = array_map(fn($gp) => $gp->getPlayer()->getId(), $team->getGamePlayers()->getValues());
        $url = "/game/{$game->getPublicId()}/lineup";

        $this->postJson($url, ['team_id' => $team->getId(), 'positions' => [['player_id' => $a, 'position' => 1]]]);
        $this->assertStatus(400);
        $this->postJson($url, ['team_id' => $team->getId(), 'positions' => [['player_id' => $a, 'position' => 1], ['player_id' => $a, 'position' => 2]]]);
        $this->assertStatus(400);

        $this->postJson($url, ['team_id' => $team->getId(), 'positions' => [['player_id' => $c, 'position' => 1], ['player_id' => $b, 'position' => 2]]]);
        $this->assertStatus(200);
        $lineup = $this->getJson($url)[$team->getId()];
        self::assertSame([[false, null], [true, 2], [true, 1]], array_map(fn($p) => [$p['on_court'], $p['position']], $lineup));
    }

    public function testSubstitutionSwapsBenchAndCourt(): void
    {
        $game = $this->createGame();
        $team = $game->getTeam1();
        [$a, , $c] = array_map(fn($gp) => $gp->getPlayer()->getId(), $team->getGamePlayers()->getValues());

        $this->postJson("/game/{$game->getPublicId()}/substitution", ['team_id' => $team->getId(), 'player_out_id' => $a, 'player_in_id' => $c]);
        $this->assertStatus(200);
        $lineup = $this->getJson("/game/{$game->getPublicId()}/lineup")[$team->getId()];
        self::assertSame([[false, null], [true, 2], [true, 1]], array_map(fn($p) => [$p['on_court'], $p['position']], $lineup));

        $this->postJson("/game/{$game->getPublicId()}/substitution", ['team_id' => $team->getId(), 'player_out_id' => $a, 'player_in_id' => $a]);
        $this->assertStatus(400);
    }

    public function testQuickMatchWithoutNamesGetsDefaults(): void
    {
        $crawler = $this->client->request('GET', '/match/nouveau');
        $this->client->submit($crawler->filter('form[action="/game/create"]')->form());

        $game = $this->em->getRepository(Game::class)->findOneBy([]);
        self::assertSame(['Équipe 1', 'Équipe 2'], [$game->getTeam1()->getName(), $game->getTeam2()->getName()]);
        self::assertSame(6, $game->getTeam1()->getGamePlayers()->count(), 'terrain complété par des joueurs « IC »');
    }
}
