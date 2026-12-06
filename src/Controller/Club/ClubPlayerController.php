<?php

namespace App\Controller\Club;

use App\Entity\Player;
use App\Service\ClubStats;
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
        $club = $this->requireCoach()->getClub();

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
    public function edit(int $id, Request $request, EntityManagerInterface $entityManager, ClubStats $clubStats): Response
    {
        $player = $this->findPlayer($entityManager, $id);

        if ($request->isMethod('POST')) {
            $this->requireCsrf($request);
            $this->requireCoach();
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

        // Détail par match et cumul sur tous les matchs du club
        $matches = $clubStats->playerMatches($player);
        $totals = [];
        foreach (['ace', 'attack', 'block', 'points', 'fault_service', 'fault_attack', 'fault', 'faults', 'team_points'] as $key) {
            $totals[$key] = array_sum(array_column($matches, $key));
        }
        $totals['played'] = count($matches);
        $totals['wins'] = count(array_filter($matches, fn($m) => $m['won'] === true));
        // Sur l'ensemble de ses matchs : part des points de son équipe, et efficacité
        $totals['team_share'] = ClubStats::percent($totals['points'], $totals['team_points']);
        $totals['efficiency'] = ClubStats::percent($totals['points'], $totals['points'] + $totals['faults']);

        return $this->render('club/player.html.twig', [
            'player'  => $player,
            'matches' => $matches,
            'totals'  => $totals,
        ]);
    }

    #[Route('/club/player/{id}/delete', name: 'app_club_player_delete', methods: ['POST'])]
    public function delete(int $id, Request $request, EntityManagerInterface $entityManager): Response
    {
        $this->requireCsrf($request);
        $this->requireCoach();
        $player = $this->findPlayer($entityManager, $id);

        // Un joueur qui a déjà joué garde son historique : on ne le supprime pas
        if (!$player->getGamePlayers()->isEmpty()) {
            $this->addFlash('error', 'Ce joueur a déjà participé à des matchs : il ne peut pas être supprimé.');

            return $this->redirectToRoute('app_club_player', ['id' => $id]);
        }

        foreach ($player->getClubTeams() as $team) {
            $team->removePlayer($player);
        }
        // Le compte éventuellement relié à cette fiche n'a plus de fiche
        foreach ($player->getClub()->getMembers() as $member) {
            if ($member->getPlayer() === $player) {
                $member->setPlayer(null);
            }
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
