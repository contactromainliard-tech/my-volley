<?php

namespace App\Tests\Functional\Security;

use App\Entity\ClubMember;
use App\Tests\Functional\FunctionalTestCase;

/**
 * Adresses des parties : identifiant public aléatoire, impossible à deviner ou à parcourir,
 * et page du tableau de marque sans aucun script inline (CSP stricte).
 */
final class GameAddressingTest extends FunctionalTestCase
{
    public function testPublicIdIsRandomAndUnique(): void
    {
        $first = $this->createGame();
        $second = $this->createGame();

        self::assertMatchesRegularExpression('/^[0-9a-f]{24}$/', $first->getPublicId());
        self::assertNotSame($first->getPublicId(), $second->getPublicId());
        self::assertNotSame((string) $first->getId(), $first->getPublicId());

        // Tirage aléatoire (random_bytes) : aucune collision sur 200 parties
        $ids = array_map(fn() => (new \App\Entity\Game())->getPublicId(), range(1, 200));
        self::assertCount(200, array_unique($ids));
    }

    public function testGameIsOnlyReachableByItsPublicId(): void
    {
        $game = $this->createGame();

        $this->client->request('GET', "/game/{$game->getPublicId()}");
        $this->assertStatus(200);

        // Ancienne adresse numérique, identifiant voisin ou mal formé : aucune partie
        foreach ([(string) $game->getId(), (string) ($game->getId() + 1), str_repeat('0', 24), strtoupper($game->getPublicId()), $game->getPublicId() . '0'] as $guess) {
            $this->client->request('GET', "/game/$guess");
            $this->assertStatus(404);
            $this->client->request('GET', "/game/$guess/stats");
            $this->assertStatus(404);
        }
    }

    public function testCreatedMatchesRedirectToTheirPublicAddress(): void
    {
        $crawler = $this->client->request('GET', '/match/nouveau');
        $this->client->submit($crawler->filter('form[action="/game/create"]')->form());

        self::assertMatchesRegularExpression('#^/game/[0-9a-f]{24}$#', (string) $this->client->getResponse()->headers->get('Location'));
    }

    public function testClubPagesLinkMatchesByPublicId(): void
    {
        $club = $this->createClub();
        $game = $this->createGame($club);
        $coach = $this->createUser();
        $this->addMember($club, $coach, ClubMember::ROLE_COACH);
        $this->client->loginUser($coach);
        $this->em->clear(); // comme une nouvelle requête : le club recharge ses matchs

        $crawler = $this->client->request('GET', '/club/matches');
        self::assertCount(1, $crawler->filter(sprintf('a[href="/game/%s"]', $game->getPublicId())));
        self::assertCount(0, $crawler->filter(sprintf('a[href="/game/%d"]', $game->getId())));
    }

    public function testScoreboardHasNoInlineScriptAndAStrictPolicy(): void
    {
        $game = $this->createGame(null, 2, [], '</script><script>alert(1)</script>', 'Équipe 2');
        $crawler = $this->client->request('GET', "/game/{$game->getPublicId()}");

        $csp = (string) $this->client->getResponse()->headers->get('Content-Security-Policy');
        self::assertStringContainsString("script-src 'self';", $csp);
        self::assertStringNotContainsString("'unsafe-inline'; style", substr($csp, 0, strpos($csp, 'style-src')));

        // Seulement les données JSON (non exécutées) et le script externe
        $scripts = $crawler->filter('script');
        foreach ($scripts as $script) {
            self::assertTrue($script->getAttribute('type') === 'application/json' || $script->getAttribute('src') !== '', 'aucun script inline');
        }
        self::assertSame(0, $crawler->filter('[onclick]')->count(), 'aucun gestionnaire inline');
        self::assertGreaterThan(20, $crawler->filter('[data-action]')->count());

        // Le nom piégé reste une simple chaîne dans les données JSON
        $html = (string) $this->client->getResponse()->getContent();
        self::assertStringNotContainsString('</script><script>alert(1)', $html);
        $data = json_decode($crawler->filter('#scoreboard-data')->text(), true);
        self::assertSame('</script><script>alert(1)</script>', $data['teams'][1]['name']);
        self::assertSame($game->getPublicId(), $data['publicId']);
    }

    public function testScoreboardDataReflectsReadOnlyPlayerAccounts(): void
    {
        $club = $this->createClub();
        $game = $this->createGame($club);
        $player = $this->createUser('joueur@example.test');
        $this->addMember($club, $player, ClubMember::ROLE_PLAYER);
        $this->client->loginUser($player);

        $crawler = $this->client->request('GET', "/game/{$game->getPublicId()}");
        $data = json_decode($crawler->filter('#scoreboard-data')->text(), true);
        self::assertTrue($data['readOnly']);
        self::assertSame(0, $crawler->filter('[data-action="open-point"]')->count(), 'pas de bouton « + Point »');
    }
}
