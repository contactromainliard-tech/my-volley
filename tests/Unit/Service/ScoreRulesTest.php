<?php

namespace App\Tests\Unit\Service;

use App\Service\ScoreRules;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ScoreRulesTest extends TestCase
{
    public static function setScores(): iterable
    {
        yield 'set en cours'                 => [24, 23, 25, 0];
        yield '25-23 : équipe 1'             => [25, 23, 25, 1];
        yield '23-25 : équipe 2'             => [23, 25, 25, 2];
        yield '25-24 : pas d\'écart de 2'    => [25, 24, 25, 0];
        yield '26-24 : prolongation gagnée'  => [26, 24, 25, 1];
        yield '30-31 : prolongation en cours'=> [30, 31, 25, 0];
        yield '30-32 : prolongation gagnée'  => [30, 32, 25, 2];
        yield 'set décisif à 15'             => [15, 13, 15, 1];
        yield 'set en 1 point'               => [1, 0, 1, 0];
        yield 'set en 1 point avec écart'    => [2, 0, 1, 1];
    }

    #[DataProvider('setScores')]
    public function testSetWinner(int $score1, int $score2, int $target, int $expected): void
    {
        self::assertSame($expected, ScoreRules::setWinner($score1, $score2, $target));
    }

    public function testDecisiveSetOnlyWhenBothTeamsAreOneSetAway(): void
    {
        // 3 sets gagnants : décisif à 2-2 seulement
        self::assertSame(25, ScoreRules::targetPoints(3, 25, 15, 0, 0));
        self::assertSame(25, ScoreRules::targetPoints(3, 25, 15, 2, 1));
        self::assertSame(15, ScoreRules::targetPoints(3, 25, 15, 2, 2));
        // 2 sets gagnants : décisif à 1-1
        self::assertSame(15, ScoreRules::targetPoints(2, 25, 15, 1, 1));
        // Un seul set : jamais de set décisif
        self::assertSame(25, ScoreRules::targetPoints(1, 25, 15, 0, 0));
    }

    public function testMatchWinner(): void
    {
        self::assertSame(0, ScoreRules::matchWinner(2, 2, 3));
        self::assertSame(1, ScoreRules::matchWinner(3, 1, 3));
        self::assertSame(2, ScoreRules::matchWinner(0, 3, 3));
        self::assertSame(1, ScoreRules::matchWinner(1, 0, 1));
    }

    public function testRotationMovesEachPlayerOnePositionForward(): void
    {
        // 6 joueurs : 2 → 1, 1 → 6, 6 → 5…
        self::assertSame(1, ScoreRules::rotate(2, 6));
        self::assertSame(6, ScoreRules::rotate(1, 6));
        self::assertSame(5, ScoreRules::rotate(6, 6));
        // La rotation complète ramène chacun à son poste de départ
        foreach (range(1, 6) as $start) {
            $position = $start;
            for ($i = 0; $i < 6; $i++) {
                $position = ScoreRules::rotate($position, 6);
            }
            self::assertSame($start, $position);
        }
        // Un seul joueur reste au poste 1
        self::assertSame(1, ScoreRules::rotate(1, 1));
    }
}
