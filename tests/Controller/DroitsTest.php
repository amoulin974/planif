<?php

namespace App\Tests\Controller;

use App\Entity\Affectation;
use App\Enum\DomaineDroit;
use App\Service\Droits;
use App\Tests\AvecDonneesDeDemo;

/** Droits vérifiés par le serveur à chaque requête (NF1), quoi que fasse le navigateur. */
class DroitsTest extends AvecDonneesDeDemo
{
    public function testSansConnexionOnArriveSurLaPageDeConnexion(): void
    {
        $this->client->request('GET', '/modules/' . $this->module('Dév web')->getId());
        self::assertResponseRedirects('/connexion');
    }

    public function testQuiNEnseignePasDansLeModuleLeVoitEnLectureSeule(): void
    {
        $this->connecter('groux');
        $m = $this->module('Dév web');
        $e = $this->etat($m);
        self::assertSame("vous n'enseignez pas dans ce module", $e['lecture']);
        self::assertStringContainsString('responsable du pôle Développement', $e['lectureAide']);

        $cle = '2026-12-07|' . $this->idEnseignant($e, 'A. Durand') . '|' . $this->idType($e, 'CM', 1.5);
        foreach (['cases' => ['cases' => [['cle' => $cle, 'n' => 1, 'v' => 0]]], 'semaines' => ['semaines' => [['s' => '2026-12-07', 'plan' => 'x']]], 'entete' => ['version' => $e['versionEntete']]] as $route => $corps) {
            [$statut, $r] = $this->json("/modules/{$m->getId()}/$route", $corps);
            self::assertSame(403, $statut, $route);
            self::assertStringStartsWith('Lecture seule', $r['erreur']);
        }
        self::assertArrayNotHasKey($cle, $this->etat($m)['cases']);
    }

    public function testLAdministrateurModifieTousLesModules(): void
    {
        $this->connecter('ilambert');
        $e = $this->etat($this->module('Dév web'));
        self::assertNull($e['lecture']);
        $cle = '2026-12-07|' . $this->idEnseignant($e, 'A. Durand') . '|' . $this->idType($e, 'CM', 1.5);
        [, $r] = $this->json("/modules/{$this->module('Dév web')->getId()}/cases", ['cases' => [['cle' => $cle, 'n' => 1, 'v' => 0]]]);
        self::assertArrayHasKey($cle, $r['ok']);
    }

    public function testUnePromotionFermeeMetSesModulesEnLectureSeule(): void
    {
        $this->connecter('cpetit'); // enseigne dans « Initiation au dév. », dont la promotion S1 FI est fermée
        self::assertSame('promotion S1 FI fermée', $this->etat($this->module('Initiation au dév.'))['lecture']);
    }

    public function testSansJetonRienNEstEnregistre(): void
    {
        $this->connecter('adurand');
        [$statut, $r] = $this->json("/modules/{$this->module('Dév web')->getId()}/cases", ['cases' => []], 'faux');
        self::assertSame(403, $statut);
        self::assertStringContainsString('Session expirée', $r['erreur']);
    }

    public function testLeResponsableDuDepartementModifieTousSesModulesMemePromotionFermee(): void
    {
        $this->connecter('dleroy'); // modification de la planification du département, sans enseigner dans ces modules
        self::assertNull($this->etat($this->module('Dév web'))['lecture']);
        self::assertNull($this->etat($this->module('Initiation au dév.'))['lecture'], 'la fermeture ne vise que les enseignants (1.2.8)');
    }

    public function testLeDroitDUnPoleNeVautQuePourSesModules(): void
    {
        $droits = static::getContainer()->get(Droits::class);
        $garnier = $this->personne('fgarnier'); // modification du pôle Données
        self::assertTrue($droits->modificationDonnee($garnier, $this->module('SQL')));
        self::assertFalse($droits->modificationDonnee($garnier, $this->module('Dév web')));
        self::assertFalse($droits->modifieUneFormation($garnier, $this->module('SQL')->getAnnee()), 'un pôle ne fait pas un responsable de formation');
    }

    public function testSansDroitNiModuleSeulLeMessagePasEncoreAcces(): void
    {
        $this->connecter('jnoel');
        $this->client->request('GET', '/modules');
        self::assertResponseRedirects('/pas-encore-acces');
        $this->client->followRedirect();
        self::assertResponseStatusCodeSame(403);
        self::assertSelectorTextContains('h1', "pas encore accès");
        self::assertSelectorNotExists('#mp');
        self::assertSelectorTextContains('.acces-contact', 'Damien Leroy');
        self::assertSelectorExists('.acces-contact a[href^="mailto:dleroy@exemple.fr?subject="]');
        [$statut] = $this->json('/modules/' . $this->module('SQL')->getId() . '/etat', ['actif' => null]);
        self::assertSame(403, $statut);
    }

    public function testUnDroitSurUnModuleNeMontreQueCeModule(): void
    {
        $em = $this->em();
        $sql = $this->module('SQL');
        $em->persist(new Affectation($this->personne('jnoel'), $sql->getAnnee(), DomaineDroit::Planification, $sql, false, $this->personne('dleroy'), new \DateTimeImmutable('2026-08-01')));
        $em->flush();
        $this->connecter('jnoel');
        $crawler = $this->client->request('GET', '/modules');
        self::assertResponseIsSuccessful();
        $lignes = json_decode($crawler->filter('#donnees')->text(), true)['lignes'];
        self::assertSame(['SQL'], array_column($lignes, 'nom'));
        self::assertSame("vous n'enseignez pas dans ce module", $lignes[0]['lecture']);
        $this->client->request('GET', '/modules/' . $this->module('Dév web')->getId());
        self::assertResponseStatusCodeSame(403);
    }

    public function testUnDroitCloNeDonnePlusRien(): void
    {
        $em = $this->em();
        foreach ($em->getRepository(Affectation::class)->findBy(['personne' => $this->personne('emoreau')]) as $a) {
            $a->clore(new \DateTimeImmutable('today'));
        }
        $em->flush();
        $droits = static::getContainer()->get(Droits::class);
        self::assertFalse($droits->peutLire($this->personne('emoreau'), $this->module('SQL')), 'clos ce jour : plus de lecture de la composante');
        self::assertTrue($droits->peutLire($this->personne('emoreau'), $this->module('Qualité de dév.')), 'mais elle y enseigne');
    }

    public function testPasDAutoAttributionNiDeDroitFinancierSurUnPole(): void
    {
        $leroy = $this->personne('dleroy');
        $sql = $this->module('SQL');
        try {
            new Affectation($leroy, $sql->getAnnee(), DomaineDroit::Planification, $sql, true, $leroy);
            self::fail('auto-attribution acceptée');
        } catch (\DomainException) {
        }
        $this->expectException(\DomainException::class);
        new Affectation($this->personne('jnoel'), $sql->getAnnee(), DomaineDroit::Financier, $sql->getPole(), false, $leroy);
    }
}
