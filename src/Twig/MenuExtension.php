<?php

namespace App\Twig;

use App\Entity\Personne;
use App\Service\AnneeTravail;
use App\Service\MenuPrincipal;
use Symfony\Component\HttpFoundation\RequestStack;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/** Donne au gabarit _menu.html.twig le menu principal de la personne connectée. */
final class MenuExtension extends AbstractExtension
{
    public function __construct(
        private readonly MenuPrincipal $menu,
        private readonly RequestStack $requetes,
        private readonly AnneeTravail $annees,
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
        $annee = $this->annees->courante();

        return [
            'entrees' => $this->menu->entrees($p, $route),
            'accueil' => $this->menu->accueil($p),
            'responsable' => $this->menu->estResponsable($p),
            'annee' => $annee?->getCode(),
            'autre_annee' => $annee && !$annee->isParDefaut(),
            'annee_close' => (bool) $annee?->isClose(),
            'changer_annee' => $this->menu->changerAnnee($p),
            'aide' => $this->menu->aide(),
        ];
    }
}
