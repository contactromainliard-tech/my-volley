<?php

namespace App\Tests\Functional\Security;

use App\Entity\User;
use App\Tests\Functional\FunctionalTestCase;

// Comptes : mots de passe, inscription, connexion et cookies
final class AuthenticationTest extends FunctionalTestCase
{
    public function testPasswordIsHashedNeverStoredInClear(): void
    {
        $this->register('Alice', 'alice@example.test', 'un-mot-de-passe-solide');

        $user = $this->em->getRepository(User::class)->findOneBy(['email' => 'alice@example.test']);
        self::assertNotSame('un-mot-de-passe-solide', $user->getPassword());
        self::assertStringNotContainsString('un-mot-de-passe-solide', $user->getPassword());
        self::assertTrue(password_verify('un-mot-de-passe-solide', $user->getPassword()));
    }

    public function testRegistrationValidation(): void
    {
        $this->createUser('pris@example.test');
        $cases = [
            ['', 'a@example.test', 'motdepasse1', true, 'Le nom doit faire'],
            ['Bob', 'pas-un-email', 'motdepasse1', true, 'Adresse email invalide'],
            ['Bob', 'pris@example.test', 'motdepasse1', true, 'existe déjà'],
            ['Bob', 'b@example.test', 'court', true, 'au moins 8 caractères'],
            ['Bob', 'b@example.test', 'motdepasse1', false, 'politique de confidentialité'],
        ];
        foreach ($cases as [$name, $email, $password, $accept, $error]) {
            $this->register($name, $email, $password, $accept);
            self::assertSelectorTextContains('.alert-error', $error);
        }
        self::assertSame(1, $this->em->getRepository(User::class)->count([]));
    }

    public function testLoginWithWrongPasswordFails(): void
    {
        $this->createUser('coach@example.test');
        $this->login('coach@example.test', 'mauvais');

        $this->client->request('GET', '/club');
        self::assertResponseRedirects('/login');
    }

    public function testLoginWithRightPasswordSucceeds(): void
    {
        $this->createUser('coach@example.test');
        $this->login('coach@example.test', self::PASSWORD);

        $this->client->request('GET', '/club');
        $this->assertStatus(200);
    }

    public function testLogoutEndsTheSession(): void
    {
        $this->client->loginUser($this->createUser());
        $this->client->request('GET', '/logout');
        $this->client->request('GET', '/club');
        self::assertResponseRedirects('/login');
    }

    public function testRememberMeCookieIsProtected(): void
    {
        $this->createUser('coach@example.test');
        $this->login('coach@example.test', self::PASSWORD);

        $cookie = $this->client->getCookieJar()->get('REMEMBERME');
        self::assertNotNull($cookie);
        self::assertTrue($cookie->isHttpOnly());
        self::assertSame('lax', strtolower((string) $cookie->getSameSite()));
    }

    private function register(string $name, string $email, string $password, bool $accept = true): void
    {
        $crawler = $this->client->request('GET', '/register');
        $form = $crawler->filter('form')->form(['display_name' => $name, 'email' => $email, 'password' => $password]);
        if ($accept) {
            $form['accept_terms']->tick();
        } else {
            $form['accept_terms']->untick();
        }
        $this->client->submit($form);
    }

    private function login(string $email, string $password): void
    {
        $crawler = $this->client->request('GET', '/login');
        $this->client->submit($crawler->filter('form')->form(['_username' => $email, '_password' => $password]));
    }
}
