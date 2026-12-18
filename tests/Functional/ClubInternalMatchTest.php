<?php

namespace App\Tests\Functional;

use App\Entity\Club;
use App\Entity\ClubMember;
use App\Entity\Game;
use App\Entity\Player;

/**
 * Match interne du club : les joueurs présents sont répartis en deux équipes le jour même,
 * sans équipe du club figée
 */
final class ClubInternalMatchTest extends FunctionalTestCase
{
    private Club $club;
    /** @var array<string, Player> */
    private array $players = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->club = $this->createClub();
        $coach = $this->createUser();
        $this->addMember($this->club, $coach, ClubMember::ROLE_COACH);
        foreach (['Ana', 'Ben', 'Chloé', 'Dan', 'Eva'] as $name) {
            $this->players[$name] = $this->createClubPlayer($this->club, $name);
        }
        $this->client->loginUser($coach);
    }

    public function testFormIsAvailableWithoutAnyClubTeam(): void
    {
        $crawler = $this->client->request('GET', '/club/match/new');

        $this->assertStatus(200);
        self::assertCount(5 * 3, $crawler->filter('.side-pick input'));
        self::assertNotNull($crawler->filter('input[name=match_mode][value=versus]')->attr('disabled'), 'pas d\'équipe : seul le match interne est possible');
    }

    public function testPlayersAreSplitIntoTheChosenTeams(): void
    {
        $this->postInternal([
            'team_a_name' => 'Chasubles',
            'team_b_name' => '',
            'side'        => [
                $this->players['Ana']->getId()   => 'a',
                $this->players['Ben']->getId()   => 'b',
                $this->players['Chloé']->getId() => 'a',
                $this->players['Dan']->getId()   => '',
                $this->players['Eva']->getId()   => 'b',
            ],
        ]);

        $this->assertStatus(302);
        $game = $this->em->getRepository(Game::class)->findOneBy([]);
        self::assertSame($this->club->getId(), $game->getClub()->getId());
        self::assertSame('Chasubles', $game->getTeam1()->getName());
        self::assertSame('Équipe B', $game->getTeam2()->getName());
        self::assertNull($game->getTeam1()->getClubTeam());
        self::assertNull($game->getTeam2()->getClubTeam());

        $byTeam = [];
        foreach ($game->getGamePlayers() as $gamePlayer) {
            $byTeam[$gamePlayer->getTeam()->getName()][] = $gamePlayer->getPlayer()->getName();
        }
        self::assertEqualsCanonicalizing(['Ana', 'Chloé'], $byTeam['Chasubles']);
        self::assertEqualsCanonicalizing(['Ben', 'Eva'], $byTeam['Équipe B']);
        // Les joueurs du club sont réutilisés, pas recopiés : leurs stats restent cumulées
        self::assertCount(5, $this->em->getRepository(Player::class)->findAll());
    }

    public function testEachTeamNeedsAtLeastOnePlayer(): void
    {
        $this->postInternal(['side' => [$this->players['Ana']->getId() => 'a', $this->players['Ben']->getId() => 'a']]);

        self::assertResponseRedirects('/club/match/new');
        self::assertCount(0, $this->em->getRepository(Game::class)->findAll());
    }

    public function testPlayersOfAnotherClubAreIgnored(): void
    {
        $outsider = $this->createClubPlayer($this->createClub('Club B'), 'Intrus');

        $this->postInternal(['side' => [$this->players['Ana']->getId() => 'a', $outsider->getId() => 'b']]);

        self::assertResponseRedirects('/club/match/new');
        self::assertCount(0, $this->em->getRepository(Game::class)->findAll());
    }

    private function postInternal(array $data): void
    {
        $this->client->request('POST', '/club/match/new', $data + [
            '_token'           => $this->clubCsrfToken(),
            'match_mode'       => 'internal',
            'team1_court_size' => 2,
            'team2_court_size' => 2,
        ]);
    }
}
