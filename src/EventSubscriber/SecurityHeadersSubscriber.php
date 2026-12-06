<?php

namespace App\EventSubscriber;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

// En-têtes de sécurité HTTP ajoutés à toutes les réponses
final class SecurityHeadersSubscriber implements EventSubscriberInterface
{
    /**
     * Seules les ressources du site sont autorisées (aucun service tiers).
     * Les scripts et styles inline des templates restent permis ; les données saisies sont
     * échappées par Twig à l'affichage.
     */
    public const CONTENT_SECURITY_POLICY = "default-src 'self'; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline'; "
        . "img-src 'self' data:; font-src 'self'; connect-src 'self'; object-src 'none'; base-uri 'self'; "
        . "form-action 'self'; frame-ancestors 'none'";

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::RESPONSE => 'onKernelResponse'];
    }

    public function onKernelResponse(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $headers = $event->getResponse()->headers;
        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('X-Frame-Options', 'DENY');
        $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=()');
        $headers->set('Cross-Origin-Opener-Policy', 'same-origin');

        // Politique par défaut, sauf si la page en définit une plus stricte (tableau de marque)
        // et sauf pour la barre de debug Symfony (dev), qui a ses propres besoins
        $path = $event->getRequest()->getPathInfo();
        if (!$headers->has('Content-Security-Policy') && !str_starts_with($path, '/_wdt') && !str_starts_with($path, '/_profiler')) {
            $headers->set('Content-Security-Policy', self::CONTENT_SECURITY_POLICY);
        }
    }
}
