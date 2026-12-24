<?php

namespace App\Tests\Controller;

use App\Entity\Modification;
use App\Tests\AvecDonneesDeDemo;

/** Saisie de la grille : chaque case s'enregistre seule, avec son numéro de version (T1), et le serveur vérifie tout (NF1). */
class SaisieCasesTest extends AvecDonneesDeDemo
{
    private function cases(string $module, array $cases): array
    {
        [$statut, $r] = $this->json("/modules/{$this->module($module)->getId()}/cases", ['cases' => $cases]);
        self::assertSame(200, $statut);

        return $r;
    }

    public function testUneCaseSEnregistreEtSaVersionAugmente(): void
    {
        $this->connecter('adurand');
        $m = $this->module('Dév web');
        $e = $this->etat($m);
        $cle = '2026-12-07|' . $this->idEnseignant($e, 'A. Durand') . '|' . $this->idType($e, 'CM', 1.5);
        self::assertArrayNotHasKey($cle, $e['cases']);

        $r = $this->cases('Dév web', [['cle' => $cle, 'n' => 2, 'v' => 0]]);
        self::assertSame([$cle => 1], $r['ok']);
        $r = $this->cases('Dév web', [['cle' => $cle, 'n' => 1.5, 'v' => 1]]);
        self::assertSame([$cle => 2], $r['ok']);

        $c = $this->etat($m)['cases'][$cle];
        self::assertSame([1.5, 2, 'A. Durand'], [$c['n'], $c['v'], $c['par']]);
    }

    public function testUneVersionDepasseeNEcrasePasLaCase(): void
    {
        $this->connecter('adurand');
        $e = $this->etat($this->module('Dév web'));
        $cle = '2026-12-07|' . $this->idEnseignant($e, 'A. Durand') . '|' . $this->idType($e, 'TD', 1.5);
        $this->cases('Dév web', [['cle' => $cle, 'n' => 2, 'v' => 0]]);

        // une deuxième personne, qui n'a pas encore vu cette saisie, enregistre 4 sur la même case
        $this->connecter('bmartin');
        $r = $this->cases('Dév web', [['cle' => $cle, 'n' => 4, 'v' => 0]]);
        self::assertSame([], $r['ok']);
        self::assertSame(2.0, (float) $r['conflits'][$cle]['n']);
        self::assertSame('A. Durand', $r['conflits'][$cle]['par']);
        self::assertSame(2.0, (float) $this->etat($this->module('Dév web'))['cases'][$cle]['n']);

        // « Garder la mienne » : renvoyée avec la version vue dans le conflit, elle passe
        $r = $this->cases('Dév web', [['cle' => $cle, 'n' => 4, 'v' => $r['conflits'][$cle]['v']]]);
        self::assertArrayHasKey($cle, $r['ok']);
    }

    public function testUneCaseVideeGardeSaVersion(): void
    {
        $this->connecter('adurand');
        $e = $this->etat($this->module('Dév web'));
        $cle = '2026-12-07|' . $this->idEnseignant($e, 'A. Durand') . '|' . $this->idType($e, 'CM', 1.5);
        $this->cases('Dév web', [['cle' => $cle, 'n' => 3, 'v' => 0]]);
        self::assertSame([$cle => 2], $this->cases('Dév web', [['cle' => $cle, 'n' => 0, 'v' => 1]])['ok']);
        // qui croit la case jamais saisie (version 0) ne l'écrase pas
        self::assertArrayHasKey($cle, $this->cases('Dév web', [['cle' => $cle, 'n' => 5, 'v' => 0]])['conflits']);
    }

    public function testPasDeSeanceUneSemaineOuUnePromotionNAPasCours(): void
    {
        // SQL : S3 A FI et S3 A FA, qui est en entreprise en S41 et S42
        $this->connecter('fgarnier');
        $e = $this->etat($this->module('SQL'));
        $cle = '2026-10-05|' . $this->idEnseignant($e, 'F. Garnier') . '|' . $this->idType($e, 'TD', 1.5);
        $r = $this->cases('SQL', [['cle' => $cle, 'n' => 1, 'v' => 0]]);
        self::assertStringContainsString('semaine sans cours', $r['refus'][$cle]);
        // vider reste permis, pour « Déplacer vers… »
        self::assertArrayHasKey($cle, $this->cases('SQL', [['cle' => $cle, 'n' => 0, 'v' => 0]])['ok']);
    }

    public function testRefusDesCasesImpossibles(): void
    {
        $this->connecter('adurand');
        $e = $this->etat($this->module('Dév web'));
        $durand = $this->idEnseignant($e, 'A. Durand');
        $autreModule = $this->idType($this->etat($this->module('SQL')), 'TD', 1.5);
        $r = $this->cases('Dév web', [
            ['cle' => "2026-12-07|$durand|" . $this->idType($e, 'TP', 3.0, 'TP dangereux'), 'n' => 1, 'v' => 0],
            ['cle' => "2026-12-07|$durand|" . $this->idType($e, 'CM', 1.5), 'n' => 150, 'v' => 0],
            ['cle' => "2026-12-07|$durand|" . $this->idType($e, 'TD', 1.5), 'n' => -1, 'v' => 0],
            ['cle' => "2026-12-07|$durand|$autreModule", 'n' => 1, 'v' => 0],
            ['cle' => "S99|$durand|" . $this->idType($e, 'CM', 1.5), 'n' => 1, 'v' => 0],
            ['cle' => 'nimporte', 'n' => 1, 'v' => 0],
        ]);
        self::assertSame([], $r['ok']);
        self::assertCount(6, $r['refus']);
        self::assertStringContainsString("n'assure pas", $r['refus']["2026-12-07|$durand|" . $this->idType($e, 'TP', 3.0, 'TP dangereux')]);
        self::assertStringContainsString('invalide', $r['refus']["2026-12-07|$durand|" . $this->idType($e, 'CM', 1.5)]);
    }

    public function testSalleEvaluationEtGroupes(): void
    {
        $this->connecter('bmartin');
        $e = $this->etat($this->module('Dév web'));
        $tp = $this->idType($e, 'TP', 3.0, 'TP dangereux');
        $cle = '2026-12-07|' . $this->idEnseignant($e, 'B. Martin') . "|$tp";
        $r = $this->cases('Dév web', [['cle' => $cle, 'n' => 2, 'v' => 0, 'salle' => 'TP double', 'eval' => true, 'grp' => ['0:S3A-TP1a', '1:S3A-TP1b']]]);
        self::assertArrayHasKey($cle, $r['ok']);
        $c = $this->etat($this->module('Dév web'))['cases'][$cle];
        self::assertSame(['TP double', true, ['0:S3A-TP1a', '1:S3A-TP1b']], [$c['salle'], $c['eval'], $c['grp']]);

        // la salle par défaut du type n'est pas enregistrée comme un changement
        $this->cases('Dév web', [['cle' => $cle, 'n' => 2, 'v' => $c['v'], 'salle' => 'TP']]);
        self::assertNull($this->etat($this->module('Dév web'))['cases'][$cle]['salle']);
    }

    public function testRemarquesEtOrdreDUneSemaine(): void
    {
        $this->connecter('adurand');
        $m = $this->module('Dév web');
        [$statut] = $this->json("/modules/{$m->getId()}/semaines", ['semaines' => [['s' => '2026-12-07', 'plan' => 'Salle 120', 'peda' => 'Rendu du projet', 'cmtd' => true, 'tdtp' => false]]]);
        self::assertSame(200, $statut);
        self::assertSame(['plan' => 'Salle 120', 'peda' => 'Rendu du projet', 'cmtd' => true, 'tdtp' => false], $this->etat($m)['remarques']['2026-12-07']);

        // partie de la semaine vide, une autre personne ne l'écrase pas ; ce qu'elle n'a pas touché ne compte pas
        $this->connecter('bmartin');
        $vide = ['plan' => '', 'peda' => '', 'cmtd' => false, 'tdtp' => false];
        [$statut, $r] = $this->json("/modules/{$m->getId()}/semaines", ['semaines' => [['s' => '2026-12-07', 'plan' => 'Salle 12', 'avant' => $vide] + $vide]]);
        self::assertSame([200, 'Salle 120', 'Alexandra Durand'], [$statut, $r['conflits']['2026-12-07']['plan'], $r['conflits']['2026-12-07']['par']]);
        [, $r] = $this->json("/modules/{$m->getId()}/semaines", ['semaines' => [['s' => '2026-12-07', 'tdtp' => true, 'avant' => $vide] + $vide]]);
        self::assertSame([], $r['conflits']);
        self::assertSame(['plan' => 'Salle 120', 'peda' => 'Rendu du projet', 'cmtd' => true, 'tdtp' => true], $this->etat($m)['remarques']['2026-12-07']);
    }

    /** Un identifiant Hyperplanning peut contenir une barre ou un accent : le choix du groupe est gardé tel quel, ou refusé, jamais écarté en silence. */
    public function testLeGroupeChoisiEstGardeOuRefuse(): void
    {
        $this->connecter('adurand');
        $m = $this->module('Dév web');
        $e = $this->etat($m);
        $t = $this->idType($e, 'CM', 1.5);
        $lundi = $e['calendrier'][12][0];
        $cle = "$lundi|" . $this->idEnseignant($e, 'A. Durand') . "|$t";
        $v = $e['cases'][$cle]['v'] ?? 0;
        [, $r] = $this->json("/modules/{$m->getId()}/cases", ['cases' => [['cle' => $cle, 'n' => 1, 'v' => $v, 'grp' => ['1:S3A/TD1 é']]]]);
        self::assertArrayHasKey($cle, $r['ok'], json_encode($r));
        self::assertSame(['1:S3A/TD1 é'], $this->etat($m)['cases'][$cle]['grp']);
        [, $r] = $this->json("/modules/{$m->getId()}/cases", ['cases' => [['cle' => $cle, 'n' => 1, 'v' => $r['ok'][$cle], 'grp' => ["1:a\nb"]]]]);
        self::assertArrayHasKey($cle, $r['refus']);
    }

    public function testUneSeanceVaAuJournal(): void
    {
        $this->connecter('adurand');
        $e = $this->etat($m = $this->module('Dév web'));
        $cle = '2026-12-07|' . $this->idEnseignant($e, 'A. Durand') . '|' . $this->idType($e, 'TD', 1.5);
        $avant = (string) ($e['cases'][$cle]['n'] ?? 0);
        $this->cases('Dév web', [['cle' => $cle, 'n' => 7, 'v' => $e['cases'][$cle]['v'] ?? 0]]);
        $x = $this->em()->getRepository(Modification::class)->findOneBy(['objet' => 'mod-' . $m->getId()]);
        self::assertSame(['séances 2026-12-07 A. Durand TD 1,5 h', $avant, '7', 'Alexandra Durand'], [$x->getChamp(), explode(' · ', $x->getAvant())[0], explode(' · ', $x->getApres())[0], $x->getAuteur()->getNomComplet()]);
    }
}
