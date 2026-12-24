<?php

namespace App\Service\Xlsx;

/**
 * Lecture d'un classeur .xlsx ou .xlsm avec ZipArchive et XMLReader, sans dépendance : valeurs, chaînes partagées ou en ligne,
 * résultats enregistrés des formules (jamais recalculées), feuilles masquées, texte barré. Les macros ne sont pas lues.
 * Le fichier vient de l'extérieur : rien n'est écrit sur le disque, les tailles sont bornées et toute déclaration DOCTYPE
 * (entités XML) est refusée.
 */
final class LectureClasseur
{
    private const MAX_FICHIER = 15_000_000;
    private const MAX_ENTREES = 1000;
    /** décompressé : une partie, puis le total de ce qui est lu */
    private const MAX_PARTIE = 30_000_000;
    private const MAX_TOTAL = 80_000_000;
    private const MAX_CASES = 400_000;
    private const MAX_LIGNE = 20_000;
    /** textes différents d'un classeur ; ceux de l'université en ont quelques milliers */
    private const MAX_CHAINES = 50_000;

    private \ZipArchive $zip;
    private int $lu = 0;
    private int $cases = 0;
    /** @var array<string, array{masquee: bool, chemin: string}> */
    private array $feuilles = [];
    /** @var list<string>|null */
    private ?array $chaines = null;
    /** @var array<int, true>|null styles de case barrés */
    private ?array $barres = null;
    private ?string $cheminChaines = null;
    private ?string $cheminStyles = null;

    public function __construct(string $fichier)
    {
        $this->zip = new \ZipArchive();
        if (!is_file($fichier) || filesize($fichier) > self::MAX_FICHIER) {
            throw new ClasseurIllisible('Le fichier est trop gros pour un classeur de maquette (15 Mo au plus).');
        }
        if (true !== $this->zip->open($fichier, \ZipArchive::RDONLY)) {
            throw new ClasseurIllisible('Ce fichier n\'est pas un classeur Excel .xlsx ou .xlsm. Un classeur protégé par un mot de passe ne peut pas être lu.');
        }
        if ($this->zip->numFiles > self::MAX_ENTREES) {
            throw new ClasseurIllisible('Ce classeur contient trop de parties pour être lu.');
        }
        $this->lireSommaire();
    }

    public function __destruct()
    {
        // une archive refusée à l'ouverture n'a rien à fermer
        try {
            @$this->zip->close();
        } catch (\ValueError) {
        }
    }

    /** @return array<string, bool> nom de la feuille => masquée, dans l'ordre du classeur */
    public function noms(): array
    {
        return array_map(static fn ($f) => $f['masquee'], $this->feuilles);
    }

    /** @param string|null $derniere dernière colonne à lire */
    public function feuille(string $nom, ?string $derniere = null): Feuille
    {
        $f = $this->feuilles[$nom] ?? throw new ClasseurIllisible("L'onglet « $nom » est absent.");
        $this->chaines ??= $this->lireChaines();
        $this->barres ??= $this->lireStylesBarres();
        $max = $derniere ? Feuille::numero($derniere) : 16384;
        $cases = $barrees = [];
        $x = $this->xml($f['chemin']);
        $ligne = $col = 0;
        while ($this->avancer($x)) {
            if (\XMLReader::ELEMENT !== $x->nodeType) {
                continue;
            }
            if ('row' === $x->localName) {
                $ligne = (int) ($x->getAttribute('r') ?? $ligne + 1);
                $col = 0;
                if ($ligne < 1 || $ligne > self::MAX_LIGNE) {
                    break;
                }
            } elseif ('c' === $x->localName) {
                $ref = $x->getAttribute('r');
                $col = $ref && preg_match('/^([A-Z]{1,3})\d+$/', $ref, $m) ? Feuille::numero($m[1]) : $col + 1;
                if ($col > $max || $ligne < 1) {
                    continue;
                }
                $barre = isset($this->barres[(int) $x->getAttribute('s')]);
                $v = $this->lireCase($x);
                if (null === $v || '' === $v) {
                    continue;
                }
                if (++$this->cases > self::MAX_CASES) {
                    throw new ClasseurIllisible('Ce classeur contient trop de cases pour être lu.');
                }
                $cases[$ligne][$col] = $v;
                if ($barre) {
                    $barrees[$ligne][$col] = true;
                }
            }
        }

        return new Feuille($nom, $f['masquee'], $cases, $barrees);
    }

    private function lireCase(\XMLReader $x): string|int|float|bool|null
    {
        $type = $x->getAttribute('t') ?? 'n';
        if ($x->isEmptyElement) {
            return null;
        }
        $fin = $x->depth;
        $v = null;
        $texte = '';
        $formule = false;
        while ($this->avancer($x) && !(\XMLReader::END_ELEMENT === $x->nodeType && $x->depth === $fin)) {
            if (\XMLReader::ELEMENT !== $x->nodeType) {
                continue;
            }
            if ('v' === $x->localName) {
                $v = $this->contenu($x);
            } elseif ('f' === $x->localName) {
                $formule = true;
            } elseif ('is' === $x->localName) {
                $texte = $this->texteRiche($x);
            }
        }
        if ('inlineStr' === $type) {
            return $texte;
        }
        if (null === $v) {
            return $formule ? Feuille::SANS_RESULTAT : null;
        }

        return match ($type) {
            's' => $this->chaines[(int) $v] ?? null,
            'str', 'e', 'd' => self::decoder($v),
            'b' => '1' === $v,
            default => is_numeric($v) ? (false === strpbrk($v, '.eE') && \strlen($v) < 16 ? (int) $v : (float) $v) : $v,
        };
    }

    private function lireSommaire(): void
    {
        $liens = [];
        $x = $this->xml('xl/_rels/workbook.xml.rels', 'Ce fichier n\'est pas un classeur Excel .xlsx ou .xlsm.');
        while ($this->avancer($x)) {
            if (\XMLReader::ELEMENT === $x->nodeType && 'Relationship' === $x->localName) {
                $cible = (string) $x->getAttribute('Target');
                $cible = str_starts_with($cible, '/') ? ltrim($cible, '/') : 'xl/' . $cible;
                $liens[(string) $x->getAttribute('Id')] = $cible;
                $genre = basename((string) $x->getAttribute('Type'));
                if ('sharedStrings' === $genre) {
                    $this->cheminChaines = $cible;
                } elseif ('styles' === $genre) {
                    $this->cheminStyles = $cible;
                }
            }
        }
        $x = $this->xml('xl/workbook.xml', 'Ce fichier n\'est pas un classeur Excel .xlsx ou .xlsm.');
        while ($this->avancer($x)) {
            if (\XMLReader::ELEMENT === $x->nodeType && 'sheet' === $x->localName) {
                $id = null;
                while ($x->moveToNextAttribute()) { // « r:id », quel que soit le préfixe
                    if ('id' === $x->localName && '' !== $x->prefix) {
                        $id = $x->value;
                    }
                }
                $x->moveToElement();
                $etat = $x->getAttribute('state') ?? 'visible';
                if (null !== $id && isset($liens[$id]) && false !== $this->zip->locateName($liens[$id])) {
                    $this->feuilles[(string) $x->getAttribute('name')] = ['masquee' => 'visible' !== $etat, 'chemin' => $liens[$id]];
                }
            }
        }
        if (!$this->feuilles) {
            throw new ClasseurIllisible('Ce classeur n\'a aucun onglet lisible.');
        }
    }

    /** @return list<string> */
    private function lireChaines(): array
    {
        $r = [];
        if (null === $this->cheminChaines || false === $this->zip->locateName($this->cheminChaines)) {
            return $r;
        }
        $x = $this->xml($this->cheminChaines);
        while ($this->avancer($x)) {
            if (\XMLReader::ELEMENT === $x->nodeType && 'si' === $x->localName) {
                if (\count($r) >= self::MAX_CHAINES) {
                    throw new ClasseurIllisible('Ce classeur contient trop de textes pour être lu.');
                }
                $r[] = $this->texteRiche($x);
            }
        }

        return $r;
    }

    /** @return array<int, true> */
    private function lireStylesBarres(): array
    {
        if (null === $this->cheminStyles || false === $this->zip->locateName($this->cheminStyles)) {
            return [];
        }
        $police = $style = -1;
        $polices = $r = [];
        $dans = '';
        $x = $this->xml($this->cheminStyles);
        while ($this->avancer($x)) {
            if (\XMLReader::ELEMENT !== $x->nodeType) {
                continue;
            }
            $n = $x->localName;
            if (1 === $x->depth) {
                $dans = $n;
            } elseif ('fonts' === $dans && 'font' === $n) {
                ++$police;
            } elseif ('fonts' === $dans && 'strike' === $n && !\in_array($x->getAttribute('val'), ['0', 'false'], true)) {
                $polices[$police] = true;
            } elseif ('cellXfs' === $dans && 'xf' === $n) {
                ++$style;
                if (isset($polices[(int) $x->getAttribute('fontId')])) {
                    $r[$style] = true;
                }
            }
        }

        return $r;
    }

    /** Texte d'un élément si ou is : ses morceaux mis bout à bout, sans la prononciation (rPh). */
    private function texteRiche(\XMLReader $x): string
    {
        if ($x->isEmptyElement) {
            return '';
        }
        $fin = $x->depth;
        $r = '';
        $muet = null;
        while ($this->avancer($x) && !(\XMLReader::END_ELEMENT === $x->nodeType && $x->depth === $fin)) {
            if (\XMLReader::ELEMENT === $x->nodeType && 'rPh' === $x->localName && !$x->isEmptyElement) {
                $muet = $x->depth;
            } elseif (\XMLReader::END_ELEMENT === $x->nodeType && $x->depth === $muet) {
                $muet = null;
            } elseif (null === $muet && \XMLReader::ELEMENT === $x->nodeType && 't' === $x->localName) {
                $r .= $this->contenu($x);
            }
        }

        return self::decoder($r);
    }

    /** Texte de l'élément courant ; le curseur finit sur sa balise de fin. */
    private function contenu(\XMLReader $x): string
    {
        if ($x->isEmptyElement) {
            return '';
        }
        $fin = $x->depth;
        $r = '';
        while ($this->avancer($x) && !(\XMLReader::END_ELEMENT === $x->nodeType && $x->depth === $fin)) {
            if (\in_array($x->nodeType, [\XMLReader::TEXT, \XMLReader::CDATA, \XMLReader::SIGNIFICANT_WHITESPACE, \XMLReader::WHITESPACE], true)) {
                $r .= $x->value;
            }
        }

        return $r;
    }

    /** « _x000D_ » : caractère écrit par son code dans le format */
    private static function decoder(string $t): string
    {
        return str_contains($t, '_x') ? (string) preg_replace_callback('/_x([0-9A-Fa-f]{4})_/', static fn ($m) => (string) mb_chr((int) hexdec($m[1]), 'UTF-8'), $t) : $t;
    }

    private function avancer(\XMLReader $x): bool
    {
        $ok = @$x->read();
        if (\XMLReader::DOC_TYPE === $x->nodeType || \XMLReader::ENTITY_REF === $x->nodeType) {
            throw new ClasseurIllisible('Ce classeur contient des déclarations XML interdites : il n\'est pas lu.');
        }
        if (!$ok && ($e = libxml_get_last_error()) && $e->level >= \LIBXML_ERR_ERROR) {
            throw new ClasseurIllisible('Ce classeur est abîmé : ouvrez-le dans Excel, enregistrez-le, puis recommencez.');
        }

        return $ok;
    }

    private function xml(string $chemin, string $absent = 'Une partie du classeur est absente.'): \XMLReader
    {
        $s = $this->zip->statName($chemin);
        if (false === $s) {
            throw new ClasseurIllisible($absent);
        }
        // la taille annoncée peut mentir : on ne décompresse jamais plus que la limite
        $c = $s['size'] > self::MAX_PARTIE ? false : $this->zip->getFromName($chemin, self::MAX_PARTIE + 1);
        if (false === $c || \strlen($c) > self::MAX_PARTIE || ($this->lu += \strlen($c)) > self::MAX_TOTAL) {
            throw new ClasseurIllisible('Ce classeur est trop volumineux une fois décompressé, ou abîmé.');
        }
        libxml_use_internal_errors(true);
        libxml_clear_errors();
        $x = new \XMLReader();
        if ('' === $c || !$x->XML($c, null, \LIBXML_NONET)) {
            throw new ClasseurIllisible('Ce classeur est abîmé : ouvrez-le dans Excel, enregistrez-le, puis recommencez.');
        }

        return $x;
    }
}
