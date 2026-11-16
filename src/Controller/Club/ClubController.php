<?php

namespace App\Controller\Club;

use App\Entity\Club;
use App\Entity\ClubMember;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

// Club : création, adhésion par code et gestion des membres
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

        return $this->render('club/index.html.twig', [
            'membership' => $membership,
            'club'       => $membership->getClub(),
        ]);
    }

    #[Route('/club/create', name: 'app_club_create', methods: ['POST'])]
    public function create(Request $request, EntityManagerInterface $entityManager): Response
    {
        $this->requireCsrf($request);
        if ($this->getMembership()) {
            return $this->redirectToRoute('app_club');
        }

        $name = $this->cleanName($request);
        if (!$name) {
            $this->addFlash('error', 'Le nom du club est obligatoire.');

            return $this->redirectToRoute('app_club');
        }

        $club = new Club();
        $club->setName($name);
        $club->setInviteCode($this->uniqueInviteCode($entityManager));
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

        $code = strtoupper(preg_replace('/\s+/', '', (string) $request->request->get('invite_code', '')));
        $club = $code !== '' ? $entityManager->getRepository(Club::class)->findOneBy(['invite_code' => $code]) : null;
        if (!$club) {
            $this->addFlash('error', "Aucun club ne correspond à ce code d'invitation.");

            return $this->redirectToRoute('app_club');
        }

        $this->addMember($entityManager, $club, ClubMember::ROLE_MEMBER);
        $entityManager->flush();

        $this->addFlash('success', 'Bienvenue dans « ' . $club->getName() . ' » !');

        return $this->redirectToRoute('app_club');
    }

    #[Route('/club/rename', name: 'app_club_rename', methods: ['POST'])]
    public function rename(Request $request, EntityManagerInterface $entityManager): Response
    {
        $this->requireCsrf($request);
        $club = $this->requireAdmin()->getClub();

        $name = $this->cleanName($request);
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
        $club->setInviteCode($this->uniqueInviteCode($entityManager));
        $entityManager->flush();
        $this->addFlash('success', "Nouveau code d'invitation généré.");

        return $this->redirectToRoute('app_club');
    }

    #[Route('/club/member/{id}/role', name: 'app_club_member_role', methods: ['POST'])]
    public function changeRole(int $id, Request $request, EntityManagerInterface $entityManager): Response
    {
        $this->requireCsrf($request);
        $admin = $this->requireAdmin();
        $member = $this->findMember($entityManager, $id, $admin->getClub());

        $role = $request->request->get('role') === ClubMember::ROLE_ADMIN ? ClubMember::ROLE_ADMIN : ClubMember::ROLE_MEMBER;
        if ($role === ClubMember::ROLE_MEMBER && $member->isAdmin() && $this->countAdmins($admin->getClub()) <= 1) {
            $this->addFlash('error', 'Le club doit garder au moins un administrateur.');
        } else {
            $member->setRole($role);
            $entityManager->flush();
        }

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

    private function uniqueInviteCode(EntityManagerInterface $entityManager): string
    {
        do {
            $code = Club::generateInviteCode();
        } while ($entityManager->getRepository(Club::class)->findOneBy(['invite_code' => $code]));

        return $code;
    }
}
