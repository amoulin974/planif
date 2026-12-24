<?php

namespace App\Tests;

use App\Service\Xlsx\EcritureClasseur;
use App\Service\Xlsx\FeuilleAEcrire;

/**
 * Classeur fictif de même structure que le fichier de maquette de l'université : codes, noms et heures inventés.
 * BUT 1, BUT 2 en deux parcours, BUT 3 initial et alternance sous le même code ; avec les anomalies que l'on rencontre.
 */
final class ClasseurUniversite
{
    private const TITRES = ['B8' => 'Semestre', 'C8' => 'COMPÉTENCES', 'D8' => 'code APOGEE', 'H8' => 'CONTENUS DES ENSEIGNEMENTS - EC (Eléments Constitutifs)', 'I8' => 'code APOGEE', 'N8' => 'code APOGEE', 'AI9' => 'CM', 'AJ9' => 'TD', 'AK9' => 'TP',
        'AL10' => 'CM', 'AM10' => 'TD', 'AN10' => 'TP', 'AO9' => 'Enseign. mutualisé', 'AP9' => 'Enseign. porté', 'AQ9' => 'Formation portant l\'élément', 'AS10' => 'COEF', 'AT10' => 'ECTS'];

    /** @param bool $anomalies sans : un fichier propre, importé sans aucune question */
    public static function contenu(bool $anomalies = true): string
    {
        $w = new EcritureClasseur();
        $w->ajouter(new FeuilleAEcrire('Accueil'))->ecrire(1, 'A', 'Classeur fictif');
        foreach (self::onglets($anomalies) as $nom => [$tete, $lignes]) {
            $f = $w->ajouter(new FeuilleAEcrire($nom));
            foreach (self::TITRES as $case => $t) {
                preg_match('/^([A-Z]+)(\d+)$/', $case, $m);
                $f->ecrire((int) $m[2], $m[1], $t, 'entete');
            }
            foreach (['C2' => 'code', 'C3' => 'niveau', 'C4' => 'parcours', 'C5' => 'web', 'I4' => 'inscrits', 'I5' => 'prevision', 'AC2' => 'etudiant', 'AC3' => 'apprenti', 'AC4' => 'pro', 'AC5' => 'fc'] as $case => $k) {
                preg_match('/^([A-Z]+)(\d+)$/', $case, $m);
                $f->ecrire((int) $m[2], $m[1], $tete[$k]);
            }
            $f->ecrire(2, 'I', 'contact.fictif@example.org');
            $n = 12;
            foreach ($lignes as $l) {
                $barre = $l['barre'] ?? false;
                unset($l['barre']);
                foreach ($l as $col => $v) {
                    $f->ecrire($n, $col, $v, $barre && \in_array($col, ['C', 'H'], true) ? 'barre' : '');
                }
                $f->ecrire($n, 'BP', 'Personne Fictive');
                $f->ecrire($n++, 'DE', 'ancienne version, à ignorer');
            }
            $f->ecrire($n + 2, 'AG', 'Heures étudiant encadrées :')->ecrire($n + 3, 'AI', 'Total sem. Impair')->ecrire($n + 3, 'AJ', 999)->ecrire($n + 4, 'C', 'texte après les totaux');
        }
        $w->ajouter(new FeuilleAEcrire('tables', true))->ecrire(1, 'A', 'Collège');

        return $w->contenu();
    }

    /** @return array<string, array{0: array<string, mixed>, 1: list<array<string, mixed>>}> */
    private static function onglets(bool $a): array
    {
        $tete = static fn (string $code, string $niveau, string $parcours, string $web, string $voies = 'oui oui oui oui') => ['code' => $code, 'niveau' => $niveau, 'parcours' => $parcours, 'web' => $web, 'inscrits' => 30, 'prevision' => 28]
            + array_combine(['etudiant', 'apprenti', 'pro', 'fc'], explode(' ', $voies));
        $ue = static fn (int $s, string $nom, string $code, float $ects = 15) => ['B' => $s % 2 ? 'Impair' : 'Pair', 'C' => $nom, 'D' => $code, 'E' => 'Obligatoire', 'AB' => 'présentiel', 'AT' => $ects];
        // ligne de module : heures CM TD TP et groupes seulement là où elles sont portées
        $mod = static fn (array $u, string $nom, string $code, float $coef, ?array $h = null, array $g = [1, 2, 4], array $plus = []) => $plus + ['B' => $u['B'], 'C' => str_replace(' ', '_', substr($u['C'], 0, 4)) . substr($u['C'], 4), 'D' => $u['D'], 'E' => 'Obligatoire', 'H' => $nom, 'I' => $code, 'J' => 'Obligatoire',
            'AB' => 'présentiel', 'AE' => 27, 'AO' => 'oui', 'AP' => $h ? 'oui' : 'non', 'AS' => $coef, 'AV' => 1] + ($h ? array_filter(['AI' => $h[0], 'AJ' => $h[1], 'AK' => $h[2]]) + ['AL' => $g[0], 'AM' => $g[1], 'AN' => $g[2]] : []);
        $suivi = static fn (int $s, string $nom, string $code, float $h, int $g = 1) => ['B' => $s % 2 ? 'Impair' : 'Pair', 'C' => $nom, 'D' => $code, 'AB' => 'présentiel', 'AE' => 27, 'AJ' => $h, 'AL' => 0, 'AM' => $g, 'AN' => 0, 'AO' => 'non', 'AP' => 'oui'];

        [$u11, $u12, $u21] = [$ue(1, '1.1 Réaliser une application', 'ZZU11'), $ue(1, '1.2 Optimiser une application', 'ZZU12'), $ue(2, 'UE 2.1 Réaliser une application', 'ZZU21', 30)];
        $but1 = [$u11,
            $mod($u11, 'R1.01 Initiation au code', 'ZZR101', 60, [6, 12, 18]), $mod($u11, 'S1.01 Premier projet', 'ZZS101', 40, [0, 4, 6]),
            $u12, $mod($u12, 'R1.01 Initiation au code', 'ZZR101', 55), $mod($u12, 'R1.02_Écologie du numérique', 'ZZR102', 45, [3, 9, 0], [1, 3, 4], ['AD' => 'Oui', 'AE' => 6]),
            $suivi(1, 'ENCADREMENT PEDAGOGIQUE projet', 'ZZEP1', 20, 2), ['AJ' => null, 'AK' => 3, 'AN' => 4] + $suivi(1, 'P1.01 Portfolio', 'ZZP101', 0),
            $u21, $mod($u21, 'R2.01 Objets', 'ZZR201', 60, [6, 12, 18]), $mod($u21, 'S2.01 Second projet', 'ZZS201', 40, [0, 4, 6]),
            $suivi(2, 'SUIVI STAGE', 'ZZSS2', 3, 28)];
        if ($a) {
            $but1[2]['B'] = null;                                                   // semestre vide
            $but1[5]['B'] = 'TEDS';                                                 // semestre qui n'en est pas un
            $but1[9]['I'] = 'ZZR2O1';                                               // deux codes pour R2.01
            array_splice($but1, 10, 0, [$mod($u21, 'R2.01 Objets', 'ZZR201', 0), ['barre' => true] + $mod($u21, 'R2.99 Module supprimé', 'ZZR299', 10, [1, 1, 1]), $mod($u21, 'R2.01 Objets', 'ZZR201', 0)]);
        }

        $but2 = static function (string $p, string $porte) use ($ue, $mod, $suivi, $a): array {
            [$u3, $u4] = [$ue(3, '3.1 Réaliser une application', "ZZU31$p", 30), $ue(4, '4.1 Réaliser une application', "ZZU41$p", 30)];
            $d = 'D' === $p;
            $l = [$u3,
                $mod($u3, 'R3.01 Développement web', "ZZR301$p", 30, [5, 3, 24], [$d ? 1 : 0, 1, 2], ['N' => 'ZZR301K', 'O' => 'Obligatoire'] + ($d ? [] : ['AQ' => "CM porté par $porte"])),
                $mod($u3, 'R3.08 Probabilités', "ZZR308$p", 30, [7, 27, 0], [$d || $a ? 1 : 0, 1, 2], $d || $a ? [] : ['AQ' => "CM porté par $porte"]),
                $mod($u3, "S3.$p.01 Projet $p", "ZZS301$p", 40, [0, 30, 20], [0, 1, 2]),
                $suivi(3, 'Encadrement pédagogique (projet)', "ZZEP3$p", 50),
                $u4, $mod($u4, "R4.$p.08 Spécialité $p", "ZZR408$p", 60, [3, 6, 9], [1, 1, 2], ['AB' => 'hybride', 'BR' => 'Salle spécialisée']), $mod($u4, 'S4.St Stage', "ZZSTA$p", 40, null, plus: ['AZ' => 'x', 'BA' => 'x'])];
            if ($a && !$d) {
                $l[1]['H'] = 'R3.01 Développement de sites';                        // libellé différent
                $l[6]['AM'] = null;                                                 // heures sans groupe
            }

            return $l;
        };

        $but3 = static function (bool $fa) use ($ue, $mod, $suivi, $a): array {
            [$u5, $u6] = [$ue(5, 'UE 5.1 Réaliser une application', 'ZZU51', 30), $ue(6, 'UE 6.1 Réaliser une application', 'ZZU61', 30)];
            $l = [$suivi(5, 'ENCADREMENT PEDAGOGIQUE', 'ZZEP5', 60), $u5, $mod($u5, 'R5.A.05 Programmation avancée', 'ZZR505', 60, [4, 0, $fa ? 21 : 24], [1, 1, 1]), $mod($u5, 'R5.A.10 = R5.D.05 Nouvelles bases', 'ZZR510', 40, [8, 9, 15], [1, 1, 1]),
                $u6, $mod($u6, 'R6.A.05 Développement avancé', 'ZZR605', 100, [7, 7.5, 7.5], [1, 1, 1])];
            if ($fa) {
                $l[] = $suivi(6, 'SUIVI STAGE', 'ZZSS6', 3, 13);                     // ni les groupes ni l'effectif de l'étape
            }
            if ($a) {
                $l[3]['C'] = $l[3]['D'] = null;                                     // sans UE
                $l[5]['AP'] = $fa ? 'non' : 'oui';                                  // heures que personne ne porte
            }

            return $l;
        };

        return [
            'VET1' => [$tete('ZZV1_100', 'BUT 1', '-', 'BUT1 Informatique fictive', 'oui non non non'), $but1],
            'VET2' => [$tete('ZZV2D_100', 'BUT 2', 'Parcours D fictif', 'BUT2 - Intégration fictive'), $but2('D', '')],
            'VET3' => [$tete('ZZV2A_100', 'BUT 2', 'Parcours A fictif', 'BUT2 - Réalisation fictive'), $but2('A', 'BUT2 - Intégration fictive')],
            'VET4 FI' => [$tete('ZZV3A_100', 'BUT 3', 'Parcours A fictif', 'BUT3 - Réalisation fictive', 'oui non non oui'), $but3(false)],
            'VET4 FA' => [$tete('ZZV3A_100', 'BUT 3', 'Parcours A fictif', 'BUT3 - Réalisation fictive', 'non oui oui non'), $but3(true)],
        ];
    }
}
