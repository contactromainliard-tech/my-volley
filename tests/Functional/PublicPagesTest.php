<?php

namespace App\Tests\Functional;

use PHPUnit\Framework\Attributes\DataProvider;

// Pages accessibles sans compte
final class PublicPagesTest extends FunctionalTestCase
{
    public static function publicPages(): iterable
    {
        yield 'accueil' => ['/'];
        yield 'match rapide' => ['/match/nouveau'];
        yield 'connexion' => ['/login'];
        yield 'inscription' => ['/register'];
        yield 'mentions légales' => ['/mentions-legales'];
        yield 'confidentialité' => ['/confidentialite'];
    }

    #[DataProvider('publicPages')]
    public function testPublicPageIsReachable(string $url): void
    {
        $this->client->request('GET', $url);
        $this->assertStatus(200);
    }

    public function testFooterLinksToLegalPages(): void
    {
        $crawler = $this->client->request('GET', '/');
        self::assertCount(1, $crawler->filter('a[href="/mentions-legales"]'));
        self::assertGreaterThanOrEqual(1, $crawler->filter('a[href="/confidentialite"]')->count());
    }

    public function testQuickMatchCanBeCreatedAndViewed(): void
    {
        $crawler = $this->client->request('GET', '/match/nouveau');
        $form = $crawler->filter('form[action="/game/create"]')->form([
            'team1_name' => 'Rouges',
            'team2_name' => 'Bleus',
        ]);
        $this->client->submit($form);

        self::assertResponseRedirects();
        $this->client->followRedirect();
        $this->assertStatus(200);
        self::assertSelectorTextContains('.sets-board', 'Rouges');
    }

    public function testUnknownGameReturns404(): void
    {
        $this->client->request('GET', '/game/999999');
        $this->assertStatus(404);
    }
}
