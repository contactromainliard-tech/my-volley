<?php

namespace App\Tests\Functional\Security;

use App\Tests\Functional\FunctionalTestCase;

final class SecurityHeadersTest extends FunctionalTestCase
{
    public function testSecurityHeadersOnPagesAndApi(): void
    {
        $game = $this->createGame();
        foreach (['/', "/game/{$game->getPublicId()}", "/game/{$game->getPublicId()}/stats"] as $url) {
            $this->client->request('GET', $url);
            self::assertResponseHeaderSame('X-Content-Type-Options', 'nosniff');
            self::assertResponseHeaderSame('X-Frame-Options', 'DENY');
            self::assertResponseHeaderSame('Referrer-Policy', 'strict-origin-when-cross-origin');
            $csp = (string) $this->client->getResponse()->headers->get('Content-Security-Policy');
            self::assertStringContainsString("default-src 'self'", $csp);
            self::assertStringContainsString("frame-ancestors 'none'", $csp);
            self::assertStringContainsString("object-src 'none'", $csp);
        }
    }

    public function testNoThirdPartyResourceIsLoaded(): void
    {
        $html = (string) $this->client->request('GET', '/')->html();
        foreach (['googleapis', 'gstatic', 'cdn.tailwindcss', 'cdnjs', 'jsdelivr', 'unpkg'] as $host) {
            self::assertStringNotContainsString($host, $html);
        }
    }

    // Sans le mode debug (comme en production), une erreur n'expose ni trace ni requête SQL
    public function testErrorsDoNotLeakDetails(): void
    {
        self::ensureKernelShutdown();
        $client = static::createClient(['debug' => false]);

        foreach (['/game/999999/stats', '/game/999999'] as $url) {
            $client->request('GET', $url);
            self::assertSame(404, $client->getResponse()->getStatusCode());
            $content = (string) $client->getResponse()->getContent();
            foreach (['SQLSTATE', 'Stack Trace', 'vendor/', 'Doctrine\\'] as $leak) {
                self::assertStringNotContainsString($leak, $content);
            }
        }
    }
}
