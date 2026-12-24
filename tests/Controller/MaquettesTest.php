<?php

namespace App\Tests\Controller;

use App\Entity\Annee;
use App\Entity\ChoixMaquette;
use App\Entity\ElementEtape;
use App\Entity\ElementMaquette;
use App\Entity\Etape;
use App\Entity\Formation;
use App\Entity\Maquette;
use App\Entity\Modification;
use App\Entity\ModuleElement;
use App\Service\EtatMaquette;
use App\Service\HeuresMaquette;
use App\Tests\AvecDonneesDeDemo;

/** Maquettes (UC-33, UC-20) : droits, cases et conflits, numéros, partage entre étapes, retraits, contrôles. */
class MaquettesTest extends AvecDonneesDeDemo
{
    private const FI_A = 'BUT 2 parcours A initial';
    private const FI_D = 'BUT 2 parcours D initial';
    private const FA_A = 'BUT 2 parcours A alternance';
    private const FA_D = 'BUT 2 parcours D alternance';

    private function maquette(string $nom = 'BUT Informatique 2022'): Maquette
    {
        return $this->em()->getRepository(Maquette::class)->findOneBy(['nom' => $nom]);
    }

    private function etape(string $libelle): Etape
    {
        return $this->em()->getRepository(Etape::class)->findOneBy(['libelle' => $libelle, 'maquette' => $this->maquette()]);
    }

    private function element(string $code): ElementMaquette
    {
        return $this->em()->getRepository(ElementMaquette::class)->findOneBy(['code' => $code, 'maquette' => $this->maquette()]);
    }

    private function ligne(string $code, string $etape): ElementEtape
    {
        $this->em()->clear();

        return $this->element($code)->dans($this->etape($etape)) ?? self::fail("$code absent de $etape");
    }

    /** Plus aucun module de l'année rattaché à cet élément. */
    private function detacher(string $code): void
    {
        $this->em()->createQuery('DELETE FROM App\Entity\ModuleElement m WHERE m.element = :e')->execute(['e' => $this->element($code)]);
    }

    private function cle(string $code, string $etape): string
    {
        return 'ele-' . $this->ligne($code, $etape)->getId();
    }

    private function champ(string $cle, string $champ, string $avant, string $valeur, array $plus = []): array
    {
        return $this->json("/maquettes/{$this->maquette()->getId()}/champ", ['cle' => $cle, 'champ' => $champ, 'avant' => $avant, 'valeur' => $valeur] + $plus);
    }

    private function agir(string $action, array $corps = []): array
    {
        return $this->json("/maquettes/{$this->maquette()->getId()}/action", ['action' => $action] + $corps);
    }

    private function etatEtape(array $etat, string $nom): array
    {
        return array_column($etat['etapes'], null, 'nom')[$nom];
    }

    private function partager(string $code, string $depuis, array $avec, array $types, string $porte): array
    {
        $x = $this->ligne($code, $depuis);
        $empreinte = static::getContainer()->get(EtatMaquette::class)->empreinte($x->getElement());

        return $this->agir('partager', ['cle' => 'ele-' . $x->getId(), 'avec' => array_map(fn ($e) => $this->etape($e)->getId(), $avec), 'types' => $types, 'porte' => $this->etape($porte)->getId(), 'code' => '', 'empreinte' => $empreinte]);
    }

    // ---------- droits ----------

    public function testLectureEtEcriture(): void
    {
        $id = $this->maquette()->getId();
        $this->connecter('adurand'); // lecture sur le département
        $this->client->request('GET', '/maquettes');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('#mp a[aria-current="page"]', 'Maquettes');
        $this->client->request('GET', "/maquettes/$id");
        self::assertResponseIsSuccessful();
        self::assertSame(200, $this->json("/maquettes/$id/etat", [])[0]);
        $etp = 'etp-' . $this->etape('BUT 1')->getId();
        self::assertSame(403, $this->champ($etp, 'prevision', '84', '90')[0]);
        self::assertSame(403, $this->agir('ue', ['cle' => $etp, 'semestre' => 1])[0]);
        self::assertSame(403, $this->json('/maquettes/creer', ['formation' => (string) $this->maquette()->getFormation()->getId(), 'nom' => 'x', 'version' => '9', 'premiereAnnee' => '2026-2027'])[0]);
        self::assertSame(403, $this->json("/maquettes/$id/supprimer", [])[0]);
        self::assertSame(403, $this->json("/maquettes/$id/caracteristique", ['champ' => 'nom', 'avant' => 'BUT Informatique 2022', 'valeur' => 'x'])[0]);
        $this->connecter('fgarnier'); // un pôle du BUT : voit sa maquette, pas celle de la LP
        $this->client->request('GET', "/maquettes/$id");
        self::assertResponseIsSuccessful();
        $lp = $this->maquette('LP Développement web 2024')->getId();
        $this->client->request('GET', "/maquettes/$lp");
        self::assertResponseStatusCodeSame(403);
        self::assertSame(403, $this->json("/maquettes/$lp/etat", [])[0]);
        $this->connecter('dleroy');
        self::assertSame(403, $this->json("/maquettes/$id/champ", ['cle' => $etp, 'champ' => 'prevision', 'avant' => '84', 'valeur' => '90'], 'faux')[0], 'sans jeton');
        self::assertSame(404, $this->json("/maquettes/$lp/champ", ['cle' => $etp, 'champ' => 'prevision', 'avant' => '84', 'valeur' => '90'])[0], 'une étape d\'une autre maquette');
        self::assertSame(400, $this->champ($etp, 'id', '', '3')[0]);
    }

    public function testAnneeClose(): void
    {
        $this->em()->createQuery("UPDATE App\Entity\Annee a SET a.etat = 'close' WHERE a.parDefaut = true")->execute();
        $this->connecter('ilambert');
        self::assertSame(403, $this->champ('etp-' . $this->etape('BUT 1')->getId(), 'prevision', '84', '90')[0]);
        $this->client->request('GET', "/maquettes/{$this->maquette()->getId()}");
        self::assertResponseIsSuccessful();
    }

    // ---------- cases ----------

    public function testUneCaseLeJournalEtLeConflit(): void
    {
        $cle = $this->cle('R3.04', self::FI_A);
        $this->connecter('dleroy');
        [$statut, $r] = $this->champ($cle, 'heures.TP', '20', '22,5');
        self::assertSame(200, $statut);
        self::assertEquals(22.5, array_column($this->etatEtape($r['etat'], self::FI_A)['semestres'][0]['modules'], null, 'num')['R3.04']['types']['TP']['h']);
        $j = $this->em()->getRepository(Modification::class)->findOneBy(['objet' => $cle]);
        self::assertSame(['heures.TP', '20', '22.5', 'dleroy'], [$j->getChamp(), $j->getAvant(), $j->getApres(), $j->getAuteur()->getLoginCas()]);
        $this->connecter('ilambert'); // son écran montre encore 20
        [$statut, $r] = $this->champ($cle, 'heures.TP', '20', '30');
        self::assertSame([409, '22.5'], [$statut, $r['actuel']]);
        self::assertStringContainsString('par Damien Leroy', $r['erreur']);
        self::assertSame(200, $this->champ($cle, 'heures.TP', '22,5', '30')[0]);
        self::assertSame(200, $this->champ($cle, 'heures.TP', '20', '30')[0], 'la même valeur : pas de conflit');
        self::assertSame(200, $this->champ($cle, 'heures.TD', '', '4')[0], 'une autre case de la même ligne');
        self::assertEquals(['CM' => 6, 'TP' => 30, 'TD' => 4], $this->ligne('R3.04', self::FI_A)->getHeures());
    }

    public function testValeursRefusees(): void
    {
        $this->connecter('dleroy');
        $cle = $this->cle('R3.04', self::FI_A);
        $etp = 'etp-' . $this->etape(self::FI_A)->getId();
        foreach ([[$cle, 'heures.TP', '20', 'dix'], [$cle, 'heures.TP', '20', '-1'], [$cle, 'heures.TP', '20', '1000'], [$cle, 'groupes.TD', '', '1,5'], [$cle, 'sectionCnu', '27', '99'], [$cle, 'nature', 'Ressource', 'Cours'],
            [$cle, 'commentaire', '', str_repeat('x', 256)], [$cle, 'codeApogee', 'R304', str_repeat('x', 21)], [$etp, 'groupes.TD', '2', '0'], [$etp, 'groupes.TD', '2', '']] as [$k, $c, $avant, $v]) {
            self::assertSame(422, $this->champ($k, $c, $avant, $v)[0], "$c : « $v »");
        }
        self::assertSame(422, $this->champ($this->cle('R3.04', self::FI_D), 'heures.CM', '6', '8')[0], 'porté par l\'autre étape');
        self::assertSame(400, $this->champ($cle, 'heures.suivi', '', '8')[0]);
    }

    public function testCoefficientsEtControles(): void
    {
        $this->connecter('dleroy');
        $x = $this->ligne('R3.01', self::FI_A);
        $c = $x->getCoefficients()->first();
        $cle = 'ele-' . $x->getId();
        $champ = 'coef.' . $c->getUe()->getId();
        [, $r] = $this->champ($cle, $champ, (string) $c->getValeur(), '');
        $k = array_values(array_filter($this->etatEtape($r['etat'], self::FI_A)['controles'], static fn ($x) => 'coef' === $x['pas'] && 3 === $x['semestre']));
        self::assertSame('bloquant', $k[0]['niveau']);
        self::assertStringContainsString('pas 100', $k[0]['texte']);
        self::assertSame(1, $this->ligne('R3.01', self::FI_A)->getCoefficients()->count(), 'case vide : pas de ligne');
        [, $r] = $this->champ($cle, $champ, '', (string) $c->getValeur());
        self::assertSame([], array_filter($this->etatEtape($r['etat'], self::FI_A)['controles'], static fn ($x) => 'coef' === $x['pas'] && 3 === $x['semestre']));
        // sans groupe, les heures compteraient pour 0
        [, $r] = $this->champ($cle, 'groupes.TD', '', '0');
        self::assertContains('R3.01 : 18 h de TD sans groupe, comptées pour 0', array_column($this->etatEtape($r['etat'], self::FI_A)['controles'], 'texte'));
        self::assertNotEmpty(static::getContainer()->get(EtatMaquette::class)->controles($this->maquette()));
    }

    public function testRafraichissementSansRienDeNeuf(): void
    {
        $this->connecter('dleroy');
        $url = "/maquettes/{$this->maquette()->getId()}/etat";
        [, $r] = $this->json($url, []);
        $connues = array_column($r['etat']['etapes'], 'v', 'id');
        self::assertArrayNotHasKey('etat', $this->json($url, ['v' => $r['etat']['v'], 'connues' => $connues])[1]);
        $this->champ('etp-' . $this->etape('BUT 1')->getId(), 'prevision', '84', '90');
        [, $r] = $this->json($url, ['v' => $r['etat']['v'], 'connues' => $connues]);
        self::assertSame(['BUT 1'], array_column($r['etat']['etapes'], 'nom'), 'seule l\'étape modifiée revient en entier');
    }

    // ---------- numéro ----------

    public function testRenumeroter(): void
    {
        $this->connecter('dleroy');
        $cle = $this->cle('R3.12', self::FI_A); // suivi aussi par l'alternance
        [$statut, $r] = $this->champ($cle, 'numero', 'R3.12', 'R3.13', ['portee' => 'ici']);
        self::assertSame(422, $statut);
        self::assertStringContainsString('a des modules rattachés', $r['erreur']);
        $this->detacher('R3.12');
        [$statut, $r] = $this->champ($cle, 'numero', 'R3.12', 'R3.13');
        self::assertSame([422, 'portee'], [$statut, $r['choix']]);
        self::assertStringContainsString(self::FA_A, $r['erreur']);
        self::assertSame(200, $this->champ($cle, 'numero', 'R3.12', 'R3.13', ['portee' => 'partout'])[0]);
        self::assertSame($this->ligne('R3.13', self::FI_A)->getElement()->getId(), $this->ligne('R3.13', self::FA_A)->getElement()->getId());
        // ici seulement : le module se dédouble, chaque étape garde ses heures
        self::assertSame(200, $this->champ($cle, 'numero', 'R3.13', 'R3.14', ['portee' => 'ici'])[0]);
        self::assertSame(["ele-{$this->ligne('R3.14', self::FI_A)->getId()}", 16.0, 'Cybersécurité'], [$cle, $this->ligne('R3.14', self::FI_A)->getHeure('TD'), $this->ligne('R3.14', self::FI_A)->getElement()->getLibelle()]);
        self::assertNull($this->element('R3.13')->dans($this->etape(self::FI_A)));
        // puis il rejoint de nouveau le module de ce numéro : un seul par maquette, majuscules ignorées
        [$statut, $r] = $this->champ($cle, 'numero', 'R3.14', 'r3.13');
        self::assertSame(200, $statut);
        self::assertStringContainsString('R3.13 est le module déjà suivi', $r['message']);
        self::assertSame(2, $this->ligne('R3.13', self::FI_A)->getElement()->getEtapes()->count());
        self::assertNull($this->em()->getRepository(ElementMaquette::class)->findOneBy(['code' => 'R3.14']));
        // déjà dans l'étape : refus
        self::assertSame(422, $this->champ($cle, 'numero', 'R3.13', 'R3.01')[0]);
        self::assertSame(422, $this->champ($cle, 'numero', 'R3.13', '')[0]);
        self::assertSame(409, $this->champ($cle, 'numero', 'R3.12', 'R3.20')[0]);
    }

    public function testRenumeroterUnModulePartage(): void
    {
        $this->connecter('dleroy');
        $cle = $this->cle('R3.04', self::FI_D);
        $this->detacher('R3.04');
        self::assertSame(200, $this->champ($cle, 'numero', 'R3.04', 'R3.40', ['portee' => 'ici'])[0]);
        // les deux étapes qui le partagent changent ensemble, avec leur partage ; l'alternance garde l'ancien numéro
        $x = $this->ligne('R3.40', self::FI_D);
        self::assertSame([self::FI_A, 6.0], [$x->portePar('CM')?->getEtape()->getLibelle(), $x->getHeure('CM')]);
        self::assertNotNull($this->ligne('R3.04', self::FA_A));
        self::assertCount(0, $this->element('R3.04')->getPartages());
    }

    public function testUnNouveauModuleRejointCeluiDeMemeNumero(): void
    {
        $this->connecter('dleroy');
        [, $r] = $this->agir('module', ['cle' => 'etp-' . $this->etape(self::FI_D)->getId(), 'semestre' => 3]);
        [$cle] = explode(':', $r['focus']);
        $total = $this->em()->getRepository(ElementMaquette::class)->count([]);
        [$statut, $r] = $this->champ($cle, 'numero', '', 'R3.12');
        self::assertSame(200, $statut);
        self::assertSame($total - 1, $this->em()->getRepository(ElementMaquette::class)->count([]), 'le module vide a disparu');
        self::assertSame($cle, $this->cle('R3.12', self::FI_D));
        self::assertContains('R3.12 : commun aux parcours d\'après son numéro ; le partager ou le garder séparé', array_column($this->etatEtape($r['etat'], self::FI_D)['controles'], 'texte'));
    }

    // ---------- partage ----------

    public function testLePorteurChangeLesHeuresSuivent(): void
    {
        $this->connecter('dleroy');
        $this->champ($this->cle('R3.01', self::FI_D), 'heures.TD', '18', '10');
        [$statut, $r] = $this->partager('R3.01', self::FI_D, [self::FI_A], ['CM', 'TD'], self::FI_D);
        self::assertSame(200, $statut);
        self::assertStringContainsString('TD de ' . self::FI_A . ', 18 h → 10 h', $r['message']);
        $a = $this->ligne('R3.01', self::FI_A);
        self::assertSame([9.0, 10.0, 24.0], array_map($a->getHeure(...), ['CM', 'TD', 'TP']));
        self::assertSame(['TP' => 24.0], array_map('floatval', $a->getHeures()), 'les heures communes sont chez celle qui porte');
        $d = $this->ligne('R3.01', self::FI_D);
        self::assertEquals(['CM' => 9, 'TD' => 10, 'TP' => 24], $d->getHeures());
        // le total de l'étape qui ne porte plus : seulement ses TP
        self::assertSame(24.0 * 4, static::getContainer()->get(EtatMaquette::class)->hetd($this->ligne('R3.01', self::FI_A)));
        // moins de types communs : l'étape garde les heures qu'elle lisait
        $this->partager('R3.01', self::FI_D, [self::FI_A], ['CM'], self::FI_D);
        self::assertSame(10.0, (float) $this->ligne('R3.01', self::FI_A)->getHeures()['TD']);
        // l'alternance s'ajoute au partage, puis le quitte avec les heures communes
        self::assertSame(200, $this->partager('R3.01', self::FA_A, [self::FI_A, self::FI_D], ['CM'], self::FI_D)[0]);
        self::assertSame(self::FI_D, $this->ligne('R3.01', self::FA_A)->portePar('CM')->getEtape()->getLibelle());
        $this->champ($this->cle('R3.01', self::FI_D), 'heures.CM', '9', '12');
        $this->partager('R3.01', self::FI_D, [self::FI_A], ['CM'], self::FI_D);
        self::assertEquals(12, $this->ligne('R3.01', self::FA_A)->getHeures()['CM']);
    }

    public function testPartageRefuseEtConflit(): void
    {
        $this->connecter('dleroy');
        self::assertSame(422, $this->partager('R3.01', self::FI_D, [self::FI_A], [], self::FI_A)[0]);
        self::assertSame(422, $this->partager('R3.01', self::FI_D, [], ['CM'], self::FI_D)[0]);
        self::assertSame(422, $this->partager('R3.01', self::FI_D, [self::FI_A], ['CM'], self::FA_D)[0], 'celle qui porte doit suivre');
        self::assertSame(409, $this->partager('R3.01', self::FI_D, ['BUT 1'], ['CM'], self::FI_D)[0]);
        [$statut, $r] = $this->agir('separer', ['cle' => $this->cle('R3.01', self::FI_A), 'empreinte' => 'ancienne']);
        self::assertSame(409, $statut);
        self::assertStringContainsString('porté par ' . self::FI_A, $r['actuel']);
        $em = static::getContainer()->get(EtatMaquette::class)->empreinte($this->element('R3.01'));
        self::assertSame(200, $this->agir('separer', ['cle' => $this->cle('R3.01', self::FI_A), 'empreinte' => $em])[0]);
        $d = $this->ligne('R3.01', self::FI_D);
        self::assertSame([false, 9.0, null, 'R301'], [$d->isPartage(), $d->getHeure('CM'), $d->portePar('CM'), $d->getElement()->getPartages()->first() ? $d->getElement()->getPartages()->first()->getCodeCommun() : 'R301']);
    }

    public function testPartagerDApresLesNumeros(): void
    {
        $this->connecter('dleroy');
        $porte = $this->etape(self::FI_D)->getId();
        // R3.07 n'est partagé nulle part ; R3.01 l'est déjà en initial
        [$statut] = $this->agir('partager_numeros', ['cles' => [$this->cle('R3.07', self::FI_A)], 'types' => ['TD'], 'porte' => (string) $porte]);
        self::assertSame(200, $statut);
        self::assertSame(self::FI_D, $this->ligne('R3.07', self::FI_A)->portePar('TD')->getEtape()->getLibelle());
        self::assertFalse($this->ligne('R3.07', self::FA_A)->isPartage(), 'l\'autre modalité n\'est pas concernée');
        // l'alternance peut avoir le sien, ou rester séparée sans toucher à l'initial
        $em = static::getContainer()->get(EtatMaquette::class)->empreinte($this->element('R3.01'));
        [, $r] = $this->agir('garder_separe', ['cle' => $this->cle('R3.01', self::FA_A), 'empreinte' => $em]);
        foreach ([self::FA_A, self::FA_D] as $e) {
            self::assertSame([], array_filter($this->etatEtape($r['etat'], $e)['controles'], static fn ($x) => str_starts_with($x['texte'], 'R3.01 : commun')));
        }
        self::assertTrue($this->ligne('R3.01', self::FI_A)->isPartage());
        self::assertSame(409, $this->agir('partager_numeros', ['cles' => [$this->cle('R3.01', self::FA_A)], 'types' => ['CM'], 'porte' => (string) $this->etape(self::FA_A)->getId()])[0], 'gardé séparé');
    }

    /** R3.01 : 9 h de CM, 18 de TD, 24 de TP ; initial A (2 groupes de TD, 4 de TP) et D (1, 2), alternance A et D (1, 2). */
    public function testDeuxPartagesPourUnMemeNumero(): void
    {
        $this->connecter('dleroy');
        [$statut] = $this->agir('partager_numeros', ['cles' => [$this->cle('R3.01', self::FA_D)], 'types' => ['CM', 'TD'], 'porte' => (string) $this->etape(self::FA_A)->getId()]);
        self::assertSame(200, $statut);
        self::assertSame([self::FI_A, self::FA_A], $this->element('R3.01')->getPartages()->map(static fn ($p) => $p->getEtapePorteuse()->getLibelle())->getValues());
        $service = static::getContainer()->get(EtatMaquette::class);
        $hetd = fn (string $code = 'R3.01') => array_map(fn (string $e) => $service->hetd($this->ligne($code, $e)), [self::FI_A, self::FI_D, self::FA_A, self::FA_D]);
        self::assertSame([13.5 + 36 + 96, 18.0 + 48, 13.5 + 18 + 48, 48.0], $hetd(), 'chaque étape selon son partage');
        // les heures communes de l'un ne changent pas l'autre
        $this->champ($this->cle('R3.01', self::FA_A), 'heures.CM', '9', '6');
        self::assertSame([9.0, 9.0, 6.0, 6.0], array_map(fn (string $e) => $this->ligne('R3.01', $e)->getHeure('CM'), [self::FI_A, self::FI_D, self::FA_A, self::FA_D]));
        self::assertSame(422, $this->champ($this->cle('R3.01', self::FA_D), 'heures.TD', '18', '5')[0]);
        // une étape n'est que dans un partage : celle qui porte ne passe pas dans un autre, celle qui suit y passe
        self::assertSame(422, $this->partager('R3.01', self::FI_D, [self::FI_A, self::FA_A], ['CM'], self::FI_A)[0]);
        self::assertSame(200, $this->partager('R3.01', self::FI_A, [self::FI_D, self::FA_D], ['CM'], self::FI_A)[0]);
        $d = $this->ligne('R3.01', self::FA_D);
        self::assertSame([9.0, 18.0, self::FI_A], [$d->getHeure('CM'), (float) $d->getHeures()['TD'], $d->portePar('CM')->getEtape()->getLibelle()]);
        self::assertCount(1, $this->element('R3.01')->getPartages(), 'celui de l\'alternance n\'avait plus qu\'une étape');
        self::assertFalse($this->ligne('R3.01', self::FA_A)->isPartage());
        // ne plus partager l'un laisse l'autre
        $this->agir('partager_numeros', ['cles' => [$this->cle('R3.10', self::FA_A)], 'types' => ['TD'], 'porte' => (string) $this->etape(self::FA_D)->getId()]);
        $this->em()->clear();
        self::assertSame(200, $this->agir('separer', ['cle' => $this->cle('R3.10', self::FI_D), 'empreinte' => $service->empreinte($this->element('R3.10'))])[0]);
        self::assertSame([false, false, true, true], array_map(fn (string $e) => $this->ligne('R3.10', $e)->isPartage(), [self::FI_A, self::FI_D, self::FA_A, self::FA_D]));
    }

    public function testCopierUneMaquetteQuiADeuxPartages(): void
    {
        $this->connecter('dleroy');
        $this->agir('partager_numeros', ['cles' => [$this->cle('R3.01', self::FA_A)], 'types' => ['CM', 'TD'], 'porte' => (string) $this->etape(self::FA_D)->getId()]);
        $m = $this->maquette();
        self::assertSame(200, $this->json('/maquettes/creer', ['formation' => (string) $m->getFormation()->getId(), 'nom' => 'Copie', 'version' => '7', 'premiereAnnee' => '2028-2029', 'copie' => (string) $m->getId()])[0]);
        $this->em()->clear();
        $service = static::getContainer()->get(EtatMaquette::class);
        [$a, $b] = array_map(static fn (Maquette $x) => $x->getElements()->findFirst(static fn ($i, $y) => 'R3.01' === $y->getCode()), [$this->maquette(), $this->maquette('Copie')]);
        $lire = static fn (ElementMaquette $el) => [
            $el->getPartages()->map(static fn ($p) => [$p->getTypesCommuns(), $p->getEtapePorteuse()->getLibelle(), $p->getCodeCommun()])->getValues(),
            $el->getEtapes()->map(static fn (ElementEtape $x) => [$x->getEtape()->getLibelle(), $service->hetd($x), $x->portePar('CM')?->getEtape()->getLibelle()])->getValues(), $el->getCodesApogee()];
        self::assertCount(2, $b->getPartages());
        self::assertSame($lire($a), $lire($b));
        self::assertSame($b->getMaquette(), $b->getPartages()->last()->getEtapePorteuse()->getMaquette());
        self::assertSame(200, $this->json("/maquettes/{$b->getMaquette()->getId()}/supprimer", [])[0]);
        $this->em()->clear();
        self::assertCount(2, $this->element('R3.01')->getPartages());
    }

    // ---------- retraits ----------

    public function testRetraitsRefuses(): void
    {
        $this->connecter('dleroy');
        [$statut, $r] = $this->agir('retirer', ['cle' => $this->cle('R3.01', self::FI_A), 'confirme' => true]);
        self::assertSame(422, $statut);
        self::assertStringContainsString('Dév web (S3 A FI', $r['erreur']);
        [$statut, $r] = $this->agir('retirer', ['cle' => 'etp-' . $this->etape(self::FI_A)->getId(), 'confirme' => true]);
        self::assertSame(422, $statut);
        self::assertStringContainsString('suivie par : S3 A FI (2026-2027)', $r['erreur']);
        // porte des heures communes
        $this->detacher('R3.10');
        [$statut, $r] = $this->agir('retirer', ['cle' => $this->cle('R3.10', self::FI_A), 'confirme' => true]);
        self::assertSame(422, $statut);
        self::assertStringContainsString('changez d\'abord l\'étape qui porte', $r['erreur']);
    }

    public function testRetirerPuisAnnuler(): void
    {
        $this->connecter('dleroy');
        $this->detacher('R3.10');
        $x = $this->ligne('R3.10', self::FI_D);
        $coefs = $x->getCoefficients()->count();
        $cle = 'ele-' . $x->getId();
        self::assertSame('Heures et coefficients perdus.', $this->agir('retirer', ['cle' => $cle])[1]['confirmer']);
        self::assertNotNull($this->ligne('R3.10', self::FI_D), 'rien ne change avant la confirmation');
        self::assertTrue($this->agir('retirer', ['cle' => $cle, 'confirme' => true])[1]['defaire']);
        $this->em()->clear();
        self::assertNull($this->element('R3.10')->dans($this->etape(self::FI_D)));
        self::assertCount(0, $this->element('R3.10')->getPartages(), 'plus qu\'une étape : plus de partage');
        self::assertSame(404, $this->champ($cle, 'heures.TD', '15', '16')[0]);
        self::assertSame(200, $this->agir('defaire')[0]);
        $x = $this->ligne('R3.10', self::FI_D);
        self::assertSame([$coefs, 6.0, self::FI_A], [$x->getCoefficients()->count(), $x->getHeure('CM'), $x->portePar('CM')?->getEtape()->getLibelle()]);
        self::assertSame(409, $this->agir('defaire')[0], 'une seule fois');
    }

    public function testAjouterCopierEtRetirerUneEtape(): void
    {
        $this->connecter('dleroy');
        $v = ['nom' => 'BUT 2', 'semestres' => [3, 4], 'parcours' => 'D', 'modalite' => 'commune', 'code' => 'MXNEUF', 'voies' => ['etudiant'], 'effectif' => '12'];
        self::assertSame(422, $this->agir('etape', ['parcours' => 'Z'] + $v)[0], 'parcours non déclaré');
        self::assertSame(422, $this->agir('etape', ['voies' => []] + $v)[0]);
        self::assertSame(422, $this->agir('etape', ['modalite' => 'initial'] + $v)[0], 'existe déjà');
        self::assertSame(422, $this->agir('etape', ['code' => 'mxv2d', 'modalite' => 'initial', 'nom' => 'Autre'] + $v)[0], 'code pris avec cette modalité');
        [$statut, $r] = $this->agir('etape', $v);
        self::assertSame(200, $statut);
        $e = $this->etatEtape($r['etat'], 'BUT 2 parcours D');
        self::assertCount(6, $e['semestres'][0]['ues'], 'une UE par compétence');
        self::assertEquals([30, EtatMaquette::ENCADREMENT], [$e['semestres'][0]['ects'], $e['semestres'][0]['suivis'][0]['nom']]);
        $cle = 'etp-' . $e['id'];
        [$statut, $r] = $this->agir('copier', ['cle' => $cle, 'source' => 'etp-' . $this->etape(self::FI_D)->getId()]);
        self::assertSame(200, $statut);
        $x = $this->ligne('R3.01', 'BUT 2 parcours D');
        self::assertSame([false, 9.0, 2], [$x->isPartage(), $x->getHeure('CM'), $x->getCoefficients()->count()], 'copié avec les heures lues, sans partage');
        self::assertSame(409, $this->agir('copier', ['cle' => $cle, 'source' => 'etp-' . $this->etape(self::FI_D)->getId()])[0], 'déjà des modules');
        self::assertStringContainsString('perdus', $this->agir('retirer', ['cle' => $cle])[1]['confirmer']);
        self::assertSame(200, $this->agir('retirer', ['cle' => $cle, 'confirme' => true])[0]);
        self::assertNull($this->em()->getRepository(Etape::class)->findOneBy(['libelle' => 'BUT 2 parcours D']));
        self::assertSame(200, $this->agir('defaire')[0]);
        self::assertSame(2, $this->ligne('R3.01', 'BUT 2 parcours D')->getCoefficients()->count());
    }

    public function testModifierUneEtape(): void
    {
        $this->connecter('dleroy');
        $e = $this->etape(self::FI_D);
        $cle = 'etp-' . $e->getId();
        $lu = ['nom' => 'BUT 2', 'parcours' => 'D', 'modalite' => 'initial', 'code' => 'MXV2D', 'voies' => 'etudiant,fc'];
        $v = ['cle' => $cle, 'voies' => ['etudiant'], 'avant' => $lu] + $lu;
        self::assertSame(200, $this->agir('modifier_etape', $v)[0]);
        self::assertSame(409, $this->agir('modifier_etape', ['voies' => ['etudiant', 'pro']] + $v)[0]);
        // ce que la personne n'a pas changé garde la valeur de l'autre
        self::assertSame(200, $this->agir('modifier_etape', ['voies' => ['etudiant', 'fc'], 'code' => 'MXD2'] + $v)[0]);
        $this->em()->clear();
        self::assertSame(['MXD2', ['etudiant']], [$this->etape(self::FI_D)->getCode(), $this->etape(self::FI_D)->getVoies()]);
        // la promotion de cette étape ne correspond plus : on prévient
        [, $r] = $this->agir('modifier_etape', ['voies' => ['etudiant'], 'modalite' => 'commune', 'code' => 'MXD2', 'avant' => ['code' => 'MXD2', 'voies' => 'etudiant'] + $lu] + $v);
        self::assertStringContainsString('S3 D FI (2026-2027)', $r['message']);
        self::assertContains('BUT 2 parcours D', array_column($r['etat']['etapes'], 'nom'));
    }

    public function testLeCodeApogeeDesModulesSuit(): void
    {
        $this->connecter('dleroy');
        $id = $this->element('R3.01')->getId();
        self::assertSame(200, $this->champ($this->cle('R3.01', self::FI_A), 'codeApogee', 'R301-FI', 'R301-X')[0], 'l\'autre étape initiale a encore ce code');
        self::assertSame(422, $this->champ($this->cle('R3.01', self::FI_D), 'codeApogee', 'R301-FI', '')[0], 'des modules s\'en servent');
        self::assertSame(200, $this->champ($this->cle('R3.01', self::FI_D), 'codeApogee', 'R301-FI', 'R301-Y')[0]);
        $codes = array_map(static fn (ModuleElement $m) => $m->getCodeApogee(), $this->em()->getRepository(ModuleElement::class)->findBy(['element' => $id]));
        self::assertNotContains('R301-FI', $codes);
        self::assertContains('R301-Y', $codes);
    }

    /** Jumeaux de l'initial et de l'alternance créés avant la saisie des codes : chacun se compare à son étape. */
    public function testSansCodeChaqueModuleSuitSonEtape(): void
    {
        $this->connecter('dleroy');
        $liens = fn () => $this->em()->getRepository(ModuleElement::class)->findBy(['element' => $this->element('R3.01')]);
        $lien = function (string $module) use ($liens): ModuleElement {
            $this->em()->clear();

            return array_values(array_filter($liens(), static fn (ModuleElement $me) => $me->getModule()->getNomUsuel() === $module))[0];
        };
        $service = static::getContainer()->get(HeuresMaquette::class);
        $seul = $service->bilan($lien('Dév web alternants')->getModule())[0]; // sous leur propre code, ils sont déjà à part
        $initial = $service->bilan($lien('Dév web')->getModule())[0];
        foreach ($this->element('R3.01')->getEtapes() as $x) {
            $x->setCodeApogee(null)->setPartage(null)->setHeures(['TD' => self::FA_A === $x->getEtape()->getLibelle() ? 7 : 18]);
        }
        foreach ($liens() as $me) {
            $me->setCodeApogee('');
        }
        $this->em()->flush();
        self::assertSame([$seul, 7.0], $service->bilan($lien('Dév web alternants')->getModule()));
        self::assertSame([$initial, 18.0], $service->bilan($lien('Dév web')->getModule()), '« Atelier web », de la même étape, compte toujours avec lui');
        self::assertGreaterThan(0, $seul);

        // le code saisi dans une étape va à ses modules qui n'en ont pas, et à eux seuls
        self::assertSame(200, $this->champ($this->cle('R3.01', self::FA_A), 'codeApogee', '', 'NEUF-FA')[0]);
        self::assertSame(['NEUF-FA', '', ''], array_map(static fn (string $n) => $lien($n)->getCodeApogee(), ['Dév web alternants', 'Dév web', 'Atelier web']));
        self::assertSame(200, $this->champ($this->cle('R3.01', self::FI_A), 'codeApogee', '', 'NEUF-FI')[0]);
        self::assertSame(['NEUF-FA', 'NEUF-FI', 'NEUF-FI'], array_map(static fn (string $n) => $lien($n)->getCodeApogee(), ['Dév web alternants', 'Dév web', 'Atelier web']));
        $service = static::getContainer()->get(HeuresMaquette::class); // celui d'après les requêtes
        self::assertSame([[$seul, 7.0], [$initial, 18.0]], array_map(fn (string $n) => $service->bilan($lien($n)->getModule()), ['Dév web alternants', 'Dév web']));
    }

    /** Le code des modules d'une année close ne change plus ; leurs heures de maquette se lisent alors dans leur étape. */
    public function testUneAnneeCloseGardeSesCodes(): void
    {
        $close = $this->em()->getRepository(Annee::class)->findOneBy(['code' => '2025-2026']);
        $m = $this->module('Dév web alternants');
        $this->em()->createQuery('UPDATE App\Entity\Module m SET m.annee = :a WHERE m.id = :id')->execute(['a' => $close, 'id' => $m->getId()]);
        $lien = fn () => $this->em()->getRepository(ModuleElement::class)->findOneBy(['module' => $m->getId()]);
        $this->em()->clear();
        $this->connecter('dleroy');
        foreach ([self::FA_A, self::FA_D] as $e) {
            self::assertSame(200, $this->champ($this->cle('R3.01', $e), 'codeApogee', 'R301-FA', 'R301-Z')[0]);
        }
        $this->em()->clear();
        self::assertSame('R301-FA', $lien()->getCodeApogee());
        self::assertSame(array_map('floatval', $this->ligne('R3.01', self::FA_A)->getHeures()), array_map('floatval', $lien()->getHeuresMaquette()));
        self::assertSame(200, $this->champ($this->cle('R3.01', self::FA_A), 'codeApogee', 'R301-Z', '')[0], 'il n\'empêche pas non plus de vider le code');
        $lien()->setCodeApogee('');
        $this->em()->flush();
        self::assertSame(200, $this->champ($this->cle('R3.01', self::FA_A), 'codeApogee', '', 'R301-W')[0]);
        $this->em()->clear();
        self::assertSame('', $lien()->getCodeApogee(), 'ni rempli');
    }

    public function testAnnulerUnRetraitRendLeLienDesMaquettesCopiees(): void
    {
        $this->connecter('dleroy');
        $this->detacher('R5.A.13');
        $m = $this->maquette();
        $this->json('/maquettes/creer', ['formation' => (string) $m->getFormation()->getId(), 'nom' => 'Copie', 'version' => '7', 'premiereAnnee' => '2028-2029', 'copie' => (string) $m->getId()]);
        $copie = function (): ElementMaquette {
            $this->em()->clear();

            return $this->em()->getRepository(ElementMaquette::class)->findOneBy(['code' => 'R5.A.13', 'maquette' => $this->maquette('Copie')]);
        };
        self::assertNotNull($copie()->getCopieDe());
        self::assertSame(200, $this->agir('retirer', ['cle' => $this->cle('R5.A.13', 'BUT 3 parcours A initial'), 'confirme' => true])[0]);
        self::assertNull($copie()->getCopieDe());
        self::assertSame(200, $this->agir('defaire')[0]);
        self::assertSame($this->ligne('R5.A.13', 'BUT 3 parcours A initial')->getElement()->getId(), $copie()->getCopieDe()?->getId());
    }

    // ---------- maquettes ----------

    public function testCreerParCopieEtCaracteristiques(): void
    {
        $this->connecter('dleroy');
        $m = $this->maquette();
        $f = (string) $m->getFormation()->getId();
        $v = ['formation' => $f, 'nom' => 'BUT 2028', 'version' => '3', 'premiereAnnee' => '2028-2029', 'lien' => '', 'copie' => (string) $m->getId()];
        foreach ([['nom' => ''], ['nom' => 'but informatique 2022'], ['version' => '2'], ['premiereAnnee' => '2028'], ['premiereAnnee' => '2028-2030'], ['lien' => 'javascript:alert(1)'], ['copie' => (string) $this->maquette('LP Développement web 2024')->getId()]] as $x) {
            self::assertSame(422, $this->json('/maquettes/creer', $x + $v)[0], json_encode($x));
        }
        self::assertSame(200, $this->json('/maquettes/creer', $v)[0]);
        $this->em()->clear();
        [$m, $n] = [$this->maquette(), $this->maquette('BUT 2028')];
        self::assertSame([$m->getEtapes()->count(), $m->getElements()->count(), $m->getParcours()], [$n->getEtapes()->count(), $n->getElements()->count(), $n->getParcours()]);
        $c = $n->getElements()->findFirst(static fn ($i, $x) => 'R3.01' === $x->getCode());
        self::assertSame($this->element('R3.01')->getId(), $c->getCopieDe()->getId());
        self::assertSame([$n->getId(), 4, ['CM']], [$c->getPartages()->first()->getEtapePorteuse()->getMaquette()->getId(), $c->getEtapes()->count(), $c->getPartages()->first()->getTypesCommuns()]);
        self::assertSame(2, $c->getEtapes()->first()->getCoefficients()->count());
        $service = static::getContainer()->get(EtatMaquette::class);
        self::assertSame($service->etat($m)['hetd'], $service->etat($n)['hetd']);

        // caractéristiques : un champ à la fois, conflit, parcours et compétences qui servent
        $u = "/maquettes/{$n->getId()}/caracteristique";
        self::assertSame(200, $this->json($u, ['champ' => 'version', 'avant' => '3', 'valeur' => '4'])[0]);
        self::assertSame(409, $this->json($u, ['champ' => 'version', 'avant' => '3', 'valeur' => '5'])[0]);
        self::assertSame(422, $this->json($u, ['champ' => 'parcours', 'avant' => 'A, D', 'valeur' => 'A'])[0]);
        $comp = implode("\n", $n->getCompetences());
        self::assertSame(422, $this->json($u, ['champ' => 'competences', 'avant' => $comp, 'valeur' => 'Optimiser'])[0]);
        self::assertSame(200, $this->json($u, ['champ' => 'competences', 'avant' => $comp, 'valeur' => str_replace('Conduire', 'Conduire un projet', $comp)])[0]);
        $this->em()->clear();
        self::assertContains('Conduire un projet', $this->maquette('BUT 2028')->getEtapes()->first()->getUes()->map(static fn ($x) => $x->getCompetence())->getValues());
        // aucune promotion ne la suit : elle se supprime, l'original reste entier
        self::assertSame(200, $this->json("/maquettes/{$n->getId()}/supprimer", [])[0]);
        $this->em()->clear();
        self::assertNull($this->em()->getRepository(Maquette::class)->findOneBy(['nom' => 'BUT 2028']));
        self::assertSame(4, $this->element('R3.01')->getEtapes()->count());
    }

    public function testSupprimerCeQuiSertEstRefuse(): void
    {
        $this->connecter('dleroy');
        [$statut, $r] = $this->json("/maquettes/{$this->maquette()->getId()}/supprimer", []);
        self::assertSame(422, $statut);
        $l = implode("\n", $r['liste']);
        foreach (['promotion S3 A FI (2026-2027)', 'choisie en 2026-2027 pour S1, S2, S3, S4, S5, S6', 'module Dév web (S3 A FI'] as $t) {
            self::assertStringContainsString($t, $l);
        }
        // seulement choisie pour un semestre : refus aussi
        $m = $this->maquette('BUT Informatique 2026');
        $a = $this->em()->getRepository(\App\Entity\Annee::class)->findOneBy(['code' => '2027-2028']);
        $this->em()->persist(new ChoixMaquette($this->em()->find(Formation::class, $m->getFormation()->getId()), $a, 1, $m));
        $this->em()->flush();
        self::assertSame(['choisie en 2027-2028 pour S1'], $this->json("/maquettes/{$m->getId()}/supprimer", [])[1]['liste']);
    }
}
