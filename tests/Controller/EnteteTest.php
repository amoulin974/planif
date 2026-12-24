<?php

namespace App\Tests\Controller;

use App\Entity\Affectation;
use App\Entity\AvisDepartement;
use App\Entity\Departement;
use App\Entity\EnseignantModule;
use App\Entity\Formation;
use App\Entity\Modification;
use App\Entity\Pole;
use App\Entity\Promotion;
use App\Enum\DomaineDroit;
use App\Service\Enseignants;
use App\Service\EnregistrementModule;
use App\Tests\AvecDonneesDeDemo;

/** Entête d'un module (3.4) : enregistrée d'un bloc, avec le numéro de version de l'entête. */
class EnteteTest extends AvecDonneesDeDemo
{
    /** L'entête telle que le navigateur l'envoie (public/js/module.js, payloadEntete) */
    private function payload(array $e): array
    {
        return [
            'version' => $e['versionEntete'],
            'identite' => [
                'nomUsuel' => $e['identite']['nomUsuel'], 'nomEdt' => $e['identite']['nomEdt'], 'pole' => $e['identite']['pole'],
                'couleur' => $e['identite']['couleur'], 'horsPresence' => $e['identite']['horsPresence'],
                'codes' => array_column($e['identite']['elements'], 'codeApogee', 'id'),
            ],
            'promotions' => array_column($e['promotions'], 'id'),
            'types' => array_map(static fn ($t) => ['id' => $t['id'], 'type' => $t['type'], 'duree' => $t['duree'], 'salle' => $t['salle'], 'dec' => (array) $t['dec'], 'reunir' => $t['reunir'], 'porteuse' => $t['porteuse']], $e['types']),
            'enseignants' => array_map(static fn ($x) => ['id' => $x['id'], 'personne' => $x['personne'], 't' => $x['t']], $e['enseignants']),
        ];
    }

    private ?int $id = null;

    private function entete(array $payload): array
    {
        $this->id ??= $this->module('Dév web')->getId();

        return $this->json("/modules/{$this->id}/entete", $payload);
    }

    private function nombreDeCases(array $e, int $ens): int
    {
        return \count(array_filter($e['cases'], static fn ($c, $cle) => explode('|', $cle)[1] === (string) $ens && $c['n'] > 0, ARRAY_FILTER_USE_BOTH));
    }

    public function testUneVersionDepasseeEstRefuseeEtLEcranRecharge(): void
    {
        $this->connecter('dleroy');
        $e = $this->etat($this->module('Dév web'));
        $p = $this->payload($e);
        $p['identite']['nomUsuel'] = 'Web';
        self::assertSame(200, $this->entete($p)[0]);

        // une autre personne envoie une entête préparée sur l'ancienne version
        $this->connecter('ilambert');
        $p['identite']['nomUsuel'] = 'Développement web';
        [$statut, $r] = $this->entete($p);
        self::assertSame(409, $statut);
        self::assertStringContainsString("Quelqu'un d'autre vient de modifier l'entête", $r['erreur']);
        self::assertSame('Web', $r['etat']['identite']['nomUsuel']);
    }

    public function testAjouterUnTypeEtUnEnseignant(): void
    {
        $this->connecter('dleroy');
        $e = $this->etat($this->module('Dév web'));
        $p = $this->payload($e);
        $nouveauType = EnregistrementModule::PROVISOIRE + 1;
        $nouvelEns = EnregistrementModule::PROVISOIRE + 2;
        $p['types'][] = ['id' => $nouveauType, 'type' => 'TD', 'duree' => 2, 'salle' => 'TD', 'dec' => ['S3 A FI' => 'TD', 'S3 D FI' => 'TD'], 'reunir' => false, 'porteuse' => null];
        $p['enseignants'][] = ['id' => $nouvelEns, 'personne' => $this->personne('dleroy')->getId(), 't' => [$nouveauType]];
        [$statut, $r] = $this->entete($p);
        self::assertSame(200, $statut);

        $idType = $r['correspondances']['types'][$nouveauType];
        $idEns = $r['correspondances']['enseignants'][$nouvelEns];
        self::assertLessThan(EnregistrementModule::PROVISOIRE, $idType);
        $leroy = array_values(array_filter($r['etat']['enseignants'], static fn ($x) => $x['id'] === $idEns))[0];
        self::assertSame(['D. Leroy', [$idType]], [$leroy['nom'], $leroy['t']]);
        self::assertSame($e['versionEntete'] + 1, $r['etat']['versionEntete']);
    }

    public function testRemplacerUnEnseignantGardeSesSeances(): void
    {
        $this->connecter('dleroy');
        $e = $this->etat($this->module('Dév web'));
        $martin = $this->idEnseignant($e, 'B. Martin');
        $avant = $this->nombreDeCases($e, $martin);
        self::assertGreaterThan(0, $avant);
        $p = $this->payload($e);
        foreach ($p['enseignants'] as &$x) {
            if ($x['id'] === $martin) {
                $x['personne'] = $this->personne('dleroy')->getId();
            }
        }
        [, $r] = $this->entete($p);
        self::assertSame($martin, $this->idEnseignant($r['etat'], 'D. Leroy'));
        self::assertSame($avant, $this->nombreDeCases($r['etat'], $martin));
    }

    public function testRetirerUnEnseignantSupprimeSesSeances(): void
    {
        $this->connecter('dleroy');
        $e = $this->etat($this->module('Dév web'));
        $petit = $this->idEnseignant($e, 'C. Petit');
        $p = $this->payload($e);
        $p['enseignants'] = array_values(array_filter($p['enseignants'], static fn ($x) => $x['id'] !== $petit));
        [$statut, $r] = $this->entete($p);
        self::assertSame(200, $statut);
        self::assertNotContains('C. Petit', array_column($r['etat']['enseignants'], 'nom'));
        self::assertSame(0, $this->nombreDeCases($r['etat'], $petit));
    }

    public function testNePlusAssurerUnTypeSupprimeSesSeancesDeCeType(): void
    {
        $this->connecter('dleroy');
        $e = $this->etat($this->module('Dév web'));
        $durand = $this->idEnseignant($e, 'A. Durand');
        $cm = $this->idType($e, 'CM', 1.5);
        $p = $this->payload($e);
        foreach ($p['enseignants'] as &$x) {
            if ($x['id'] === $durand) {
                $x['t'] = array_values(array_diff($x['t'], [$cm]));
            }
        }
        [, $r] = $this->entete($p);
        self::assertSame([], array_filter(array_keys($r['etat']['cases']), static fn ($cle) => str_ends_with($cle, "|$durand|$cm") && $r['etat']['cases'][$cle]['n'] > 0));
    }

    public function testRetirerUnTypeSupprimeSesSeancesEtLesListesRestentDesListes(): void
    {
        $this->connecter('dleroy');
        $e = $this->etat($this->module('Dév web'));
        $tp = $this->idType($e, 'TP', 3.0, 'TP dangereux');
        $p = $this->payload($e);
        $p['types'] = array_values(array_filter($p['types'], static fn ($t) => $t['id'] !== $tp));
        foreach ($p['enseignants'] as &$x) {
            $x['t'] = array_values(array_diff($x['t'], [$tp]));
        }
        [$statut, $r] = $this->entete($p);
        self::assertSame(200, $statut);
        // le navigateur attend des listes JSON, même après un retrait au milieu
        foreach (['types', 'enseignants', 'promotions'] as $liste) {
            self::assertTrue(array_is_list($r['etat'][$liste]), $liste);
        }
        self::assertSame([], array_filter(array_keys($r['etat']['cases']), static fn ($cle) => str_ends_with($cle, "|$tp")));
        self::assertStringStartsWith('[', json_encode($r['etat']['types']));
        self::assertTrue(array_is_list($r['etat']['enseignants'][0]['t']));
    }

    public function testRienNEstEnregistreQuandLEnteteEstInvalide(): void
    {
        $this->connecter('dleroy');
        $e = $this->etat($this->module('Dév web'));
        $sansPromotion = $this->payload($e);
        $sansPromotion['promotions'] = [];
        $sansPromotion['identite']['nomUsuel'] = 'Ne doit pas rester';
        [$statut, $r] = $this->entete($sansPromotion);
        self::assertSame([422, 'Un module garde au moins une promotion.'], [$statut, $r['erreur']]);

        $sansNom = $this->payload($e);
        $sansNom['identite']['nomUsuel'] = ' ';
        self::assertSame(422, $this->entete($sansNom)[0]);

        $apres = $this->etat($this->module('Dév web'));
        self::assertSame(['Dév web', $e['versionEntete']], [$apres['identite']['nomUsuel'], $apres['versionEntete']]);
    }

    public function testColonneAPourvoirPuisAttribuee(): void
    {
        $this->connecter('dleroy');
        $e = $this->etat($this->module('Dév web'));
        self::assertSame(0, $this->idEnseignant($e, 'Autonomie'));
        $td = $this->idType($e, 'TD', 1.5);
        $p = $this->payload($e);
        // « À pourvoir » se place avant « Autonomie », toujours en fin de liste
        array_splice($p['enseignants'], \count($p['enseignants']) - 1, 0, [['id' => EnseignantModule::A_POURVOIR, 'personne' => null, 't' => [$td]]]);
        [$statut, $r] = $this->entete($p);
        self::assertSame(200, $statut);
        self::assertSame(EnseignantModule::A_POURVOIR, $this->idEnseignant($r['etat'], 'À pourvoir'));
        self::assertSame(['À pourvoir', 'Autonomie'], \array_slice(array_column($r['etat']['enseignants'], 'nom'), -2));

        // une séance à pourvoir, puis la personne est trouvée : « Attribuer » lui donne la colonne et ses séances
        $cle = '2026-12-07|-1|' . $td;
        [$statut, $c] = $this->json("/modules/{$this->id}/cases", ['cases' => [['cle' => $cle, 'n' => 2, 'v' => 0]]]);
        self::assertSame([200, [$cle => 1]], [$statut, $c['ok']]);
        $p = $this->payload($r['etat']);
        foreach ($p['enseignants'] as &$x) {
            if (EnseignantModule::A_POURVOIR === $x['id']) {
                $x['personne'] = $this->personne('dleroy')->getId();
            }
        }
        unset($x);
        [$statut, $r] = $this->entete($p);
        self::assertSame(200, $statut);
        $leroy = $this->idEnseignant($r['etat'], 'D. Leroy');
        self::assertGreaterThan(0, $leroy);
        self::assertSame($leroy, $r['correspondances']['enseignants'][EnseignantModule::A_POURVOIR]);
        self::assertNotContains('À pourvoir', array_column($r['etat']['enseignants'], 'nom'));
        self::assertSame(2.0, (float) $r['etat']['cases']["2026-12-07|$leroy|$td"]['n']);
    }

    /** L'enseignant choisi dans le module en modifie la grille, pas l'entête ; un droit donné sur le module ouvre l'entête (1.2.8). */
    public function testLEnseignantDuModuleNeModifiePasLEntete(): void
    {
        $this->connecter('adurand');
        $e = $this->etat($m = $this->module('Dév web'));
        self::assertNull($e['lecture']);
        self::assertStringContainsString('droit de modification', $e['lectureEntete']);
        $p = $this->payload($e);
        $p['identite']['nomUsuel'] = 'Web';
        [$statut, $r] = $this->entete($p);
        self::assertSame(403, $statut);
        self::assertStringContainsString('Entête en lecture seule', $r['erreur']);
        $cle = '2026-12-07|' . $this->idEnseignant($e, 'A. Durand') . '|' . $this->idType($e, 'TD', 1.5);
        self::assertArrayHasKey($cle, $this->json("/modules/{$m->getId()}/cases", ['cases' => [['cle' => $cle, 'n' => 2, 'v' => $e['cases'][$cle]['v'] ?? 0]]])[1]['ok']);

        $this->em()->persist(new Affectation($this->personne('adurand'), $this->module('Dév web')->getAnnee(), DomaineDroit::Planification, $this->module('Dév web'), true, $this->personne('ilambert'), new \DateTimeImmutable('2026-08-01')));
        $this->em()->flush();
        $this->connecter('adurand');
        self::assertNull($this->etat($this->module('Dév web'))['lectureEntete']);
        self::assertSame(200, $this->entete($p)[0]);
    }

    public function testUnePromotionVerrouilleeNeRejointAucunModule(): void
    {
        $this->connecter('dleroy');
        $p = $this->payload($e = $this->etat($this->module('Dév web')));
        $p['promotions'][] = $this->em()->getRepository(Promotion::class)->findOneBy(['nomCourt' => 'S3 D FA'])->getId();
        [$statut, $r] = $this->entete($p);
        self::assertSame(422, $statut);
        self::assertStringContainsString('verrouillée', $r['erreur']);
        self::assertSame(array_column($e['promotions'], 'nom'), array_column($this->etat($this->module('Dév web'))['promotions'], 'nom'));
    }

    /** Une promotion d'un autre département peut rejoindre le module : son département est prévenu, à l'ajout et au retrait (3.4.5). */
    public function testLAutreDepartementEstPrevenu(): void
    {
        $em = $this->em();
        $gea = $em->getRepository(Formation::class)->findOneBy(['nom' => 'BUT GEA']);
        $annee = $this->module('Dév web')->getAnnee();
        $em->persist($x = new Promotion($annee, $gea, 'GEA1', 'BUT GEA S1'));
        $em->flush();
        $this->connecter('dleroy');
        $p = $this->payload($this->etat($this->module('Dév web')));
        $avant = $p['promotions'];
        $p['promotions'][] = $x->getId();
        [$statut, $r] = $this->entete($p);
        self::assertSame(200, $statut);
        $p = ['promotions' => $avant] + $this->payload($r['etat']);
        self::assertSame(200, $this->entete($p)[0]);
        $avis = $this->em()->getRepository(AvisDepartement::class)->findBy([], ['id' => 'ASC']);
        self::assertSame([['Département GEA', 'promotion GEA1', 'rattachée'], ['Département GEA', 'promotion GEA1', 'retirée']], array_map(static fn ($a) => [$a->getDepartement()->getNom(), $a->getChamp(), $a->getApres()], $avis));
        // son responsable les lit dans Enseignants
        $dept = $this->em()->getRepository(Departement::class)->findOneBy(['nom' => 'Département GEA']);
        $dept->setResponsable($this->personne('jnoel'));
        $this->em()->flush();
        $lus = static::getContainer()->get(Enseignants::class)->etat($this->personne('jnoel'), $this->module('Dév web')->getAnnee())['avis'];
        self::assertCount(2, $lus);
        self::assertStringContainsString('Dév web', $lus[0]['personne']);
    }

    /** Un responsable de pôle ne prend pas un module à un autre pôle, même s'il a un droit sur ce module. */
    public function testChangerDePoleDemandeLesDeuxPoles(): void
    {
        $m = $this->module('Dév web');
        $this->em()->persist(new Affectation($this->personne('fgarnier'), $m->getAnnee(), DomaineDroit::Planification, $m, true, $this->personne('ilambert'), new \DateTimeImmutable('2026-08-01')));
        $this->em()->flush();
        $donnees = $this->em()->getRepository(Pole::class)->findOneBy(['nom' => 'Données'])->getId();
        $this->connecter('fgarnier');
        $p = $this->payload($e = $this->etat($this->module('Dév web')));
        self::assertNotSame($donnees, $e['identite']['pole']);
        $p['identite']['pole'] = $donnees;
        self::assertSame(422, $this->entete($p)[0]);
        self::assertSame($e['identite']['pole'], $this->etat($this->module('Dév web'))['identite']['pole']);
        $this->connecter('dleroy');
        self::assertSame(200, $this->entete($p)[0], 'la modification sur la formation vaut pour tous ses pôles');
    }

    public function testLEnteteVaAuJournal(): void
    {
        $this->connecter('dleroy');
        $p = $this->payload($e = $this->etat($this->module('Dév web')));
        $petit = $this->idEnseignant($e, 'C. Petit');
        $p['enseignants'] = array_values(array_filter($p['enseignants'], static fn ($x) => $x['id'] !== $petit));
        self::assertSame(200, $this->entete($p)[0]);
        $l = array_column(array_map(static fn (Modification $x) => [$x->getChamp(), $x], $this->em()->getRepository(Modification::class)->findBy(['objet' => "mod-{$this->id}"])), 1, 0);
        self::assertEqualsCanonicalizing(['entête : enseignants', 'entête : séances'], array_keys($l), 'seulement ce qui a changé');
        self::assertStringContainsString('C. Petit', $l['entête : enseignants']->getAvant());
        self::assertStringNotContainsString('C. Petit', $l['entête : enseignants']->getApres());
        self::assertSame('Damien Leroy', $l['entête : séances']->getAuteur()->getNomComplet());
    }
}
