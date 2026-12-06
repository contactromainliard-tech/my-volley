<?php

namespace App\EventSubscriber;

use App\Entity\Game;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

// Un match du club n'est visible et modifiable que par les membres de ce club ;
// les matchs rapides (sans club) restent publics
final class GameAccessSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private Security $security,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        // Après le routeur et le pare-feu, pour connaître la route et l'utilisateur
        return [KernelEvents::REQUEST => ['onKernelRequest', 0]];
    }

    public function onKernelRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        // Toutes les routes d'une partie portent son identifiant public dans l'URL
        $publicId = $event->getRequest()->attributes->get('publicId');
        if (!is_string($publicId)) {
            return;
        }

        $game = $this->entityManager->getRepository(Game::class)->findOneBy(['publicId' => $publicId]);
        $club = $game?->getClub();
        if (!$club) {
            return;
        }

        $user = $this->security->getUser();
        $membership = $user instanceof User
            ? $user->getMemberships()->filter(fn($m) => $m->getClub() === $club)->first() ?: null
            : null;
        if (!$membership) {
            // Non connecté : renvoi vers la connexion ; connecté hors du club : 403
            throw new AccessDeniedException('Match réservé aux membres du club');
        }

        // Compte joueur : consultation seulement, toute saisie (POST) est refusée
        if (!$membership->canManage() && !$event->getRequest()->isMethodSafe()) {
            throw new AccessDeniedException('Saisie réservée aux coachs et administrateurs du club');
        }
    }
}
