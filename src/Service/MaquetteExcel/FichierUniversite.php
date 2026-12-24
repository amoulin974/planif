<?php

namespace App\Service\MaquetteExcel;

use App\Service\Refus;
use App\Service\Xlsx\Feuille;
use App\Service\Xlsx\LectureClasseur;

/**
 * Fichier de l'université (2.1.2, 2.1.11) : un onglet par étape (« VET… »), en-têtes des lignes 1 à 11, contenu dans les colonnes A à CC ;
 * plus à droite, d'anciennes versions, jamais lues. Rend des états comparables (EtatEtape), pose une question pour chaque anomalie
 * et note ce qui n'est pas repris.
 *
 * Un module est répété dans chaque UE où il compte ; ses heures sont sur une seule ligne. L'encadrement pédagogique, les suivis et
 * les portfolios sont sur des lignes d'UE. Les noms de personnes du fichier (contact, responsables, intervenants) ne sont pas lus.
 */
class FichierUniversite
{
    public const DERNIERE_COLONNE = 'CC';
    public const PREMIERE_LIGNE = 12;
    private const TITRES = ['B8' => 'Semestre', 'C8' => 'COMPÉTENCES', 'D8' => 'code APOGEE', 'I8' => 'code APOGEE', 'N8' => 'code APOGEE', 'AI9' => 'CM', 'AJ9' => 'TD', 'AK9' => 'TP', 'AL10' => 'CM', 'AM10' => 'TD', 'AN10' => 'TP', 'AP9' => 'Enseign. porté', 'AS10' => 'COEF', 'AT10' => 'ECTS'];
    private const HEURES = ['CM' => 'AI', 'TD' => 'AJ', 'TP' => 'AK'];
    private const GROUPES = ['CM' => 'AL', 'TD' => 'AM', 'TP' => 'AN'];
    private const VOIES = ['etudiant' => 2, 'apprenti' => 3, 'pro' => 4, 'fc' => 5];
    private const NUMERO = '[RSP]\d\.(?:[A-Z]\.)?(?:\d+|St)';

    private Questions $q;
    /** @var array<string, true> */
    private array $avis;
    /** @var array<string, array> étapes en cours de lecture, par nom d'onglet */
    private array $o;

    /**
     * @param array<string, string> $reponses
     *
     * @return array{etapes: array<string, array>, questions: Questions, avis: list<string>}
     */
    public function lire(LectureClasseur $c, array $reponses): array
    {
        $this->q = new Questions($reponses);
        $this->avis = $this->o = [];
        foreach ($c->noms() as $nom => $masquee) {
            if (!preg_match('/^VET/i', $nom)) {
                continue;
            }
            if ($masquee) {
                $this->avis["Onglet $nom : masqué, non repris."] = true;
                continue;
            }
            $this->onglet($c->feuille($nom, self::DERNIERE_COLONNE));
        }
        if (!$this->o) {
            throw new Refus(isset($c->noms()['planif']) ? 'C\'est le fichier de travail d\'une étape : réimportez-le depuis cette étape.' : 'Aucun onglet « VET… » dans ce classeur : ce n\'est pas le fichier de maquette de l\'université.');
        }
        $this->unifier();
        $this->partager();

        return ['etapes' => array_map($this->etat(...), $this->o), 'questions' => $this->q, 'avis' => array_keys($this->avis)];
    }

    // ---------- un onglet ----------

    private function onglet(Feuille $f): void
    {
        foreach (self::TITRES as $case => $titre) {
            preg_match('/^([A-Z]+)(\d+)$/', $case, $m);
            if (EtatEtape::plat($f->texte((int) $m[2], $m[1])) !== EtatEtape::plat($titre)) {
                throw new Refus("Onglet {$f->nom} : la case $case devrait contenir « $titre ». Ce n'est pas le modèle connu du fichier de l'université.");
            }
        }
        $lignes = $this->lignes($f);
        $voies = array_keys(array_filter(self::VOIES, static fn ($n) => 'oui' === EtatEtape::plat($f->texte($n, 'AC'))));
        $modalite = match (true) {
            1 === preg_match('/\bFA\b/', $f->nom) || ($voies && !\in_array('etudiant', $voies, true)) => 'alternance',
            1 === preg_match('/\bFI\b/', $f->nom) || ($voies && !\in_array('apprenti', $voies, true) && !\in_array('pro', $voies, true)) => 'initial',
            default => 'commune',
        };
        $niveau = $f->texte(3, 'C');
        $code = $f->texte(2, 'C');
        $this->o[$f->nom] = [
            'cle' => 'n:' . $f->nom, 'onglet' => $f->nom, 'niveau' => $niveau ?: $f->nom, 'modalite' => $modalite, 'web' => $f->texte(5, 'C'),
            'champs' => ['code' => mb_substr($code, 0, 20), 'inscrits' => $this->effectif($f, 4), 'prevision' => $this->effectif($f, 5), 'voies' => $voies],
        ];
        if ('' !== ($autre = $f->texte(4, 'C')) && '-' !== $autre) {
            $this->o[$f->nom]['intitule'] = $autre;
        }
        $o = &$this->o[$f->nom];
        $o['semestres'] = $this->semestres($f->nom, $niveau, $lignes);
        $lignes = $this->corrigerSemestres($f->nom, $o['semestres'], $lignes);
        $o += $this->ues($f->nom, $lignes);
        $o['mod'] = $this->modules($f->nom, $lignes, $o['ue']);
        $lettres = array_count_values(array_merge([], ...array_map(static fn ($m) => preg_match('/^[RSP]\d\.([A-Z])\.\w+$/', $m['numero'], $x) ? [$x[1]] : [], array_values($o['mod']))));
        arsort($lettres);
        $o['parcours'] = array_key_first($lettres) ?? (isset($o['intitule']) ? mb_substr($o['intitule'], 0, 20) : null);
        $o['nom'] = implode(' ', array_filter([$o['niveau'], $o['parcours'] ? "parcours {$o['parcours']}" : null, 'commune' === $modalite ? null : $modalite]));
        $this->groupes($o);
        $o['hors'] = $this->suivis($f->nom, $lignes, $o['champs']);
    }

    private function effectif(Feuille $f, int $ligne): ?int
    {
        $v = Valeur::entier($f->valeur($ligne, 'I'), 9999);
        if ($v instanceof Valeur) {
            $this->avis["Onglet {$f->nom} : effectif « {$v->lue} » illisible, non repris."] = true;

            return null;
        }

        return $v;
    }

    /** Lignes utiles, jusqu'aux totaux. Une ligne barrée est à supprimer (consigne du fichier) : elle n'est pas reprise. */
    private function lignes(Feuille $f): array
    {
        $r = [];
        for ($n = self::PREMIERE_LIGNE; $n <= $f->derniereLigne(); ++$n) {
            if (str_starts_with(EtatEtape::plat($f->texte($n, 'AG')), 'heuresetudiant') || str_starts_with(EtatEtape::plat($f->texte($n, 'AI')), 'total')) {
                break;
            }
            $l = ['n' => $n, 'sem' => EtatEtape::plat($f->texte($n, 'B')), 'ue' => $f->texte($n, 'C'), 'codeUe' => $f->texte($n, 'D'), 'lib' => $f->texte($n, 'H'), 'code' => $f->texte($n, 'I')];
            foreach (['heures' => self::HEURES, 'groupes' => self::GROUPES] as $k => $colonnes) {
                foreach ($colonnes as $t => $col) {
                    $l[$k][$t] = $this->nombre($f, $n, $col, ('heures' === $k ? 'heures de ' : 'groupes de ') . $t, 'heures' === $k ? 999.99 : 999);
                }
            }
            $l['coef'] = $this->nombre($f, $n, 'AS', 'coefficient', 9999.99);
            $l['ects'] = $this->nombre($f, $n, 'AT', 'ECTS', 99.9, 1);
            $l['aHeures'] = array_sum($l['heures']) > 0;
            if ('' === $l['lib'] && !$l['coef'] && !$l['aHeures'] && !$l['ects'] && !self::numero($l['ue'])[0] && !self::estSuivi($l['ue'])) {
                continue; // ligne d'attente du modèle, sans contenu
            }
            if ($f->barree($n, '' !== $l['lib'] ? 'H' : 'C')) {
                $this->avis["Onglet {$f->nom}, ligne $n : « " . mb_strimwidth($l['lib'] ?: $l['ue'], 0, 50, '…') . ' » est barré, donc à supprimer : non repris.'] = true;
                continue;
            }
            foreach (['M', 'R', 'W'] as $col) {
                if ('' !== $f->texte($n, $col)) {
                    $this->avis["Onglet {$f->nom}, ligne $n : contenu de la colonne $col non repris."] = true;
                }
            }
            $oui = static fn (string $col) => EtatEtape::plat($f->texte($n, $col));
            $coche = static fn (string ...$cols) => [] !== array_filter($cols, static fn ($col) => '' !== $f->texte($n, $col));
            $l += [
                'commun' => $f->texte($n, 'N'), 'teds' => 'oui' === $oui('AD'), 'porte' => $oui('AP'), 'par' => $f->texte($n, 'AQ'),
                'optionUe' => str_starts_with($oui('E'), 'option'), 'option' => str_starts_with($oui('J'), 'option'),
                'type' => $f->texte($n, 'AB'), 'cnu' => $f->texte($n, 'AE'), 'cnu2' => $f->texte($n, 'AG'),
                'commentaire' => implode(' ; ', array_filter([$f->texte($n, 'BR'), $f->texte($n, 'BS')])),
                'evaluation' => match (true) {
                    $coche('AZ', 'BA', 'BF', 'BG') => EtatEtape::EVALUATIONS[1],
                    !$coche('AV', 'AW', 'AX', 'AY', 'BB') && $coche('BC', 'BD', 'BE', 'BH', 'BI', 'BJ', 'BK', 'BL', 'BM', 'BN') => EtatEtape::EVALUATIONS[2],
                    default => EtatEtape::EVALUATIONS[0],
                },
            ];
            $r[] = $l;
        }

        return $r;
    }

    private function nombre(Feuille $f, int $n, string $col, string $quoi, float $max, int $decimales = 2): float
    {
        $v = Valeur::nombre($f->valeur($n, $col), $max, $decimales);
        if ($v instanceof Valeur) {
            $this->q->poser("nombre|{$f->nom}|$n|$col", $this->titre($f->nom, "ligne $n"), "« {$v->lue} » {$v->raison} ($quoi, case $col$n).", ['vide' => 'Laisser la case vide']);

            return 0.0;
        }

        return $v;
    }

    // ---------- semestres ----------

    /** « BUT 2 » : 3 et 4. @return list<int> */
    private function semestres(string $onglet, string $niveau, array $lignes): array
    {
        if (preg_match('/^(BUT|L|LICENCE|B\.?U\.?T\.?)\s*([1-3])\b/iu', $niveau, $m)) {
            return [2 * $m[2] - 1, 2 * $m[2]];
        }
        if (preg_match('/^(M|MASTER)\s*([12])\b/iu', $niveau, $m)) {
            return [5 + 2 * $m[2], 6 + 2 * $m[2]];
        }
        $vus = array_count_values(array_map(static fn ($l) => intdiv((self::semestreEcrit($l) ?? 0) + 1, 2), $lignes));
        unset($vus[0]);
        arsort($vus);
        $propose = array_key_first($vus) ?? 3;
        $choix = [];
        foreach (array_unique([$propose, 1, 2, 3]) as $a) {
            $choix['a' . $a] = 'Semestres ' . (2 * $a - 1) . ' et ' . 2 * $a;
        }
        $a = (int) substr($this->q->poser("niveau|$onglet", $this->titre($onglet), 'Le niveau « ' . $niveau . ' » ne dit pas de quels semestres il s\'agit.', $choix), 1);

        return [2 * $a - 1, 2 * $a];
    }

    /** Semestre que disent l'UE (« 3.1 Réaliser ») ou le numéro du module (« R3.01 ») */
    private static function semestreEcrit(array $l): ?int
    {
        return preg_match('/^(?:UE\s*)?([1-9])\.\d/iu', $l['ue'], $m) || preg_match('/^[RSP]([1-9])\./', $l['ue'], $m) || preg_match('/^[RSP]?([1-9])\./', $l['lib'], $m) ? (int) $m[1] : null;
    }

    /** La colonne « Semestre » dit Impair ou Pair ; vide, fausse ou contraire à l'UE, l'outil propose le semestre de l'UE. */
    private function corrigerSemestres(string $onglet, array $semestres, array $lignes): array
    {
        $aCorriger = [];
        $precedent = $semestres[0];
        foreach ($lignes as $i => $l) {
            $colonne = ['impair' => $semestres[0], 'pair' => $semestres[1]][$l['sem']] ?? null;
            $ecrit = self::semestreEcrit($l);
            $ecrit = \in_array($ecrit, $semestres, true) ? $ecrit : null;
            $lignes[$i]['s'] = $precedent = $ecrit ?? $colonne ?? $precedent;
            if (null === $colonne || (null !== $ecrit && $ecrit !== $colonne)) {
                $aCorriger[$l['sem'] . '|' . $precedent][] = $i;
            }
        }
        foreach ($aCorriger as $k => $l) {
            [$sem, $s] = explode('|', $k);
            $autre = $semestres[0] === (int) $s ? $semestres[1] : $semestres[0];
            $mot = static fn (int $x) => $x % 2 ? 'Impair' : 'Pair';
            $nums = self::liste(array_map(static fn ($i) => $lignes[$i]['n'], $l));
            $seule = 1 === \count($l);
            $probleme = match ($sem) {
                '' => 'La colonne « Semestre » est vide sur ' . ($seule ? "la ligne $nums" : \count($l) . " lignes ($nums)") . ' : ' . ($seule ? 'elle serait oubliée' : 'elles seraient oubliées') . ' dans les totaux.',
                'impair', 'pair' => 'La colonne « Semestre » dit « ' . ucfirst($sem) . ' » ' . ($seule ? "à la ligne $nums" : "aux lignes $nums") . ', alors que l\'UE est du semestre ' . $s . '.',
                default => 'La colonne « Semestre » contient « ' . mb_strtoupper($sem) . ' » ' . ($seule ? "à la ligne $nums" : "aux lignes $nums") . '.',
            };
            if ('autre' === $this->q->poser("semestre|$onglet|$k|$nums", $this->titre($onglet, $seule ? str_replace('_', ' ', $lignes[$l[0]]['lib']) : ''), $probleme, ['oui' => "Écrire « {$mot((int) $s)} » (S$s), d'après " . ($seule ? 'son' : 'leur') . ' UE', 'autre' => "Écrire « {$mot($autre)} » (S$autre)"])) {
                foreach ($l as $i) {
                    $lignes[$i]['s'] = $autre;
                }
            }
        }

        return $lignes;
    }

    // ---------- UE ----------

    /** Lignes sans module qui portent des ECTS ; les modules s'y rattachent par le code de l'UE, sinon son numéro, sinon la ligne du dessus. */
    private function ues(string $onglet, array &$lignes): array
    {
        $ue = $parCode = $parNumero = [];
        foreach ($lignes as $i => $l) {
            if ('' !== $l['lib'] || '' !== $l['code'] || self::numero($l['ue'])[0] || self::estSuivi($l['ue']) || (!$l['ects'] && $l['aHeures'])) {
                continue;
            }
            $lib = self::libelleUe($l['ue']);
            $cle = 'n' . $l['n'];
            $lignes[$i]['estUe'] = $cle;
            if ('' === $lib && '' === $l['codeUe']) {
                continue;
            }
            $ue[$cle] = ['s' => $l['s'], 'libelle' => mb_substr($lib, 0, 120), 'code' => mb_substr($l['codeUe'], 0, 20), 'ects' => $l['ects'], 'caractere' => EtatEtape::CARACTERES[(int) $l['optionUe']]];
            $parCode[$l['codeUe'] ?: "\0"] ??= $cle;
            $parNumero[self::numeroUe($l['ue']) ?: "\0"] ??= $cle;
        }
        unset($parCode["\0"], $parNumero["\0"]);
        $dessus = array_key_first($ue);
        $sansUe = [];
        foreach ($lignes as $i => $l) {
            if (isset($l['estUe'])) {
                $dessus = isset($ue[$l['estUe']]) ? $l['estUe'] : $dessus;
                continue;
            }
            if ('' === $l['lib'] && '' === $l['code']) {
                continue; // suivi ou portfolio sur une ligne d'UE
            }
            $lignes[$i]['dansUe'] = $trouvee = $parCode[$l['codeUe']] ?? $parNumero[self::numeroUe($l['ue'])] ?? null;
            if (null === $trouvee && null !== $dessus) {
                $sansUe[$dessus][] = $i;
            }
        }
        foreach ($sansUe as $cle => $l) {
            $noms = implode(', ', array_map(static fn ($i) => '« ' . mb_strimwidth($lignes[$i]['lib'] ?: $lignes[$i]['code'], 0, 40, '…') . ' » (ligne ' . $lignes[$i]['n'] . ')', $l));
            $r = $this->q->poser("ue|$onglet|$cle|$noms", $this->titre($onglet), 'Aucune UE connue pour ' . $noms . '.', ['dessus' => 'Rattacher à l\'UE du dessus, ' . EtatEtape::nomUe($ue[$cle]), 'aucune' => 'Ne compter dans aucune UE']);
            foreach ($l as $i) {
                $lignes[$i]['dansUe'] = 'dessus' === $r ? $cle : null;
                $lignes[$i]['s'] = 'dessus' === $r ? $ue[$cle]['s'] : $lignes[$i]['s'];
            }
        }

        return ['ue' => $ue];
    }

    private static function libelleUe(string $t): string
    {
        return trim((string) preg_replace(['/^UE\s*(?=\d)/iu', '/^(\d+\.\d+)[_\s]+/', '/_/'], ['', '$1 ', ' '], $t));
    }

    private static function numeroUe(string $t): string
    {
        return preg_match('/^(?:UE\s*)?(\d+\.\d+)/iu', $t, $m) ? $m[1] : '';
    }

    // ---------- modules ----------

    /** « R5.A.2= R5.D.2 Projet » : [« R5.A.02 = R5.D.02 », « Projet »] ; ['', le libellé] sans numéro. @return array{0: string, 1: string} */
    private static function numero(string $t): array
    {
        if (!preg_match('/^(' . self::NUMERO . ')((?:\s*=\s*' . self::NUMERO . ')*)[\s_:–-]*(.*)$/su', $t, $m)) {
            return ['', $t];
        }
        $l = array_map(static fn ($x) => (string) preg_replace('/\.(\d)$/', '.0$1', trim($x)), explode('=', $m[1] . $m[2]));

        return [implode(' = ', array_filter($l)), trim(str_replace('_', ' ', $m[3]))];
    }

    private static function estSuivi(string $t): bool
    {
        return 1 === preg_match('/^(encadrement|suivi|tutorat)/', EtatEtape::plat($t));
    }

    /** Regroupe les lignes d'un même module et tranche ce qu'elles disent de différent. */
    private function modules(string $onglet, array $lignes, array $ue): array
    {
        $g = [];
        $sans = [];
        foreach ($lignes as $l) {
            $enUe = '' === $l['lib'] && '' === $l['code']; // portfolio ou module sur une ligne d'UE
            if (isset($l['estUe']) || ($enUe && !self::numero($l['ue'])[0])) {
                continue;
            }
            if ($enUe) {
                $l = ['lib' => $l['ue'], 'code' => $l['codeUe'], 'option' => $l['optionUe']] + $l;
            }
            [$num, $lib] = self::numero($l['lib']);
            $l['libelle'] = $lib;
            '' !== $num ? $g[$num][] = $l : $sans[] = $l;
        }
        $this->sansNumero($onglet, $sans, $g);
        $this->memeModule($onglet, $g);
        $r = [];
        foreach ($g as $num => $l) {
            $r[$num] = $this->module($onglet, (string) $num, $l, $g, $ue);
        }

        return $r;
    }

    private function sansNumero(string $onglet, array $sans, array &$g): void
    {
        $parCode = [];
        foreach ($g as $num => $l) {
            foreach ($l as $x) {
                $parCode[$x['code']] ??= $num;
            }
        }
        unset($parCode['']);
        foreach ($sans as $l) {
            $nom = $l['lib'] ?: $l['code'];
            $connu = $parCode[$l['code']] ?? null;
            $choix = $connu ? ['connu' => "C'est $connu, d'après son code"] : [];
            if ('' !== $l['code']) {
                $choix['code'] = "Prendre son code {$l['code']} comme numéro";
            }
            $r = $this->q->poser("numero|$onglet|{$l['n']}|$nom", $this->titre($onglet, "ligne {$l['n']}"), "« $nom » n'a pas de numéro de module (R3.01, S3.01…).", $choix + ['non' => 'Ne pas reprendre la ligne']);
            if ('non' !== $r) {
                $g['connu' === $r ? $connu : $l['code']][] = $l;
            }
        }
    }

    /** Deux numéros pour un même code, ou un numéro presque pareil sans code : sans doute le même module. */
    private function memeModule(string $onglet, array &$g): void
    {
        $codes = array_map(static fn ($l) => array_count_values(array_filter(array_column($l, 'code'))), $g);
        foreach (array_keys($g) as $num) {
            $vers = null;
            if (1 === \count($codes[$num])) {
                $code = (string) array_key_first($codes[$num]);
                foreach ($g as $autre => $l) {
                    // le code doit être celui de l'autre module, pas une faute sur une de ses lignes
                    if ($autre !== $num && isset($codes[$autre][$code]) && max($codes[$autre]) === $codes[$autre][$code] && ($codes[$autre][$code] > $codes[$num][$code] || ($codes[$autre][$code] === $codes[$num][$code] && \count($l) > \count($g[$num])))) {
                        [$vers, $pourquoi] = [$autre, "a le même code Apogée ($code) que $autre"];
                    }
                }
            } elseif (!$codes[$num]) {
                foreach ($g as $autre => $l) {
                    if ($autre !== $num && $codes[$autre] && preg_replace('/\.[A-Z]\./', '.', (string) $autre) === $num && EtatEtape::plat($l[0]['libelle']) === EtatEtape::plat($g[$num][0]['libelle'])) {
                        [$vers, $pourquoi] = [$autre, "n'a pas de code Apogée et a le même libellé que $autre"];
                    }
                }
            }
            if (null !== $vers && isset($g[$vers]) && 'oui' === $this->q->poser("meme|$onglet|$num|$vers", $this->titre($onglet, (string) $num), "$num $pourquoi.", ['oui' => "C'est le même module : $vers", 'non' => 'Garder deux modules'])) {
                $g[$vers] = [...$g[$vers], ...array_map(static fn ($l) => ['libelle' => $g[$vers][0]['libelle']] + $l, $g[$num])];
                unset($g[$num]);
            }
        }
    }

    private function module(string $onglet, string $num, array $l, array $g, array $ue): array
    {
        $titre = $this->titre($onglet, $num);
        $avec = array_values(array_filter($l, static fn ($x) => $x['aHeures']));
        if (\count($avec) > 1) {
            $n = self::liste(array_column($avec, 'n'));
            $identiques = 1 === \count(array_unique(array_map(static fn ($x) => json_encode($x['heures']), $avec)));
            $choix = [];
            foreach ($identiques ? [$avec[0]] : $avec as $x) {
                $choix['l' . $x['n']] = 'Garder celles de la ligne ' . $x['n'] . ' (' . self::heures($x['heures']) . ')';
            }
            $r = $this->q->poser("heures|$onglet|$num|$n", $titre, "Ses heures sont écrites sur plusieurs lignes ($n) : elles seraient comptées plusieurs fois.", $choix + ['somme' => 'Les additionner']);
            if ('somme' === $r) {
                foreach (EtatEtape::TYPES as $t) {
                    $avec[0]['heures'][$t] = array_sum(array_map(static fn ($x) => $x['heures'][$t], $avec));
                }
            } else {
                $avec = array_values(array_filter($avec, static fn ($x) => 'l' . $x['n'] === $r));
            }
        }
        $p = $avec[0] ?? $l[0]; // la ligne qui porte les heures fait foi pour le reste
        $s = array_count_values(array_column($l, 's'));
        arsort($s);
        $r = [
            's' => $avec ? $p['s'] : array_key_first($s), 'numero' => $num, 'libelle' => $this->lePlusFrequent(array_column($l, 'libelle')), 'code' => $this->code($onglet, $num, $l, $p, $g),
            'codeCommun' => mb_substr($this->lePlusFrequent(array_column($l, 'commun')), 0, 20), 'cnu' => $this->cnu($titre, $p, 'cnu'), 'cnu2' => $this->cnu($titre, $p, 'cnu2'),
            'evaluation' => $p['evaluation'], 'type' => $this->enseignement($titre, $p), 'commentaire' => mb_substr(implode(' ; ', array_unique(array_filter(array_column($l, 'commentaire')))), 0, 255),
            'caractere' => EtatEtape::CARACTERES[(int) $p['option']], 'teds' => \in_array(true, array_column($l, 'teds'), true) ? 'oui' : 'non',
            'coef' => [], 'heures' => $p['heures'], 'cellules' => $p['groupes'], 'groupes' => array_fill_keys(EtatEtape::TYPES, null), 'porte' => [], 'partage' => '',
            'par' => $p['par'] ?: $this->lePlusFrequent(array_column($l, 'par')), 'porteLigne' => $p['porte'], 'aHeures' => (bool) $avec,
        ];
        $cnus = array_unique(array_filter(array_column($l, 'cnu')));
        if (\count($cnus) > 1) {
            $this->avis["$titre : sections CNU différentes selon les lignes (" . implode(', ', $cnus) . "), « {$p['cnu']} » est reprise."] = true;
        }
        foreach ($l as $x) {
            $u = $x['dansUe'] ?? null;
            if (null === $u || !$x['coef']) {
                continue;
            }
            if ($ue[$u]['s'] !== $r['s']) {
                $this->avis["$titre : coefficient de la ligne {$x['n']} non repris, l'UE est d'un autre semestre."] = true;
                continue;
            }
            $deja = $r['coef'][$u] ?? null;
            if (null === $deja) {
                $r['coef'][$u] = $x['coef'];
            } else {
                $somme = $deja + $x['coef'];
                $c = $this->q->poser("coef|$onglet|$num|{$x['n']}", $titre, 'Il figure deux fois dans l\'UE ' . EtatEtape::nomUe($ue[$u]) . ', avec les coefficients ' . Valeur::nbr($deja) . ' et ' . Valeur::nbr($x['coef']) . '.',
                    ['premier' => 'Garder ' . Valeur::nbr($deja), 'second' => 'Garder ' . Valeur::nbr($x['coef']), 'somme' => 'Les additionner (' . Valeur::nbr($somme) . ')']);
                $r['coef'][$u] = ['premier' => $deja, 'second' => $x['coef'], 'somme' => $somme][$c];
            }
        }

        return $r;
    }

    private function code(string $onglet, string $num, array $l, array $p, array $g): string
    {
        $codes = array_count_values(array_filter(array_column($l, 'code')));
        if (\count($codes) < 2) {
            return mb_substr((string) (array_key_first($codes) ?? ''), 0, 20);
        }
        // un code surtout employé par un autre module est sans doute une erreur de recopie
        $ailleurs = [];
        foreach ($g as $autre => $x) {
            foreach ($autre === $num ? [] : array_count_values(array_filter(array_column($x, 'code'))) as $c => $n) {
                $ailleurs[$c] = max($ailleurs[$c] ?? 0, $n);
            }
        }
        $choix = array_keys($codes);
        usort($choix, static fn ($a, $b) => [($ailleurs[$a] ?? 0) >= $codes[$a], $codes[$b], $b === $p['code']] <=> [($ailleurs[$b] ?? 0) >= $codes[$b], $codes[$a], $a === $p['code']]);
        $r = $this->q->poser("code|$onglet|$num", $this->titre($onglet, $num), 'Il a plusieurs codes Apogée selon les lignes : ' . implode(', ', $choix) . '.', array_combine($choix, array_map(static fn ($c) => "Garder $c", $choix)));

        return mb_substr($r, 0, 20);
    }

    private function cnu(string $titre, array $p, string $k): string
    {
        $v = Valeur::cnu($p[$k]);
        if ($v instanceof Valeur) {
            $this->q->poser("$k|$titre", $titre, "Ligne {$p['n']}, section CNU : « {$v->lue} » {$v->raison}.", ['vide' => 'La laisser à remplir']);

            return '';
        }

        return $v;
    }

    private function enseignement(string $titre, array $p): string
    {
        $v = Valeur::choix($p['type'], EtatEtape::ENSEIGNEMENTS);
        if ($v instanceof Valeur) {
            return $this->q->poser("type|$titre", $titre, "Ligne {$p['n']}, type d'enseignement : « {$v->lue} » n'est pas connu.", array_combine(EtatEtape::ENSEIGNEMENTS, array_map(ucfirst(...), EtatEtape::ENSEIGNEMENTS)));
        }

        return $v;
    }

    /**
     * Encadrement et suivis : une ligne d'UE sans numéro, qui a des heures. Le mode retenu redonne le total du fichier (heures × nombre) :
     * par groupe ou par étudiant si le nombre est celui de l'étape, sinon un forfait de ce total.
     */
    private function suivis(string $onglet, array $lignes, array $champs): array
    {
        $r = [];
        foreach ($lignes as $l) {
            if (isset($l['estUe']) || '' !== $l['lib'] || '' !== $l['code'] || self::numero($l['ue'])[0]) {
                continue;
            }
            $types = array_keys(array_filter($l['heures']));
            $h = array_sum($l['heures']);
            $total = array_sum(array_map(static fn ($t) => $l['heures'][$t] * $l['groupes'][$t] * ('CM' === $t ? 1.5 : 1), $types));
            $n = $h ? $total / $h : 0;
            $mode = match (true) {
                $n > 1 && abs($n - $champs['groupes']['TD']) < 0.001 => 'groupe',
                $n > 1 && null !== $champs['prevision'] && abs($n - $champs['prevision']) < 0.001 => 'etudiant',
                default => 'forfait',
            };
            $heures = round('forfait' === $mode && $total ? $total : $h, 2);
            $nom = "Onglet $onglet, « {$l['ue']} »";
            if ($heures > 999.99) {
                $this->avis["$nom : total de " . Valeur::nbr($total) . ' h trop grand pour un forfait, ' . Valeur::nbr($h) . ' h reprises.'] = true;
                $heures = round($h, 2);
            }
            if ($h && !$total) {
                $this->avis["$nom : aucun groupe, donc compté pour 0 dans le fichier ; la planif compte un forfait de " . Valeur::nbr($heures) . ' h.'] = true;
            } elseif ($h && 'non' === $l['porte']) {
                $this->avis["$nom : « Enseign. porté » est à « non »" . ('' === $l['par'] ? '' : " ({$l['par']})") . ', donc hors du total du fichier ; la planif, elle, compte ses ' . Valeur::nbr($total) . ' HeTD.'] = true;
            }
            $r['n' . $l['n']] = ['s' => $l['s'], 'libelle' => mb_substr($l['ue'], 0, 150), 'code' => mb_substr($l['codeUe'], 0, 20), 'heures' => $heures, 'mode' => $mode];
        }

        return $r;
    }

    /** Groupes de l'étape : le nombre le plus fréquent sur les lignes qui ont des heures. */
    private function groupes(array &$o): void
    {
        foreach (EtatEtape::TYPES as $t) {
            $n = array_count_values(array_map(static fn ($m) => (int) $m['cellules'][$t], array_filter($o['mod'], static fn ($m) => $m['heures'][$t] > 0 && $m['cellules'][$t] > 0)));
            arsort($n);
            $o['champs']['groupes'][$t] = array_key_first($n) ?? 1;
            if (!$n) {
                $o['sansGroupe'][] = $t; // le fichier ne dit rien pour ce type
            }
        }
    }

    // ---------- d'un onglet à l'autre ----------

    /** Un module est le même dans toutes les étapes : un seul numéro, un seul libellé. */
    private function unifier(): void
    {
        $numeros = [];
        foreach ($this->o as $o) {
            foreach ($o['mod'] as $num => $m) {
                if ('' !== $m['code']) {
                    $numeros[$m['code']][$num][] = $o['onglet'];
                }
            }
        }
        foreach ($numeros as $code => $l) {
            if (\count($l) < 2) {
                continue;
            }
            uasort($l, static fn ($a, $b) => \count($b) <=> \count($a));
            $bon = (string) array_key_first($l);
            foreach (\array_slice($l, 1, null, true) as $num => $onglets) {
                $num = (string) $num;
                // un même code pour deux modules présents ensemble dans un onglet : ce n'est pas une faute de numéro
                if (array_filter($onglets, fn ($x) => isset($this->o[$x]['mod'][$bon])) || 'oui' !== $this->q->poser("numero|$code|$num|$bon", implode(', ', array_map(fn ($x) => $this->o[$x]['nom'], $onglets)) . ", $num",
                    "Son code Apogée $code est celui de $bon dans " . implode(', ', array_map(fn ($x) => $this->o[$x]['nom'], $l[$bon])) . '.', ['oui' => "C'est le même module : $bon", 'non' => "Garder $num"])) {
                    continue;
                }
                foreach ($onglets as $x) {
                    $this->o[$x]['mod'] = array_combine(array_map(static fn ($k) => (string) $k === $num ? $bon : $k, array_keys($this->o[$x]['mod'])), $this->o[$x]['mod']);
                    $this->o[$x]['mod'][$bon]['numero'] = $bon;
                }
            }
        }
        $libelles = $teds = [];
        foreach ($this->o as $o) {
            foreach ($o['mod'] as $num => $m) {
                if ('' !== $m['libelle']) {
                    $libelles[$num][] = mb_substr($m['libelle'], 0, 150);
                }
                $teds[$num] = ($teds[$num] ?? false) || 'oui' === $m['teds'];
            }
        }
        foreach ($teds as $num => $t) {
            $num = (string) $num;
            $choix = [];
            $n = array_count_values($libelles[$num] ?? []);
            arsort($n);
            foreach (array_keys($n) as $x) {
                $choix[EtatEtape::plat((string) $x)] ??= $x;
            }
            $lib = (string) (reset($choix) ?: '');
            if (\count($choix) > 1) {
                $cles = array_map(static fn ($i) => "l$i", range(0, \count($choix) - 1));
                $r = $this->q->poser("libelle|$num|" . implode('|', $choix), $num, 'Son libellé change d\'un onglet à l\'autre ; un module n\'en a qu\'un.', array_combine($cles, array_map(static fn ($x) => "« $x »", array_values($choix))));
                $lib = (string) array_combine($cles, array_values($choix))[$r];
            }
            foreach ($this->o as &$o) {
                if (isset($o['mod'][$num])) {
                    $o['mod'][$num] = ['libelle' => $lib, 'teds' => $t ? 'oui' : 'non'] + $o['mod'][$num];
                }
            }
            unset($o);
        }
    }

    /**
     * Heures communes : « CM porté par… » dans la colonne « Formation portant l'élément », ou CM compté dans deux parcours.
     * Chaque groupe d'étapes qui ont la même étape porteuse forme un partage.
     */
    private function partager(): void
    {
        $porte = []; // numéro => onglet => [types, onglet qui porte]
        foreach ($this->o as $nom => $o) {
            foreach ($o['mod'] as $num => $m) {
                if ($x = $this->porteAilleurs($nom, (string) $num, $m)) {
                    $porte[$num][$nom] = $x;
                }
            }
        }
        $this->cmEnDouble($porte);
        foreach ($porte as $num => $l) {
            $this->grouper((string) $num, $l);
        }
        foreach ($this->o as $nom => $o) {
            foreach (array_keys($o['mod']) as $num) {
                $this->regler($nom, (string) $num);
            }
        }
    }

    /** @return array{0: list<string>, 1: string}|null types et onglet qui les porte */
    private function porteAilleurs(string $nom, string $num, array $m): ?array
    {
        if (!$m['aHeures']) {
            return null;
        }
        $o = $this->o[$nom];
        $titre = $o['nom'] . ', ' . $num;
        $avec = array_keys(array_filter($m['heures']));
        [$types, $verbe, $qui] = self::commentairePorte($m['par']) ?? [[], '', ''];
        $types = array_values(array_intersect($types, $avec));
        if ($types) {
            $p = $this->ongletNomme($qui, $nom, $num);
            if (null === $p) {
                $ici = 'ici' === $this->q->poser("porteur|$nom|$num", $titre, "« {$m['par']} » : cette étape n'est pas dans le fichier, ou n'a pas ce module.", ['ici' => 'Compter les heures ici, avec les groupes de l\'étape', 'zero' => 'Garder 0 groupe, donc aucune heure comptée']);
                $this->o[$nom]['mod'][$num]['zero'] = $ici ? 'non' : 'oui';

                return null;
            }
            $nomP = $this->o[$p]['nom'];
            $liste = implode(' et ', $types);
            if ('porte' !== $verbe && 'separe' === $this->q->poser("mutualise|$nom|$num", $titre, "Le commentaire dit « {$m['par']} », sans dire qui porte.", ['porte' => "$liste porté par $nomP", 'separe' => 'Garder séparé'])) {
                $this->o[$nom]['mod'][$num]['ecarte'] = true;

                return null;
            }
            $mp = $this->o[$p]['mod'][$num];
            $manque = array_filter($types, static fn ($t) => !$mp['heures'][$t] || !$mp['cellules'][$t]);
            if ($manque && 'ici' === $this->q->poser("jamais|$nom|$num|" . implode($manque), $titre, implode(' et ', $manque) . " porté par $nomP d'après le commentaire, mais $nomP ne " . (1 === \count($manque) ? 'le' : 'les') . ' compte pas : personne ne ' . (1 === \count($manque) ? 'le' : 'les') . ' porte.', ['porteur' => "Compter dans $nomP, avec ses groupes", 'ici' => 'Compter ici, avec les groupes de l\'étape'])) {
                $this->o[$nom]['mod'][$num]['zero'] = 'non';

                return null;
            }
            foreach ($manque as $t) {
                $this->o[$p]['mod'][$num]['heures'][$t] = $mp['heures'][$t] ?: $m['heures'][$t];
                $this->o[$p]['mod'][$num]['cellules'][$t] = $this->o[$p]['champs']['groupes'][$t];
            }
            $reste = array_values(array_diff($avec, $types));
            if ('non' === $m['porteLigne'] && $reste && 'tout' === $this->q->poser("nonporte|$nom|$num", $titre, '« Enseign. porté » est à « non », alors que seul ' . $liste . " est porté par $nomP : ses " . implode(' et ', $reste) . ' ne seraient pas comptés.', ['types' => "$liste commun, " . implode(' et ', $reste) . ' portés ici', 'tout' => "Tout est porté par $nomP"])) {
                $types = $avec;
            }

            return [$types, $p];
        }
        if ('non' === $m['porteLigne']) {
            $r = $this->q->poser("porte|$nom|$num", $titre, '« Enseign. porté » est à « non » sur la ligne de ses heures (' . self::heures($m['heures']) . '), sans étape qui les porte : elles ne seraient comptées nulle part.', ['ici' => 'Compter ses heures ici', 'zero' => 'Ne pas les compter (0 groupe)']);
            $this->o[$nom]['mod'][$num]['zero'] = 'ici' === $r ? null : 'oui';
        }

        return null;
    }

    /** « CM/TD porté par X » : [[CM, TD], porte, X]. @return array{0: list<string>, 1: string, 2: string}|null */
    public static function commentairePorte(string $t): ?array
    {
        if (!preg_match('~^((?:CM|TD|TP)(?:\s*(?:/|,|\+|&|et)\s*(?:CM|TD|TP))*)\s+(port\w+|mutualis\w+)\s*(?:par|avec|:)?\s+(.+)$~iu', $t, $m)) {
            return null;
        }
        preg_match_all('/CM|TD|TP/i', $m[1], $types);

        return [array_values(array_intersect(EtatEtape::TYPES, array_map(strtoupper(...), $types[0]))), str_starts_with(mb_strtolower($m[2]), 'port') ? 'porte' : 'mutualise', trim($m[3])];
    }

    /** L'onglet dont le libellé est cité ; l'initial et l'alternance ont souvent le même : la même modalité d'abord. */
    private function ongletNomme(string $qui, string $sauf, string $num): ?string
    {
        $qui = EtatEtape::plat($qui);
        $l = [];
        foreach ($this->o as $nom => $o) { // « … - VET 5 FA » : l'onglet est nommé
            if ($nom !== $sauf && isset($o['mod'][$num]) && str_ends_with($qui, EtatEtape::plat($nom))) {
                return $nom;
            }
        }
        foreach ($this->o as $nom => $o) {
            foreach ($nom === $sauf || !isset($o['mod'][$num]) ? [] : [$o['web'], $o['nom'], $nom] as $x) {
                $x = EtatEtape::plat($x);
                if (\strlen($x) > 2 && \strlen($qui) > 2 && (str_starts_with($x, $qui) || str_starts_with($qui, $x))) {
                    $l[$nom] = [$o['modalite'] !== $this->o[$sauf]['modalite'], -similar_text($x, $qui)];
                    break;
                }
            }
        }
        asort($l);

        return null === ($k = array_key_first($l)) ? null : (string) $k;
    }

    /** Module commun d'après son numéro, dont le CM est compté dans deux parcours de la même modalité */
    private function cmEnDouble(array &$porte): void
    {
        $poids = array_count_values(array_merge([], ...array_map(static fn ($l) => array_column($l, 1), array_values($porte))));
        $l = [];
        foreach ($this->o as $nom => $o) {
            foreach ($o['mod'] as $num => $m) {
                if (!isset($porte[$num][$nom]) && empty($m['ecarte']) && $m['heures']['CM'] && $m['cellules']['CM'] && preg_match('/=|^[RSP]\d\.\d/', (string) $num)) {
                    $l[$num][$m['s'] . '|' . $o['modalite']][] = $nom;
                }
            }
        }
        foreach ($l as $num => $groupes) {
            foreach ($groupes as $noms) {
                if (\count(array_unique(array_map(fn ($x) => $this->o[$x]['parcours'], $noms))) < 2) {
                    continue;
                }
                usort($noms, static fn ($a, $b) => ($poids[$b] ?? 0) <=> ($poids[$a] ?? 0));
                $p = array_shift($noms);
                $r = $this->q->poser("double|$num|$p|" . implode('|', $noms), "$num " . $this->o[$p]['mod'][$num]['libelle'], 'Le CM est compté dans ' . implode(' et ', array_map(fn ($x) => $this->o[$x]['nom'], [$p, ...$noms])) . ', alors que son numéro le dit commun aux parcours.',
                    ['porte' => 'CM porté par ' . $this->o[$p]['nom'], 'separe' => 'Garder tel quel, chacun son CM']);
                foreach ($noms as $x) {
                    'porte' === $r ? $porte[$num][$x] = [['CM'], $p] : $this->o[$x]['mod'][$num]['ecarte'] = true;
                }
                if ('separe' === $r) {
                    $this->o[$p]['mod'][$num]['ecarte'] = true;
                }
            }
        }
    }

    /**
     * Un partage par groupe d'étapes : l'initial et l'alternance ont chacun le leur pour un même numéro.
     *
     * @param array<string, array{0: list<string>, 1: string}> $l
     */
    private function grouper(string $num, array $l): void
    {
        $groupes = [];
        foreach ($l as $nom => [$types, $p]) {
            for ($i = 0; isset($l[$p]) && !array_diff($types, $l[$p][0]) && $i < \count($l); ++$i) {
                $p = $l[$p][1]; // celle qui est citée les fait elle-même porter par une autre
            }
            if (isset($l[$p]) && !array_diff($types, $l[$p][0])) {
                $this->avis["{$this->o[$nom]['nom']}, $num : des étapes disent se porter l'une l'autre ; chacune garde ses heures."] = true;
                continue;
            }
            $partage = EtatEtape::partage($types, $this->o[$p]['cle']);
            $this->o[$nom]['mod'][$num] = ['partage' => $partage, 'porte' => array_fill_keys($types, $this->o[$p]['cle'])] + $this->o[$nom]['mod'][$num];
            $groupes[$p][$partage] = ($groupes[$p][$partage] ?? 0) + 1;
        }
        foreach ($groupes as $p => $n) {
            arsort($n);
            if ('' === $this->o[$p]['mod'][$num]['partage']) {
                $this->o[$p]['mod'][$num]['partage'] = array_key_first($n);
            }
        }
        // un partage n'a qu'un code commun
        $codes = [];
        foreach ($this->o as $o) {
            if ('' !== ($partage = $o['mod'][$num]['partage'] ?? '')) {
                $codes[$partage][] = $o['mod'][$num]['codeCommun'];
            }
        }
        foreach ($this->o as &$o) {
            if (isset($codes[$o['mod'][$num]['partage'] ?? ''])) {
                $o['mod'][$num]['codeCommun'] = $this->lePlusFrequent($codes[$o['mod'][$num]['partage']]);
            }
        }
        unset($o);
    }

    /** Nombre de groupes de chaque type : vide s'il est celui de l'étape ; une question si des heures n'ont pas de groupe. */
    private function regler(string $nom, string $num): void
    {
        $o = &$this->o[$nom];
        $m = &$o['mod'][$num];
        $sans = [];
        foreach (EtatEtape::TYPES as $t) {
            if (!$m['heures'][$t] || isset($m['porte'][$t]) || null !== $m['groupes'][$t]) {
                continue;
            }
            $n = (int) $m['cellules'][$t];
            if ('oui' === ($m['zero'] ?? null)) {
                $m['groupes'][$t] = 0;
            } elseif ($n) {
                $m['groupes'][$t] = $n === $o['champs']['groupes'][$t] ? null : $n;
            } elseif ('non' !== ($m['zero'] ?? null)) {
                $sans[] = $t;
            }
        }
        if ($sans) {
            $h = implode(' et ', array_map(static fn ($t) => Valeur::nbr($m['heures'][$t]) . " h de $t", $sans));
            $g = implode(' et ', array_map(static fn ($t) => $o['champs']['groupes'][$t] . " en $t", $sans));
            if ('zero' === $this->q->poser("groupes|$nom|$num|" . implode($sans), $o['nom'] . ', ' . $num, "$h sans groupe : comptées pour 0.", ['etape' => "Mettre les groupes de l'étape ($g)", 'zero' => 'Garder 0 groupe'])) {
                foreach ($sans as $t) {
                    $m['groupes'][$t] = 0;
                }
            }
        }
    }

    // ---------- résultat ----------

    private function etat(array $o): array
    {
        $mod = [];
        foreach (array_values($o['mod']) as $i => $m) {
            $m['commentaire'] = trim($m['commentaire']);
            $mod["m$i"] = array_diff_key($m, array_flip(['cellules', 'par', 'porteLigne', 'aHeures', 'zero']));
        }

        return ['cle' => $o['cle'], 'id' => null, 'nom' => mb_substr($o['nom'], 0, 80), 'onglet' => $o['onglet'], 'parcours' => $o['parcours'], 'modalite' => $o['modalite'], 'semestres' => $o['semestres'],
            'champs' => $o['champs'], 'sansGroupe' => $o['sansGroupe'] ?? [], 'ue' => $o['ue'], 'mod' => $mod, 'hors' => $o['hors']];
    }

    private function titre(string $onglet, string $plus = ''): string
    {
        return ($this->o[$onglet]['nom'] ?? "Onglet $onglet") . ('' === $plus ? '' : ", $plus");
    }

    /** @param list<string> $l */
    private function lePlusFrequent(array $l): string
    {
        $n = array_count_values(array_filter($l, static fn ($x) => '' !== $x));
        arsort($n);

        return (string) (array_key_first($n) ?? '');
    }

    private static function heures(array $h): string
    {
        return implode(', ', array_map(static fn ($t, $n) => Valeur::nbr($n) . " h de $t", array_keys(array_filter($h)), array_filter($h)));
    }

    /** « 12, 14 à 18, 20 » @param list<int> $n */
    private static function liste(array $n): string
    {
        $r = [];
        foreach ($n as $x) {
            if ($r && $r[\count($r) - 1][1] === $x - 1) {
                $r[\count($r) - 1][1] = $x;
            } else {
                $r[] = [$x, $x];
            }
        }

        return implode(', ', array_map(static fn ($x) => $x[0] === $x[1] ? (string) $x[0] : ($x[0] === $x[1] - 1 ? "{$x[0]}, {$x[1]}" : "{$x[0]} à {$x[1]}"), $r));
    }
}
