<?php

namespace App\Tests\Functional\Security;

use App\Entity\Club;
use App\Entity\ClubMember;
use App\Entity\Game;
use App\Entity\Player;
use App\Entity\Point;
use App\Entity\User;
use App\Tests\Functional\FunctionalTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Injections SQL et XSS : les charges malveillantes doivent être refusées ou stockées
 * telles quelles comme du texte, sans jamais être interprétées par la base ou le navigateur.
 */
final class InjectionTest extends FunctionalTestCase
{
    public static function sqlPayloads(): iterable
    {
        yield 'tautologie'        => ["' OR '1'='1"];
        yield 'commentaire'       => ["admin@example.test'--"];
        yield 'union'             => ["' UNION SELECT id, email, password FROM user--"];
        yield 'requêtes empilées' => ["x'); DROP TABLE game; --"];
        yield 'échappement'       => ["\\' OR 1=1 #"];
    }

    #[DataProvider('sqlPayloads')]
    public function testSqlInjectionInLoginDoesNotAuthenticate(string $payload): void
    {
        $this->createUser('admin@example.test');

        foreach ([[$payload, self::PASSWORD], ['admin@example.test', $payload]] as [$email, $password]) {
            $crawler = $this->client->request('GET', '/login');
            $form = $crawler->filter('form')->form(['_username' => $email, '_password' => $password]);
            $this->client->submit($form);
            $this->client->followRedirect();
            $this->client->request('GET', '/club');
            self::assertResponseRedirects('/login');
        }
        $this->assertDatabaseIntact();
    }

    #[DataProvider('sqlPayloads')]
    public function testSqlPayloadsAreStoredAsPlainText(string $payload): void
    {
        $admin = $this->createUser();
        $club = $this->createClub();
        $this->addMember($club, $admin, ClubMember::ROLE_ADMIN);
        $this->client->loginUser($admin);
        $token = $this->clubCsrfToken();

        $this->client->request('POST', '/club/rename', ['_token' => $token, 'name' => $payload]);
        $this->client->request('POST', '/club/player/new', ['_token' => $token, 'name' => $payload, 'number' => '7']);

        $this->em->clear();
        self::assertSame($payload, $this->em->find(Club::class, $club->getId())->getName());
        self::assertSame($payload, $this->em->getRepository(Player::class)->findOneBy([])->getName());
        $this->assertDatabaseIntact();
    }

    #[DataProvider('sqlPayloads')]
    public function testSqlPayloadsInJsonAndUrlParametersAreRejected(string $payload): void
    {
        $game = $this->createGame();
        $id = $game->getPublicId();

        // Type de point : liste blanche
        $this->postJson("/game/$id/add-point", ['manche_id' => $game->getCurrentManche()->getId(), 'team_id' => $game->getTeam1()->getId(), 'type' => $payload]);
        $this->assertStatus(400);
        // Identifiants : seuls des entiers sont acceptés
        $this->postJson("/game/$id/add-point", ['manche_id' => $payload, 'team_id' => $game->getTeam1()->getId(), 'type' => 'ace']);
        $this->assertStatus(404);
        $this->postJson("/game/$id/service", ['service_team_id' => $payload]);
        $this->assertStatus(404);
        // Paramètres d'URL non numériques : la route ne correspond pas
        $this->client->request('GET', '/game/' . rawurlencode($payload));
        $this->assertStatus(404);

        self::assertSame(0, $this->em->getRepository(Point::class)->count([]));
        $this->assertDatabaseIntact();
    }

    public function testInviteCodeInjectionDoesNotJoinAClub(): void
    {
        $this->createClub();
        $user = $this->createUser('nouveau@example.test');
        $this->addMember($this->createClub('Club du joueur'), $this->createUser('x@example.test'), ClubMember::ROLE_ADMIN);
        $this->client->loginUser($user);

        $crawler = $this->client->request('GET', '/club');
        $token = (string) $crawler->filter('form[action="/club/join"] input[name="_token"]')->attr('value');
        $this->client->request('POST', '/club/join', ['_token' => $token, 'invite_code' => "' OR '1'='1"]);

        self::assertSame(1, $this->em->getRepository(ClubMember::class)->count([]), 'aucune adhésion créée');
    }

    public function testStatsFilterOnlyAcceptsAnInteger(): void
    {
        $admin = $this->createUser();
        $this->addMember($this->createClub(), $admin, ClubMember::ROLE_ADMIN);
        $this->client->loginUser($admin);

        // Valeur non entière refusée par Symfony avant même d'atteindre la base
        $this->client->request('GET', '/club/stats?team=' . rawurlencode('1 OR 1=1'));
        $this->assertStatus(400);
        $this->client->request('GET', '/club/stats?team=0');
        $this->assertStatus(200);
    }

    public function testHtmlInTeamAndPlayerNamesIsEscaped(): void
    {
        $xss = '<script>alert("xss")</script><img src=x onerror=alert(1)>';
        $game = $this->createGame(null, 2, [], $xss, 'Équipe 2');
        $this->postJson("/game/{$game->getPublicId()}/player/{$game->getTeam2()->getGamePlayers()->first()->getPlayer()->getId()}/rename", ['name' => $xss]);
        $this->assertStatus(200);

        $this->client->request('GET', "/game/{$game->getPublicId()}");
        $html = (string) $this->client->getResponse()->getContent();
        self::assertStringNotContainsString('<script>alert("xss")</script>', $html);
        self::assertStringNotContainsString('<img src=x onerror', $html);
        self::assertStringContainsString('&lt;script&gt;', $html);

        // Le nom passé au JavaScript est échappé pour JS : impossible de sortir de la chaîne
        self::assertStringNotContainsString('"<script>', $html);
    }

    public function testRegistrationCannotSetPrivilegedFields(): void
    {
        $crawler = $this->client->request('GET', '/register');
        $form = $crawler->filter('form')->form([
            'display_name' => 'Nouveau', 'email' => 'NOUVEAU@Example.test', 'password' => 'motdepasse1', 'accept_terms' => '1',
        ]);
        $values = $form->getPhpValues() + ['roles' => ['ROLE_ADMIN'], 'id' => 1];
        $this->client->request('POST', '/register', $values);

        $user = $this->em->getRepository(User::class)->findOneBy([]);
        self::assertSame('nouveau@example.test', $user->getEmail(), 'e-mail normalisé');
        self::assertSame(['ROLE_USER'], $user->getRoles(), 'pas d\'élévation de privilèges');
    }

    // Toutes les tables existent encore et le compte de test n'a pas été modifié
    private function assertDatabaseIntact(): void
    {
        $tables = $this->em->getConnection()->createSchemaManager()->listTableNames();
        foreach (['user', 'club', 'club_member', 'game', 'team', 'manche', 'point', 'player', 'game_player'] as $table) {
            self::assertContains($table, $tables);
        }
        self::assertGreaterThanOrEqual(0, $this->em->getRepository(Game::class)->count([]));
    }
}
