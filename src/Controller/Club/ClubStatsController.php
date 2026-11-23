<?php

namespace App\Controller\Club;

use App\Entity\ClubTeam;
use App\Service\ClubStats;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

// Statistiques cumulées du club : bilan des équipes et classement des joueurs
final class ClubStatsController extends AbstractClubController
{
    #[Route('/club/stats', name: 'app_club_stats', methods: ['GET'])]
    public function index(Request $request, EntityManagerInterface $entityManager, ClubStats $clubStats): Response
    {
        $club = $this->requireMembership()->getClub();

        // Filtre facultatif : seulement les matchs d'une équipe du club
        $clubTeam = null;
        if ($teamId = $request->query->getInt('team')) {
            $clubTeam = $this->requireInClub($entityManager->getRepository(ClubTeam::class)->find($teamId), $club);
        }

        return $this->render('club/stats.html.twig', [
            'club'        => $club,
            'clubTeam'    => $clubTeam,
            'teamRecords' => $clubStats->teamRecords($club),
            'players'     => $clubStats->playerTotals($club, $clubTeam),
        ]);
    }
}
