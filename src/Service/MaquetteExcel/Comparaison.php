<?php

namespace App\Service\MaquetteExcel;

/**
 * Ce qu'un fichier change dans une étape (UC-3). Avec la copie gardée à l'export, la comparaison est à trois : la copie dit
 * ce qui a changé dans le fichier et ce qui a changé dans la planif depuis. Sans copie (fichier de l'université), à deux.
 *
 * Chaque changement a une sorte :
 * - modif : à cocher ;
 * - conflit : changé des deux côtés, à trancher ;
 * - retrait : ligne absente du fichier, à confirmer ;
 * - erreur : valeur refusée, la planif garde la sienne ;
 * - ignore : signalé, non repris.
 */
final class Comparaison
{
    private const GENRES = ['ue', 'mod', 'hors'];

    /** @var list<array<string, mixed>> */
    private array $changements = [];

    /**
     * @param array                                                          $planif  EtatEtape::lire()
     * @param array                                                          $fichier même forme ; une ligne rapprochée garde sa clé ; un champ absent n'est pas comparé
     * @param array|null                                                     $copie   état au moment de l'export
     * @param array<string, array{gardee: ?string, aussi: list<string>}>     $liens   EtatEtape::liens()
     * @param array<string, true>                                            $communs champs communs à plusieurs étapes déjà comparés, par numéro et champ
     * @param array<string, string>                                          $noms    clé d'étape => nom, pour les heures communes
     */
    private function __construct(private readonly array $planif, private readonly array $fichier, private readonly ?array $copie, private readonly array $liens, private array &$communs, private readonly array $noms)
    {
    }

    /** @return list<array<string, mixed>> */
    public static function faire(array $planif, array $fichier, ?array $copie = null, array $liens = [], array &$communs = [], array $noms = []): array
    {
        $c = new self($planif, $fichier, $copie, $liens, $communs, $noms);
        if (null === $planif['id']) {
            $c->ajouter('etape', '', '', ['sorte' => 'modif', 'ou' => $fichier['nom'], 'quoi' => 'nouvelle étape', 'nouveau' => true, 'avant' => '—', 'apres' => self::resume($fichier)]);

            return $c->changements;
        }
        foreach ($fichier['champs'] ?? [] as $champ => $v) {
            $c->champ('etape', '', $champ, EtatEtape::CHAMPS['etape'][$champ][0], $planif['champs'][$champ], $v, $copie['champs'][$champ] ?? $planif['champs'][$champ], $planif['nom']);
        }
        foreach (self::GENRES as $g) {
            $c->genre($g);
        }

        return $c->changements;
    }

    private static function resume(array $f): string
    {
        $n = static fn (int $x, string $un, string $des) => $x . ' ' . ($x > 1 ? $des : $un);

        return implode(', ', [$n(\count($f['ue']), 'UE', 'UE'), $n(\count($f['mod']), 'module', 'modules'), $n(\count($f['hors']), 'suivi hors UE', 'suivis hors UE')]);
    }

    private function genre(string $g): void
    {
        foreach ($this->planif[$g] as $cle => $b) {
            $ou = $this->ou($g, $b);
            $c = $this->copie[$g][$cle] ?? null;
            $f = $this->fichier[$g][$cle] ?? null;
            if (null === $f) {
                if (null === $this->copie || $c) { // sinon : ajoutée dans la planif depuis l'export
                    $garde = $this->liens[$cle]['gardee'] ?? null;
                    $this->ajouter($g, $cle, '', ['ou' => $ou, 'quoi' => 'ligne absente du fichier'] + ($garde ? ['sorte' => 'ignore', 'pourquoi' => $garde] : ['sorte' => 'retrait']));
                }
                continue;
            }
            $va = $this->champs($g, $b);
            $vc = $c ? $this->champs($g, $c) : $va;
            foreach ($this->champs($g, $f) as $champ => $vf) {
                if (\array_key_exists($champ, $va)) {
                    $this->champ($g, $cle, $champ, $this->libelle($g, $champ), $va[$champ], $vf, $vc[$champ] ?? $va[$champ], $ou, $b, $f);
                } elseif (str_starts_with($champ, 'coef.') && 0.0 !== $vf) { // UE nouvelle
                    $this->champ($g, $cle, $champ, $this->libelle($g, $champ), 0.0, $vf, 0.0, $ou, $b, $f);
                }
            }
        }
        foreach ($this->fichier[$g] as $cle => $f) {
            if (isset($this->planif[$g][$cle])) {
                continue;
            }
            $ou = $this->ou($g, $f);
            if (isset($this->copie[$g][$cle])) {
                $this->ajouter($g, $cle, '', ['ou' => $ou, 'sorte' => 'ignore', 'quoi' => 'ligne encore dans le fichier', 'pourquoi' => 'retirée de la planif depuis l\'export']);
                continue;
            }
            $faux = array_filter(['semestre' => $f['semestreFaux'] ?? null] + $this->champs($g, $f), static fn ($v) => $v instanceof Valeur);
            if ($faux) {
                $champ = array_key_first($faux);
                $this->ajouter($g, $cle, '', ['ou' => $ou, 'sorte' => 'erreur', 'quoi' => 'nouvelle ligne, ' . ('semestre' === $champ ? $champ : $this->libelle($g, $champ)), 'avant' => null, 'apres' => $faux[$champ]->lue, 'pourquoi' => $faux[$champ]->raison, 'nouveau' => true]);
            } else {
                $this->ajouter($g, $cle, '', ['ou' => $ou, 'sorte' => 'modif', 'quoi' => 'nouvelle ligne', 'avant' => '—', 'apres' => $f['libelle'], 'nouveau' => true]);
            }
        }
    }

    private function champ(string $g, string $cle, string $champ, string $quoi, mixed $avant, mixed $apres, mixed $copie, string $ou, array $b = [], array $f = []): void
    {
        $n = self::normal($apres);
        if ($n === self::normal($avant) || $n === self::normal($copie)) {
            return;
        }
        $d = ['ou' => $ou, 'quoi' => $quoi, 'avant' => $this->montrer($champ, $avant), 'apres' => $this->montrer($champ, $apres), 'valeur' => $apres];
        if (preg_match('/^(heures|groupes)\.(CM|TD|TP)$/', $champ, $m)) {
            $p = $b['porte'][$m[2]] ?? null;
            if ($p && (!isset($f['partage']) || isset($f['porte'][$m[2]]))) {
                $this->ajouter($g, $cle, $champ, $d + ['sorte' => 'ignore', 'pourquoi' => 'heures portées par ' . ($this->noms[$p] ?? 'une autre étape')]);

                return;
            }
            if (isset($f['porte'][$m[2]])) { // le partage vient avec le fichier : l'étape qui porte donne la valeur
                return;
            }
        }
        if ($apres instanceof Valeur) {
            $this->ajouter($g, $cle, $champ, ['apres' => $apres->lue, 'sorte' => 'erreur', 'pourquoi' => $apres->raison] + $d);

            return;
        }
        $commun = \in_array($champ, EtatEtape::COMMUNS, true);
        if ('mod' === $g && ($commun || ('codeCommun' === $champ && !empty($f['partage'])))) {
            // le code commun est celui du partage, pas du module
            $k = $b['numero'] . '|' . $champ . ($commun ? '' : '|' . $f['partage']);
            if (isset($this->communs[$k])) {
                return; // déjà montré avec une autre étape du même fichier
            }
            $this->communs[$k] = true;
            if ($commun && $a = $this->liens[$cle]['aussi'] ?? []) {
                $d['note'] = 'change aussi dans ' . implode(', ', $a);
            }
        }
        $this->ajouter($g, $cle, $champ, $d + ['sorte' => self::normal($avant) !== self::normal($copie) ? 'conflit' : 'modif']);
    }

    private function ajouter(string $g, string $ligne, string $champ, array $d): void
    {
        $this->changements[] = ['cle' => implode('|', [$this->planif['cle'], $g, $ligne, $champ]), 'etape' => $this->planif['cle'], 'g' => $g, 'ligne' => $ligne, 'champ' => $champ] + $d;
    }

    /** Une ligne à plat : champ => valeur, « coef.u12 », « heures.CM », « groupes.TD » compris. */
    private function champs(string $g, array $x): array
    {
        $r = [];
        foreach (array_keys(EtatEtape::CHAMPS[$g]) as $k) {
            if (\array_key_exists($k, $x)) {
                $r[$k] = $x[$k];
            }
        }
        if ('mod' === $g) {
            foreach (['coef', 'heures', 'groupes'] as $k) {
                foreach ($x[$k] ?? [] as $i => $v) {
                    $r["$k.$i"] = $v;
                }
            }
        }

        return $r;
    }

    private function libelle(string $g, string $champ): string
    {
        [$k, $i] = explode('.', $champ, 2) + [1 => ''];

        return match (true) {
            'coef' === $k => 'coefficient UE ' . EtatEtape::nomUe($this->fichier['ue'][$i] ?? $this->planif['ue'][$i]),
            'mod' === $g && 'heures' === $k => 'perso' === $i ? 'travail personnel' : "heures de $i",
            'groupes' === $k && '' !== $i => "groupes de $i",
            default => EtatEtape::CHAMPS[$g][$k][0],
        };
    }

    private function ou(string $g, array $x): string
    {
        return "Semestre {$x['s']}, " . match ($g) {
            'ue' => 'UE ' . EtatEtape::nomUe($x),
            'mod' => ($x['numero'] instanceof Valeur ? $x['numero']->lue : $x['numero']) ?: $x['libelle'],
            default => $x['libelle'] instanceof Valeur ? $x['libelle']->lue : $x['libelle'],
        };
    }

    /** « 3 », 3 et 3.0 sont la même valeur ; vide et null aussi */
    private static function normal(mixed $v): string
    {
        return match (true) {
            $v instanceof Valeur => "\0" . $v->lue,
            \is_array($v) => json_encode(array_is_list($v) ? self::trier($v) : array_map(self::normal(...), $v)) ?: '',
            is_numeric($v) && !\is_string($v) => (string) round((float) $v, 2),
            default => (string) $v,
        };
    }

    private static function trier(array $v): array
    {
        sort($v);

        return $v;
    }

    private function montrer(string $champ, mixed $v): string
    {
        return match (true) {
            $v instanceof Valeur => $v->lue,
            'voies' === $champ => implode(', ', array_map(static fn ($x) => EtatEtape::VOIES[$x] ?? $x, $v)),
            'groupes' === $champ => implode(', ', array_map(static fn ($t, $n) => "$n en $t", array_keys($v), $v)),
            'mode' === $champ => EtatEtape::MODES[$v] ?? $v,
            'partage' === $champ => '' === $v ? 'aucune' : (string) preg_replace_callback('/e\d+$|n:.+$/', fn ($m) => 'par ' . ($this->noms[$m[0]] ?? $m[0]), $v),
            str_starts_with($champ, 'groupes.') && null === $v => 'ceux de l\'étape',
            null === $v, '' === $v => 'vide',
            \is_float($v), \is_int($v) => Valeur::nbr((float) $v),
            default => (string) $v,
        };
    }
}
