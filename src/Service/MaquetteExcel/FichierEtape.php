<?php

namespace App\Service\MaquetteExcel;

use App\Service\Refus;
use App\Service\Xlsx\EcritureClasseur;
use App\Service\Xlsx\Feuille;
use App\Service\Xlsx\FeuilleAEcrire;
use App\Service\Xlsx\LectureClasseur;

/**
 * Fichier Excel de travail d'une étape (2.1.1, 2.1.2), distinct du fichier de l'université : un onglet par pas du formulaire.
 * La première ligne et la première colonne, masquées, portent la clé des colonnes et des lignes ; l'onglet masqué « planif »
 * porte le modèle, l'étape et le numéro de l'export, qui retrouve la copie gardée ce jour-là.
 */
class FichierEtape
{
    public const MODELE = 1;
    private const IDENTITE = 'planif';
    private const LIGNES = 300;
    /** Onglet => [genre, colonnes : champ => [titre, largeur, lecture seule]] */
    private const ONGLETS = [
        'UE' => ['ue', ['s' => ['Semestre', 10], 'libelle' => ['Libellé', 60], 'code' => ['Code Apogée', 16], 'caractere' => ['Caractère', 14], 'ects' => ['ECTS', 8]]],
        'Modules' => ['mod', ['s' => ['Semestre', 10], 'numero' => ['Numéro', 22], 'libelle' => ['Libellé', 50], 'code' => ['Code Apogée', 16], 'caractere' => ['Caractère', 14], 'teds' => ['Compte pour l\'obligation TEDS', 14],
            'cnu' => ['Section CNU', 10], 'evaluation' => ['Évaluation', 24], 'type' => ['Enseignement', 14], 'commentaire' => ['Commentaire', 50]]],
        'Coefficients' => ['mod', ['s' => ['Semestre', 10], 'numero' => ['Numéro', 22], 'nom' => ['Module (rappel)', 44]]],
        'Heures' => ['mod', ['s' => ['Semestre', 10], 'numero' => ['Numéro', 22], 'nom' => ['Module (rappel)', 44], 'heures.CM' => ['CM (h)', 9], 'heures.TD' => ['TD (h)', 9], 'heures.TP' => ['TP (h)', 9], 'heures.perso' => ['Travail personnel (h)', 11],
            'groupes.CM' => ['Groupes CM', 10], 'groupes.TD' => ['Groupes TD', 10], 'groupes.TP' => ['Groupes TP', 10], 'portee' => ['Heures portées ailleurs (non reprises)', 44]]],
        'Hors UE' => ['hors', ['s' => ['Semestre', 10], 'libelle' => ['Libellé', 50], 'code' => ['Code Apogée', 16], 'mode' => ['Calcul', 14], 'heures' => ['Heures', 10]]],
    ];
    private const RAPPELS = ['nom', 'portee'];

    // ---------- écrire ----------

    /** @param array<string, string> $noms clé d'étape => nom */
    public function ecrire(array $etat, int $maquette, int $export, array $noms): string
    {
        $w = new EcritureClasseur();
        foreach (self::ONGLETS as $onglet => [$g, $colonnes]) {
            $f = $w->ajouter(new FeuilleAEcrire($onglet));
            if ('Coefficients' === $onglet) {
                foreach ($etat['ue'] as $u => $x) {
                    $colonnes["coef.$u"] = ['UE ' . preg_replace('/^UE\s*/u', '', $x['libelle'] ?: $x['code']), 14];
                }
            }
            $f->masquerLigne(1)->largeur('A', 8, true)->ecrire(1, 'A', 'cle')->ecrire(2, 'A', 'Repère', 'entete');
            $lettres = [];
            foreach (array_keys($colonnes) as $i => $champ) {
                $l = $lettres[$champ] = Feuille::lettres($i + 2);
                [$titre, $largeur] = $colonnes[$champ];
                if (preg_match('/^groupes\.(..)$/', $champ, $m)) {
                    $titre .= ' (vide : ' . ($etat['champs']['groupes'][$m[1]] ?? 0) . ')';
                }
                $f->ecrire(1, $l, $champ)->ecrire(2, $l, $titre, 'entete')->largeur($l, $largeur);
                $liste = ['caractere' => EtatEtape::CARACTERES, 'teds' => ['oui', 'non'], 'evaluation' => EtatEtape::EVALUATIONS, 'type' => EtatEtape::ENSEIGNEMENTS, 'mode' => array_values(EtatEtape::MODES), 's' => array_map(strval(...), $etat['semestres'])][$champ] ?? null;
                if ($liste) {
                    $f->proposer("{$l}3:$l" . self::LIGNES, $liste);
                }
            }
            // les colonnes qui nomment la ligne restent visibles
            $f->figer(Feuille::lettres('mod' === $g ? 4 : 3) . '3');
            $n = 3;
            foreach ($etat[$g] as $cle => $x) {
                $f->ecrire($n, 'A', $cle);
                foreach ($lettres as $champ => $l) {
                    [$k, $i] = explode('.', $champ, 2) + [1 => ''];
                    $v = match (true) {
                        'nom' === $k => $x['libelle'],
                        'portee' === $k => implode(', ', array_map(static fn ($t, $p) => "$t par " . ($noms[$p] ?? '?'), array_keys($x['porte']), $x['porte'])),
                        'mode' === $k => EtatEtape::MODES[$x['mode']],
                        '' !== $i => $x[$k][$i] ?? null,
                        default => $x[$k],
                    };
                    $autreSemestre = 'coef' === $k && $etat['ue'][$i]['s'] !== $x['s'];
                    $gris = $autreSemestre || \in_array($k, self::RAPPELS, true) || isset($x['porte'][$i]);
                    $f->ecrire($n, $l, 'coef' === $k && !$v ? null : $v, $gris ? 'gris' : ('' !== $i || 'nom' === $k ? '' : 'ligne'));
                }
                ++$n;
            }
        }
        $w->ajouter(new FeuilleAEcrire(self::IDENTITE, true))->ecrire(1, 'A', 'modele')->ecrire(1, 'B', self::MODELE)->ecrire(2, 'A', 'maquette')->ecrire(2, 'B', $maquette)
            ->ecrire(3, 'A', 'etape')->ecrire(3, 'B', $etat['id'])->ecrire(4, 'A', 'export')->ecrire(4, 'B', $export)->ecrire(5, 'A', 'nom')->ecrire(5, 'B', $etat['nom']);

        return $w->contenu();
    }

    // ---------- lire ----------

    /** @return array{maquette: int, etape: int, export: int, nom: string} */
    public function identite(LectureClasseur $c): array
    {
        $noms = $c->noms();
        if (!isset($noms[self::IDENTITE])) {
            throw new Refus(preg_grep('/^VET/i', array_keys($noms)) ? 'C\'est le fichier de l\'université : il s\'importe depuis la maquette, pas depuis une étape.' : 'Ce fichier n\'a pas été exporté par la planif. Exportez d\'abord l\'étape, modifiez ce fichier-là, puis réimportez-le.');
        }
        $f = $c->feuille(self::IDENTITE, 'B');
        if (self::MODELE !== $f->valeur(1, 'B')) {
            throw new Refus('Ce fichier vient d\'un ancien modèle : exportez de nouveau l\'étape, puis reportez-y vos modifications.');
        }

        return ['maquette' => (int) $f->valeur(2, 'B'), 'etape' => (int) $f->valeur(3, 'B'), 'export' => (int) $f->valeur(4, 'B'), 'nom' => $f->texte(5, 'B')];
    }

    /**
     * Contenu du fichier, chaque ligne rapprochée de la planif ou de la copie : par son repère, sinon par son numéro ou son libellé.
     *
     * @param list<string> $numeros numéros déjà pris dans la maquette
     *
     * @return array{0: array, 1: list<array{ou: string, quoi: string, pourquoi: string}>} état, avis à montrer
     */
    public function lire(LectureClasseur $c, array $planif, array $copie, array $numeros): array
    {
        $avis = $lus = [];
        foreach (self::ONGLETS as $onglet => [$g, $colonnes]) {
            if (!isset($c->noms()[$onglet])) {
                throw new Refus("L'onglet « $onglet » est absent du fichier : exportez de nouveau l'étape, puis reportez-y vos modifications.");
            }
            $lus[$onglet] = $this->onglet($c->feuille($onglet), $onglet, $colonnes);
        }
        $etat = ['ue' => [], 'mod' => [], 'hors' => []] + ['nom' => $planif['nom']];
        $n = 0;
        foreach (['UE' => 'ue', 'Modules' => 'mod', 'Hors UE' => 'hors'] as $onglet => $g) {
            foreach ($this->rapprocher($lus[$onglet]['lignes'], $g, $planif[$g] + $copie[$g]) as [$cle, $l]) {
                $connue = $planif[$g][$cle] ?? $copie[$g][$cle] ?? null;
                $s = Valeur::entier($l['s'], 99);
                $x = ['s' => $connue['s'] ?? $planif['semestres'][0]];
                if (!$connue) {
                    $cle = 'n' . ++$n;
                    \in_array($s, $planif['semestres'], true) ? $x['s'] = $s : $x['semestreFaux'] = Valeur::refusee($s instanceof Valeur ? $s->lue : $s, 'n\'est pas un semestre de l\'étape (' . implode(' ou ', $planif['semestres']) . ')');
                }
                $x += $this->ligne($g, $l);
                if ($connue && $s !== $connue['s']) {
                    $avis[] = ['ou' => "Semestre {$connue['s']}, " . ($connue['numero'] ?? $connue['libelle']), 'quoi' => 'semestre', 'pourquoi' => 'une ligne ne change pas de semestre par le fichier'];
                }
                $etat[$g][$cle] = $x;
            }
        }
        $this->verifierNumeros($etat['mod'], $planif['mod'], $numeros);
        $coef = $this->colonnesUe($lus['Coefficients']['nouvelles'], $etat['ue'], $avis);
        foreach (['Coefficients', 'Heures'] as $onglet) {
            $this->completer($onglet, $lus[$onglet]['lignes'], $coef, $etat, $planif, $copie, $avis);
        }
        foreach ($etat['mod'] as $cle => &$x) { // ligne nouvelle sans ligne dans « Coefficients » ou « Heures »
            if (!isset($planif['mod'][$cle]) && !isset($copie['mod'][$cle])) {
                $x += ['coef' => [], 'heures' => array_fill_keys([...EtatEtape::TYPES, 'perso'], 0.0), 'groupes' => array_fill_keys(EtatEtape::TYPES, null), 'codeCommun' => ''];
            }
        }

        return [$etat, $avis];
    }

    /** @return array{lignes: list<array<string, mixed>>, nouvelles: array<string, string>} lignes : champ => valeur ; nouvelles colonnes : lettre => titre */
    private function onglet(Feuille $f, string $onglet, array $colonnes): array
    {
        $champs = array_flip(array_filter($f->ligne(1), is_string(...)));
        $manque = array_diff(['cle', ...array_diff(array_keys($colonnes), self::RAPPELS)], array_keys($champs));
        if ($manque) {
            throw new Refus("Dans l'onglet « $onglet », des colonnes attendues sont absentes : " . implode(', ', array_map(static fn ($k) => $colonnes[$k][0] ?? 'Repère (masquée)', $manque)) . '. Exportez de nouveau l\'étape, puis reportez-y vos modifications.');
        }
        $nouvelles = array_filter(array_diff_key($f->ligne(2), $f->ligne(1)), static fn ($t) => '' !== trim((string) $t));
        $lignes = [];
        for ($n = 3; $n <= $f->derniereLigne(); ++$n) {
            $l = ['n' => $n];
            foreach ($champs + array_combine(array_map(static fn ($k) => "+$k", array_keys($nouvelles)), array_keys($nouvelles)) as $champ => $lettre) {
                $l[$champ] = $f->valeur($n, $lettre);
            }
            // une ligne vidée dans Excel n'est plus une ligne, même si son repère masqué est resté
            if (array_filter(array_diff_key($l, ['n' => 0, 'cle' => 0, 's' => 0] + array_flip(self::RAPPELS)), static fn ($v) => null !== $v && '' !== trim((string) $v))) {
                $lignes[] = $l;
            }
        }

        return ['lignes' => $lignes, 'nouvelles' => $nouvelles];
    }

    /** Rend chaque ligne avec la clé de la ligne connue qu'elle modifie, ou ''. @return list<array{0: string, 1: array}> */
    private function rapprocher(array $lignes, string $g, array $connues): array
    {
        $nom = static fn (array $l) => EtatEtape::plat((string) ($l['numero'] ?? $l['libelle'] ?? ''));
        $r = array_map(static fn ($l) => ['', $l], $lignes);
        $prises = [];
        // une ligne copiée dans Excel garde le repère de l'originale : la plus ressemblante l'emporte, les autres sont nouvelles
        foreach ([true, false] as $memeNom) {
            foreach ($lignes as $i => $l) {
                $cle = (string) $l['cle'];
                if ('' === $r[$i][0] && isset($connues[$cle]) && !isset($prises[$cle]) && (!$memeNom || $nom($connues[$cle]) === $nom($l))) {
                    $prises[$r[$i][0] = $cle] = true;
                }
            }
        }
        foreach ($lignes as $i => $l) {
            foreach ('' === $r[$i][0] ? $connues : [] as $cle => $x) {
                $code = trim((string) ($l['code'] ?? ''));
                if (!isset($prises[$cle]) && '' !== $nom($l) && ('mod' === $g || $x['s'] == $l['s']) && ($nom($x) === $nom($l) || ('ue' === $g && '' !== $code && $x['code'] === $code))) {
                    $prises[$r[$i][0] = $cle] = true;
                    break;
                }
            }
        }

        return $r;
    }

    private function ligne(string $g, array $l): array
    {
        $r = [];
        foreach (EtatEtape::CHAMPS[$g] as $champ => [, $max]) {
            if (!\array_key_exists($champ, $l)) {
                continue;
            }
            $v = $l[$champ];
            $r[$champ] = match ($champ) {
                'ects' => Valeur::nombre($v, 99.9, 1),
                'heures' => Valeur::nombre($v, 999.99),
                'caractere' => Valeur::choix($v, EtatEtape::CARACTERES),
                'teds' => Valeur::choix($v ?? 'non', ['oui', 'non']),
                'evaluation' => Valeur::choix($v, EtatEtape::EVALUATIONS),
                'type' => Valeur::choix($v, EtatEtape::ENSEIGNEMENTS),
                'mode' => ($m = Valeur::choix($v, array_values(EtatEtape::MODES))) instanceof Valeur ? $m : array_search($m, EtatEtape::MODES, true),
                'cnu' => Valeur::cnu($v),
                default => Valeur::texte($v, $max),
            };
        }
        if ('hors' === $g && '' === $r['libelle']) {
            $r['libelle'] = Valeur::refusee('', 'est vide');
        }

        return $r;
    }

    /** Un numéro est obligatoire et unique dans la maquette ; un module nouveau peut reprendre celui d'une autre étape. @param list<string> $pris */
    private function verifierNumeros(array &$mod, array $planif, array $pris): void
    {
        $ici = array_column($planif, 'numero');
        $vus = [];
        foreach ($mod as $cle => &$x) {
            if ($x['numero'] instanceof Valeur) {
                continue;
            }
            $avant = $planif[$cle]['numero'] ?? null;
            if ('' === $x['numero'] && '' !== $avant) {
                $x['numero'] = Valeur::refusee('', 'est vide');
            } elseif ($x['numero'] !== $avant && '' !== $x['numero'] && (isset($vus[$x['numero']]) || \in_array($x['numero'], null === $avant ? $ici : $pris, true))) {
                $x['numero'] = Valeur::refusee($x['numero'], 'est déjà le numéro d\'un autre module');
            } else {
                $vus[$x['numero']] = true;
            }
            if (null === $avant && '' === $x['libelle']) {
                $x['libelle'] = Valeur::refusee('', 'est vide');
            }
        }
    }

    /** Colonnes ajoutées dans « Coefficients » : leur titre est le libellé, le numéro ou le code d'une UE. @return array<string, string> « +F » => clé d'UE */
    private function colonnesUe(array $nouvelles, array $ues, array &$avis): array
    {
        $r = [];
        foreach ($nouvelles as $lettre => $titre) {
            $t = EtatEtape::plat((string) preg_replace('/^UE\s*/iu', '', trim((string) $titre)));
            foreach ($ues as $cle => $u) {
                $noms = [preg_replace('/^UE\s*/iu', '', $u['libelle'] instanceof Valeur ? '' : $u['libelle']), $u['code'] instanceof Valeur ? '' : $u['code'], EtatEtape::nomUe($u)];
                if ('' !== $t && \in_array($t, array_map(EtatEtape::plat(...), $noms), true)) {
                    $r["+$lettre"] = $cle;
                    continue 2;
                }
            }
            $avis[] = ['ou' => 'Onglet Coefficients', 'quoi' => "colonne « $titre »", 'pourquoi' => 'aucune UE de ce nom dans l\'onglet UE'];
        }

        return $r;
    }

    private function completer(string $onglet, array $lignes, array $nouvellesUe, array &$etat, array $planif, array $copie, array &$avis): void
    {
        $connues = array_map(static fn ($x) => ['numero' => $x['numero'] instanceof Valeur ? $x['numero']->lue : $x['numero'], 's' => $x['s']], $etat['mod']);
        // un module renommé dans « Modules » garde son ancien numéro dans les autres onglets : le repère le retrouve
        foreach ($this->rapprocher($lignes, 'mod', $connues) as [$cle, $l]) {
            if ('' === $cle) {
                if (!isset($planif['mod'][$l['cle']]) && !isset($copie['mod'][$l['cle']])) {
                    $avis[] = ['ou' => "Onglet $onglet, ligne {$l['n']}", 'quoi' => trim((string) $l['numero']) ?: 'sans numéro', 'pourquoi' => 'aucun module de ce numéro dans l\'onglet Modules'];
                }
                continue;
            }
            $x = &$etat['mod'][$cle];
            foreach ($l as $champ => $v) {
                $ue = $nouvellesUe[$champ] ?? (str_starts_with($champ, 'coef.') ? substr($champ, 5) : null);
                if (null !== $ue) {
                    $c = Valeur::nombre($v, 9999.99);
                    if (0.0 === $c || isset($etat['ue'][$ue])) {
                        $x['coef'][$ue] = 0.0 !== $c && $etat['ue'][$ue]['s'] !== $x['s'] ? Valeur::refusee($v, 'est dans une UE d\'un autre semestre') : $c;
                    }
                } elseif (preg_match('/^(heures|groupes)\.(\w+)$/', $champ, $m)) {
                    $x[$m[1]][$m[2]] = 'heures' === $m[1] ? Valeur::nombre($v, 999.99) : Valeur::entier($v, 99);
                }
            }
            if (!isset($planif['mod'][$cle])) { // une UE retirée du fichier n'a plus de coefficient à reprendre
                $x['coef'] = array_filter($x['coef'] ?? [], static fn ($c) => 0.0 !== $c);
            }
            unset($x);
        }
    }
}
