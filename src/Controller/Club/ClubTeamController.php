<?php

namespace App\Controller\Club;

use App\Entity\ClubTeam;
use App\Entity\Player;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

// Équipes permanentes du club et leur effectif
final class ClubTeamController extends AbstractClubController
{
    #[Route('/club/team/new', name: 'app_club_team_new', methods: ['POST'])]
    public function create(Request $request, EntityManagerInterface $entityManager): Response
    {
        $this->requireCsrf($request);
        $club = $this->requireCoach()->getClub();

        $name = $this->cleanName($request);
        if (!$name) {
            $this->addFlash('error', "Le nom de l'équipe est obligatoire.");

            return $this->redirectToRoute('app_club');
        }

        $team = new ClubTeam();
        $team->setClub($club);
        $team->setName($name);
        $entityManager->persist($team);
        $entityManager->flush();

        return $this->redirectToRoute('app_club_team', ['id' => $team->getId()]);
    }

    #[Route('/club/team/{id}', name: 'app_club_team', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function show(int $id, EntityManagerInterface $entityManager): Response
    {
        $club = $this->requireMembership()->getClub();
        $team = $this->findTeam($entityManager, $id);

        // Joueurs du club pas encore dans cette équipe
        $otherPlayers = $club->getPlayers()->filter(fn(Player $p) => !$team->getPlayers()->contains($p));

        return $this->render('club/team.html.twig', [
            'club'         => $club,
            'team'         => $team,
            'otherPlayers' => $otherPlayers,
        ]);
    }

    #[Route('/club/team/{id}/rename', name: 'app_club_team_rename', methods: ['POST'])]
    public function rename(int $id, Request $request, EntityManagerInterface $entityManager): Response
    {
        $this->requireCsrf($request);
        $this->requireCoach();
        $team = $this->findTeam($entityManager, $id);

        $name = $this->cleanName($request);
        if ($name) {
            $team->setName($name);
            $entityManager->flush();
        }

        return $this->redirectToRoute('app_club_team', ['id' => $id]);
    }

    #[Route('/club/team/{id}/delete', name: 'app_club_team_delete', methods: ['POST'])]
    public function delete(int $id, Request $request, EntityManagerInterface $entityManager): Response
    {
        $this->requireCsrf($request);
        $this->requireCoach();
        $team = $this->findTeam($entityManager, $id);

        // Les joueurs restent dans le club, seule l'équipe disparaît
        $entityManager->remove($team);
        $entityManager->flush();
        $this->addFlash('success', 'Équipe « ' . $team->getName() . ' » supprimée.');

        return $this->redirectToRoute('app_club');
    }

    #[Route('/club/team/{id}/players/add', name: 'app_club_team_add_player', methods: ['POST'])]
    public function addPlayer(int $id, Request $request, EntityManagerInterface $entityManager): Response
    {
        $this->requireCsrf($request);
        $club = $this->requireCoach()->getClub();
        $team = $this->findTeam($entityManager, $id);

        // Joueur existant du club, ou nouveau joueur créé à la volée
        $playerId = $request->request->getInt('player_id');
        if ($playerId) {
            $player = $this->requireInClub($entityManager->getRepository(Player::class)->find($playerId), $club);
        } else {
            $name = $this->cleanName($request);
            if (!$name) {
                $this->addFlash('error', 'Le nom du joueur est obligatoire.');

                return $this->redirectToRoute('app_club_team', ['id' => $id]);
            }
            $player = new Player();
            $player->setName($name);
            $player->setNumber($this->cleanNumber($request));
            $player->setClub($club);
            $entityManager->persist($player);
        }

        $team->addPlayer($player);
        $entityManager->flush();

        return $this->redirectToRoute('app_club_team', ['id' => $id]);
    }

    #[Route('/club/team/{id}/players/{playerId}/remove', name: 'app_club_team_remove_player', methods: ['POST'])]
    public function removePlayer(int $id, int $playerId, Request $request, EntityManagerInterface $entityManager): Response
    {
        $this->requireCsrf($request);
        $club = $this->requireCoach()->getClub();
        $team = $this->findTeam($entityManager, $id);
        $player = $this->requireInClub($entityManager->getRepository(Player::class)->find($playerId), $club);

        // Retiré de l'équipe seulement : le joueur reste dans le club
        $team->removePlayer($player);
        $entityManager->flush();

        return $this->redirectToRoute('app_club_team', ['id' => $id]);
    }

    private function findTeam(EntityManagerInterface $entityManager, int $id): ClubTeam
    {
        $club = $this->requireMembership()->getClub();

        return $this->requireInClub($entityManager->getRepository(ClubTeam::class)->find($id), $club);
    }
}
