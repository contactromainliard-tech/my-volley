<?php

namespace App\Tests\Unit\Service;

use App\Entity\Game;
use App\Entity\GamePlayer;
use App\Entity\Manche;
use App\Entity\Player;
use App\Entity\Team;
use App\Service\ScoreKeeper;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;

// Déroulé d'un match avec des entités en mémoire (la base est simulée)
final class ScoreKeeperTest extends TestCase
{
    private ScoreKeeper $keeper;
    private Game $game;
    private Team $team1;
    private Team $team2;

    protected function setUp(): void
    {
        $this->keeper = new ScoreKeeper($this->createStub(EntityManagerInterface::class));
        $this->game = $this->newGame(setPoints: 3, decisivePoints: 2, setsToWin: 2);
    }

    public function testPointUpdatesScoreAndService(): void
    {
        $manche = $this->game->getCurrentManche();
        $this->keeper->addPoint($this->game, $manche, $this->team1, null, null, 'ace');

        self::assertSame(1, $manche->getScoreTeam1());
        self::assertSame(0, $manche->getScoreTeam2());
        self::assertSame($this->team1, $this->game->getServiceTeam());
        self::assertSame(1, $manche->getPoints()->first()->getSequenceNumber());
    }

    public function testTeamRotatesWhenItWinsBackTheService(): void
    {
        $this->game->setServiceTeam($this->team1);
        $positions = fn(Team $t) => array_map(fn(GamePlayer $gp) => $gp->getPosition(), $t->getGamePlayers()->getValues());
        self::assertSame([1, 2, 3], $positions($this->team2));

        // L'équipe 2 récupère le service : ses joueurs tournent, l'équipe 1 ne bouge pas
        $this->point($this->team2);
        self::assertSame([3, 1, 2], $positions($this->team2));
        self::assertSame([1, 2, 3], $positions($this->team1));

        // Point suivant sur son propre service : pas de rotation
        $this->point($this->team2);
        self::assertSame([3, 1, 2], $positions($this->team2));
    }

    public function testSetNeedsTwoPointsLeadThenNextSetStartsWithOtherServer(): void
    {
        $this->game->getCurrentManche()->setStartingServiceTeam($this->team1);
        $first = $this->game->getCurrentManche();
        // 2-2 puis 3-2 : pas d'écart, le set continue
        foreach ([1, 2, 1, 2, 1] as $t) {
            $this->point($t === 1 ? $this->team1 : $this->team2);
        }
        self::assertFalse($first->isFinished());

        // 4-2 : set gagné, un nouveau set s'ouvre, servi par l'autre équipe
        $this->point($this->team1);
        self::assertTrue($first->isFinished());
        self::assertSame($this->team1, $first->getWinnerTeam());
        $second = $this->game->getCurrentManche();
        self::assertNotSame($first, $second);
        self::assertSame(2, $second->getNumber());
        self::assertSame($this->team2, $second->getStartingServiceTeam());
        self::assertSame($this->team2, $this->game->getServiceTeam());
        self::assertSame(['score_team1' => 0, 'score_team2' => 0, 'sets_team1' => 1, 'sets_team2' => 0],
            array_intersect_key($this->keeper->state($this->game), array_flip(['score_team1', 'score_team2', 'sets_team1', 'sets_team2'])));
    }

    public function testDecisiveSetUsesItsOwnTargetAndEndsTheMatch(): void
    {
        $this->winSet($this->team1);
        $this->winSet($this->team2);
        // 1-1 : set décisif en 2 points
        $this->point($this->team2);
        $this->point($this->team2);

        self::assertTrue($this->game->isFinished());
        self::assertSame($this->team2, $this->game->getWinnerTeam());
        self::assertNull($this->game->getCurrentManche());
        self::assertSame(3, $this->game->getManches()->count());
        self::assertSame('finished', $this->keeper->state($this->game)['game_status']);
    }

    public function testRollbackCancelsOnlyTheLastPoint(): void
    {
        $this->point($this->team1);
        $this->point($this->team2);
        $cancelled = $this->keeper->rollback($this->game);

        $manche = $this->game->getCurrentManche();
        self::assertTrue($cancelled->isCancelled());
        self::assertNotNull($cancelled->getCancelledAt());
        self::assertSame($this->team2, $cancelled->getTeam());
        self::assertSame([1, 0], [$manche->getScoreTeam1(), $manche->getScoreTeam2()]);
        self::assertCount(2, $manche->getPoints(), 'le point annulé reste en base pour l\'historique');
    }

    public function testRollbackWithoutPointReturnsNull(): void
    {
        self::assertNull($this->keeper->rollback($this->game));
    }

    public function testContinueReopensAFinishedMatch(): void
    {
        $this->winSet($this->team1);
        $this->winSet($this->team1);
        self::assertTrue($this->game->isFinished());

        $manche = $this->keeper->continueGame($this->game);
        self::assertFalse($this->game->isFinished());
        self::assertNull($this->game->getWinnerTeam());
        self::assertSame($manche, $this->game->getCurrentManche());
        self::assertSame(3, $manche->getNumber());
        self::assertNotNull($manche->getStartingServiceTeam());
    }

    // ── Outils ─────────────────────────────────────────────────────────────

    private function newGame(int $setPoints, int $decisivePoints, int $setsToWin): Game
    {
        $game = (new Game())->setStatus(Game::STATUS_IN_PROGRESS)->setCreatedAt(new \DateTime())
            ->setSetPoints($setPoints)->setDecisiveSetPoints($decisivePoints)->setSetsToWin($setsToWin);
        foreach ([1, 2] as $n) {
            $team = (new Team())->setName("Équipe $n")->setCourtSize(3);
            $game->addTeam($team);
            foreach (range(1, 3) as $position) {
                $gamePlayer = (new GamePlayer())->setPlayer((new Player())->setName("J$n-$position"))->setIsOnCourt(true)->setPosition($position);
                $team->addGamePlayer($gamePlayer);
                $game->addGamePlayer($gamePlayer);
            }
            $n === 1 ? $this->team1 = $team : $this->team2 = $team;
        }
        Manche::start($game, 1);

        return $game;
    }

    private function point(Team $team): void
    {
        $this->keeper->addPoint($this->game, $this->game->getCurrentManche(), $team, null, null, 'attack');
    }

    private function winSet(Team $team): void
    {
        $manche = $this->game->getCurrentManche();
        while (!$manche->isFinished()) {
            $this->point($team);
        }
    }
}
