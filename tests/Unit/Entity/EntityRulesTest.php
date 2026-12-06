<?php

namespace App\Tests\Unit\Entity;

use App\Entity\Club;
use App\Entity\ClubMember;
use App\Entity\Game;
use App\Entity\GamePlayer;
use App\Entity\Manche;
use App\Entity\Player;
use App\Entity\Point;
use App\Entity\Team;
use App\Service\ClubStats;
use PHPUnit\Framework\TestCase;

final class EntityRulesTest extends TestCase
{
    public function testInviteCodeIsUnambiguousAndRandom(): void
    {
        $codes = [];
        for ($i = 0; $i < 200; $i++) {
            $code = Club::generateInviteCode();
            self::assertMatchesRegularExpression('/^[A-HJ-NP-Z2-9]{8}$/', $code, 'sans 0, O, 1 ni I');
            $codes[$code] = true;
        }
        self::assertCount(200, $codes, 'codes tirés au hasard : pas de doublon sur 200 tirages');
    }

    public function testClubRoles(): void
    {
        $admin  = (new ClubMember())->setRole(ClubMember::ROLE_ADMIN);
        $coach  = (new ClubMember())->setRole(ClubMember::ROLE_COACH);
        $player = (new ClubMember())->setRole(ClubMember::ROLE_PLAYER);

        self::assertTrue($admin->canManage() && $admin->isAdmin());
        self::assertTrue($coach->canManage());
        self::assertFalse($coach->isAdmin());
        self::assertFalse($player->canManage(), 'un compte joueur ne modifie rien');
        self::assertSame(ClubMember::ROLE_PLAYER, (new ClubMember())->getRole(), 'rôle le moins privilégié par défaut');
    }

    public function testCourtSizeIsBounded(): void
    {
        self::assertSame(1, (new Team())->setCourtSize(0)->getCourtSize());
        self::assertSame(6, (new Team())->setCourtSize(12)->getCourtSize());
        self::assertSame(4, (new Team())->setCourtSize(4)->getCourtSize());
    }

    public function testPointTypes(): void
    {
        self::assertSame(['ace', 'attack', 'block', 'fault', 'fault_service', 'fault_attack'], Point::TYPES);
        self::assertTrue(Point::isFaultType('fault_service'));
        self::assertFalse(Point::isFaultType('ace'));
        self::assertFalse(Point::isFaultType("ace' OR 1=1"));
    }

    public function testGameOwnershipChecks(): void
    {
        $game = new Game();
        $other = new Game();
        $team = new Team();
        $game->addTeam($team);
        $foreignTeam = new Team();
        $other->addTeam($foreignTeam);
        $manche = Manche::start($game, 1);
        $foreignManche = Manche::start($other, 1);

        self::assertTrue($game->hasTeam($team));
        self::assertFalse($game->hasTeam($foreignTeam));
        self::assertFalse($game->hasTeam(null));
        self::assertTrue($game->hasManche($manche));
        self::assertFalse($game->hasManche($foreignManche));

        $player = new Player();
        $gamePlayer = (new GamePlayer())->setPlayer($player);
        $team->addGamePlayer($gamePlayer);
        $game->addGamePlayer($gamePlayer);
        self::assertSame($gamePlayer, $game->findGamePlayer($player));
        self::assertSame($gamePlayer, $game->findGamePlayer($player, $team));
        self::assertNull($game->findGamePlayer($player, $foreignTeam));
        self::assertNull($other->findGamePlayer($player));
    }

    public function testMancheCountsOnlyActivePoints(): void
    {
        $game = new Game();
        $team = new Team();
        $game->addTeam($team);
        $manche = Manche::start($game, 1);
        $manche->addPoint((new Point())->setTeam($team)->setIsCancelled(false));
        $manche->addPoint((new Point())->setTeam($team)->setIsCancelled(false)->cancel());

        self::assertSame(1, $manche->countPointsFor($team));
        self::assertSame(0, $manche->countPointsFor(null));
        self::assertSame(1, $manche->getActivePoints()->count());
    }

    public function testDisplayedMancheFallsBackToLastPlayedSet(): void
    {
        $game = new Game();
        $first = Manche::start($game, 1)->setStatus(Manche::STATUS_FINISHED);
        self::assertNull($game->getCurrentManche());
        self::assertSame($first, $game->getDisplayedManche());

        $second = Manche::start($game, 2);
        self::assertSame($second, $game->getCurrentManche());
    }

    public function testPercent(): void
    {
        self::assertSame(50, ClubStats::percent(1, 2));
        self::assertSame(33, ClubStats::percent(1, 3));
        self::assertNull(ClubStats::percent(3, 0), 'pas de division par zéro');
    }
}
