<?php

namespace App\Service;

/** Jours fériés français (1.3.2), calculés : dates fixes, et celles qui dépendent de Pâques. */
final class JoursFeries
{
    /** Dimanche de Pâques (calendrier grégorien, algorithme de Meeus, Jones et Butcher). */
    public static function paques(int $annee): \DateTimeImmutable
    {
        $a = $annee % 19;
        [$b, $c] = [intdiv($annee, 100), $annee % 100];
        $h = (19 * $a + $b - intdiv($b, 4) - intdiv($b - intdiv($b + 8, 25) + 1, 3) + 15) % 30;
        $l = (32 + 2 * ($b % 4) + 2 * intdiv($c, 4) - $h - $c % 4) % 7;
        $x = $h + $l - 7 * intdiv($a + 11 * $h + 22 * $l, 451) + 114;

        return new \DateTimeImmutable(sprintf('%d-%02d-%02d', $annee, intdiv($x, 31), $x % 31 + 1));
    }

    /** @return array<string, string> date (« 2027-05-06 ») → nom, dans l'ordre ; deux fêtes le même jour partagent la ligne */
    public static function deLAnneeCivile(int $annee): array
    {
        $paques = self::paques($annee);
        $r = [];
        foreach ([
            ["$annee-01-01", 'Jour de l\'An'],
            [$paques->modify('+1 day')->format('Y-m-d'), 'Lundi de Pâques'],
            ["$annee-05-01", 'Fête du Travail'],
            ["$annee-05-08", 'Victoire 1945'],
            [$paques->modify('+39 days')->format('Y-m-d'), 'Ascension'],
            [$paques->modify('+50 days')->format('Y-m-d'), 'Lundi de Pentecôte'],
            ["$annee-07-14", 'Fête nationale'],
            ["$annee-08-15", 'Assomption'],
            ["$annee-11-01", 'Toussaint'],
            ["$annee-11-11", 'Armistice 1918'],
            ["$annee-12-25", 'Noël'],
        ] as [$d, $nom]) {
            $r[$d] = isset($r[$d]) ? "$r[$d] et $nom" : $nom;
        }
        ksort($r);

        return $r;
    }

    /** @return array<string, string> fériés du premier au dernier jour compris */
    public static function entre(\DateTimeInterface $du, \DateTimeInterface $au): array
    {
        $r = [];
        for ($y = (int) $du->format('Y'); $y <= (int) $au->format('Y'); ++$y) {
            $r += self::deLAnneeCivile($y);
        }

        return array_filter($r, static fn (string $d) => $d >= $du->format('Y-m-d') && $d <= $au->format('Y-m-d'), \ARRAY_FILTER_USE_KEY);
    }
}
