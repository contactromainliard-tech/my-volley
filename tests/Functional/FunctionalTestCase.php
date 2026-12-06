<?php

namespace App\Tests\Functional;

use App\Entity\Club;
use App\Entity\ClubMember;
use App\Entity\ClubTeam;
use App\Entity\Game;
use App\Entity\Player;
use App\Entity\User;
use App\Service\GameFactory;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Request;

/**
 * Tests de bout en bout sur une base SQLite vide, recréée avant chaque test (voir .env.test).
 * Fournit des fabriques de données et des helpers pour les routes JSON.
 */
abstract class FunctionalTestCase extends WebTestCase
{
    protected const PASSWORD = 'motdepasse-test';

    protected KernelBrowser $client;
    protected EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);

        $schemaTool = new SchemaTool($this->em);
        $metadata = $this->em->getMetadataFactory()->getAllMetadata();
        $schemaTool->dropSchema($metadata);
        $schemaTool->createSchema($metadata);
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        unset($this->client, $this->em);
        // Symfony 7.0 laisse le gestionnaire d'exceptions du kernel installé : PHPUnit 13 le signale
        restore_exception_handler();
    }

    // ── Fabriques ──────────────────────────────────────────────────────────

    protected function createUser(string $email = 'coach@example.test', string $name = 'Coach'): User
    {
        $user = (new User())->setEmail($email)->setDisplayName($name)->setCreatedAt(new \DateTime());
        $hasher = static::getContainer()->get('security.user_password_hasher');
        $user->setPassword($hasher->hashPassword($user, self::PASSWORD));
        $this->em->persist($user);
        $this->em->flush();

        return $user;
    }

    protected function createClub(string $name = 'Club A'): Club
    {
        $club = (new Club())
            ->setName($name)
            ->setInviteCode(Club::generateInviteCode())
            ->setPlayerInviteCode(Club::generateInviteCode())
            ->setCreatedAt(new \DateTime());
        $this->em->persist($club);
        $this->em->flush();

        return $club;
    }

    protected function addMember(Club $club, User $user, string $role): ClubMember
    {
        $member = (new ClubMember())->setClub($club)->setUser($user)->setRole($role)->setJoinedAt(new \DateTime());
        $club->getMembers()->add($member);
        $user->getMemberships()->add($member);
        $this->em->persist($member);
        $this->em->flush();

        return $member;
    }

    protected function createClubPlayer(Club $club, string $name): Player
    {
        $player = (new Player())->setName($name)->setClub($club);
        $club->getPlayers()->add($player);
        $this->em->persist($player);
        $this->em->flush();

        return $player;
    }

    protected function createClubTeam(Club $club, string $name = 'Seniors'): ClubTeam
    {
        $team = (new ClubTeam())->setClub($club)->setName($name);
        $club->getTeams()->add($team);
        $this->em->persist($team);
        $this->em->flush();

        return $team;
    }

    /**
     * Match à 2 équipes de $courtSize joueurs, créé comme le ferait l'application
     *
     * @param array<string, int> $rules set_points, decisive_set_points, sets_to_win
     */
    protected function createGame(?Club $club = null, int $courtSize = 2, array $rules = [], string $team1 = 'Équipe 1', string $team2 = 'Équipe 2'): Game
    {
        $factory = static::getContainer()->get(GameFactory::class);
        $game = $factory->createGame(new Request([], $rules + ['set_points' => 25, 'decisive_set_points' => 15, 'sets_to_win' => 3]), $club);
        foreach ([$team1, $team2] as $i => $name) {
            $team = $factory->addTeam($game, $name, $courtSize);
            $names = array_map(fn($n) => "J{$i}-$n", range(1, $courtSize + 1)); // un remplaçant par équipe
            $factory->addPlayers($game, $team, $factory->playersFromNames($names, $courtSize));
        }
        $factory->start($game);

        return $game;
    }

    // Recharge une entité depuis la base (après une requête HTTP)
    protected function reload(object $entity): object
    {
        $this->em->clear();

        return $this->em->find($entity::class, $entity->getId());
    }

    // ── Requêtes ───────────────────────────────────────────────────────────

    protected function postJson(string $url, array $data = []): array
    {
        $this->client->request('POST', $url, [], [], ['CONTENT_TYPE' => 'application/json'], json_encode($data));

        return json_decode((string) $this->client->getResponse()->getContent(), true) ?? [];
    }

    protected function getJson(string $url): array
    {
        $this->client->request('GET', $url);

        return json_decode((string) $this->client->getResponse()->getContent(), true) ?? [];
    }

    // Ajoute un point gagnant (attaque) pour l'équipe 1 ou 2 du match
    protected function scorePoint(Game $game, int $teamNumber, string $type = 'attack'): array
    {
        $game = $this->reload($game);
        $team = $teamNumber === 1 ? $game->getTeam1() : $game->getTeam2();

        return $this->postJson("/game/{$game->getPublicId()}/add-point", [
            'manche_id' => $game->getCurrentManche()->getId(),
            'team_id'   => $team->getId(),
            'type'      => $type,
        ]);
    }

    // Jeton CSRF des formulaires du club, lu dans la page comme le ferait un navigateur
    protected function clubCsrfToken(): string
    {
        $crawler = $this->client->request('GET', '/club');

        return (string) $crawler->filter('input[name="_token"]')->first()->attr('value');
    }

    protected function assertStatus(int $expected): void
    {
        self::assertSame($expected, $this->client->getResponse()->getStatusCode(), (string) substr((string) $this->client->getResponse()->getContent(), 0, 400));
    }
}
