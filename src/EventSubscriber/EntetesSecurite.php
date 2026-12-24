<?php

namespace App\EventSubscriber;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/** En-têtes de sécurité des pages : scripts du site seulement, pas d'affichage dans un cadre, HTTPS retenu par le navigateur. */
final class EntetesSecurite implements EventSubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::RESPONSE => 'ajouter'];
    }

    public function ajouter(ResponseEvent $event): void
    {
        $route = (string) $event->getRequest()->attributes->get('_route');
        if (!$event->isMainRequest() || str_starts_with($route, '_')) { // barre de débogage de Symfony
            return;
        }
        $h = $event->getResponse()->headers;
        // style en ligne admis : largeurs et couleurs calculées par les écrans
        $h->set('Content-Security-Policy', "default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; object-src 'none'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'");
        $h->set('X-Frame-Options', 'DENY');
        $h->set('X-Content-Type-Options', 'nosniff');
        $h->set('Referrer-Policy', 'same-origin');
        if ($event->getRequest()->isSecure()) {
            $h->set('Strict-Transport-Security', 'max-age=31536000');
        }
        header_remove('X-Powered-By');
    }
}
