<?php

namespace App\Tests\Service;

use App\Service\MenuPrincipal;
use App\Tests\AvecDonneesDeDemo;

/** Menu principal (22/12/2026) : seules les entrées dont l'écran existe, selon les droits, avec la page courante. */
final class MenuPrincipalTest extends AvecDonneesDeDemo
{
    public function testSeulsLesEcransRealisesApparaissent(): void
    {
        $menu = static::getContainer()->get(MenuPrincipal::class);
        $e = $menu->entrees($this->personne('bmartin'), 'module');
        self::assertSame(['modules', 'maquettes'], array_column($e, 'id'));
        self::assertTrue($e[0]['ici'], "l'écran d'un module relève de l'entrée Modules");
        self::assertSame('/modules', $menu->accueil($this->personne('bmartin')));
        self::assertSame('/annees', $menu->changerAnnee($this->personne('bmartin')), 'chacun choisit son année de travail');
        self::assertNull($menu->aide());
    }

    public function testLaPageDeConnexionNAPasDeMenu(): void
    {
        $this->client->request('GET', '/connexion');
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('#mp');
    }

    public function testLaListeDesModulesPorteLeMenu(): void
    {
        $this->connecter('bmartin');
        $this->client->request('GET', '/modules');
        self::assertSelectorExists('a.mp-evitement[href="#contenu"]');
        self::assertSelectorTextContains('#mp a[aria-current="page"]', 'Modules');
        self::assertSelectorTextContains('#mp .mp-annee', '2026-2027');
        self::assertSelectorExists('#mp-s-perso a[href="/deconnexion"]');
    }
}
