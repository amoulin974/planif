<?php

namespace App\Tests\Controller;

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

        $cle = 'S50|' . $this->idEnseignant($e, 'A. Durand') . '|' . $this->idType($e, 'CM', 1.5);
        foreach (['cases' => ['cases' => [['cle' => $cle, 'n' => 1, 'v' => 0]]], 'semaines' => ['semaines' => [['s' => 'S50', 'plan' => 'x']]], 'entete' => ['version' => $e['versionEntete']]] as $route => $corps) {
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
        $cle = 'S50|' . $this->idEnseignant($e, 'A. Durand') . '|' . $this->idType($e, 'CM', 1.5);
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
}
