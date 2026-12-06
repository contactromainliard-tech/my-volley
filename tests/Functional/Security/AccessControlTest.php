<?php

namespace App\Tests\Functional\Security;

use App\Entity\ClubMember;
use App\Tests\Functional\FunctionalTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

// Qui peut voir et modifier quoi : visiteur, membre d'un autre club, compte joueur, coach
final class AccessControlTest extends FunctionalTestCase
{
    public function testClubPagesRequireLogin(): void
    {
        foreach (['/club', '/club/stats', '/club/matches', '/club/match/new'] as $url) {
            $this->client->request('GET', $url);
            self::assertResponseRedirects('/login', 302, $url);
        }
    }

    public function testClubMatchIsHiddenFromVisitors(): void
    {
        $game = $this->createGame($this->createClub());

        $this->client->request('GET', "/game/{$game->getPublicId()}");
        self::assertResponseRedirects('/login');
        $this->client->request('GET', "/game/{$game->getPublicId()}/pdf");
        self::assertResponseRedirects('/login');
        $this->client->request('GET', "/game/{$game->getPublicId()}/stats");
        self::assertResponseRedirects('/login');
    }

    public static function clubMatchRoutes(): iterable
    {
        yield 'voir le match'      => ['GET', '/game/%s'];
        yield 'statistiques'       => ['GET', '/game/%s/stats'];
        yield 'composition'        => ['GET', '/game/%s/lineup'];
        yield 'feuille PDF'        => ['GET', '/game/%s/pdf'];
        yield 'ajouter un point'   => ['POST', '/game/%s/add-point'];
        yield 'annuler un point'   => ['POST', '/game/%s/rollback'];
        yield 'terminer le match'  => ['POST', '/game/%s/end'];
        yield 'remplacement'       => ['POST', '/game/%s/substitution'];
        yield 'positions'          => ['POST', '/game/%s/positions'];
    }

    #[DataProvider('clubMatchRoutes')]
    public function testMemberOfAnotherClubIsForbidden(string $method, string $url): void
    {
        $game = $this->createGame($this->createClub('Club A'));
        $intruder = $this->createUser('intrus@example.test');
        $this->addMember($this->createClub('Club B'), $intruder, ClubMember::ROLE_ADMIN);
        $this->client->loginUser($intruder);

        $this->client->request($method, sprintf($url, $game->getPublicId()), [], [], ['CONTENT_TYPE' => 'application/json'], '{}');
        $this->assertStatus(403);
    }

    public function testServiceRouteIsProtectedEvenThoughTheMatchIsInTheBody(): void
    {
        $game = $this->createGame($this->createClub('Club A'));
        $intruder = $this->createUser('intrus@example.test');
        $this->addMember($this->createClub('Club B'), $intruder, ClubMember::ROLE_ADMIN);
        $this->client->loginUser($intruder);

        $this->postJson("/game/{$game->getPublicId()}/service", ['service_team_id' => $game->getTeam1()->getId()]);
        $this->assertStatus(403);
        self::assertNull($this->reload($game)->getServiceTeam());
    }

    public function testPlayerAccountCanReadButNotWrite(): void
    {
        $club = $this->createClub();
        $game = $this->createGame($club);
        $player = $this->createUser('joueur@example.test');
        $this->addMember($club, $player, ClubMember::ROLE_PLAYER);
        $this->client->loginUser($player);

        $this->client->request('GET', "/game/{$game->getPublicId()}");
        $this->assertStatus(200);
        $this->scorePoint($game, 1);
        $this->assertStatus(403);
        self::assertSame(0, $this->reload($game)->getCurrentManche()->getScoreTeam1());

        // Les formulaires de gestion du club sont aussi refusés
        $token = $this->clubCsrfToken();
        $this->client->request('POST', '/club/team/new', ['_token' => $token, 'name' => 'Pirates']);
        $this->assertStatus(403);
        $this->client->request('POST', '/club/rename', ['_token' => $token, 'name' => 'Renommé']);
        $this->assertStatus(403);
    }

    public function testCoachCanScore(): void
    {
        $club = $this->createClub();
        $game = $this->createGame($club);
        $coach = $this->createUser();
        $this->addMember($club, $coach, ClubMember::ROLE_COACH);
        $this->client->loginUser($coach);

        $this->scorePoint($game, 1);
        $this->assertStatus(200);
        self::assertSame(1, $this->reload($game)->getCurrentManche()->getScoreTeam1());
    }

    public function testCoachCannotManageMembers(): void
    {
        $club = $this->createClub();
        $admin = $this->addMember($club, $this->createUser('admin@example.test'), ClubMember::ROLE_ADMIN);
        $coach = $this->createUser();
        $this->addMember($club, $coach, ClubMember::ROLE_COACH);
        $this->client->loginUser($coach);

        $token = $this->clubCsrfToken();
        $this->client->request('POST', "/club/member/{$admin->getId()}/remove", ['_token' => $token]);
        $this->assertStatus(403);
        $this->client->request('POST', "/club/member/{$admin->getId()}/role", ['_token' => $token, 'role' => 'player']);
        $this->assertStatus(403);
        self::assertTrue($this->reload($admin)->isAdmin());
    }

    public function testClubEntitiesOfAnotherClubAreNotFound(): void
    {
        $other = $this->createClub('Club B');
        $foreignPlayer = $this->createClubPlayer($other, 'Espion');
        $foreignTeam = $this->createClubTeam($other);
        $foreignMember = $this->addMember($other, $this->createUser('b@example.test'), ClubMember::ROLE_ADMIN);

        $admin = $this->createUser();
        $this->addMember($this->createClub('Club A'), $admin, ClubMember::ROLE_ADMIN);
        $this->client->loginUser($admin);
        $token = $this->clubCsrfToken();

        $this->client->request('GET', "/club/player/{$foreignPlayer->getId()}");
        $this->assertStatus(404);
        $this->client->request('GET', "/club/team/{$foreignTeam->getId()}");
        $this->assertStatus(404);
        $this->client->request('GET', "/club/stats?team={$foreignTeam->getId()}");
        $this->assertStatus(404);
        $this->client->request('POST', "/club/player/{$foreignPlayer->getId()}/delete", ['_token' => $token]);
        $this->assertStatus(404);
        $this->client->request('POST', "/club/member/{$foreignMember->getId()}/remove", ['_token' => $token]);
        $this->assertStatus(404);
        self::assertNotNull($this->em->find(\App\Entity\Player::class, $foreignPlayer->getId()));
    }

    public function testMemberEmailsAreOnlyShownToAdmins(): void
    {
        $club = $this->createClub();
        $this->addMember($club, $this->createUser('admin@example.test', 'Admin'), ClubMember::ROLE_ADMIN);
        $player = $this->createUser('joueur@example.test', 'Joueur');
        $this->addMember($club, $player, ClubMember::ROLE_PLAYER);
        $this->client->loginUser($player);

        $this->client->request('GET', '/club');
        $html = (string) $this->client->getResponse()->getContent();
        self::assertStringNotContainsString('admin@example.test', $html);
        self::assertStringContainsString('joueur@example.test', $html, 'chacun voit son propre e-mail');
    }
}
