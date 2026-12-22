<?php

namespace App\Twig;

use App\Entity\Annee;
use App\Entity\Personne;
use App\Service\MenuPrincipal;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/** Donne au gabarit _menu.html.twig le menu principal de la personne connectée. */
final class MenuExtension extends AbstractExtension
{
    public function __construct(
        private readonly MenuPrincipal $menu,
        private readonly RequestStack $requetes,
        private readonly EntityManagerInterface $em,
    ) {
    }

    public function getFunctions(): array
    {
        return [new TwigFunction('menu_principal', $this->menuPrincipal(...))];
    }

    /** @return array<string, mixed> */
    public function menuPrincipal(Personne $p): array
    {
        $route = $this->requetes->getCurrentRequest()?->attributes->get('_route');
        $annee = $this->em->getRepository(Annee::class)->findOneBy(['parDefaut' => true]);

        return [
            'entrees' => $this->menu->entrees($p, $route),
            'accueil' => $this->menu->accueil($p),
            'responsable' => MenuPrincipal::estResponsable($p),
            'annee' => $annee?->getCode(),
            'changer_annee' => $this->menu->changerAnnee($p),
            'aide' => $this->menu->aide(),
        ];
    }
}
