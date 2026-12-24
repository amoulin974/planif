<?php

namespace App\Service\MaquetteExcel;

use App\Service\Xlsx\Feuille;

/** Contrôle d'une valeur lue dans un fichier ; refusée, elle devient une Valeur qui garde ce qui était écrit et la raison. */
final class Valeur
{
    private function __construct(public readonly string $lue, public readonly string $raison)
    {
    }

    public static function refusee(mixed $lue, string $raison): self
    {
        return new self(mb_strimwidth(\is_float($lue) ? self::nbr($lue) : (string) $lue, 0, 60, '…'), $raison);
    }

    /** Nombre positif, vide permis (0) ; virgule ou point s'il est écrit comme un texte. */
    public static function nombre(mixed $v, float $max, int $decimales = 2): float|self
    {
        if (null === $v || (\is_string($v) && '' === trim($v))) {
            return 0.0;
        }
        if (\is_string($v)) {
            $t = str_replace([' ', "\u{A0}", ','], ['', '', '.'], trim($v));
            if (!preg_match('/^-?\d+(\.\d+)?$/', $t)) {
                return self::refusee($v, 'n\'est pas un nombre');
            }
            $v = (float) $t;
        } elseif (\is_bool($v)) {
            return self::refusee($v ? 'VRAI' : 'FAUX', 'n\'est pas un nombre');
        }
        if ($v < 0) {
            return self::refusee($v, 'est négatif');
        }
        if ($v > $max) {
            return self::refusee($v, 'dépasse ' . self::nbr($max));
        }
        if (abs(round($v, $decimales) - $v) > 0.0001) {
            return self::refusee($v, $decimales ? "a plus de $decimales décimale" . ($decimales > 1 ? 's' : '') : 'n\'est pas un nombre entier');
        }

        return round($v, $decimales);
    }

    /** Nombre entier positif, ou null si la case est vide */
    public static function entier(mixed $v, int $max): int|self|null
    {
        if (null === $v || (\is_string($v) && '' === trim($v))) {
            return null;
        }
        $n = self::nombre($v, $max, 0);

        return $n instanceof self ? $n : (int) $n;
    }

    public static function texte(mixed $v, int $max): string|self
    {
        if (Feuille::estErreur($v)) {
            return self::refusee($v, 'est une erreur de calcul d\'Excel');
        }
        $t = trim((string) preg_replace('/[\s\x{00A0}]+/u', ' ', self::ecrire($v)));

        return mb_strlen($t) > $max ? self::refusee($t, "dépasse $max caractères") : $t;
    }

    /** Une valeur d'une liste, sans tenir compte des majuscules ni des accents ; la première si la case est vide. @param list<string> $liste */
    public static function choix(mixed $v, array $liste): string|self
    {
        $t = EtatEtape::plat(self::ecrire($v));
        foreach ($liste as $x) {
            if ('' === $t || EtatEtape::plat($x) === $t) {
                return $x;
            }
        }

        return self::refusee($v, 'n\'est pas une valeur connue (' . implode(', ', $liste) . ')');
    }

    public static function cnu(mixed $v): string|self
    {
        return SectionsCnu::code(trim(self::ecrire($v))) ?? self::refusee($v, 'n\'est pas une section CNU connue');
    }

    public static function nbr(float $x): string
    {
        return str_replace('.', ',', (string) round($x, 2));
    }

    private static function ecrire(mixed $v): string
    {
        return match (true) {
            \is_bool($v) => $v ? 'oui' : 'non',
            default => (string) $v,
        };
    }
}
