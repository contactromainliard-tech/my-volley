<?php

namespace App\Controller\Club;

use App\Entity\Club;
use App\Entity\ClubMember;
use App\Entity\User;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;

// Outils communs aux pages du club : club du compte connecté, droits et protection CSRF
abstract class AbstractClubController extends AbstractController
{
    protected function getMembership(): ?ClubMember
    {
        $user = $this->getUser();

        return $user instanceof User ? $user->getMembership() : null;
    }

    protected function requireMembership(): ClubMember
    {
        $membership = $this->getMembership();
        if (!$membership) {
            throw $this->createAccessDeniedException('Aucun club');
        }

        return $membership;
    }

    // Admin ou coach : peut modifier équipes, joueurs et matchs
    protected function requireCoach(): ClubMember
    {
        $membership = $this->requireMembership();
        if (!$membership->canManage()) {
            throw $this->createAccessDeniedException('Réservé aux coachs et administrateurs du club');
        }

        return $membership;
    }

    protected function requireAdmin(): ClubMember
    {
        $membership = $this->requireMembership();
        if (!$membership->isAdmin()) {
            throw $this->createAccessDeniedException('Réservé aux administrateurs du club');
        }

        return $membership;
    }

    protected function requireCsrf(Request $request): void
    {
        if (!$this->isCsrfTokenValid('club', $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide');
        }
    }

    /**
     * Vérifie qu'une entité appartient bien au club de l'utilisateur (sinon 404)
     *
     * @template T of object
     * @param T|null $entity
     * @return T
     */
    protected function requireInClub(?object $entity, Club $club): object
    {
        if (!$entity || !method_exists($entity, 'getClub') || $entity->getClub() !== $club) {
            throw $this->createNotFoundException();
        }

        return $entity;
    }

    protected function cleanName(Request $request, string $field = 'name'): ?string
    {
        $name = trim((string) $request->request->get($field, ''));

        return ($name === '' || mb_strlen($name) > 255) ? null : $name;
    }

    protected function cleanNumber(Request $request): ?int
    {
        $number = trim((string) $request->request->get('number', ''));

        return ($number === '' || !ctype_digit($number) || (int) $number > 999) ? null : (int) $number;
    }
}
