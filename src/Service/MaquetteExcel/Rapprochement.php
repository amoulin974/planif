<?php

namespace App\Service\MaquetteExcel;

/** Retrouve dans la maquette les étapes et les lignes du fichier de l'université : elles prennent alors la clé de la planif, et se comparent (2.1.2). */
final class Rapprochement
{
    /**
     * @param array<string, array> $fichier étapes lues (FichierUniversite)
     * @param array<string, array> $planif  EtatEtape::lire(), par clé, avec parcours et modalite
     *
     * @return array<string, array> étapes du fichier par clé, celle de la planif si elle existe déjà
     */
    public static function faire(array $fichier, array $planif): array
    {
        $cles = [];
        foreach ([[self::class, 'memeCode'], [self::class, 'memeParcours']] as $regle) {
            foreach ($fichier as $f) {
                foreach (isset($cles[$f['cle']]) ? [] : $planif as $cle => $p) {
                    if (!\in_array($cle, $cles, true) && $f['semestres'] === $p['semestres'] && $regle($f, $p)) {
                        $cles[$f['cle']] = $cle;
                        break;
                    }
                }
            }
        }
        $r = [];
        foreach ($fichier as $f) {
            $cle = $cles[$f['cle']] ?? $f['cle'];
            $r[$cle] = isset($planif[$cle]) ? self::lignes($f, $planif[$cle]) : $f;
            foreach ($r[$cle]['mod'] as &$m) { // les étapes qui portent
                $m['porte'] = array_map(static fn ($x) => $cles[$x] ?? $x, $m['porte']);
                foreach ($cles as $de => $vers) {
                    $m['partage'] = str_ends_with($m['partage'], ' ' . $de) ? substr($m['partage'], 0, -\strlen($de)) . $vers : $m['partage'];
                }
            }
            unset($m);
        }

        return $r;
    }

    /** L'initial et l'alternance ont le même code : la modalité les sépare. */
    private static function memeCode(array $f, array $p): bool
    {
        return '' !== $f['champs']['code'] && $f['champs']['code'] === $p['champs']['code'] && $f['modalite'] === $p['modalite'];
    }

    private static function memeParcours(array $f, array $p): bool
    {
        return $f['parcours'] === $p['parcours'] && ($f['modalite'] === $p['modalite'] || 'commune' === $f['modalite'] || 'commune' === $p['modalite']);
    }

    private static function lignes(array $f, array $p): array
    {
        $ue = self::cles($f['ue'], $p['ue'], [
            static fn ($a, $b) => $a['s'] === $b['s'] && '' !== $a['code'] && $a['code'] === $b['code'],
            static fn ($a, $b) => $a['s'] === $b['s'] && EtatEtape::nomUe($a) === EtatEtape::nomUe($b),
        ]);
        $mod = self::cles($f['mod'], $p['mod'], [
            static fn ($a, $b) => $a['numero'] === $b['numero'],
            static fn ($a, $b) => $a['s'] === $b['s'] && '' !== $a['code'] && $a['code'] === $b['code'],
        ]);
        $hors = self::cles($f['hors'], $p['hors'], [
            static fn ($a, $b) => $a['s'] === $b['s'] && '' !== $a['code'] && $a['code'] === $b['code'],
            static fn ($a, $b) => $a['s'] === $b['s'] && EtatEtape::plat($a['libelle']) === EtatEtape::plat($b['libelle']),
            // « Encadrement pédagogique projet » et « Encadrement pédagogique (projet) », « Suivi stage » et « Suivi de stage »
            static fn ($a, $b) => $a['s'] === $b['s'] && self::genre($a['libelle']) === self::genre($b['libelle']),
        ]);
        foreach ($f['sansGroupe'] as $t) {
            $f['champs']['groupes'][$t] = $p['champs']['groupes'][$t] ?? 0;
        }
        $lignesMod = [];
        foreach ($f['mod'] as $k => $m) {
            $coef = isset($p['mod'][$mod[$k]]) ? array_fill_keys(array_keys($p['ue']), 0.0) : [];
            foreach ($m['coef'] as $u => $v) {
                $coef[$ue[$u]] = $v;
            }
            $m['coef'] = $coef;
            if ($b = $p['mod'][$mod[$k]] ?? null) {
                foreach (EtatEtape::TYPES as $t) { // même nombre de groupes, écrit autrement
                    if (!$m['heures'][$t] || ($m['groupes'][$t] ?? $f['champs']['groupes'][$t]) === ($b['groupes'][$t] ?? $p['champs']['groupes'][$t] ?? 0)) {
                        $m['groupes'][$t] = $b['groupes'][$t];
                    }
                }
            }
            $lignesMod[$mod[$k]] = $m;
        }
        $f['mod'] = $lignesMod;
        $f['ue'] = array_combine(array_map(static fn ($k) => $ue[$k], array_keys($f['ue'])), $f['ue']);
        $f['hors'] = array_combine(array_map(static fn ($k) => $hors[$k], array_keys($f['hors'])), $f['hors']);
        // une case vide en tête d'onglet n'efface rien
        $f['champs'] = array_filter($f['champs'], static fn ($v) => null !== $v && '' !== $v && [] !== $v);

        return ['cle' => $p['cle'], 'id' => $p['id'], 'nom' => $p['nom']] + $f;
    }

    private static function genre(string $t): string
    {
        $t = EtatEtape::plat($t);

        return match (true) {
            str_starts_with($t, 'encadrement') => 'encadrement',
            str_contains($t, 'suivi') && str_contains($t, 'stage') => 'stage',
            str_contains($t, 'suivi') && str_contains($t, 'altern') => 'alternants',
            default => $t,
        };
    }

    /** @param list<callable(array, array): bool> $regles de la plus sûre à la plus lâche @return array<string, string> clé du fichier => clé de la planif, ou la même si la ligne est nouvelle */
    private static function cles(array $f, array $p, array $regles): array
    {
        $r = [];
        foreach ($regles as $regle) {
            foreach ($f as $k => $a) {
                foreach (isset($r[$k]) ? [] : $p as $cle => $b) {
                    if (!\in_array($cle, $r, true) && $regle($a, $b)) {
                        $r[$k] = $cle;
                        break;
                    }
                }
            }
        }

        return $r + array_combine(array_keys($f), array_keys($f));
    }
}
