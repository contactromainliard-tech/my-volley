<?php

namespace App\Controller\Club;

use App\Entity\Club;
use App\Entity\ClubMember;
use App\Entity\Player;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

// Club : création, adhésion par code (coach ou joueur) et gestion des membres
final class ClubController extends AbstractClubController
{
    #[Route('/club', name: 'app_club', methods: ['GET'])]
    public function index(): Response
    {
        $membership = $this->getMembership();

        // Pas encore de club : créer ou rejoindre
        if (!$membership) {
            return $this->render('club/onboarding.html.twig');
        }

        $club = $membership->getClub();

        return $this->render('club/index.html.twig', [
            'membership'      => $membership,
            'club'            => $club,
            'unlinkedPlayers' => $this->unlinkedPlayers($club),
        ]);
    }

    #[Route('/club/create', name: 'app_club_create', methods: ['POST'])]
    public function create(Request $request, EntityManagerInterface $entityManager): Response
    {
        $this->requireCsrf($request);
        if ($this->getMembership()) {
            return $this->redirectToRoute('app_club');
        }

        $name = $this->clubName($request, $entityManager);
        if (!$name) {
            return $this->redirectToRoute('app_club');
        }

        $club = new Club();
        $club->setName($name);
        $club->setInviteCode($this->uniqueInviteCode($entityManager));
        $club->setPlayerInviteCode($this->uniqueInviteCode($entityManager));
        $club->setCreatedAt(new \DateTime());
        $entityManager->persist($club);

        // Le créateur est administrateur
        $this->addMember($entityManager, $club, ClubMember::ROLE_ADMIN);
        $entityManager->flush();

        $this->addFlash('success', "Club « $name » créé.");

        return $this->redirectToRoute('app_club');
    }

    #[Route('/club/join', name: 'app_club_join', methods: ['POST'])]
    public function join(Request $request, EntityManagerInterface $entityManager): Response
    {
        $this->requireCsrf($request);
        if ($this->getMembership()) {
            return $this->redirectToRoute('app_club');
        }

        // Le code utilisé détermine le rôle : coach ou joueur
        $code = strtoupper(preg_replace('/\s+/', '', (string) $request->request->get('invite_code', '')));
        $repository = $entityManager->getRepository(Club::class);
        $role = ClubMember::ROLE_COACH;
        $club = $code !== '' ? $repository->findOneBy(['invite_code' => $code]) : null;
        if (!$club && $code !== '') {
            $role = ClubMember::ROLE_PLAYER;
            $club = $repository->findOneBy(['player_invite_code' => $code]);
        }
        if (!$club) {
            $this->addFlash('error', "Aucun club ne correspond à ce code d'invitation.");

            return $this->redirectToRoute('app_club');
        }

        $this->addMember($entityManager, $club, $role);
        $entityManager->flush();

        $this->addFlash('success', 'Bienvenue dans « ' . $club->getName() . ' » ' . ($role === ClubMember::ROLE_COACH ? 'en tant que coach' : 'en tant que joueur') . ' !');

        return $this->redirectToRoute('app_club');
    }

    #[Route('/club/rename', name: 'app_club_rename', methods: ['POST'])]
    public function rename(Request $request, EntityManagerInterface $entityManager): Response
    {
        $this->requireCsrf($request);
        $club = $this->requireAdmin()->getClub();

        $name = $this->clubName($request, $entityManager, $club);
        if ($name) {
            $club->setName($name);
            $entityManager->flush();
        }

        return $this->redirectToRoute('app_club');
    }

    #[Route('/club/invite-code', name: 'app_club_invite_code', methods: ['POST'])]
    public function regenerateInviteCode(Request $request, EntityManagerInterface $entityManager): Response
    {
        $this->requireCsrf($request);
        $club = $this->requireAdmin()->getClub();

        // L'ancien code ne fonctionne plus
        if ($request->request->get('code') === ClubMember::ROLE_PLAYER) {
            $club->setPlayerInviteCode($this->uniqueInviteCode($entityManager));
            $this->addFlash('success', 'Nouveau code joueur généré.');
        } else {
            $club->setInviteCode($this->uniqueInviteCode($entityManager));
            $this->addFlash('success', 'Nouveau code coach généré.');
        }
        $entityManager->flush();

        return $this->redirectToRoute('app_club');
    }

    #[Route('/club/member/{id}/role', name: 'app_club_member_role', methods: ['POST'])]
    public function changeRole(int $id, Request $request, EntityManagerInterface $entityManager): Response
    {
        $this->requireCsrf($request);
        $admin = $this->requireAdmin();
        $member = $this->findMember($entityManager, $id, $admin->getClub());

        $role = (string) $request->request->get('role');
        if (!in_array($role, ClubMember::ROLES, true)) {
            throw $this->createNotFoundException();
        }
        if ($role !== ClubMember::ROLE_ADMIN && $member->isAdmin() && $this->countAdmins($admin->getClub()) <= 1) {
            $this->addFlash('error', 'Le club doit garder au moins un administrateur.');
        } else {
            $member->setRole($role);
            $entityManager->flush();
        }

        return $this->redirectToRoute('app_club');
    }

    // Relie un compte à sa fiche joueur (par un coach / admin, ou par le membre lui-même)
    #[Route('/club/member/{id}/player', name: 'app_club_member_player', methods: ['POST'])]
    public function linkPlayer(int $id, Request $request, EntityManagerInterface $entityManager): Response
    {
        $this->requireCsrf($request);
        $membership = $this->requireMembership();
        $club = $membership->getClub();
        $member = $this->findMember($entityManager, $id, $club);

        if ($member !== $membership && !$membership->canManage()) {
            throw $this->createAccessDeniedException();
        }

        $player = null;
        if ($playerId = $request->request->getInt('player_id')) {
            $player = $this->requireInClub($entityManager->getRepository(Player::class)->find($playerId), $club);
            $linkedTo = $entityManager->getRepository(ClubMember::class)->findOneBy(['player' => $player]);
            if ($linkedTo && $linkedTo !== $member) {
                $this->addFlash('error', 'Cette fiche est déjà reliée au compte de ' . $linkedTo->getUser()->getDisplayName() . '.');

                return $this->redirectToRoute('app_club');
            }
        }

        $member->setPlayer($player);
        $entityManager->flush();

        return $this->redirectToRoute('app_club');
    }

    #[Route('/club/member/{id}/remove', name: 'app_club_member_remove', methods: ['POST'])]
    public function removeMember(int $id, Request $request, EntityManagerInterface $entityManager): Response
    {
        $this->requireCsrf($request);
        $admin = $this->requireAdmin();
        $member = $this->findMember($entityManager, $id, $admin->getClub());

        if ($member === $admin) {
            $this->addFlash('error', 'Utilise « Quitter le club » pour partir toi-même.');
        } else {
            $entityManager->remove($member);
            $entityManager->flush();
        }

        return $this->redirectToRoute('app_club');
    }

    #[Route('/club/leave', name: 'app_club_leave', methods: ['POST'])]
    public function leave(Request $request, EntityManagerInterface $entityManager): Response
    {
        $this->requireCsrf($request);
        $membership = $this->requireMembership();
        $club = $membership->getClub();

        if ($club->getMembers()->count() === 1) {
            $this->addFlash('error', 'Tu es le seul membre du club : invite quelqu\'un avant de le quitter.');

            return $this->redirectToRoute('app_club');
        }
        if ($membership->isAdmin() && $this->countAdmins($club) <= 1) {
            $this->addFlash('error', 'Nomme un autre administrateur avant de quitter le club.');

            return $this->redirectToRoute('app_club');
        }

        $entityManager->remove($membership);
        $entityManager->flush();
        $this->addFlash('success', 'Tu as quitté le club.');

        return $this->redirectToRoute('app_club');
    }

    // Nom de club valide et pas déjà pris (majuscules et accents ignorés par la collation de la base)
    private function clubName(Request $request, EntityManagerInterface $entityManager, ?Club $current = null): ?string
    {
        $name = trim((string) $request->request->get('name', ''));
        if ($name === '' || mb_strlen($name) > Club::NAME_MAX_LENGTH) {
            $this->addFlash('error', 'Le nom du club doit faire entre 1 et ' . Club::NAME_MAX_LENGTH . ' caractères.');

            return null;
        }

        $existing = $entityManager->getRepository(Club::class)->findOneBy(['name' => $name]);
        if ($existing && $existing !== $current) {
            $this->addFlash('error', "Un club nommé « {$existing->getName()} » existe déjà : choisis un autre nom.");

            return null;
        }

        return $name;
    }

    /**
     * Fiches joueurs du club pas encore reliées à un compte
     *
     * @return Player[]
     */
    private function unlinkedPlayers(Club $club): array
    {
        $linked = $club->getMembers()->map(fn(ClubMember $m) => $m->getPlayer())->filter(fn($p) => $p !== null);

        return $club->getPlayers()->filter(fn(Player $p) => !$linked->contains($p))->getValues();
    }

    private function addMember(EntityManagerInterface $entityManager, Club $club, string $role): void
    {
        $member = new ClubMember();
        $member->setClub($club);
        $member->setUser($this->getUser());
        $member->setRole($role);
        $member->setJoinedAt(new \DateTime());
        $entityManager->persist($member);
        $club->getMembers()->add($member);
        $this->getUser()->getMemberships()->add($member);
    }

    private function findMember(EntityManagerInterface $entityManager, int $id, Club $club): ClubMember
    {
        $member = $entityManager->getRepository(ClubMember::class)->find($id);

        return $this->requireInClub($member, $club);
    }

    private function countAdmins(Club $club): int
    {
        return $club->getMembers()->filter(fn(ClubMember $m) => $m->isAdmin())->count();
    }

    // Unique parmi les codes coach et joueur de tous les clubs
    private function uniqueInviteCode(EntityManagerInterface $entityManager): string
    {
        $repository = $entityManager->getRepository(Club::class);
        do {
            $code = Club::generateInviteCode();
        } while ($repository->findOneBy(['invite_code' => $code]) || $repository->findOneBy(['player_invite_code' => $code]));

        return $code;
    }
}
