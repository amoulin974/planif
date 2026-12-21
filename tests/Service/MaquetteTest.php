<?php

namespace App\Tests\Service;

use App\Entity\Decoupage;
use App\Entity\ElementMaquette;
use App\Entity\Promotion;
use App\Enum\NatureSeance;
use App\Service\EtatModule;
use App\Tests\AvecDonneesDeDemo;

/**
 * Heures étudiant face à la maquette (3.6.1) : par élément et code Apogée, tous les modules de ce code confondus ;
 * un type aux promotions réunies compte sur l'élément de la promotion qui porte, sinon sur l'élément de chaque promotion.
 */
class MaquetteTest extends AvecDonneesDeDemo
{
    public function testLesModulesDuMemeCodeApogeeSAdditionnent(): void
    {
        $this->connecter('adurand');
        $r301 = $this->etat($this->module('Dév web'))['elements'][0];
        self::assertSame(['R3.01', 'R301-FI', true], [$r301['code'], $r301['apogee'], $r301['porteuse']]);
        // « Atelier web » partage le code R301-FI ; les alternants (R301-FA) ne s'additionnent pas
        self::assertSame(['R3.01 — Atelier web'], array_column($r301['autres'], 'nom'));
        self::assertEquals(['TP' => 3.0], (array) $r301['autres'][0]['heures']);
    }

    public function testUnTypeReuniCompteSurLElementDeLaPromotionQuiPorte(): void
    {
        $em = $this->em();
        $m = $this->module('Dév web');
        $service = static::getContainer()->get(EtatModule::class);
        $ue2 = $em->getRepository(ElementMaquette::class)->findOneBy(['code' => 'UE2']);
        $r301 = $em->getRepository(ElementMaquette::class)->findOneBy(['code' => 'R3.01']);
        self::assertSame([], $service->heuresSurElement($m, $ue2), 'aucune promotion de la LP : rien sur UE2');

        // la LP rejoint le module ; le CM réunit les promotions
        $lp = $em->getRepository(Promotion::class)->findOneBy(['nomCourt' => 'LP DW FA']);
        $m->ajouterPromotion($lp);
        $cm = $m->getTypesSeance()->findFirst(static fn ($i, $t) => NatureSeance::CM === $t->getNature());
        $cm->choisirDecoupage($lp, $lp->getDecoupages()->findFirst(static fn ($i, Decoupage $d) => NatureSeance::CM === $d->getNature()));
        $cm->setReunirPromotions(true);
        $em->flush();

        $cm->setPromotionPorteuse($lp);
        self::assertArrayHasKey('CM', $service->heuresSurElement($m, $ue2), 'la LP porte le CM : il compte sur UE2');
        self::assertArrayNotHasKey('CM', $service->heuresSurElement($m, $r301));

        $cm->setPromotionPorteuse(null); // la première promotion (BUT) porte
        self::assertArrayNotHasKey('CM', $service->heuresSurElement($m, $ue2));
        self::assertArrayHasKey('CM', $service->heuresSurElement($m, $r301));
    }

    public function testLaListeDesModulesSuitLaMemeRegle(): void
    {
        $this->connecter('adurand');
        $crawler = $this->client->request('GET', '/modules');
        $lignes = array_column(json_decode($crawler->filter('#donnees')->text(), true)['lignes'], 'heures', 'nom');

        $etat = $this->etat($this->module('Dév web'));
        $r301 = $etat['elements'][0];
        $atelier = array_sum((array) $r301['autres'][0]['heures']);
        $maquette = array_sum((array) $r301['heures']);
        // « Dév web » et « Atelier web » (R301-FI) affichent le même total ; les alternants (R301-FA) comptent à part
        self::assertSame($lignes['Dév web'], $lignes['Atelier web']);
        self::assertGreaterThan($atelier, $lignes['Dév web'][0]);
        self::assertEquals($maquette, $lignes['Dév web'][1]);
        self::assertLessThan($lignes['Dév web'][0], $lignes['Dév web alternants'][0]);
    }
}
