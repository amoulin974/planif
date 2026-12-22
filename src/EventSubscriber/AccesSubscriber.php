<?php

namespace App\EventSubscriber;

use App\Entity\Annee;
use App\Entity\Personne;
use App\Service\Droits;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Une personne connue mais sans droit ni module pour l'année (0.1.2) ne voit que le message
 * « Vous n'avez pas encore accès » ; vérifié à chaque requête (NF1), donc un accès donné ou retiré vaut aussitôt.
 */
final class AccesSubscriber implements EventSubscriberInterface
{
    private const LIBRES = ['pas_encore_acces', 'deconnexion', 'connexion'];

    public function __construct(
        private readonly Security $security,
        private readonly Droits $droits,
        private readonly EntityManagerInterface $em,
        private readonly UrlGeneratorInterface $urls,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        // après le pare-feu (priorité 8), qui a chargé la personne connectée
        return [KernelEvents::REQUEST => ['verifier', 4]];
    }

    public function verifier(RequestEvent $event): void
    {
        $route = $event->getRequest()->attributes->get('_route');
        if (!$event->isMainRequest() || !\is_string($route) || \in_array($route, self::LIBRES, true) || str_starts_with($route, '_')) {
            return;
        }
        $moi = $this->security->getUser();
        $annee = $this->em->getRepository(Annee::class)->findOneBy(['parDefaut' => true]);
        if (!$moi instanceof Personne || !$annee || $this->droits->aUnAcces($moi, $annee)) {
            return;
        }
        $event->setResponse('GET' === $event->getRequest()->getMethod()
            ? new RedirectResponse($this->urls->generate('pas_encore_acces'))
            : new JsonResponse(['erreur' => "Vous n'avez plus accès à la planif : rechargez la page."], 403));
    }
}
