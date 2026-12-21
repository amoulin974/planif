<?php

namespace App\Tests\Controller;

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
        $this->connecter('adurand');
        $e = $this->etat($this->module('Dév web'));
        $p = $this->payload($e);
        $p['identite']['nomUsuel'] = 'Web';
        self::assertSame(200, $this->entete($p)[0]);

        // une autre personne envoie une entête préparée sur l'ancienne version
        $this->connecter('bmartin');
        $p['identite']['nomUsuel'] = 'Développement web';
        [$statut, $r] = $this->entete($p);
        self::assertSame(409, $statut);
        self::assertStringContainsString("Quelqu'un d'autre vient de modifier l'entête", $r['erreur']);
        self::assertSame('Web', $r['etat']['identite']['nomUsuel']);
    }

    public function testAjouterUnTypeEtUnEnseignant(): void
    {
        $this->connecter('adurand');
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
        $this->connecter('adurand');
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
        $this->connecter('adurand');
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
        $this->connecter('adurand');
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
        $this->connecter('adurand');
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
        $this->connecter('adurand');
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
}
