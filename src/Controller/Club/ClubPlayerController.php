<?php

namespace App\Controller\Club;

use App\Entity\Player;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

// Joueurs permanents du club
final class ClubPlayerController extends AbstractClubController
{
    #[Route('/club/player/new', name: 'app_club_player_new', methods: ['POST'])]
    public function create(Request $request, EntityManagerInterface $entityManager): Response
    {
        $this->requireCsrf($request);
        $club = $this->requireMembership()->getClub();

        $name = $this->cleanName($request);
        if (!$name) {
            $this->addFlash('error', 'Le nom du joueur est obligatoire.');

            return $this->redirectToRoute('app_club');
        }

        $player = new Player();
        $player->setName($name);
        $player->setNumber($this->cleanNumber($request));
        $player->setClub($club);
        $entityManager->persist($player);
        $entityManager->flush();

        return $this->redirect($this->generateUrl('app_club') . '#joueurs');
    }

    #[Route('/club/player/{id}', name: 'app_club_player', methods: ['GET', 'POST'], requirements: ['id' => '\d+'])]
    public function edit(int $id, Request $request, EntityManagerInterface $entityManager): Response
    {
        $player = $this->findPlayer($entityManager, $id);

        if ($request->isMethod('POST')) {
            $this->requireCsrf($request);
            $name = $this->cleanName($request);
            if (!$name) {
                $this->addFlash('error', 'Le nom du joueur est obligatoire.');
            } else {
                $player->setName($name);
                $player->setNumber($this->cleanNumber($request));
                $entityManager->flush();
                $this->addFlash('success', 'Joueur enregistré.');

                return $this->redirect($this->generateUrl('app_club') . '#joueurs');
            }
        }

        return $this->render('club/player.html.twig', [
            'player' => $player,
        ]);
    }

    #[Route('/club/player/{id}/delete', name: 'app_club_player_delete', methods: ['POST'])]
    public function delete(int $id, Request $request, EntityManagerInterface $entityManager): Response
    {
        $this->requireCsrf($request);
        $player = $this->findPlayer($entityManager, $id);

        // Un joueur qui a déjà joué garde son historique : on ne le supprime pas
        if (!$player->getGamePlayers()->isEmpty()) {
            $this->addFlash('error', 'Ce joueur a déjà participé à des matchs : il ne peut pas être supprimé.');

            return $this->redirectToRoute('app_club_player', ['id' => $id]);
        }

        foreach ($player->getClubTeams() as $team) {
            $team->removePlayer($player);
        }
        $entityManager->remove($player);
        $entityManager->flush();
        $this->addFlash('success', 'Joueur « ' . $player->getName() . ' » supprimé.');

        return $this->redirect($this->generateUrl('app_club') . '#joueurs');
    }

    private function findPlayer(EntityManagerInterface $entityManager, int $id): Player
    {
        $club = $this->requireMembership()->getClub();

        return $this->requireInClub($entityManager->getRepository(Player::class)->find($id), $club);
    }
}
