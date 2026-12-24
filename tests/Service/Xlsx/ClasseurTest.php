<?php

namespace App\Tests\Service\Xlsx;

use App\Service\Xlsx\ClasseurIllisible;
use App\Service\Xlsx\EcritureClasseur;
use App\Service\Xlsx\Feuille;
use App\Service\Xlsx\FeuilleAEcrire;
use App\Service\Xlsx\LectureClasseur;
use PHPUnit\Framework\TestCase;

/** Lecture et écriture des classeurs, sans dépendance : valeurs, limites, entités XML, textes qui ressemblent à des formules. */
class ClasseurTest extends TestCase
{
    /** @var list<string> */
    private array $fichiers = [];

    protected function tearDown(): void
    {
        array_map(unlink(...), $this->fichiers);
    }

    private function fichier(string $contenu): string
    {
        file_put_contents($this->fichiers[] = $f = tempnam(sys_get_temp_dir(), 'test-xlsx'), $contenu);

        return $f;
    }

    /** Classeur minimal écrit à la main, comme d'autres logiciels le font. @param array<string, string> $plus */
    private function main(string $lignes, array $plus = [], string $etat = ''): string
    {
        $f = $this->fichier('');
        $z = new \ZipArchive();
        $z->open($f, \ZipArchive::OVERWRITE);
        $parties = $plus + [
            'xl/workbook.xml' => '<x:workbook xmlns:x="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><x:sheets><x:sheet name="Un" sheetId="1" ' . $etat . ' r:id="rId7"/></x:sheets></x:workbook>',
            'xl/_rels/workbook.xml.rels' => '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId7" Type="http://x/worksheet" Target="/xl/worksheets/a.xml"/><Relationship Id="rId8" Type="http://x/sharedStrings" Target="sharedStrings.xml"/><Relationship Id="rId9" Type="http://x/styles" Target="styles.xml"/></Relationships>',
            'xl/worksheets/a.xml' => '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>' . $lignes . '</sheetData></worksheet>',
        ];
        foreach ($parties as $nom => $c) {
            $z->addFromString($nom, $c);
        }
        $z->close();

        return $f;
    }

    public function testCeQuiEstEcritSeRelit(): void
    {
        $w = new EcritureClasseur();
        $w->ajouter(new FeuilleAEcrire('Un & « deux »'))->ecrire(1, 'A', 'Titre', 'entete')->ecrire(3, 'AB', 12.5)->ecrire(3, 'B', 7)->ecrire(4, 'A', true)->ecrire(5, 'A', "deux\nlignes _x0041_ <é>", 'ligne')->ecrire(6, 'A', '')
            ->ecrire(7, 'A', 'supprimé', 'barre')->largeur('A', 30)->figer('B2')->fusionner('C1:D1')->proposer('C2:C9', ['oui', 'non']);
        $w->ajouter(new FeuilleAEcrire('caché', true))->ecrire(1, 'A', 1);
        $c = new LectureClasseur($this->fichier($w->contenu()));
        self::assertSame(['Un & « deux »' => false, 'caché' => true], $c->noms());
        $f = $c->feuille('Un & « deux »');
        self::assertSame(['Titre', 12.5, 7, true, "deux\nlignes _x0041_ <é>", null], [$f->valeur(1, 'A'), $f->valeur(3, 'AB'), $f->valeur(3, 'B'), $f->valeur(4, 'A'), $f->valeur(5, 'A'), $f->valeur(6, 'A')]);
        self::assertSame([true, false, 7], [$f->barree(7, 'A'), $f->barree(1, 'A'), $f->derniereLigne()]);
        self::assertNull($c->feuille('Un & « deux »', 'C')->valeur(3, 'AB'), 'colonnes au-delà de la dernière demandée');
    }

    public function testUnTexteNeDevientJamaisUneFormule(): void
    {
        $textes = ['=1+1', '+33 5', '-2', '@SOMME(A1)', '=HYPERLINK("http://exemple.org";"clic")'];
        $w = new EcritureClasseur();
        $f = $w->ajouter(new FeuilleAEcrire('A'));
        foreach ($textes as $i => $t) {
            $f->ecrire($i + 1, 'A', $t);
        }
        $fichier = $this->fichier($w->contenu());
        $z = new \ZipArchive();
        $z->open($fichier);
        $xml = $z->getFromName('xl/worksheets/sheet1.xml');
        self::assertStringNotContainsString('<f', str_replace('<formula1', '', $xml));
        self::assertSame(\count($textes), substr_count($xml, 't="inlineStr"'));
        self::assertStringContainsString('quotePrefix="1"', $z->getFromName('xl/styles.xml'));
        self::assertSame($textes, array_map(static fn ($i) => (new LectureClasseur($fichier))->feuille('A')->valeur($i + 1, 'A'), array_keys($textes)));
    }

    public function testChainesPartageesFormulesEtErreurs(): void
    {
        $f = $this->main('<row r="2"><c r="B2" t="s"><v>1</v></c><c r="C2" t="str"><f>A1&amp;"x"</f><v>calculé</v></c><c r="D2"><f>1+1</f><v>2</v></c><c r="E2"><f>1+1</f></c><c r="F2" t="e"><f>NA()</f><v>#N/A</v></c><c r="G2" t="b"><v>0</v></c><c><v>1.5E-1</v></c><c r="I2" s="1"><v>3</v></c></row>', [
            'xl/sharedStrings.xml' => '<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><si><t>non</t></si><si><r><t xml:space="preserve">riche </t></r><r><rPr><b/></rPr><t>et gras</t></r><rPh sb="0" eb="1"><t>muet</t></rPh></si></sst>',
            'xl/styles.xml' => '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts><font><strike val="0"/></font><font><strike/></font></fonts><cellStyleXfs><xf fontId="1"/></cellStyleXfs><cellXfs><xf fontId="0"/><xf fontId="1"/></cellXfs></styleSheet>',
        ], 'state="veryHidden"');
        $c = new LectureClasseur($f);
        self::assertSame(['Un' => true], $c->noms());
        $x = $c->feuille('Un');
        self::assertSame(['B' => 'riche et gras', 'C' => 'calculé', 'D' => 2, 'E' => Feuille::SANS_RESULTAT, 'F' => '#N/A', 'G' => false, 'H' => 0.15, 'I' => 3], $x->ligne(2));
        self::assertSame([true, true, false], [Feuille::estErreur('#N/A'), Feuille::estErreur(Feuille::SANS_RESULTAT), Feuille::estErreur('#1')]);
        self::assertSame([true, false], [$x->barree(2, 'I'), $x->barree(2, 'D')]);
    }

    public function testLesEntitesXmlSontRefusees(): void
    {
        $bombe = '<!DOCTYPE x [<!ENTITY a "aaaaaaaaaa"><!ENTITY b "&a;&a;&a;&a;"><!ENTITY f SYSTEM "file:///etc/passwd">]>';
        $f = $this->main('', ['xl/worksheets/a.xml' => $bombe . '<worksheet><sheetData><row r="1"><c r="A1" t="inlineStr"><is><t>&f;&b;</t></is></c></row></sheetData></worksheet>']);
        $this->expectException(ClasseurIllisible::class);
        $this->expectExceptionMessage('interdites');
        (new LectureClasseur($f))->feuille('Un');
    }

    public function testUneArchiveEnormeEstRefusee(): void
    {
        // 40 Mo de zéros : quelques Ko une fois compressés
        $f = $this->main('', ['xl/worksheets/a.xml' => '<worksheet><sheetData>' . str_repeat(' ', 40_000_000) . '</sheetData></worksheet>']);
        self::assertLessThan(200_000, filesize($f));
        $this->expectException(ClasseurIllisible::class);
        $this->expectExceptionMessage('volumineux');
        (new LectureClasseur($f))->feuille('Un');
    }

    public function testCeQuiNEstPasUnClasseurEstRefuse(): void
    {
        foreach (['du texte', "PK\x05\x06" . str_repeat("\0", 18), "\xD0\xCF\x11\xE0protégé"] as $contenu) {
            try {
                new LectureClasseur($this->fichier($contenu));
                self::fail('Fichier accepté.');
            } catch (ClasseurIllisible $e) {
                self::assertStringContainsString('Excel', $e->getMessage());
            }
        }
        $this->expectException(ClasseurIllisible::class);
        $this->expectExceptionMessage('abîmé');
        (new LectureClasseur($this->main('', ['xl/worksheets/a.xml' => '<worksheet><sheetData><row'])))->feuille('Un');
    }

    public function testTropDeTextesRefuses(): void
    {
        $f = tempnam(sys_get_temp_dir(), 'planif');
        $z = new \ZipArchive();
        $z->open($f, \ZipArchive::OVERWRITE);
        $z->addFromString('xl/workbook.xml', '<workbook xmlns:r="r"><sheets><sheet name="A" r:id="a"/></sheets></workbook>');
        $z->addFromString('xl/_rels/workbook.xml.rels', '<Relationships><Relationship Id="a" Type="x/worksheet" Target="a.xml"/><Relationship Id="s" Type="x/sharedStrings" Target="s.xml"/></Relationships>');
        $z->addFromString('xl/a.xml', '<worksheet><sheetData/></worksheet>');
        $z->addFromString('xl/s.xml', '<sst>' . str_repeat('<si><t/></si>', 60_000) . '</sst>');
        $z->close();
        $this->expectExceptionMessage('trop de textes');
        try {
            (new LectureClasseur($f))->feuille('A');
        } finally {
            unlink($f);
        }
    }
}
