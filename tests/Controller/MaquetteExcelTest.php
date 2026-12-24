<?php

namespace App\Tests\Controller;

use App\Entity\Annee;
use App\Entity\ElementEtape;
use App\Entity\ElementMaquette;
use App\Entity\Etape;
use App\Entity\ExportEtape;
use App\Entity\Formation;
use App\Entity\ImportMaquette;
use App\Entity\Maquette;
use App\Entity\Modification;
use App\Enum\EtatAnnee;
use App\Enum\ModeSuivi;
use App\Enum\NatureElement;
use App\Service\MaquetteExcel\Sauvegarde;
use App\Service\Xlsx\EcritureClasseur;
use App\Service\Xlsx\FeuilleAEcrire;
use App\Service\Xlsx\LectureClasseur;
use App\Tests\AvecDonneesDeDemo;
use App\Tests\ClasseurUniversite;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/** Maquette et Excel (UC-3) : export et réimport d'une étape, import et génération du fichier de l'université, annulation, droits. */
class MaquetteExcelTest extends AvecDonneesDeDemo
{
    /** @var list<string> fichiers temporaires */
    private array $temporaires = [];

    protected function tearDown(): void
    {
        array_map(unlink(...), array_filter($this->temporaires, is_file(...)));
        parent::tearDown();
    }

    // ---------- outils ----------

    private function temporaire(string $contenu): string
    {
        file_put_contents($this->temporaires[] = $f = tempnam(sys_get_temp_dir(), 'maquette'), $contenu);

        return $f;
    }

    private function etape(string $libelle, string $maquette = 'BUT Informatique 2022'): Etape
    {
        return $this->em()->getRepository(Etape::class)->findOneBy(['libelle' => $libelle, 'maquette' => $this->maquette($maquette)]);
    }

    private function maquette(string $nom): Maquette
    {
        return $this->em()->getRepository(Maquette::class)->findOneBy(['nom' => $nom]);
    }

    /** @return array{0: int, 1: mixed} statut, puis JSON décodé ou contenu du fichier */
    private function poster(string $url, array $champs = [], ?string $contenu = null, string $nom = 'fichier.xlsx', string $jeton = 'csrf-token'): array
    {
        $fichiers = [];
        if (null !== $contenu) {
            $fichiers = ['fichier' => new UploadedFile($this->temporaire($contenu), $nom, null, null, true)];
        }
        $this->client->request('POST', $url, array_map(static fn ($v) => \is_array($v) ? json_encode((object) $v) : $v, $champs), $fichiers, ['HTTP_X_JETON' => $jeton, 'HTTP_ORIGIN' => 'http://localhost']);
        $r = $this->client->getResponse();

        return [$r->getStatusCode(), str_contains((string) $r->headers->get('Content-Type'), 'json') ? json_decode((string) $r->getContent(), true) : $r->getContent()];
    }

    private function exporter(Etape $e): string
    {
        [$statut, $c] = $this->poster("/etapes/{$e->getId()}/exporter");
        self::assertSame(200, $statut);

        return $c;
    }

    private function lire(string $contenu): LectureClasseur
    {
        return new LectureClasseur($this->temporaire($contenu));
    }

    /**
     * Récrit un classeur comme le ferait la personne dans Excel.
     *
     * @param callable(string, array<int, array<string, mixed>>): array<int, array<string, mixed>> $modifier onglet et lignes => lignes
     */
    private function modifier(string $contenu, callable $modifier): string
    {
        $c = $this->lire($contenu);
        $w = new EcritureClasseur();
        foreach ($c->noms() as $nom => $masquee) {
            $f = $c->feuille($nom);
            $l = [];
            for ($n = 1; $n <= $f->derniereLigne(); ++$n) {
                $l[$n] = $f->ligne($n);
            }
            $x = $w->ajouter(new FeuilleAEcrire($nom, $masquee));
            foreach ($modifier($nom, $l) as $n => $cases) {
                foreach ($cases as $col => $v) {
                    $x->ecrire($n, $col, $v);
                }
            }
        }

        return $w->contenu();
    }

    /** Change des cases : « Onglet|repère de la ligne ou numéro|champ » => valeur ; « Onglet|numéro » => null retire la ligne */
    private function avec(string $contenu, array $changements): string
    {
        return $this->modifier($contenu, function (string $onglet, array $l) use ($changements): array {
            $champs = array_flip(array_filter($l[1] ?? [], is_string(...)));
            foreach ($changements as $k => $v) {
                [$o, $ligne, $champ] = explode('|', $k) + ['', '', null];
                if ($o !== $onglet) {
                    continue;
                }
                foreach ($l as $n => $cases) {
                    if ($n > 2 && \in_array($ligne, $cases, true)) {
                        if (null === $champ) {
                            unset($l[$n]);
                        } else {
                            $l[$n][$champs[$champ]] = $v;
                        }
                    }
                }
            }

            return $l;
        });
    }

    private function changement(array $analyse, string $ou, string $quoi): array
    {
        foreach ($analyse['changements'] as $c) {
            if (str_contains($c['ou'], $ou) && $c['quoi'] === $quoi) {
                return $c;
            }
        }
        self::fail("« $ou, $quoi » absent de : " . implode(' ; ', array_map(static fn ($c) => "{$c['ou']}, {$c['quoi']} ({$c['sorte']})", $analyse['changements'])));
    }

    private function photo(string $maquette = 'BUT Informatique 2022'): array
    {
        return static::getContainer()->get(Sauvegarde::class)->photo($this->maquette($maquette)->getId());
    }

    // ---------- fichier d'une étape ----------

    public function testExporterPuisReimporterSansRienChanger(): void
    {
        $this->connecter('dleroy');
        $e = $this->etape('BUT 2 parcours A initial');
        $contenu = $this->exporter($e);
        $c = $this->lire($contenu);
        self::assertSame(['UE' => false, 'Modules' => false, 'Coefficients' => false, 'Heures' => false, 'Hors UE' => false, 'planif' => true], $c->noms());
        self::assertSame('Semestre', $c->feuille('Modules')->texte(2, 'B'));
        self::assertSame('', (string) $c->feuille('Modules')->valeur(3, 'ZZ'));
        self::assertCount(1, $this->em()->getRepository(ExportEtape::class)->findAll());

        [$statut, $a] = $this->poster("/etapes/{$e->getId()}/importer/analyser", [], $contenu);
        self::assertSame([200, [], []], [$statut, $a['changements'], $a['avis']]);
        [$statut, $r] = $this->poster("/etapes/{$e->getId()}/importer/appliquer", ['empreinte' => $a['empreinte']], $contenu);
        self::assertSame([422, 'Aucun changement à enregistrer.'], [$statut, $r['erreur']]);
        self::assertCount(0, $this->em()->getRepository(ImportMaquette::class)->findAll());
    }

    public function testModifierAjouterRefuserPuisAnnulerEnUneFois(): void
    {
        $this->connecter('dleroy');
        $e = $this->etape('BUT 2 parcours A initial');
        $avant = $this->photo();
        $contenu = $this->avec($this->exporter($e), ['Heures|SAÉ3.01|heures.TD' => '22,5', 'Modules|SAÉ3.01|commentaire' => '=1+1', 'Modules|SAÉ3.01|cnu' => 6, 'Heures|R3.01|heures.TP' => 'dix', 'Hors UE|Encadrement pédagogique (projet)|heures' => 45, 'Heures|R3.01|groupes.TD' => 3]);
        $contenu = $this->modifier($contenu, static function (string $onglet, array $l): array {
            // une ligne copiée dans Excel garde le repère masqué de l'originale
            foreach (['Modules' => ['B' => 3, 'C' => 'R3.15', 'D' => 'Atelier fictif', 'E' => 'ZZR315'], 'Heures' => ['B' => 3, 'C' => 'R3.15', 'F' => 6], 'Coefficients' => ['B' => 3, 'C' => 'R3.15', 'E' => 5]][$onglet] ?? [] as $col => $v) {
                $l[20][$col] = $v;
                $l[20]['A'] = $l[3]['A'];
            }

            return $l;
        });
        [$statut, $a] = $this->poster("/etapes/{$e->getId()}/importer/analyser", [], $contenu);
        self::assertSame(200, $statut);
        self::assertEquals(['sorte' => 'modif', 'avant' => '20', 'apres' => '22,5'], array_intersect_key($this->changement($a, 'SAÉ3.01', 'heures de TD'), ['sorte' => 0, 'avant' => 0, 'apres' => 0]));
        self::assertSame(['27', '06'], [$this->changement($a, 'SAÉ3.01', 'section CNU')['avant'], $this->changement($a, 'SAÉ3.01', 'section CNU')['apres']]);
        self::assertSame(['modif', true], [$this->changement($a, 'R3.15', 'nouvelle ligne')['sorte'], $this->changement($a, 'R3.15', 'nouvelle ligne')['nouveau']]);
        $faux = $this->changement($a, 'R3.01', 'heures de TP');
        self::assertSame(['erreur', 'dix'], [$faux['sorte'], $faux['apres']]);

        $envoi = ['empreinte' => $a['empreinte'], 'choix' => [$faux['cle'] => 'fichier']];
        [$statut] = $this->poster("/etapes/{$e->getId()}/importer/appliquer", $envoi, $contenu);
        self::assertSame(422, $statut, 'une valeur fausse ne se prend pas');
        $envoi['choix'] = [$faux['cle'] => 'planif', $this->changement($a, 'R3.01', 'groupes de TD')['cle'] => 'planif'];
        [$statut, $r] = $this->poster("/etapes/{$e->getId()}/importer/appliquer", $envoi, $contenu, 'étape modifiée.xlsx');
        self::assertSame(200, $statut, json_encode($r));
        self::assertStringContainsString('changements repris du fichier, dans BUT 2 parcours A initial', $r['message']);
        self::assertSame(['étape modifiée.xlsx', false], [$r['imports'][0]['fichier'], $r['imports'][0]['annule']]);

        $this->em()->clear();
        $ligne = fn (string $num) => $this->etape('BUT 2 parcours A initial')->getElements()->findFirst(static fn ($i, ElementEtape $x) => $x->getElement()->getCode() === $num);
        self::assertSame([22.5, '=1+1', '06'], [$ligne('SAÉ3.01')->getHeure('TD'), $ligne('SAÉ3.01')->getCommentaire(), $ligne('SAÉ3.01')->getSectionCnu()]);
        self::assertSame([6.0, 'ZZR315', 5.0], [$ligne('R3.15')->getHeure('TD'), $ligne('R3.15')->getCodeApogee(), $ligne('R3.15')->getCoefficients()->first()->getValeur()]);
        self::assertSame([], $ligne('R3.01')->getGroupes(), 'décoché : pas repris');
        self::assertNotNull($this->em()->getRepository(Modification::class)->findOneBy(['objet' => 'etp-' . $this->etape('BUT 2 parcours A initial')->getId(), 'champ' => 'Semestre 3, SAÉ3.01, heures de TD', 'avant' => '20', 'apres' => '22,5']));

        [$statut, $r] = $this->poster("/maquettes/imports/{$r['import']}/annuler");
        self::assertSame([200, true], [$statut, $r['imports'][0]['annule']]);
        $this->em()->clear();
        self::assertEquals($avant, $this->photo());
        [$statut] = $this->poster("/maquettes/imports/{$r['imports'][0]['id']}/annuler");
        self::assertSame(409, $statut, 'déjà annulé');
    }

    public function testComparaisonATroisConflitRetraitEtHeuresPorteesAilleurs(): void
    {
        $this->connecter('dleroy');
        $e = $this->etape('BUT 2 parcours D initial');
        // un module propre à l'étape, sans module de planification rattaché
        $em = $this->em();
        $el = new ElementMaquette($e->getMaquette(), 'R3.90', 'Module à retirer', NatureElement::Ressource);
        $el->ajouterEtape($x = new ElementEtape($el, $e, 3));
        $e->ajouterElement($x);
        $e->getMaquette()->ajouterElement($el);
        $em->flush();
        $contenu = $this->exporter($e);
        // une collègue change la planif après l'export
        $sae = $e->getElements()->findFirst(static fn ($i, ElementEtape $y) => 'SAÉ3.01' === $y->getElement()->getCode());
        $sae->setHeures(['TD' => 24])->setCommentaire('saisi dans la planif');
        $em->flush();

        $contenu = $this->avec($contenu, ['Heures|SAÉ3.01|heures.TD' => 26, 'Heures|R3.01|heures.CM' => 99, 'Heures|R3.01|heures.TD' => 31, 'Modules|R3.90' => null]);
        [, $a] = $this->poster("/etapes/{$e->getId()}/importer/analyser", [], $contenu);
        $conflit = $this->changement($a, 'SAÉ3.01', 'heures de TD');
        self::assertSame(['conflit', '24', '26'], [$conflit['sorte'], $conflit['avant'], $conflit['apres']]);
        self::assertNotContains('commentaire', array_column($a['changements'], 'quoi'), 'changé dans la planif seule : rien à dire');
        $cm = $this->changement($a, 'R3.01', 'heures de CM');
        self::assertSame(['ignore', 'heures portées par BUT 2 parcours A initial'], [$cm['sorte'], $cm['pourquoi']]);
        self::assertSame('modif', $this->changement($a, 'R3.01', 'heures de TD')['sorte']);
        $retrait = $this->changement($a, 'R3.90', 'ligne absente du fichier');
        self::assertSame('retrait', $retrait['sorte']);

        [$statut] = $this->poster("/etapes/{$e->getId()}/importer/appliquer", ['empreinte' => $a['empreinte'], 'choix' => [$conflit['cle'] => 'fichier']], $contenu);
        self::assertSame(422, $statut, 'le retrait attend une réponse');
        $choix = [$conflit['cle'] => 'fichier'];
        foreach ($a['changements'] as $c) {
            $choix += 'retrait' === $c['sorte'] ? [$c['cle'] => 'fichier'] : [];
        }
        [$statut, $r] = $this->poster("/etapes/{$e->getId()}/importer/appliquer", ['empreinte' => $a['empreinte'], 'choix' => $choix], $contenu);
        self::assertSame(200, $statut, json_encode($r));
        $this->em()->clear();
        $e = $this->etape('BUT 2 parcours D initial');
        $par = [];
        foreach ($e->getElements() as $y) {
            $par[$y->getElement()->getCode()] = $y;
        }
        self::assertArrayNotHasKey('R3.90', $par);
        self::assertNull($this->em()->getRepository(ElementMaquette::class)->findOneBy(['code' => 'R3.90']), 'plus aucune étape : l\'élément part');
        self::assertSame([26.0, 'saisi dans la planif', 31.0], [$par['SAÉ3.01']->getHeure('TD'), $par['SAÉ3.01']->getCommentaire(), $par['R3.01']->getHeure('TD')]);
        self::assertNotSame(99.0, $par['R3.01']->getHeure('CM'));
    }

    public function testUnElementRattacheAUnModuleNeSeRetirePas(): void
    {
        $this->connecter('dleroy');
        $e = $this->etape('BUT 2 parcours A initial');
        $contenu = $this->avec($this->exporter($e), ['Modules|R3.01' => null]);
        [, $a] = $this->poster("/etapes/{$e->getId()}/importer/analyser", [], $contenu);
        $c = $this->changement($a, 'R3.01', 'ligne absente du fichier');
        self::assertSame('ignore', $c['sorte']);
        self::assertStringContainsString('gardé', $c['pourquoi']);
    }

    public function testLaPlanifChangePendantLaRelecture(): void
    {
        $this->connecter('dleroy');
        $e = $this->etape('BUT 2 parcours A initial');
        $contenu = $this->avec($this->exporter($e), ['Heures|SAÉ3.01|heures.TD' => 26]);
        [, $a] = $this->poster("/etapes/{$e->getId()}/importer/analyser", [], $contenu);
        $this->em()->getConnection()->executeStatement('UPDATE element_etape SET heures = \'{"TD":21}\' WHERE id IN (SELECT x.id FROM element_etape x JOIN element_maquette m ON m.id = x.element_id WHERE m.code = \'SAÉ3.01\' AND x.etape_id = ?)', [$e->getId()]);
        [$statut, $r] = $this->poster("/etapes/{$e->getId()}/importer/appliquer", ['empreinte' => $a['empreinte']], $contenu);
        self::assertSame(409, $statut);
        self::assertSame(['conflit', '21'], [$this->changement($r['analyse'], 'SAÉ3.01', 'heures de TD')['sorte'], $this->changement($r['analyse'], 'SAÉ3.01', 'heures de TD')['avant']]);
        self::assertCount(0, $this->em()->getRepository(ImportMaquette::class)->findAll());
    }

    public function testAnnulerNEffacePasEnSilenceCeQuiAChangeDepuis(): void
    {
        $this->connecter('dleroy');
        $e = $this->etape('BUT 2 parcours A initial');
        $contenu = $this->avec($this->exporter($e), ['Heures|SAÉ3.01|heures.TD' => 26]);
        [, $a] = $this->poster("/etapes/{$e->getId()}/importer/analyser", [], $contenu);
        [, $r] = $this->poster("/etapes/{$e->getId()}/importer/appliquer", ['empreinte' => $a['empreinte']], $contenu);
        $ligne = fn (string $num) => $this->etape('BUT 2 parcours A initial')->getElements()->findFirst(static fn ($i, ElementEtape $x) => $x->getElement()->getCode() === $num);
        $this->em()->clear();
        $ligne('SAÉ3.01')->setCommentaire('ajouté depuis');
        $ligne('R3.01')->setCommentaire('sans rapport avec l\'import');
        $this->em()->flush();
        [$statut, $x] = $this->poster("/maquettes/imports/{$r['import']}/annuler");
        self::assertSame([409, true], [$statut, $x['confirmer']]);
        [$statut] = $this->poster("/maquettes/imports/{$r['import']}/annuler", ['confirme' => '1']);
        self::assertSame(200, $statut);
        $this->em()->clear();
        self::assertSame([20.0, null, 'sans rapport avec l\'import'], [$ligne('SAÉ3.01')->getHeure('TD'), $ligne('SAÉ3.01')->getCommentaire(), $ligne('R3.01')->getCommentaire()]);
    }

    /** Un code changé par le fichier suit dans les modules de l'année, pas dans une année close ; l'annulation remet tout. */
    public function testLesCodesDesModulesSuiventLImportEtSonAnnulation(): void
    {
        $close = $this->em()->getRepository(Annee::class)->findOneBy(['code' => '2025-2026']);
        $this->em()->createQuery('UPDATE App\Entity\Module m SET m.annee = :a WHERE m.nomUsuel = :n')->execute(['a' => $close, 'n' => 'Atelier web']);
        // D garde l'ancien code d'habitude : ici seule l'étape A l'a
        $em = $this->em();
        $em->clear();
        $this->etape('BUT 2 parcours D initial')->getElements()->findFirst(static fn ($i, ElementEtape $x) => 'R3.01' === $x->getElement()->getCode())->setCodeApogee('R301-D');
        $em->flush();
        $this->connecter('dleroy');
        $e = $this->etape('BUT 2 parcours A initial');
        $code = function (string $module): string {
            $this->em()->clear();

            return $this->module($module)->getElements()->first()->getCodeApogee();
        };
        $avant = $this->photo();
        $contenu = $this->avec($this->exporter($e), ['Modules|R3.01|code' => 'R301-X']);
        [, $a] = $this->poster("/etapes/{$e->getId()}/importer/analyser", [], $contenu);
        [$statut, $r] = $this->poster("/etapes/{$e->getId()}/importer/appliquer", ['empreinte' => $a['empreinte']], $contenu);
        self::assertSame(200, $statut, json_encode($r));
        self::assertSame(['R301-X', 'R301-FI'], [$code('Dév web'), $code('Atelier web')]);
        self::assertSame(200, $this->poster("/maquettes/imports/{$r['import']}/annuler")[0]);
        self::assertSame(['R301-FI', 'R301-FI'], [$code('Dév web'), $code('Atelier web')]);
        self::assertEquals($avant, $this->photo());
    }

    public function testAnnulerUnImportRendLeLienDesMaquettesCopiees(): void
    {
        $this->connecter('dleroy');
        $e = $this->etape('BUT 3 parcours A initial');
        $em = $this->em();
        $em->createQuery('DELETE FROM App\Entity\ModuleElement m WHERE m.element IN (SELECT x FROM App\Entity\ElementMaquette x WHERE x.code = :c)')->execute(['c' => 'R5.A.13']);
        $el = $em->getRepository(ElementMaquette::class)->findOneBy(['code' => 'R5.A.13']);
        $autre = $this->maquette('BUT Informatique 2026');
        $autre->ajouterElement($copie = (new ElementMaquette($autre, 'R5.A.13', 'Copie', NatureElement::Ressource))->setCopieDe($el));
        $em->flush();
        [$id, $source] = [$copie->getId(), $el->getId()];
        $contenu = $this->avec($this->exporter($e), ['Modules|R5.A.13' => null]);
        [, $a] = $this->poster("/etapes/{$e->getId()}/importer/analyser", [], $contenu);
        [$statut, $r] = $this->poster("/etapes/{$e->getId()}/importer/appliquer", ['empreinte' => $a['empreinte'], 'choix' => [$this->changement($a, 'R5.A.13', 'ligne absente du fichier')['cle'] => 'fichier']], $contenu);
        self::assertSame(200, $statut, json_encode($r));
        $this->em()->clear();
        $copie = $this->em()->find(ElementMaquette::class, $id);
        self::assertNull($copie->getCopieDe());
        $copie->setLibelle('Renommé depuis');
        $this->em()->flush();
        [$statut, $r] = $this->poster("/maquettes/imports/{$r['import']}/annuler");
        self::assertSame(200, $statut, json_encode($r));
        $this->em()->clear();
        $copie = $this->em()->find(ElementMaquette::class, $id);
        self::assertSame([$source, 'Renommé depuis'], [$copie->getCopieDe()?->getId(), $copie->getLibelle()]);
    }

    public function testFichiersRefuses(): void
    {
        $this->connecter('dleroy');
        $a = $this->etape('BUT 2 parcours A initial');
        $d = $this->etape('BUT 2 parcours D initial');
        $contenu = $this->exporter($a);
        $url = "/etapes/{$a->getId()}/importer/analyser";
        $refus = function (string $url, ?string $contenu, string $message, string $nom = 'x.xlsx', int $attendu = 422): void {
            [$statut, $r] = $this->poster($url, [], $contenu, $nom);
            self::assertSame($attendu, $statut);
            self::assertStringContainsString($message, $r['erreur']);
        };
        $refus("/etapes/{$d->getId()}/importer/analyser", $contenu, 'autre étape, « BUT 2 parcours A initial »');
        $refus($url, $this->modifier($contenu, static fn ($o, $l) => 'planif' === $o ? [1 => ['A' => 'modele', 'B' => 0]] + $l : $l), 'ancien modèle');
        $refus($url, $this->modifier($contenu, static fn ($o, $l) => 'Heures' === $o ? array_map(static fn ($x) => array_diff_key($x, ['F' => 0]), $l) : $l), 'TD (h)');
        $refus($url, ClasseurUniversite::contenu(), 'fichier de l\'université');
        $refus($url, 'pas un classeur', 'pas un classeur Excel');
        $refus($url, $contenu, '.xlsx ou .xlsm', 'x.csv');
        $refus($url, null, 'Aucun fichier', attendu: 400);
        $refus("/maquettes/{$a->getMaquette()->getId()}/importer/analyser", $contenu, 'fichier de travail d\'une étape');
        [$statut] = $this->poster($url, [], $contenu, jeton: 'faux');
        self::assertSame(403, $statut);
    }

    // ---------- fichier de l'université ----------

    private function maquetteVide(): Maquette
    {
        $but = $this->em()->getRepository(Formation::class)->findOneBy(['nom' => 'BUT Informatique']);
        $this->em()->persist($m = new Maquette($but, 'Maquette fictive 2027', 3));
        $this->em()->flush();

        return $m;
    }

    /** Répond aux questions du fichier : la correction proposée, sauf pour les titres donnés (rang de la réponse) */
    private function reponses(array $analyse, array $autres = []): array
    {
        $r = [];
        foreach ($analyse['questions'] as $q) {
            $i = 0;
            foreach ($autres as $debut => $rang) {
                $i = str_contains($q['titre'] . ' ' . $q['probleme'], $debut) ? $rang : $i;
            }
            $r[$q['id']] = $q['choix'][$i][0];
        }

        return $r;
    }

    public function testImporterLeFichierDeLUniversite(): void
    {
        $this->connecter('dleroy');
        $m = $this->maquetteVide();
        $avant = $this->photo('Maquette fictive 2027');
        $contenu = ClasseurUniversite::contenu();
        $url = "/maquettes/{$m->getId()}/importer";
        [$statut, $a] = $this->poster("$url/analyser", [], $contenu, 'maquette.xlsm');
        self::assertSame(200, $statut);
        $textes = implode("\n", array_map(static fn ($q) => $q['titre'] . ' : ' . $q['probleme'], $a['questions']));
        foreach (['est vide sur la ligne 14', 'contient « TEDS »', 'R2.01 : Il a plusieurs codes Apogée', 'Aucune UE connue pour « R5.A.10 = R5.D.05', 'R3.01 : Son libellé change', '« Enseign. porté » est à « non »', 'Le CM est compté dans BUT 2 parcours D et BUT 2 parcours A', '6 h de TD sans groupe'] as $t) {
            self::assertStringContainsString($t, $textes);
        }
        self::assertStringContainsString('« R2.99 Module supprimé » est barré', implode("\n", $a['avis']));
        self::assertStringNotContainsString('ancienne version', json_encode($a, \JSON_UNESCAPED_UNICODE));
        self::assertStringNotContainsString('Personne Fictive', json_encode($a, \JSON_UNESCAPED_UNICODE));

        [$statut, $r] = $this->poster("$url/appliquer", ['empreinte' => $a['empreinte']], $contenu);
        self::assertSame(422, $statut, 'rien n\'est importé sans réponse');
        self::assertStringContainsString('sans réponse', $r['erreur']);
        self::assertSame($avant, $this->photo('Maquette fictive 2027'));

        $reponses = $this->reponses($a, ['R3.01 : Son' => 0]);
        [, $a] = $this->poster("$url/analyser", ['reponses' => $reponses], $contenu);
        [$statut, $r] = $this->poster("$url/appliquer", ['empreinte' => $a['empreinte'], 'reponses' => $reponses], $contenu, 'maquette.xlsm');
        self::assertSame(200, $statut, json_encode($r));

        $this->em()->clear();
        $m = $this->maquette('Maquette fictive 2027');
        self::assertSame(['BUT 1 initial', 'BUT 2 parcours D', 'BUT 2 parcours A', 'BUT 3 parcours A initial', 'BUT 3 parcours A alternance'], $m->getEtapes()->map(static fn (Etape $e) => $e->getLibelle())->getValues());
        self::assertSame(['A', 'D'], $m->getParcours());
        $el = fn (string $num) => $m->getElements()->findFirst(static fn ($i, ElementMaquette $x) => $x->getCode() === $num);
        $e = $m->getEtapes()->getValues();
        // un module répété dans deux UE : un seul élément, ses heures une fois, deux coefficients
        $r101 = $el('R1.01')->dans($e[0]);
        self::assertSame([6.0, 12.0, 18.0, [60.0, 55.0]], [$r101->getHeure('CM'), $r101->getHeure('TD'), $r101->getHeure('TP'), $r101->getCoefficients()->map(static fn ($c) => $c->getValeur())->getValues()]);
        self::assertSame(['CM' => 1, 'TD' => 2, 'TP' => 4], $e[0]->getGroupes());
        self::assertSame([['CM' => 1, 'TD' => 1, 'TP' => 2], ['TD' => 3]], [$e[1]->getGroupes(), $el('R1.02')->dans($e[0])->getGroupes()]);
        self::assertSame(['Écologie du numérique', true, '06'], [$el('R1.02')->getLibelle(), $el('R1.02')->isTeds(), $el('R1.02')->dans($e[0])->getSectionCnu()]);
        self::assertSame([3.0, 0], [$el('P1.01')->dans($e[0])->getHeure('TP'), $el('P1.01')->dans($e[0])->getCoefficients()->count()], 'portfolio sur une ligne d\'UE');
        self::assertSame('ZZR201', $el('R2.01')->dans($e[0])->getCodeApogee());
        // heures communes : une étape porte
        foreach (['R3.01', 'R3.08'] as $n) {
            self::assertSame([['CM'], $e[1], true, true], [$el($n)->dans($e[2])->getPartage()->getTypesCommuns(), $el($n)->dans($e[2])->getPartage()->getEtapePorteuse(), $el($n)->dans($e[2])->isPartage(), $el($n)->dans($e[1])->isPartage()]);
            self::assertArrayNotHasKey('CM', $el($n)->dans($e[2])->getHeures());
        }
        self::assertSame('ZZR301K', $el('R3.01')->dans($e[2])->getPartage()->getCodeCommun());
        self::assertSame(['Rapport et soutenance', 'Stage'], [$el('S4.St')->dans($e[1])->getEvaluation(), $el('S4.St')->getNature()->value]);
        self::assertSame(['hybride', 'Salle spécialisée'], [$el('R4.D.08')->dans($e[1])->getTypeEnseignement(), $el('R4.D.08')->dans($e[1])->getCommentaire()]);
        // initial et alternance : même code, heures différentes
        self::assertSame(['ZZV3A_100', 'ZZV3A_100', 24.0, 21.0], [$e[3]->getCode(), $e[4]->getCode(), $el('R5.A.05')->dans($e[3])->getHeure('TP'), $el('R5.A.05')->dans($e[4])->getHeure('TP')]);
        $suivis = $m->getElements()->filter(static fn (ElementMaquette $x) => $x->isHorsUe())->map(static fn (ElementMaquette $x) => $x->getLibelle() . ' ' . $x->getModeSuivi()->value)->getValues();
        self::assertContains('ENCADREMENT PEDAGOGIQUE projet groupe', $suivis);
        self::assertContains('SUIVI STAGE etudiant', $suivis);
        self::assertContains('ENCADREMENT PEDAGOGIQUE forfait', $suivis);
        self::assertSame(39.0, (float) $m->getElements()->findFirst(static fn ($i, ElementMaquette $x) => 'SUIVI STAGE' === $x->getLibelle() && ModeSuivi::Forfait === $x->getModeSuivi())->getEtapes()->first()->getHeures()['suivi'], 'forfait : 3 h pour 13 étudiants, le total du fichier');
        foreach ($e as $x) {
            foreach ($x->getUes() as $u) {
                self::assertEqualsWithDelta(100, array_sum($u->getCoefficients()->map(static fn ($c) => $c->getValeur())->getValues()), 0.01, $x->getLibelle() . ' ' . $u->getLibelle());
            }
        }

        // le même fichier, une seconde fois : rien à changer
        [, $a] = $this->poster("$url/analyser", ['reponses' => $reponses], $contenu);
        self::assertSame([], $a['changements']);

        [$statut] = $this->poster("/maquettes/imports/{$r['import']}/annuler");
        self::assertSame(200, $statut);
        $this->em()->clear();
        self::assertSame($avant, $this->photo('Maquette fictive 2027'));
    }

    public function testLesReponsesChangentLeResultat(): void
    {
        $this->connecter('dleroy');
        $m = $this->maquetteVide();
        $contenu = ClasseurUniversite::contenu();
        [, $a] = $this->poster("/maquettes/{$m->getId()}/importer/analyser", [], $contenu);
        $reponses = $this->reponses($a, ['Le CM est compté' => 1, '6 h de TD sans groupe' => 1, 'Son libellé change' => 1]);
        [, $a] = $this->poster("/maquettes/{$m->getId()}/importer/analyser", ['reponses' => $reponses], $contenu);
        [$statut] = $this->poster("/maquettes/{$m->getId()}/importer/appliquer", ['empreinte' => $a['empreinte'], 'reponses' => $reponses], $contenu);
        self::assertSame(200, $statut);
        $this->em()->clear();
        $m = $this->maquette('Maquette fictive 2027');
        $el = fn (string $num) => $m->getElements()->findFirst(static fn ($i, ElementMaquette $x) => $x->getCode() === $num);
        self::assertSame([null, true], [$el('R3.08')->dans($m->getEtapes()[2])->getPartage(), $el('R3.08')->dans($m->getEtapes()[2])->isPartageEcarte()]);
        self::assertSame(0, $el('R4.A.08')->dans($m->getEtapes()[2])->getGroupe('TD'));
        self::assertSame('Développement de sites', $el('R3.01')->getLibelle());
    }

    public function testImporterDansUneMaquetteDejaRemplie(): void
    {
        $this->connecter('dleroy');
        $m = $this->maquetteVide();
        $contenu = ClasseurUniversite::contenu(false);
        $url = "/maquettes/{$m->getId()}/importer";
        [, $a] = $this->poster("$url/analyser", [], $contenu);
        self::assertSame([], $a['questions'], 'un fichier propre n\'appelle aucune question');
        [$statut] = $this->poster("$url/appliquer", ['empreinte' => $a['empreinte']], $contenu);
        self::assertSame(200, $statut);

        // la planif change, puis le même fichier revient
        $this->em()->clear();
        $m = $this->maquette('Maquette fictive 2027');
        $e = $m->getEtapes()[0];
        $r = $e->getElements()->findFirst(static fn ($i, ElementEtape $x) => 'R1.02' === $x->getElement()->getCode());
        $r->setHeures(['CM' => 3, 'TD' => 10]);
        $el = new ElementMaquette($m, 'R1.77', 'Saisi à la main', NatureElement::Ressource);
        $el->ajouterEtape($x = new ElementEtape($el, $e, 1));
        $e->ajouterElement($x);
        $m->ajouterElement($el);
        $this->em()->flush();
        [, $a] = $this->poster("$url/analyser", [], $contenu);
        self::assertCount(2, $a['changements'], json_encode($a['changements'], \JSON_UNESCAPED_UNICODE));
        self::assertSame(['modif', '10', '9'], [$this->changement($a, 'R1.02', 'heures de TD')['sorte'], $this->changement($a, 'R1.02', 'heures de TD')['avant'], $this->changement($a, 'R1.02', 'heures de TD')['apres']]);
        self::assertSame('retrait', $this->changement($a, 'R1.77', 'ligne absente du fichier')['sorte']);
    }

    // ---------- génération ----------

    public function testGenererPuisReimporterDonneLaMemeMaquette(): void
    {
        $this->connecter('dleroy');
        $m = $this->maquetteVide();
        $contenu = ClasseurUniversite::contenu();
        [, $a] = $this->poster("/maquettes/{$m->getId()}/importer/analyser", [], $contenu);
        $reponses = $this->reponses($a);
        [, $a] = $this->poster("/maquettes/{$m->getId()}/importer/analyser", ['reponses' => $reponses], $contenu);
        $this->poster("/maquettes/{$m->getId()}/importer/appliquer", ['empreinte' => $a['empreinte'], 'reponses' => $reponses], $contenu);

        $this->client->request('GET', "/maquettes/{$m->getId()}/generer");
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.mq-carte', 'à remplir');
        [$statut, $xlsx] = $this->poster("/maquettes/{$m->getId()}/generer");
        self::assertSame(200, $statut);
        self::assertStringContainsString('brouillon.xlsx', (string) $this->client->getResponse()->headers->get('Content-Disposition'), 'S4.St n\'a pas d\'heures');
        $c = $this->lire($xlsx);
        self::assertSame(['Accueil', 'Général', 'VET1', 'VET2', 'VET3', 'VET4 FI', 'VET4 FA', 'Récapitulatif', 'Liste CNU', 'tables', 'paramétrage'], array_keys($c->noms()));
        self::assertSame([true, true], [$c->noms()['tables'], $c->noms()['paramétrage']]);
        self::assertStringContainsString('BROUILLON', $c->feuille('Accueil')->texte(1, 'A'));
        $f = $c->feuille('VET3');
        self::assertSame(['Semestre', 'CM', 'Enseign. porté', 'COEF', 'ZZV2A_100', 'BUT 2'], [$f->texte(8, 'B'), $f->texte(9, 'AI'), $f->texte(9, 'AP'), $f->texte(10, 'AS'), $f->texte(2, 'C'), $f->texte(3, 'C')]);
        // R3.01 : CM porté ailleurs, 0 groupe ; « oui » car ses TD et TP sont ici
        $n = 13;
        self::assertSame(['R3.01 Développement web', 5, 0, 1, 'oui', 'CM porté par BUT 2 parcours D', 30], [$f->texte($n, 'H'), $f->valeur($n, 'AI'), $f->valeur($n, 'AL'), $f->valeur($n, 'AM'), $f->texte($n, 'AP'), $f->texte($n, 'AQ'), $f->valeur($n, 'AS')]);
        // totaux : HeTD portées du semestre 3, encadrement compris
        $total = null;
        for ($n = 12; $n <= $f->derniereLigne(); ++$n) {
            if ('HeTD enseignants (portées) :' === $f->texte($n, 'AG')) {
                $total = $f->valeur($n + 1, 'AJ');
            }
        }
        self::assertEquals(3 + 24 * 2 + 27 + 30 + 20 * 2 + 50, $total);
        self::assertEquals($total, $c->feuille('Récapitulatif')->valeur(22, 'H'));

        [, $a] = $this->poster("/maquettes/{$m->getId()}/importer/analyser", [], $xlsx);
        self::assertSame([[], []], [$a['questions'], $a['changements']], json_encode($a, \JSON_UNESCAPED_UNICODE));
    }

    /** BUT 3 : les deux parcours, en initial et en alternance ; le CM est commun en initial, le CM et le TD en alternance. */
    private function classeurDeuxPartages(): string
    {
        $c = $this->lire(ClasseurUniversite::contenu(false));
        $w = new EcritureClasseur();
        foreach ([...array_keys($c->noms()), 'VET5 FI', 'VET5 FA'] as $nom) {
            $f = $c->feuille(str_replace('VET5', 'VET4', $nom));
            $d = str_starts_with($nom, 'VET5');
            $x = $w->ajouter(new FeuilleAEcrire($nom, 'tables' === $nom));
            for ($n = 1; $n <= $f->derniereLigne(); ++$n) {
                foreach ($f->ligne($n) as $col => $v) {
                    $x->ecrire($n, $col, $d && \is_string($v) ? str_replace(['ZZV3A', '.A.05', 'Réalisation'], ['ZZV3D', '.D.07', 'Intégration'], $v) : $v);
                }
            }
            if (str_starts_with($nom, 'VET4') || $d) {
                $x->ecrire(15, 'N', str_ends_with($nom, 'FA') ? 'ZZFAK' : 'ZZFIK');
            }
            if ($d) { // les zéros, et l'étape citée avec son onglet
                $fa = str_ends_with($nom, 'FA');
                $x->ecrire(15, 'AL', 0)->ecrire(15, 'AM', $fa ? 0 : 1)->ecrire(15, 'AQ', ($fa ? 'CM/TD' : 'CM') . ' porté par BUT3 - Réalisation fictive - ' . str_replace('VET5', 'VET 4', $nom));
            }
        }

        return $w->contenu();
    }

    public function testLInitialEtLAlternanceOntChacunLeurPartage(): void
    {
        $this->connecter('dleroy');
        $m = $this->maquetteVide();
        $avant = $this->photo('Maquette fictive 2027');
        $contenu = $this->classeurDeuxPartages();
        $url = "/maquettes/{$m->getId()}/importer";
        [, $a] = $this->poster("$url/analyser", [], $contenu);
        $reponses = $this->reponses($a);
        [, $a] = $this->poster("$url/analyser", ['reponses' => $reponses], $contenu);
        [$statut, $r] = $this->poster("$url/appliquer", ['empreinte' => $a['empreinte'], 'reponses' => $reponses], $contenu);
        self::assertSame(200, $statut, json_encode($r));

        $this->em()->clear();
        $m = $this->maquette('Maquette fictive 2027');
        $el = $m->getElements()->findFirst(static fn ($i, ElementMaquette $x) => 'R5.A.10 = R5.D.05' === $x->getCode());
        $etape = static fn (string $nom) => $m->getEtapes()->findFirst(static fn ($i, Etape $e) => $e->getLibelle() === $nom);
        self::assertCount(2, $el->getPartages());
        foreach (['initial' => [['CM'], 'ZZFIK'], 'alternance' => [['CM', 'TD'], 'ZZFAK']] as $modalite => [$types, $code]) {
            [$porteuse, $suit] = [$etape("BUT 3 parcours A $modalite"), $el->dans($etape("BUT 3 parcours D $modalite"))];
            $p = $suit->getPartage();
            self::assertSame([$porteuse, $types, $code, $p], [$p->getEtapePorteuse(), $p->getTypesCommuns(), $p->getCodeCommun(), $el->dans($porteuse)->getPartage()], $modalite);
            self::assertSame([8.0, 9.0, 15.0], [$suit->getHeure('CM'), $suit->getHeure('TD'), $suit->getHeure('TP')]);
            self::assertSame([], array_intersect($types, array_keys($suit->getHeures())), 'les heures communes ne sont écrites que chez l\'étape qui porte');
            self::assertNull($suit->getCommentaire());
        }

        // le même fichier, puis le fichier généré : rien à changer
        [, $a] = $this->poster("$url/analyser", ['reponses' => $reponses], $contenu);
        self::assertSame([], $a['changements']);
        [, $xlsx] = $this->poster("/maquettes/{$m->getId()}/generer");
        $c = $this->lire($xlsx);
        self::assertSame([[0, 1, 'CM porté par BUT 3 parcours A initial', 'ZZFIK'], [0, 0, 'CM/TD porté par BUT 3 parcours A alternance', 'ZZFAK']], array_map(static fn ($o) => [$c->feuille($o)->valeur(14, 'AL'), $c->feuille($o)->valeur(14, 'AM'), $c->feuille($o)->texte(14, 'AQ'), $c->feuille($o)->texte(14, 'N')], ['VET5 FI', 'VET5 FA']));
        [, $a] = $this->poster("$url/analyser", [], $xlsx);
        self::assertSame([[], []], [$a['questions'], $a['changements']], json_encode($a, \JSON_UNESCAPED_UNICODE));

        // fichier d'une étape : chacune ne reprend pas ce que son partage porte ailleurs, et le partage ne bouge pas
        $e = $etape('BUT 3 parcours D alternance');
        $fichier = $this->avec($this->exporter($e), ['Heures|R5.A.10 = R5.D.05|heures.TD' => 77, 'Heures|R5.A.10 = R5.D.05|heures.TP' => 16]);
        [, $a] = $this->poster("/etapes/{$e->getId()}/importer/analyser", [], $fichier);
        self::assertSame(['ignore', 'heures portées par BUT 3 parcours A alternance'], [$this->changement($a, 'R5.A.10', 'heures de TD')['sorte'], $this->changement($a, 'R5.A.10', 'heures de TD')['pourquoi']]);
        [$statut] = $this->poster("/etapes/{$e->getId()}/importer/appliquer", ['empreinte' => $a['empreinte']], $fichier);
        self::assertSame(200, $statut);
        $this->em()->clear();
        $x = $this->em()->getRepository(ElementMaquette::class)->findOneBy(['code' => 'R5.A.10 = R5.D.05', 'maquette' => $m->getId()]);
        self::assertCount(2, $x->getPartages());
        self::assertSame([9.0, 16.0], [$x->dans($this->etape('BUT 3 parcours D alternance', 'Maquette fictive 2027'))->getHeure('TD'), $x->dans($this->etape('BUT 3 parcours D alternance', 'Maquette fictive 2027'))->getHeure('TP')]);

        // tout annuler, le dernier import d'abord
        foreach ($this->em()->getRepository(ImportMaquette::class)->findBy([], ['id' => 'DESC']) as $i) {
            self::assertSame(200, $this->poster("/maquettes/imports/{$i->getId()}/annuler")[0]);
        }
        $this->em()->clear();
        self::assertSame($avant, $this->photo('Maquette fictive 2027'));
        self::assertSame([], $this->photo('Maquette fictive 2027')['partage']);
    }

    /** Le fichier change les types communs, puis cesse le partage : l'étape garde les heures qu'elle lisait ; l'annulation remet le partage. */
    public function testChangerUnPartageParLeFichierPuisAnnuler(): void
    {
        $this->connecter('dleroy');
        $m = $this->maquetteVide();
        $contenu = $this->classeurDeuxPartages();
        $url = "/maquettes/{$m->getId()}/importer";
        $importer = function (string $contenu) use ($url): array {
            [, $a] = $this->poster("$url/analyser", [], $contenu);
            $reponses = $this->reponses($a, ['Le CM est compté' => 1]);
            [, $a] = $this->poster("$url/analyser", ['reponses' => $reponses], $contenu);
            [$statut, $r] = $this->poster("$url/appliquer", ['empreinte' => $a['empreinte'], 'reponses' => $reponses], $contenu);
            self::assertSame(200, $statut, json_encode($r));
            $this->em()->clear();

            return $r;
        };
        $importer($contenu);
        $avant = $this->photo('Maquette fictive 2027');
        $r = $importer($this->modifier($contenu, static function (string $onglet, array $l): array {
            if ('VET5 FA' === $onglet) {
                $l[15] = ['AL' => 1, 'AM' => 1, 'AQ' => ''] + $l[15];
            }

            return $l;
        }));
        $x = $this->em()->getRepository(ElementMaquette::class)->findOneBy(['code' => 'R5.A.10 = R5.D.05', 'maquette' => $m->getId()]);
        $suit = $x->dans($this->etape('BUT 3 parcours D alternance', 'Maquette fictive 2027'));
        self::assertFalse($suit->isPartage());
        self::assertSame([8.0, 9.0, 15.0, 'ZZFAK'], [$suit->getHeure('CM'), $suit->getHeure('TD'), $suit->getHeure('TP'), $suit->getPartage()->getCodeCommun()]);
        self::assertTrue($x->dans($this->etape('BUT 3 parcours D initial', 'Maquette fictive 2027'))->isPartage(), 'l\'initial garde le sien');
        self::assertSame(200, $this->poster("/maquettes/imports/{$r['import']}/annuler")[0]);
        $this->em()->clear();
        self::assertEquals($avant, $this->photo('Maquette fictive 2027'));
    }

    // ---------- droits ----------

    public function testDroits(): void
    {
        $e = $this->etape('BUT 2 parcours A initial');
        $m = $e->getMaquette();
        $this->connecter('dleroy');
        $contenu = $this->exporter($e);
        // en lecture : exporter, pas réimporter ni générer
        $this->connecter('adurand');
        $this->client->request('GET', "/etapes/{$e->getId()}/exporter");
        self::assertSelectorTextContains('.pm-bandeau', 'Lecture seule');
        self::assertSame(200, $this->poster("/etapes/{$e->getId()}/exporter")[0]);
        foreach (["/etapes/{$e->getId()}/importer/analyser", "/etapes/{$e->getId()}/importer/appliquer", "/maquettes/{$m->getId()}/importer/analyser", "/maquettes/{$m->getId()}/generer"] as $url) {
            self::assertSame(403, $this->poster($url, [], $contenu)[0], $url);
        }
        // un droit sur un pôle seulement : ni lecture ni écriture
        $this->connecter('fgarnier');
        foreach (["/etapes/{$e->getId()}/exporter", "/etapes/{$e->getId()}/importer", "/maquettes/{$m->getId()}/importer", "/maquettes/{$m->getId()}/generer"] as $url) {
            $this->client->request('GET', $url);
            self::assertResponseStatusCodeSame(403, $url);
        }
        foreach (["/etapes/{$e->getId()}/exporter", "/etapes/{$e->getId()}/importer/analyser", "/etapes/{$e->getId()}/importer/appliquer", "/maquettes/{$m->getId()}/importer/analyser", "/maquettes/{$m->getId()}/importer/appliquer", "/maquettes/{$m->getId()}/generer"] as $url) {
            [$statut] = $this->poster($url, [], $contenu);
            self::assertSame(403, $statut, $url);
        }
        // année close : tout est refusé en écriture
        $this->connecter('dleroy');
        $this->em()->getRepository(Annee::class)->findOneBy(['parDefaut' => true])->setEtat(EtatAnnee::Close);
        $this->em()->flush();
        $this->client->request('GET', "/etapes/{$e->getId()}/importer");
        self::assertSelectorTextContains('.pm-bandeau', 'est close');
        [$statut] = $this->poster("/etapes/{$e->getId()}/importer/analyser", [], $contenu);
        self::assertSame(403, $statut);
    }
}
