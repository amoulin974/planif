<?php

namespace App\Service\Xlsx;

/** Écriture d'un classeur .xlsx avec ZipArchive et XMLWriter, sans dépendance. Les textes sont écrits en ligne, avec leur type : Excel n'en fait jamais une formule. */
final class EcritureClasseur
{
    private const NS = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    private const REL = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    private const FONDS = ['entete' => 'FFE3E8EF', 'gris' => 'FFEDEDED', 'calcul' => 'FFF3F6FA', 'attention' => 'FFFFF1D6'];

    /** @var list<FeuilleAEcrire> */
    private array $feuilles = [];
    /** @var array<string, int> style => numéro */
    private array $styles = ['' => 0];

    public function ajouter(FeuilleAEcrire $f): FeuilleAEcrire
    {
        if ('' === $f->nom || mb_strlen($f->nom) > 31 || preg_match('~[\[\]:*?/\\\\]~', $f->nom) || \in_array(mb_strtolower($f->nom), array_map(static fn ($x) => mb_strtolower($x->nom), $this->feuilles), true)) {
            throw new \InvalidArgumentException("Nom d'onglet refusé : {$f->nom}");
        }

        return $this->feuilles[] = $f;
    }

    /** Contenu du fichier .xlsx */
    public function contenu(): string
    {
        $feuilles = array_map($this->feuille(...), $this->feuilles); // avant les styles, qu'elles remplissent
        $tmp = tempnam(sys_get_temp_dir(), 'xlsx');
        $zip = new \ZipArchive();
        if (false === $tmp || true !== $zip->open($tmp, \ZipArchive::OVERWRITE)) {
            throw new \RuntimeException('Fichier temporaire impossible à créer.');
        }
        $zip->addFromString('[Content_Types].xml', $this->types());
        $zip->addFromString('_rels/.rels', $this->liens([['rId1', 'officeDocument', 'xl/workbook.xml']]));
        $zip->addFromString('xl/workbook.xml', $this->classeur());
        $l = [];
        foreach ($feuilles as $i => $x) {
            $l[] = ['rId' . ($i + 1), 'worksheet', 'worksheets/sheet' . ($i + 1) . '.xml'];
            $zip->addFromString('xl/worksheets/sheet' . ($i + 1) . '.xml', $x);
        }
        $l[] = ['rId' . (\count($feuilles) + 1), 'styles', 'styles.xml'];
        $zip->addFromString('xl/_rels/workbook.xml.rels', $this->liens($l));
        $zip->addFromString('xl/styles.xml', $this->styles());
        $zip->close();
        $c = (string) file_get_contents($tmp);
        unlink($tmp);

        return $c;
    }

    private function feuille(FeuilleAEcrire $f): string
    {
        $x = self::debut('worksheet', self::NS);
        $x->startElement('sheetViews');
        $x->startElement('sheetView');
        $x->writeAttribute('workbookViewId', '0');
        if ($f->fige && preg_match('/^([A-Z]+)(\d+)$/', $f->fige, $m)) {
            [$c, $l] = [Feuille::numero($m[1]) - 1, (int) $m[2] - 1];
            $x->startElement('pane');
            if ($c) {
                $x->writeAttribute('xSplit', (string) ($c - \count(array_filter($f->colonnes, static fn ($y, $n) => $y[1] && $n <= $c, \ARRAY_FILTER_USE_BOTH))));
            }
            if ($l) {
                $x->writeAttribute('ySplit', (string) ($l - \count(array_filter(array_keys($f->lignesMasquees), static fn ($n) => $n <= $l))));
            }
            $x->writeAttribute('topLeftCell', $f->fige);
            $x->writeAttribute('activePane', $c && $l ? 'bottomRight' : ($l ? 'bottomLeft' : 'topRight'));
            $x->writeAttribute('state', 'frozen');
            $x->endElement();
        }
        $x->endElement();
        $x->endElement();
        if ($f->colonnes) {
            ksort($f->colonnes);
            $x->startElement('cols');
            foreach ($f->colonnes as $n => [$largeur, $masquee]) {
                $x->startElement('col');
                foreach (['min' => $n, 'max' => $n, 'width' => $largeur, 'customWidth' => 1] + ($masquee ? ['hidden' => 1] : []) as $k => $v) {
                    $x->writeAttribute($k, (string) $v);
                }
                $x->endElement();
            }
            $x->endElement();
        }
        $x->startElement('sheetData');
        ksort($f->cases);
        foreach ($f->cases as $n => $cases) {
            $x->startElement('row');
            $x->writeAttribute('r', (string) $n);
            if (isset($f->lignesMasquees[$n])) {
                $x->writeAttribute('hidden', '1');
            }
            ksort($cases);
            foreach ($cases as $c => [$v, $style]) {
                $this->case($x, Feuille::lettres($c) . $n, $v, $style);
            }
            $x->endElement();
        }
        $x->endElement();
        if ($f->fusions) {
            $x->startElement('mergeCells');
            foreach ($f->fusions as $p) {
                $x->startElement('mergeCell');
                $x->writeAttribute('ref', $p);
                $x->endElement();
            }
            $x->endElement();
        }
        if ($f->listes) {
            $x->startElement('dataValidations');
            foreach ($f->listes as [$plage, $valeurs]) {
                $x->startElement('dataValidation');
                foreach (['type' => 'list', 'allowBlank' => '1', 'showErrorMessage' => '1', 'sqref' => $plage] as $k => $v) {
                    $x->writeAttribute($k, $v);
                }
                $x->writeElement('formula1', '"' . implode(',', $valeurs) . '"');
                $x->endElement();
            }
            $x->endElement();
        }

        return self::fin($x);
    }

    private function case(\XMLWriter $x, string $ref, string|int|float|bool|null $v, string $style): void
    {
        // quotePrefix : même si la case est modifiée dans Excel, « =… » y reste un texte
        if (\is_string($v) && '' !== $v && str_contains('=+-@', $v[0])) {
            $style = trim("$style apostrophe");
        }
        $x->startElement('c');
        $x->writeAttribute('r', $ref);
        if ($n = $this->styles[$style] ??= \count($this->styles)) {
            $x->writeAttribute('s', (string) $n);
        }
        if (\is_string($v)) {
            $x->writeAttribute('t', 'inlineStr');
            $x->startElement('is');
            $x->startElement('t');
            $x->writeAttribute('xml:space', 'preserve');
            $x->text(self::propre($v));
            $x->endElement();
            $x->endElement();
        } elseif (\is_bool($v)) {
            $x->writeAttribute('t', 'b');
            $x->writeElement('v', $v ? '1' : '0');
        } elseif (null !== $v) {
            if (\is_float($v) && !is_finite($v)) {
                throw new \InvalidArgumentException('Nombre impossible à écrire.');
            }
            $x->writeElement('v', (string) $v);
        }
        $x->endElement();
    }

    private static function propre(string $t): string
    {
        $t = mb_substr((string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]|\x{FFFE}|\x{FFFF}/u', '', mb_scrub($t, 'UTF-8')), 0, 32767);

        return (string) preg_replace('/_(?=x[0-9A-Fa-f]{4}_)/', '_x005F_', $t);
    }

    private function classeur(): string
    {
        $x = self::debut('workbook', self::NS);
        $x->writeAttribute('xmlns:r', self::REL);
        $x->startElement('bookViews');
        $x->startElement('workbookView');
        $visible = array_key_first(array_filter($this->feuilles, static fn ($f) => !$f->masquee)) ?? throw new \InvalidArgumentException('Un classeur a au moins un onglet visible.');
        $x->writeAttribute('firstSheet', (string) $visible);
        $x->writeAttribute('activeTab', (string) $visible);
        $x->endElement();
        $x->endElement();
        $x->startElement('sheets');
        foreach ($this->feuilles as $i => $f) {
            $x->startElement('sheet');
            $x->writeAttribute('name', $f->nom);
            $x->writeAttribute('sheetId', (string) ($i + 1));
            if ($f->masquee) {
                $x->writeAttribute('state', 'hidden');
            }
            $x->writeAttribute('r:id', 'rId' . ($i + 1));
            $x->endElement();
        }
        $x->endElement();

        return self::fin($x);
    }

    private function styles(): string
    {
        $x = self::debut('styleSheet', self::NS);
        $bloc = static function (string $nom, array $l) use ($x): void {
            $x->startElement($nom);
            $x->writeAttribute('count', (string) \count($l));
            foreach ($l as $e) {
                $x->writeRaw($e);
            }
            $x->endElement();
        };
        $police = static fn (string $plus) => "<font>$plus<sz val=\"11\"/><name val=\"Calibri\"/><family val=\"2\"/></font>";
        $bloc('fonts', [$police(''), $police('<b/>'), $police('<strike/>')]);
        $bloc('fills', ['<fill><patternFill patternType="none"/></fill>', '<fill><patternFill patternType="gray125"/></fill>',
            ...array_map(static fn ($c) => "<fill><patternFill patternType=\"solid\"><fgColor rgb=\"$c\"/><bgColor indexed=\"64\"/></patternFill></fill>", array_values(self::FONDS))]);
        $bloc('borders', ['<border><left/><right/><top/><bottom/><diagonal/></border>', '<border><left/><right/><top/><bottom style="thin"><color rgb="FF8A94A3"/></bottom><diagonal/></border>']);
        $bloc('cellStyleXfs', ['<xf numFmtId="0" fontId="0" fillId="0" borderId="0"/>']);
        $xf = [];
        foreach (array_keys($this->styles) as $s) {
            $mots = array_filter(explode(' ', (string) $s));
            $fond = array_key_first(array_intersect(array_keys(self::FONDS), $mots));
            $entete = \in_array('entete', $mots, true);
            $xf[] = \sprintf('<xf numFmtId="0" fontId="%d" fillId="%d" borderId="%d" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"%s><alignment vertical="%s"%s/></xf>',
                $entete || \in_array('gras', $mots, true) ? 1 : (\in_array('barre', $mots, true) ? 2 : 0), null === $fond ? 0 : $fond + 2, $entete ? 1 : 0,
                \in_array('apostrophe', $mots, true) ? ' quotePrefix="1"' : '', $entete ? 'center' : 'top', $entete || \in_array('ligne', $mots, true) ? ' wrapText="1"' : '');
        }
        $bloc('cellXfs', $xf);
        $bloc('cellStyles', ['<cellStyle name="Normal" xfId="0" builtinId="0"/>']);

        return self::fin($x);
    }

    private function types(): string
    {
        $x = self::debut('Types', 'http://schemas.openxmlformats.org/package/2006/content-types');
        $app = 'application/vnd.openxmlformats-officedocument.spreadsheetml.';
        foreach (['rels' => 'application/vnd.openxmlformats-package.relationships+xml', 'xml' => 'application/xml'] as $e => $t) {
            $x->startElement('Default');
            $x->writeAttribute('Extension', $e);
            $x->writeAttribute('ContentType', $t);
            $x->endElement();
        }
        $parties = ['/xl/workbook.xml' => 'sheet.main+xml', '/xl/styles.xml' => 'styles+xml'];
        foreach (array_keys($this->feuilles) as $i) {
            $parties['/xl/worksheets/sheet' . ($i + 1) . '.xml'] = 'worksheet+xml';
        }
        foreach ($parties as $p => $t) {
            $x->startElement('Override');
            $x->writeAttribute('PartName', $p);
            $x->writeAttribute('ContentType', $app . $t);
            $x->endElement();
        }

        return self::fin($x);
    }

    /** @param list<array{0: string, 1: string, 2: string}> $l */
    private function liens(array $l): string
    {
        $x = self::debut('Relationships', 'http://schemas.openxmlformats.org/package/2006/relationships');
        foreach ($l as [$id, $genre, $cible]) {
            $x->startElement('Relationship');
            $x->writeAttribute('Id', $id);
            $x->writeAttribute('Type', self::REL . '/' . $genre);
            $x->writeAttribute('Target', $cible);
            $x->endElement();
        }

        return self::fin($x);
    }

    private static function debut(string $racine, string $ns): \XMLWriter
    {
        $x = new \XMLWriter();
        $x->openMemory();
        $x->startDocument('1.0', 'UTF-8', 'yes');
        $x->startElement($racine);
        $x->writeAttribute('xmlns', $ns);

        return $x;
    }

    private static function fin(\XMLWriter $x): string
    {
        $x->endElement();
        $x->endDocument();

        return $x->outputMemory();
    }
}
