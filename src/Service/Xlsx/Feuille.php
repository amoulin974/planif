<?php

namespace App\Service\Xlsx;

/** Une feuille lue : ses valeurs par ligne et colonne (« AI »), sans mise en forme, sauf le texte barré. */
final class Feuille
{
    /** Formule enregistrée sans son résultat : le fichier n'a pas été recalculé par Excel. */
    public const SANS_RESULTAT = '#CALCUL';

    /**
     * @param array<int, array<int, string|int|float|bool>> $cases
     * @param array<int, array<int, true>>                  $barrees
     */
    public function __construct(public readonly string $nom, public readonly bool $masquee, private readonly array $cases, private readonly array $barrees = [])
    {
    }

    public function valeur(int $ligne, string $colonne): string|int|float|bool|null
    {
        return $this->cases[$ligne][self::numero($colonne)] ?? null;
    }

    /** Texte sans espaces autour ni espaces répétés ; '' si la case est vide. */
    public function texte(int $ligne, string $colonne): string
    {
        $v = $this->valeur($ligne, $colonne);

        return trim((string) preg_replace('/[\s\x{00A0}]+/u', ' ', \is_bool($v) ? ($v ? 'oui' : 'non') : (string) $v));
    }

    public function barree(int $ligne, string $colonne): bool
    {
        return isset($this->barrees[$ligne][self::numero($colonne)]);
    }

    public function derniereLigne(): int
    {
        return $this->cases ? max(array_keys($this->cases)) : 0;
    }

    /** @return array<string, string|int|float|bool> colonne => valeur */
    public function ligne(int $ligne): array
    {
        $r = [];
        foreach ($this->cases[$ligne] ?? [] as $c => $v) {
            $r[self::lettres($c)] = $v;
        }

        return $r;
    }

    /** Erreur affichée par Excel (#N/A…) ou formule sans résultat. */
    public static function estErreur(mixed $v): bool
    {
        return \is_string($v) && (self::SANS_RESULTAT === $v || 1 === preg_match('~^#(N/A|REF!|VALUE!|DIV/0!|NAME\?|NUM!|NULL!|SPILL!|CALC!)$~', $v));
    }

    /** « A » : 1, « AI » : 35 */
    public static function numero(string $colonne): int
    {
        $n = 0;
        foreach (str_split($colonne) as $l) {
            $n = $n * 26 + \ord($l) - 64;
        }

        return $n;
    }

    public static function lettres(int $n): string
    {
        $r = '';
        for (; $n > 0; $n = intdiv($n - 1, 26)) {
            $r = \chr(65 + ($n - 1) % 26) . $r;
        }

        return $r;
    }
}
