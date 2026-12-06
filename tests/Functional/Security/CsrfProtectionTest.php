<?php

namespace App\Tests\Functional\Security;

use App\Entity\Club;
use App\Entity\ClubMember;
use App\Entity\Game;
use App\Entity\User;
use App\Tests\Functional\FunctionalTestCase;

// Requêtes forgées depuis un autre site (CSRF) : aucune ne doit modifier les données
final class CsrfProtectionTest extends FunctionalTestCase
{
    public function testMatchRoutesRejectFormEncodedRequests(): void
    {
        $game = $this->createGame();
        $body = json_encode(['manche_id' => $game->getCurrentManche()->getId(), 'team_id' => $game->getTeam1()->getId(), 'type' => 'ace']);

        // Un formulaire d'un autre site peut envoyer du « text/plain » contenant du JSON, sans prévol CORS
        foreach (['text/plain', 'application/x-www-form-urlencoded', 'multipart/form-data'] as $type) {
            $this->client->request('POST', "/game/{$game->getPublicId()}/add-point", [], [], ['CONTENT_TYPE' => $type], $body);
            $this->assertStatus(415);
        }
        $this->client->request('POST', "/game/{$game->getPublicId()}/end", [], [], ['CONTENT_TYPE' => 'text/plain']);
        $this->assertStatus(415);

        self::assertSame(0, $this->reload($game)->getCurrentManche()->getScoreTeam1());
        self::assertFalse($this->reload($game)->isFinished());
    }

    public function testInvalidJsonIsRejected(): void
    {
        $game = $this->createGame();
        $this->client->request('POST', "/game/{$game->getPublicId()}/add-point", [], [], ['CONTENT_TYPE' => 'application/json'], '{"type": "ace"');
        $this->assertStatus(400);
    }

    public function testQuickMatchFormRequiresToken(): void
    {
        $this->client->request('POST', '/game/create', ['team1_name' => 'A', 'team2_name' => 'B']);

        self::assertResponseRedirects('/match/nouveau');
        self::assertSame(0, $this->em->getRepository(Game::class)->count([]));
    }

    public function testClubFormsRequireToken(): void
    {
        $admin = $this->createUser();
        $club = $this->createClub('Club A');
        $this->addMember($club, $admin, ClubMember::ROLE_ADMIN);
        $this->client->loginUser($admin);

        foreach (['/club/rename' => ['name' => 'Volé'], '/club/team/new' => ['name' => 'X'], '/club/leave' => [], '/club/invite-code' => []] as $url => $data) {
            $this->client->request('POST', $url, $data + ['_token' => 'jeton-forgé']);
            $this->assertStatus(403);
        }
        self::assertSame('Club A', $this->reload($club)->getName());
    }

    public function testRegistrationRequiresToken(): void
    {
        $this->client->request('POST', '/register', [
            'display_name' => 'Pirate', 'email' => 'pirate@example.test', 'password' => 'motdepasse1', 'accept_terms' => '1',
        ]);
        $this->assertStatus(200);
        self::assertSame(0, $this->em->getRepository(User::class)->count([]));
    }

    public function testLoginRequiresToken(): void
    {
        $this->createUser('coach@example.test');
        $this->client->request('POST', '/login', ['_username' => 'coach@example.test', '_password' => self::PASSWORD]);
        $this->client->followRedirect();

        self::assertNull(static::getContainer()->get('security.token_storage')->getToken()?->getUser());
        $this->client->request('GET', '/club');
        self::assertResponseRedirects('/login');
    }

    public function testJoiningAClubRequiresToken(): void
    {
        $club = $this->createClub();
        $user = $this->createUser('nouveau@example.test');
        $this->client->loginUser($user);

        $this->client->request('POST', '/club/join', ['invite_code' => $club->getInviteCode(), '_token' => 'faux']);
        $this->assertStatus(403);
        self::assertSame(0, $this->em->getRepository(ClubMember::class)->count([]));
        self::assertSame(1, $this->em->getRepository(Club::class)->count([]));
    }
}
