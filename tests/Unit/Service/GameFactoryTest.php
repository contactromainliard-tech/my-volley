<?php

namespace App\Tests\Unit\Service;

use App\Entity\Game;
use App\Entity\Player;
use App\Service\GameFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

final class GameFactoryTest extends TestCase
{
    private GameFactory $factory;

    protected function setUp(): void
    {
        $this->factory = new GameFactory($this->createStub(EntityManagerInterface::class));
    }

    public function testMissingNamesBecomeNumberedPlayersAndTeamIsCompleted(): void
    {
        $players = $this->factory->playersFromNames(['  Alice ', '', 'Bob'], 4);

        self::assertSame(['Alice', 'IC2', 'Bob', 'IC4'], array_map(fn(Player $p) => $p->getName(), $players));
    }

    public function testNamesAreTruncatedTo255Characters(): void
    {
        $players = $this->factory->playersFromNames([str_repeat('é', 300)], 1);

        self::assertSame(255, mb_strlen($players[0]->getName()));
    }

    public function testRulesFromTheFormAreBounded(): void
    {
        $game = $this->factory->createGame(new Request([], [], [], [], [], [], null), null);
        self::assertSame([25, 15, 3], [$game->getSetPoints(), $game->getDecisiveSetPoints(), $game->getSetsToWin()], 'valeurs par défaut');

        $request = new Request([], ['set_points' => '9999', 'decisive_set_points' => '-5', 'sets_to_win' => '42']);
        $game = $this->factory->createGame($request);
        self::assertSame([99, 1, 5], [$game->getSetPoints(), $game->getDecisiveSetPoints(), $game->getSetsToWin()]);
        self::assertSame(Game::STATUS_IN_PROGRESS, $game->getStatus());
    }

    public function testFirstPlayersStartOnCourtTheOthersOnTheBench(): void
    {
        $game = $this->factory->createGame(new Request());
        $team = $this->factory->addTeam($game, 'A', 2);
        $this->factory->addPlayers($game, $team, $this->factory->playersFromNames(['A', 'B', 'C'], 2));
        $this->factory->start($game);

        $lineup = array_map(fn($gp) => [$gp->getPlayer()->getName(), $gp->isOnCourt(), $gp->getPosition()], $team->getGamePlayers()->getValues());
        self::assertSame([['A', true, 1], ['B', true, 2], ['C', false, null]], $lineup);
        self::assertSame($team, $game->getTeam1());
        self::assertSame(1, $game->getCurrentManche()->getNumber());
    }
}
