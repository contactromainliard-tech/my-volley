<?php

namespace App\Service;

// Règles de score du volley, sans base de données (testables unitairement)
final class ScoreRules
{
    // Écart minimal pour gagner un set
    public const MIN_LEAD = 2;

    /**
     * Points à atteindre pour gagner le set en cours.
     * Set décisif : les deux équipes sont à un set de la victoire (inexistant si un seul set suffit)
     */
    public static function targetPoints(int $setsToWin, int $setPoints, int $decisiveSetPoints, int $setsTeam1, int $setsTeam2): int
    {
        $isDecisiveSet = $setsToWin > 1 && $setsTeam1 >= $setsToWin - 1 && $setsTeam2 >= $setsToWin - 1;

        return $isDecisiveSet ? $decisiveSetPoints : $setPoints;
    }

    // Vainqueur du set (1 ou 2), ou 0 tant que le set continue
    public static function setWinner(int $scoreTeam1, int $scoreTeam2, int $targetPoints): int
    {
        if ($scoreTeam1 >= $targetPoints && $scoreTeam1 - $scoreTeam2 >= self::MIN_LEAD) {
            return 1;
        }
        if ($scoreTeam2 >= $targetPoints && $scoreTeam2 - $scoreTeam1 >= self::MIN_LEAD) {
            return 2;
        }

        return 0;
    }

    // Vainqueur du match (1 ou 2), ou 0 tant qu'aucune équipe n'a assez de sets
    public static function matchWinner(int $setsTeam1, int $setsTeam2, int $setsToWin): int
    {
        return match (true) {
            $setsTeam1 >= $setsToWin => 1,
            $setsTeam2 >= $setsToWin => 2,
            default                  => 0,
        };
    }

    // Rotation quand l'équipe récupère le service : chaque joueur avance d'un poste (2 → 1, 1 → N)
    public static function rotate(int $position, int $courtSize): int
    {
        return ($position - 2 + $courtSize) % $courtSize + 1;
    }
}
