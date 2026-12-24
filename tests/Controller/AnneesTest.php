<?php

namespace App\Tests\Controller;

use App\Entity\Affectation;
use App\Entity\Annee;
use App\Entity\Composante;
use App\Entity\Modification;
use App\Entity\NombreSalles;
use App\Entity\Promotion;
use App\Entity\StatutAnnee;
use App\Entity\VolumeMaximal;
use App\Enum\DomaineDroit;
use App\Enum\EtatAnnee;
use App\Tests\AvecDonneesDeDemo;

/** Administration › Années (UC-30, UC-11) : ouvrir, prolonger, premier lundi, par défaut, année de travail, année close. */
class AnneesTest extends AvecDonneesDeDemo
{
    private function annee(string $code): ?Annee
    {
        $this->em()->clear();

        return $this->em()->getRepository(Annee::class)->findOneBy(['code' => $code]);
    }

    private function appel(string $quoi, array $corps): array
    {
        return $this->json("/annees/$quoi", $corps);
    }

    private function donner(string $login, string $annee, object $noeud, bool $modification): void
    {
        $this->em()->persist(new Affectation($this->personne($login), $this->em()->getRepository(Annee::class)->findOneBy(['code' => $annee]), DomaineDroit::Planification, $noeud, $modification, $this->personne('ilambert'), new \DateTimeImmutable('2026-08-01')));
        $this->em()->flush();
    }

    private function iut(): Composante
    {
        return $this->em()->getRepository(Composante::class)->findOneBy([]);
    }

    public function testOuvrirReprendLesParametresDeLaComposante(): void
    {
        $suivante = $this->annee('2027-2028');
        $this->em()->persist(new VolumeMaximal($suivante, 'cmp-' . $this->iut()->getId(), '31.5'));
        $this->em()->persist(new VolumeMaximal($suivante, 'for-1', '20'));
        $salle = $this->em()->getRepository(NombreSalles::class)->findOneBy([])->getTypeSalle();
        $this->em()->persist(new NombreSalles($salle, $suivante, 'cmp-' . $this->iut()->getId(), 9));
        $this->em()->flush();
        $this->connecter('ilambert');
        [$statut, $r] = $this->appel('ouvrir', ['annee' => '2028-2029', 'lundi' => '2028-08-28', 'trou' => '']);
        self::assertSame(200, $statut);
        self::assertSame('2029-2030', $r['etat']['prochaine']);
        $a = $this->annee('2028-2029');
        self::assertSame([EtatAnnee::EnPreparation, 52, false], [$a->getEtat(), $a->getNombreSemaines(), $a->isParDefaut()]);
        $em = $this->em();
        self::assertSame([['cmp-' . $this->iut()->getId(), 31.5]], array_map(static fn ($v) => [$v->getNoeud(), $v->getValeur()], $em->getRepository(VolumeMaximal::class)->findBy(['annee' => $a])));
        self::assertSame([9], array_map(static fn ($n) => $n->getNombre(), $em->getRepository(NombreSalles::class)->findBy(['annee' => $a])));
        $lire = static fn ($l) => array_map(static fn (StatutAnnee $s) => [$s->getStatut()->getNom(), $s->getObligation(), $s->getPlafond()], $l);
        self::assertSame($lire($em->getRepository(StatutAnnee::class)->findBy(['annee' => $this->annee('2027-2028')], ['statut' => 'ASC'])), $lire($em->getRepository(StatutAnnee::class)->findBy(['annee' => $this->annee('2028-2029')], ['statut' => 'ASC'])));
        self::assertSame(0, $em->getRepository(Promotion::class)->count(['annee' => $this->annee('2028-2029')]));

        // déjà ouverte : refus ; puis annuler l'ouverture, tant qu'elle ne sert pas
        self::assertSame(409, $this->appel('ouvrir', ['annee' => '2028-2029', 'lundi' => '2028-08-28', 'trou' => ''])[0]);
        self::assertSame(200, $this->appel('annuler', ['annee' => '2028-2029', 'rendre' => '0'])[0]);
        self::assertNull($this->annee('2028-2029'));
        self::assertSame(8, $this->em()->getRepository(StatutAnnee::class)->count([]), 'paramètres repris effacés');
        self::assertSame(422, $this->appel('annuler', ['annee' => '2026-2027', 'rendre' => '0'])[0]);
    }

    public function testUneAnneeUtiliseeNeSeRetirePas(): void
    {
        $this->donner('dleroy', '2027-2028', $this->iut(), true);
        $this->connecter('ilambert');
        [$statut, $r] = $this->appel('annuler', ['annee' => '2027-2028', 'rendre' => '0']);
        self::assertSame(422, $statut);
        self::assertStringContainsString('déjà utilisée', $r['erreur']);
        self::assertNotNull($this->annee('2027-2028'));
    }

    /** Tout ce qui est annuel compte : la suppression de l'année l'emporterait. */
    public function testToutCeQuiEstAnnuelEmpecheDAnnulerLOuverture(): void
    {
        $this->connecter('ilambert');
        $cas = [
            'personne' => fn ($a) => new \App\Entity\PersonneAnnee($this->personne('bmartin'), $a),
            'maquette' => fn ($a) => new \App\Entity\ChoixMaquette($this->em()->getRepository(\App\Entity\Formation::class)->findOneBy(['nom' => 'BUT Informatique']), $a, 1, $this->em()->getRepository(\App\Entity\Maquette::class)->findOneBy([])),
            'commentaire' => fn ($a) => new \App\Entity\CommentaireSemaine($a, $this->iut(), $a->getPremierLundi(), 'Rentrée'),
            'intervention' => fn ($a) => new \App\Entity\Intervention($this->personne('bmartin'), $this->em()->getRepository(\App\Entity\Formation::class)->findOneBy([]), $a),
            'férié' => fn ($a) => new \App\Entity\JourFerie($a, new \DateTimeImmutable('2028-11-11'), 'x', \App\Enum\CorrectionFerie::Retire),
            'paramètre modifié' => fn ($a) => new Modification(null, 'cmp-1', 'IUT', 'volumeMaximal', '33', '30', $a),
        ];
        foreach ($cas as $quoi => $faire) {
            self::assertSame(200, $this->appel('ouvrir', ['annee' => '2028-2029', 'lundi' => '2028-08-28', 'trou' => ''])[0], $quoi);
            $x = $faire($this->annee('2028-2029'));
            $this->em()->persist($x);
            $this->em()->flush();
            $id = $x->getId();
            [$statut, $r] = $this->appel('annuler', ['annee' => '2028-2029', 'rendre' => '0']);
            self::assertSame(422, $statut, $quoi);
            self::assertStringContainsString('déjà utilisée', $r['erreur']);
            $this->em()->clear();
            $this->em()->remove($this->em()->find($x::class, $id));
            $this->em()->flush();
            self::assertSame(200, $this->appel('annuler', ['annee' => '2028-2029', 'rendre' => '0'])[0], $quoi);
        }
    }

    public function testDeplacerLePremierLundiNeffaceRienEnSilence(): void
    {
        $this->connecter('ilambert');
        $a = $this->annee('2027-2028');
        $p = new Promotion($a, $this->em()->getRepository(\App\Entity\Formation::class)->findOneBy(['nom' => 'BUT Informatique']), 'S1 T', 'Essai');
        foreach ($a->getLundis() as $l) {
            $p->ajouterSemaine(new \App\Entity\SemainePromotion($p, $l));
        }
        $this->em()->persist($p);
        $this->em()->flush();
        $id = $p->getId();
        // avancer d'une semaine fait sortir la dernière, celle du 21/08/2028
        $regler = function (callable $f) use ($id) {
            $this->em()->clear();
            $s = $this->em()->find(Promotion::class, $id)->getSemaines()->findFirst(static fn ($i, $s) => '2028-08-21' === $s->getCle());
            $f($s);
            $this->em()->flush();
        };
        $lundi = fn () => $this->appel('lundi', ['annee' => '2027-2028', 'avant' => '2027-08-30', 'valeur' => '2027-08-23']);
        foreach ([
            'note' => [static fn ($s) => $s->setNote('Jurys'), static fn ($s) => $s->setNote(null)],
            'plafond' => [static fn ($s) => $s->setPlafond(20.0), static fn ($s) => $s->setPlafond(null)],
            'pas de cours' => [static fn ($s) => $s->setCours(false), static fn ($s) => $s->setCours(true)],
        ] as $quoi => [$mettre, $defaire]) {
            $regler($mettre);
            [$statut, $r] = $lundi();
            self::assertSame(422, $statut, $quoi);
            self::assertStringContainsString('S1 T', $r['erreur']);
            self::assertSame('2027-08-30', $this->annee('2027-2028')->getPremierLundi()->format('Y-m-d'));
            self::assertCount(52, $this->em()->find(Promotion::class, $id)->getSemaines());
            $regler($defaire);
        }
        self::assertSame(200, $lundi()[0]);
    }

    public function testAucuneSemaineHorsDeTouteAnnee(): void
    {
        $this->connecter('ilambert');
        // 2027-2028 finit le 27/08/2028 ; rentrée le 11/09 : deux semaines manqueraient
        $corps = ['annee' => '2028-2029', 'lundi' => '2028-09-11'];
        self::assertSame(422, $this->appel('ouvrir', $corps + ['trou' => ''])[0]);
        self::assertSame(422, $this->appel('ouvrir', ['lundi' => '2028-09-12', 'trou' => 'prol'] + $corps)[0], 'un mardi');
        self::assertSame(422, $this->appel('ouvrir', ['lundi' => '2028-10-23', 'trou' => 'prol'] + $corps)[0], 'plus de quatre semaines');
        self::assertSame(422, $this->appel('ouvrir', ['lundi' => '2027-08-30', 'trou' => ''] + $corps)[0], 'le même début');
        self::assertSame(422, $this->appel('ouvrir', ['annee' => '2030-2031', 'trou' => 'prol'] + $corps)[0], 'dans l\'ordre');
        [, $r] = $this->appel('ouvrir', $corps + ['trou' => 'prol']);
        self::assertSame(2, $r['ajoutees']);
        self::assertSame([54, 2], [$this->annee('2027-2028')->getNombreSemaines(), $this->annee('2027-2028')->getSemainesAjoutees()]);
        self::assertSame(422, $this->appel('retirer', ['annee' => '2027-2028', 'avant' => '54', 'semaines' => '1'])[0], 'laisserait un trou');
        // annuler rend aussi les semaines
        self::assertSame(200, $this->appel('annuler', ['annee' => '2028-2029', 'rendre' => '2'])[0]);
        self::assertSame(52, $this->annee('2027-2028')->getNombreSemaines());
        // commencer plus tôt
        self::assertSame(200, $this->appel('ouvrir', $corps + ['trou' => 'avant'])[0]);
        self::assertSame('2028-08-28', $this->annee('2028-2029')->getPremierLundi()->format('Y-m-d'));
    }

    public function testProlongerNeDeplacePasLaSuivante(): void
    {
        $this->connecter('ilambert');
        $avant = $this->annee('2027-2028')->getPremierLundi();
        self::assertSame(422, $this->appel('prolonger', ['annee' => '2026-2027', 'avant' => '52', 'semaines' => '5'])[0]);
        self::assertSame(200, $this->appel('prolonger', ['annee' => '2026-2027', 'avant' => '52', 'semaines' => '2'])[0], 'même planifiée');
        self::assertEquals($avant, $this->annee('2027-2028')->getPremierLundi());
        $a = $this->annee('2026-2027');
        self::assertSame('2027-09-12', $a->getFin()->format('Y-m-d'));
        foreach ($this->em()->getRepository(Promotion::class)->findBy(['annee' => $a]) as $p) {
            $ajoutees = $p->getSemaines()->filter(static fn ($s) => $s->getCle() >= '2027-08-30')->getValues();
            self::assertSame([['2027-08-30', false], ['2027-09-06', false]], array_map(static fn ($s) => [$s->getCle(), $s->aCours()], $ajoutees), 'non cochées');
        }
        // l'autre écran montrait encore 52 semaines
        [$statut, $r] = $this->appel('prolonger', ['annee' => '2026-2027', 'avant' => '52', 'semaines' => '1']);
        self::assertSame([409, '54'], [$statut, $r['actuel']]);
        self::assertSame(54, $r['etat']['annees'][1]['nbS']);

        // une semaine ajoutée encore vide se retire, et se remet
        self::assertSame(200, $this->appel('retirer', ['annee' => '2026-2027', 'avant' => '54', 'semaines' => '1'])[0]);
        self::assertSame(53, $this->annee('2026-2027')->getNombreSemaines());
        self::assertSame(422, $this->appel('retirer', ['annee' => '2026-2027', 'avant' => '53', 'semaines' => '2'])[0], 'seulement les semaines ajoutées');
        self::assertSame(200, $this->appel('prolonger', ['annee' => '2026-2027', 'avant' => '53', 'semaines' => '1'])[0]);

        // S36 existe deux fois dans cette année (31/08/2026 et 06/09/2027) : chaque case garde la sienne
        $m = $this->module('Dév web');
        foreach ($m->getPromotions() as $p) {
            $p->getSemaines()->findFirst(static fn ($i, $s) => '2027-09-06' === $s->getCle())->setCours(true);
        }
        $this->em()->flush();
        $e = $this->etat($m);
        self::assertSame(['2026-08-31', '2027-09-06'], array_values(array_filter(array_column($e['calendrier'], 0), static fn ($s) => '36' === (new \DateTimeImmutable($s))->format('W'))));
        [$ens, $cm] = [$this->idEnseignant($e, 'A. Durand'), $this->idType($e, 'CM', 1.5)];
        self::assertSame(1.0, (float) $e['cases']["2026-08-31|$ens|$cm"]['n']);
        [, $r] = $this->json("/modules/{$m->getId()}/cases", ['cases' => [['cle' => "2027-09-06|$ens|$cm", 'n' => 3, 'v' => 0]]]);
        self::assertSame(["2027-09-06|$ens|$cm" => 1], $r['ok']);
        $e = $this->etat($m);
        self::assertSame([1.0, 3.0], [(float) $e['cases']["2026-08-31|$ens|$cm"]['n'], (float) $e['cases']["2027-09-06|$ens|$cm"]['n']]);

        // une semaine utilisée ne se retire pas
        [$statut, $r] = $this->appel('retirer', ['annee' => '2026-2027', 'avant' => '54', 'semaines' => '1']);
        self::assertSame(422, $statut);
        self::assertStringContainsString('S3 A FI', $r['erreur']);
        self::assertSame(54, $this->annee('2026-2027')->getNombreSemaines());
    }

    public function testPremierLundiTantQueRienNEstPlanifie(): void
    {
        $this->connecter('ilambert');
        self::assertSame(422, $this->appel('lundi', ['annee' => '2026-2027', 'avant' => '2026-08-31', 'valeur' => '2026-08-24'])[0], 'des séances sont planifiées');
        $lundi = fn (string $avant, string $v) => $this->appel('lundi', ['annee' => '2027-2028', 'avant' => $avant, 'valeur' => $v]);
        self::assertSame(422, $lundi('2027-08-30', '2027-08-31')[0], 'un mardi');
        self::assertSame(422, $lundi('2027-08-30', '2027-09-06')[0], 'une semaine hors de toute année');
        self::assertSame(422, $lundi('2027-08-30', '2026-08-31')[0], 'pas après 2026-2027');
        self::assertSame(409, $lundi('2027-08-23', '2027-08-16')[0]);
        $but = $this->em()->getRepository(Promotion::class)->findOneBy(['nomCourt' => 'S1 FI'])->getFormation();
        $p = new Promotion($this->annee('2027-2028'), $this->em()->getReference($but::class, $but->getId()), 'S1 T', 'Essai');
        foreach ($p->getAnnee()->getLundis() as $l) {
            $p->ajouterSemaine(new \App\Entity\SemainePromotion($p, $l));
        }
        $this->em()->persist($p);
        $this->em()->flush();
        $this->client->disableReboot();
        self::assertSame(200, $lundi('2027-08-30', '2027-08-23')[0]);
        $this->em()->clear();
        $p = $this->em()->find(Promotion::class, $p->getId());
        self::assertCount(52, $p->getSemaines());
        self::assertSame(['2027-08-23', true], [$p->getSemaines()->first()->getCle(), $p->getSemaines()->first()->aCours()]);
        self::assertSame('ann-' . $p->getAnnee()->getId(), $this->em()->getRepository(Modification::class)->findOneBy(['champ' => 'premierLundi'])->getObjet());
    }

    public function testParDefautPourTous(): void
    {
        $this->connecter('ilambert');
        self::assertSame(409, $this->appel('defaut', ['annee' => '2027-2028', 'avant' => '2025-2026'])[0]);
        self::assertSame(403, $this->appel('defaut', ['annee' => '2025-2026', 'avant' => '2026-2027'])[0], 'close');
        [$statut, $r] = $this->appel('defaut', ['annee' => '2027-2028', 'avant' => '2026-2027']);
        self::assertSame(200, $statut);
        self::assertSame(['2027-2028', '2026-2027'], [$r['etat']['defaut'], $r['etat']['travail']], 'à la prochaine connexion seulement');
        self::assertStringContainsString('ni droit ni module en 2027-2028', $r['avertissement']);
        self::assertSame(1, $this->em()->getRepository(Annee::class)->count(['parDefaut' => true]));
        self::assertSame(EtatAnnee::Active, $this->annee('2027-2028')->getEtat());
    }

    public function testChoisirSonAnneeDeTravail(): void
    {
        $this->connecter('bmartin'); // enseigne en 2026-2027, rien l'année suivante
        self::assertSame(403, $this->appel('choisir', ['annee' => '2027-2028'])[0]);
        $this->donner('bmartin', '2027-2028', $this->iut(), false);
        $this->connecter('bmartin');
        $this->client->request('GET', '/annees');
        self::assertResponseIsSuccessful();
        self::assertSame(200, $this->appel('choisir', ['annee' => '2027-2028'])[0]);
        $this->client->request('GET', '/modules');
        self::assertSelectorTextContains('.bandeau-annee', 'Vous travaillez sur 2027-2028');
        self::assertSelectorTextContains('h1', '2027-2028');
        self::assertSame('2026-2027', $this->em()->getRepository(Annee::class)->findOneBy(['parDefaut' => true])->getCode());
        // gérer les années demande la composante
        foreach (['ouvrir' => ['annee' => '2028-2029', 'lundi' => '2028-08-28'], 'prolonger' => ['annee' => '2026-2027', 'avant' => '52', 'semaines' => '1'], 'defaut' => ['annee' => '2027-2028', 'avant' => '2026-2027'], 'lundi' => ['annee' => '2027-2028', 'avant' => '2027-08-30', 'valeur' => '2027-08-23']] as $quoi => $corps) {
            self::assertSame(403, $this->appel($quoi, $corps)[0], $quoi);
        }
    }

    public function testAccesSeulementUneAutreAnnee(): void
    {
        $this->donner('jnoel', '2027-2028', $this->iut(), false);
        $this->connecter('jnoel');
        $this->client->request('GET', '/modules');
        self::assertResponseRedirects('/pas-encore-acces');
        $this->client->followRedirect();
        self::assertSelectorExists('a[href="/annees"]');
        $this->client->request('GET', '/annees');
        self::assertResponseIsSuccessful();
        self::assertSame(200, $this->appel('choisir', ['annee' => '2027-2028'])[0]);
        $this->client->request('GET', '/modules');
        self::assertResponseIsSuccessful();
    }

    public function testGererDepuisUneAnneeClose(): void
    {
        $this->donner('dleroy', '2026-2027', $this->iut(), true);
        $this->donner('dleroy', '2025-2026', $this->iut(), true);
        $this->connecter('dleroy');
        self::assertSame(200, $this->appel('choisir', ['annee' => '2025-2026'])[0]);
        self::assertSame(200, $this->appel('prolonger', ['annee' => '2026-2027', 'avant' => '52', 'semaines' => '1'])[0]);
        self::assertSame(403, $this->appel('prolonger', ['annee' => '2025-2026', 'avant' => '52', 'semaines' => '1'])[0]);
    }

    public function testAnneeCloseEnLectureSeulePartout(): void
    {
        $m = $this->module('Dév web');
        $this->annee('2026-2027')->setEtat(EtatAnnee::Close);
        $this->em()->flush();
        $this->connecter('ilambert'); // même l'administratrice
        $e = $this->etat($m);
        self::assertSame('année 2026-2027 close', $e['lecture']);
        foreach (['cases' => ['cases' => []], 'semaines' => ['semaines' => []], 'entete' => ['version' => $e['versionEntete']]] as $quoi => $corps) {
            self::assertSame(403, $this->json("/modules/{$m->getId()}/$quoi", $corps)[0], $quoi);
        }
        self::assertSame(403, $this->json('/formations/creer', ['annee' => '2026-2027', 'genre' => 'composante', 'nom' => 'x'])[0]);
        self::assertSame(403, $this->json('/formations/champ', ['annee' => '2026-2027', 'cle' => 'for-1', 'champ' => 'nom', 'avant' => '', 'valeur' => 'x'])[0]);
        self::assertSame(403, $this->json('/formations/archiver', ['annee' => '2026-2027', 'cle' => 'dep-1', 'archive' => '1'])[0]);
        self::assertSame(403, $this->json('/personnes/' . $this->personne('jnoel')->getId() . '/droits', ['lecture' => [], 'modif' => []])[0]);
        $iut = 'cmp-' . $this->iut()->getId();
        foreach (['volume' => ['lieu' => $iut, 'avant' => '33', 'valeur' => '30'], 'commentaire' => ['lieu' => $iut, 'lundi' => '2026-08-31', 'avant' => '', 'valeur' => 'x'], 'ferie' => ['date' => '2026-11-11', 'avant' => '1', 'valeur' => '0'], 'ferie/ajouter' => ['date' => '2026-12-24', 'nom' => 'x']] as $quoi => $corps) {
            self::assertSame(403, $this->json("/calendrier/$quoi", $corps + ['annee' => '2026-2027'])[0], $quoi);
        }
        foreach (['/modules', '/modules/' . $m->getId(), '/formations', '/personnes', '/calendrier', '/annees'] as $page) {
            $this->client->request('GET', $page);
            self::assertResponseIsSuccessful($page);
        }
    }

    public function testDroitsDansLAnneeAffichee(): void
    {
        $this->connecter('ilambert');
        $this->appel('choisir', ['annee' => '2027-2028']); // changée dans un autre onglet
        $url = '/personnes/' . $this->personne('jnoel')->getId() . '/droits';
        self::assertSame(409, $this->json($url, ['annee' => '2026-2027', 'lecture' => [], 'modif' => []])[0]);
        [, $r] = $this->json($url, ['annee' => '2027-2028', 'lecture' => ['cmp-' . $this->iut()->getId()], 'modif' => []]);
        self::assertSame('2027-2028', $r['etat']['annee']);
        self::assertSame('2027-2028', $this->em()->getRepository(Affectation::class)->findOneBy(['personne' => $this->personne('jnoel')])->getAnnee()->getCode());
    }
}
