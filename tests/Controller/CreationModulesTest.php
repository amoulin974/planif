<?php

namespace App\Tests\Controller;

use App\Entity\Affectation;
use App\Entity\Annee;
use App\Entity\CaseSeance;
use App\Entity\ElementMaquette;
use App\Entity\EnseignantModule;
use App\Entity\Formation;
use App\Entity\Modification;
use App\Entity\Partage;
use App\Entity\Module;
use App\Entity\ModuleElement;
use App\Entity\Pole;
use App\Entity\Presence;
use App\Entity\Promotion;
use App\Entity\SemaineModule;
use App\Entity\TypeSeance;
use App\Enum\DomaineDroit;
use App\Enum\EtatAnnee;
use App\Enum\EtatPromotion;
use App\Tests\AvecDonneesDeDemo;

/** Créer des modules (UC-21 ; 3.2.1 à 3.2.3) et supprimer un module (3.3.1) : maquette reprise, droits, refus, relance sans risque, journal. */
class CreationModulesTest extends AvecDonneesDeDemo
{
    private function formation(string $nom = 'BUT Informatique'): int
    {
        return $this->em()->getRepository(Formation::class)->findOneBy(['nom' => $nom])->getId();
    }

    private function promo(string $nom): Promotion
    {
        return $this->em()->getRepository(Promotion::class)->findOneBy(['nomCourt' => $nom]);
    }

    private function pole(string $nom, string $formation = 'BUT Informatique'): Pole
    {
        return $this->em()->getRepository(Pole::class)->findOneBy(['nom' => $nom, 'formation' => $this->formation($formation)]);
    }

    private function lire(int $semestre, string $formation = 'BUT Informatique', int $statut = 200): array
    {
        $this->client->request('GET', '/modules/creer/etat?formation=' . $this->formation($formation) . "&semestre=$semestre");
        self::assertSame($statut, $this->client->getResponse()->getStatusCode());

        return json_decode($this->client->getResponse()->getContent(), true);
    }

    private function envoyer(string $url, int $semestre, array $corps, string $formation = 'BUT Informatique'): array
    {
        return $this->json('/modules/creer' . $url, ['formation' => $this->formation($formation), 'semestre' => $semestre] + $corps);
    }

    /** Ce que l'écran envoie pour les éléments choisis */
    private function choix(array $etat, ?array $codes = null, bool $separer = false, ?int $pole = null): array
    {
        $l = array_filter($etat['elements'], static fn ($e) => null === $codes || \in_array($e['code'], $codes, true));

        return ['elements' => array_values(array_map(static fn ($e) => ['id' => $e['id'], 'separer' => $separer, 'pole' => $pole, 'promotions' => $e['promotions']], $l))];
    }

    private function modifierPromo(string $nom, EtatPromotion $etat): void
    {
        $this->promo($nom)->setEtat($etat);
        $this->em()->flush();
    }

    public function testLesElementsSansModule(): void
    {
        $this->connecter('dleroy');
        $e = $this->lire(1);
        self::assertSame(['R1.03', ''], array_column($e['elements'], 'code'), 'R1.01 et R1.08 ont leur module');
        self::assertSame(['CM' => 6, 'TD' => 12, 'TP' => 12], $e['elements'][0]['heures']);
        self::assertSame([], $e['elements'][1]['heures'], 'encadrement : pas d\'heures étudiant');
        self::assertTrue($e['tout']);
        self::assertSame(['BUT Informatique 2022'], $e['maquettes']);
        $e = $this->lire(3);
        $r301 = array_column($e['elements'], null, 'code')['R3.01'] ?? null;
        self::assertNull($r301, 'il ne manque que S3 D FA, verrouillée');
        self::assertTrue(array_column($e['promotions'], 'verrouillee', 'nom')['S3 D FA']);
        self::assertCount(3, array_filter($e['elements'], static fn ($x) => $x['horsUe']), 'un encadrement par étape ouverte');
    }

    public function testCreerEnUneFoisPuisRelancer(): void
    {
        $this->connecter('dleroy');
        $etat = $this->lire(1);
        $demande = $this->choix($etat, null, false, $this->pole('Développement')->getId());
        [$statut, $r] = $this->envoyer('', 1, $demande);
        self::assertSame(200, $statut);
        self::assertCount(2, $r['crees']);
        self::assertSame([0, 0, []], [$r['sansPole'], $r['ignores'], $r['etat']['elements']]);

        $m = $this->em()->find(Module::class, $r['crees'][0]);
        self::assertSame(["Introduction à l'architecture des ordinateurs", "R1.03 Introduction à l'architecture des ordinateurs", 'Développement', 'BUT Informatique', false],
            [$m->getNomUsuel(), $m->getNomEmploiDuTemps(), $m->getPole()->getNom(), $m->getFormationPorteuse()->getNom(), $m->isHorsPresence()]);
        self::assertSame('R103', $m->getElements()->first()->getCodeApogee());
        self::assertSame([], $m->getEnseignants()->toArray());
        $s1 = $m->getPromotions()->first();
        self::assertSame([['CM', 1.5, 'Amphi', 'CM'], ['TD', 1.5, 'TD', 'TD'], ['TP', 3.0, 'TP', 'TP standard']],
            $m->getTypesSeance()->map(static fn (TypeSeance $t) => [$t->getNature()->value, $t->getDuree(), $t->getSalleParDefaut()->getNom(), $t->decoupagePour($s1)->getNom()])->getValues());

        $enc = $this->em()->find(Module::class, $r['crees'][1]);
        self::assertTrue($enc->isHorsPresence());
        self::assertCount(0, $enc->getTypesSeance());
        self::assertSame('', $enc->getElements()->first()->getCodeApogee());
        $j = $this->em()->getRepository(Modification::class)->findOneBy(['objet' => 'mod-' . $m->getId()]);
        self::assertSame(['création', 'S1 FI', 'dleroy', '2026-2027'], [$j->getChamp(), $j->getApres(), $j->getAuteur()->getLoginCas(), $j->getAnnee()->getCode()]);

        // relancer la même demande : rien en double
        [$statut, $r] = $this->envoyer('', 1, $demande);
        self::assertSame([200, [], 2], [$statut, $r['crees'], $r['ignores']]);
    }

    public function testEcranDUnModuleSansType(): void
    {
        $this->connecter('dleroy');
        [, $r] = $this->envoyer('', 1, $this->choix($this->lire(1), ['']));
        $m = $this->em()->find(Module::class, $r['crees'][0]);
        $this->client->request('GET', "/modules/{$m->getId()}");
        self::assertResponseIsSuccessful();
        self::assertPageTitleContains('Encadrement pédagogique (projet) — La planif');
        $e = $this->etat($m);
        self::assertSame([[], [], true], [$e['types'], $e['elements'][0]['heures'], $e['identite']['horsPresence']]);
        $this->client->request('GET', '/modules');
        self::assertResponseIsSuccessful();
    }

    public function testModuleCommunOuJumeaux(): void
    {
        $r307 = $this->em()->getRepository(ElementMaquette::class)->findOneBy(['code' => 'R3.07']);
        $this->partager($r307, ['S3 D FI', 'S3 A FI'], ['TD']); // les TD de R3.07 sont communs, portés par le parcours D
        $m = $this->module('SQL');
        $this->em()->flush();
        $this->connecter('dleroy');
        self::assertSame(200, $this->json("/modules/{$m->getId()}/supprimer", ['perte' => ['seances' => 0, 'semaines' => 0, 'enseignants' => ['F. Garnier'], 'remarques' => 0]])[0]);
        $this->modifierPromo('S3 A FA', EtatPromotion::Verrouillee);

        $etat = $this->lire(3);
        $l = array_column($etat['elements'], null, 'code')['R3.07'];
        self::assertSame([['TD', true], ['TP', false]], array_map(static fn ($t) => [$t['nature'], $t['ensemble']], $l['types']));
        [, $r] = $this->envoyer('', 3, $this->choix($etat, ['R3.07']));
        self::assertCount(1, $r['crees']);
        $m = $this->em()->find(Module::class, $r['crees'][0]);
        [$td, $tp] = $m->getTypesSeance()->getValues();
        self::assertSame([true, 'S3 D FI', false, null], [$td->isReunirPromotions(), $td->getPromotionPorteuse()->getNomCourt(), $tp->isReunirPromotions(), $tp->getPromotionPorteuse()]);
        self::assertSame(3, $tp->getNombreGroupes(), 'groupes des deux promotions additionnés');

        // un module par promotion : jumeaux du premier, sans séances réunies
        [, $r] = $this->envoyer('/annuler', 3, ['modules' => $r['crees']]);
        self::assertSame(1, $r['retires']);
        [, $r] = $this->envoyer('', 3, $this->choix($r['etat'], ['R3.07'], true));
        self::assertCount(2, $r['crees']);
        [$a, $b] = array_map(fn ($id) => $this->em()->find(Module::class, $id), $r['crees']);
        self::assertSame([null, $a->getId()], [$a->getJumeauDe(), $b->getJumeauDe()->getId()]);
        self::assertSame(['S3 A FI', 'S3 D FI'], [$a->getPromotions()->first()->getNomCourt(), $b->getPromotions()->first()->getNomCourt()]);
    }

    /** Les étapes de ces promotions partagent ces types ; la première porte. */
    private function partager(ElementMaquette $el, array $promos, array $types): void
    {
        $el->ajouterPartage($partage = (new Partage($el, $this->promo($promos[0])->getEtape()))->setTypesCommuns($types));
        foreach ($promos as $p) {
            $el->dans($this->promo($p)->getEtape())->setPartage($partage);
        }
    }

    /** Un même numéro, deux partages : le module de l'initial suit celui de l'initial, celui des alternants le leur. */
    public function testChaqueModuleSuitLePartageDeSesEtapes(): void
    {
        $r307 = $this->em()->getRepository(ElementMaquette::class)->findOneBy(['code' => 'R3.07']);
        $this->partager($r307, ['S3 A FI', 'S3 D FI'], ['TD']);
        $this->partager($r307, ['S3 D FA', 'S3 A FA'], ['TD', 'TP']);
        $m = $this->module('SQL');
        $this->em()->flush();
        $this->connecter('dleroy');
        self::assertSame(200, $this->json("/modules/{$m->getId()}/supprimer", ['perte' => ['seances' => 0, 'semaines' => 0, 'enseignants' => ['F. Garnier'], 'remarques' => 0]])[0]);
        $this->modifierPromo('S3 D FA', EtatPromotion::Ouverte);
        // les quatre promotions ne suivent pas le même partage : ensemble, rien n'est commun
        self::assertSame([['TD', false], ['TP', false]], array_map(static fn ($t) => [$t['nature'], $t['ensemble']], array_column($this->lire(3)['elements'], null, 'code')['R3.07']['types']));
        foreach ([[['S3 A FI', 'S3 D FI'], [true, 'S3 A FI'], [false, null]], [['S3 A FA', 'S3 D FA'], [true, 'S3 D FA'], [true, 'S3 D FA']]] as [$promos, $td, $tp]) {
            $demande = $this->choix($this->lire(3), ['R3.07']);
            $demande['elements'][0]['promotions'] = array_map(fn ($p) => $this->promo($p)->getId(), $promos);
            [, $r] = $this->envoyer('', 3, $demande);
            $m = $this->em()->find(Module::class, $r['crees'][0]);
            self::assertSame([$td, $tp], $m->getTypesSeance()->map(static fn (TypeSeance $t) => [$t->isReunirPromotions(), $t->getPromotionPorteuse()?->getNomCourt()])->getValues());
        }
    }

    public function testDroitSurUnSeulPole(): void
    {
        $this->connecter('fgarnier');
        $etat = $this->lire(1);
        self::assertSame([true, false, ['Données']], [$etat['peut'], $etat['tout'], array_column($etat['poles'], 'nom')]);
        self::assertSame(403, $this->envoyer('', 1, $this->choix($etat, ['R1.03'], false, $this->pole('Développement')->getId()))[0]);
        self::assertSame(403, $this->envoyer('', 1, $this->choix($etat, ['R1.03']))[0], 'sans pôle');
        [$statut, $r] = $this->envoyer('', 1, $this->choix($etat, ['R1.03'], false, $this->pole('Données')->getId()));
        self::assertSame(200, $statut);
        self::assertCount(1, $r['crees']);
        // une autre formation : rien
        self::assertSame(403, $this->envoyer('', 5, ['nom' => 'X', 'promotions' => [$this->promo('LP DW FA')->getId()]], 'LP Développement web')[0]);
    }

    public function testSansDroitNiAnneeClose(): void
    {
        $this->connecter('adurand'); // lecture du département
        $etat = $this->lire(1);
        self::assertFalse($etat['peut']);
        self::assertSame(403, $this->envoyer('', 1, $this->choix($etat))[0]);
        self::assertSame(403, $this->envoyer('/hors-maquette', 1, ['nom' => 'X', 'promotions' => [$this->promo('S1 FI')->getId()]])[0]);
        self::assertSame(403, $this->envoyer('/jumeau', 3, ['module' => $this->module('Dév web')->getId(), 'promotion' => $this->promo('S3 A FA')->getId()])[0]);
        $this->client->request('GET', '/modules');
        self::assertSelectorNotExists('.lm-creer');
        self::assertSame(403, $this->json('/modules/creer', ['formation' => 1, 'semestre' => 1], 'faux')[0]);

        $this->connecter('dleroy');
        $this->client->request('GET', '/modules');
        self::assertSelectorExists('.lm-creer');
        $this->em()->getRepository(Annee::class)->findOneBy(['parDefaut' => true])->setEtat(EtatAnnee::Close);
        $this->em()->flush();
        self::assertFalse($this->lire(1)['peut']);
        self::assertSame(403, $this->envoyer('', 1, $this->choix($etat))[0]);
        self::assertSame(403, $this->json("/modules/{$this->module('SQL')->getId()}/supprimer", ['perte' => null])[0]);
    }

    public function testHorsMaquette(): void
    {
        $this->connecter('dleroy');
        $s3 = [$this->promo('S3 A FI')->getId(), $this->promo('S3 D FI')->getId()];
        [$statut, $r] = $this->envoyer('/hors-maquette', 3, ['nom' => ' Événements divers ', 'promotions' => $s3]);
        self::assertSame(200, $statut);
        $m = $this->em()->find(Module::class, $r['crees'][0]);
        self::assertSame(['Événements divers', 'Événements divers', 0, 2], [$m->getNomUsuel(), $m->getNomEmploiDuTemps(), $m->getElements()->count(), $m->getPromotions()->count()]);
        self::assertTrue(array_column($r['etat']['modules'], 'horsMaquette', 'nom')['Événements divers']);
        foreach ([[['nom' => 'evenements DIVERS', 'promotions' => $s3], 'porte déjà ce nom'], [['nom' => '', 'promotions' => $s3], 'libellé'], [['nom' => 'X', 'promotions' => []], 'au moins une promotion'], [['nom' => 'X', 'promotions' => [$this->promo('S1 FI')->getId()]], 'au moins une promotion'], [['nom' => str_repeat('x', 61), 'promotions' => $s3], '60 caractères']] as [$corps, $attendu]) {
            [$statut, $r] = $this->envoyer('/hors-maquette', 3, $corps);
            self::assertSame(422, $statut);
            self::assertStringContainsString($attendu, $r['erreur']);
        }
        self::assertSame(403, $this->envoyer('/hors-maquette', 3, ['nom' => 'X', 'promotions' => [$this->promo('S3 D FA')->getId()]])[0], 'verrouillée');
    }

    public function testNomEmploiDuTempsDejaPris(): void
    {
        $this->connecter('dleroy');
        $this->module('Initiation au dév.')->setNomEmploiDuTemps("R1.03 Introduction à l'architecture des ordinateurs");
        $this->em()->flush();
        [, $r] = $this->envoyer('', 1, $this->choix($this->lire(1), ['R1.03']));
        self::assertSame("R1.03 Introduction à l'architecture des ordinateurs 2", $this->em()->find(Module::class, $r['crees'][0])->getNomEmploiDuTemps());
    }

    public function testJumeau(): void
    {
        $this->connecter('dleroy');
        $source = $this->module('SQL'); // S3 A FI et S3 A FA
        $l = array_column($this->lire(3)['modules'], null, 'nom');
        self::assertSame(['S3 D FI'], array_column($l['SQL']['jumeauPour'], 'nom'), 'S3 D FA est verrouillée');
        self::assertFalse($l['Cybersécurité (option)']['jumeler'] && array_diff(array_column($l['Cybersécurité (option)']['jumeauPour'], 'nom'), ['S3 A FA']), 'seulement pour une promotion que l\'élément concerne');
        [$statut, $r] = $this->envoyer('/jumeau', 3, ['module' => $source->getId(), 'promotion' => $this->promo('S3 D FI')->getId()]);
        self::assertSame(200, $statut);
        $j = $this->em()->find(Module::class, $r['crees'][0]);
        self::assertSame([$source->getId(), 'Données', ['F. Garnier'], ['S3 D FI']], [$j->getJumeauDe()->getId(), $j->getPole()->getNom(), $j->getEnseignants()->map(static fn (EnseignantModule $e) => $e->getNomCourt())->getValues(), $j->getPromotions()->map(static fn (Promotion $p) => $p->getNomCourt())->getValues()]);
        self::assertSame(['TD', 'TP standard'], $j->getTypesSeance()->map(static fn (TypeSeance $t) => $t->getDecoupages()->first()->getDecoupage()->getNom())->getValues());
        self::assertCount(2, $j->getEnseignants()->first()->getTypesAssures());
        self::assertSame(409, $this->envoyer('/jumeau', 3, ['module' => $source->getId(), 'promotion' => $this->promo('S3 D FI')->getId()])[0], 'déjà fait');
        self::assertSame(409, $this->envoyer('/jumeau', 3, ['module' => $this->module('Cybersécurité (option)')->getId(), 'promotion' => $this->promo('S3 D FI')->getId()])[0], 'élément du parcours A');
    }

    public function testAnnulerSeulementCeQuOnVientDeCreer(): void
    {
        $this->connecter('dleroy');
        self::assertSame(403, $this->envoyer('/annuler', 3, ['modules' => [$this->module('SQL')->getId()]])[0]);
        [, $r] = $this->envoyer('', 1, $this->choix($this->lire(1), ['R1.03']));
        $m = $this->em()->find(Module::class, $r['crees'][0]);
        $m->incrementerVersionEntete(); // quelqu'un a changé l'entête
        $this->em()->flush();
        self::assertSame(409, $this->envoyer('/annuler', 1, ['modules' => $r['crees']])[0]);
        self::assertNotNull($this->module("Introduction à l'architecture des ordinateurs"));
    }

    public function testMaquetteOuPromotionsAbsentes(): void
    {
        $this->connecter('dleroy');
        $e = $this->lire(2);
        self::assertSame([[], ['BUT Informatique 2022'], []], [$e['promotions'], $e['maquettes'], $e['elements']]);
        $this->connecter('ilambert');
        $e = $this->lire(1, 'BUT GEA');
        self::assertSame([[], [], [1, 2, 3, 4, 5, 6]], [$e['promotions'], $e['maquettes'], $e['semestres']]);
    }

    public function testSupprimerUnModule(): void
    {
        $em = $this->em();
        $m = $this->module('Dév web');
        $id = $m->getId();
        $em->persist(new Affectation($this->personne('groux'), $m->getAnnee(), DomaineDroit::Planification, $m, true, $this->personne('dleroy')));
        $em->persist(new Presence($m, $this->personne('bmartin')));
        $this->module('Atelier web')->setJumeauDe($m);
        $em->flush();
        $nombre = fn (string $dql) => (int) $this->em()->createQuery("SELECT COUNT(x) FROM $dql")->setParameter('m', $id)->getSingleScalarResult();

        foreach (['adurand', 'fgarnier', 'groux'] as $login) { // y enseigner, un autre pôle, ou un droit sur le seul module ne suffisent pas
            $this->connecter($login);
            $this->client->request('GET', "/modules/$id/suppression");
            self::assertResponseStatusCodeSame(403);
            self::assertSame(403, $this->json("/modules/$id/supprimer", ['perte' => null])[0]);
        }
        $this->connecter('dleroy');
        $this->client->request('GET', "/modules/$id/suppression");
        $perte = json_decode($this->client->getResponse()->getContent(), true)['perte'];
        self::assertSame([93, 12, ['A. Durand', 'B. Martin', 'C. Petit'], 2], array_values($perte));
        [$statut, $r] = $this->json("/modules/$id/supprimer", ['perte' => ['seances' => 1] + $perte]);
        self::assertSame([409, $perte], [$statut, $r['perte']], 'la planification a changé depuis la confirmation');
        self::assertSame(200, $this->json("/modules/$id/supprimer", ['perte' => $perte])[0]);

        self::assertNull($this->em()->find(Module::class, $id));
        foreach ([EnseignantModule::class, TypeSeance::class, ModuleElement::class, SemaineModule::class, Presence::class, Affectation::class] as $c) {
            self::assertSame(0, $nombre("$c x WHERE x.module = :m"), $c);
        }
        $orphelins = static fn (string $c, string $champ, string $de) => "SELECT COUNT(*) FROM $c WHERE $champ NOT IN (SELECT id FROM $de)";
        $cx = $this->em()->getConnection();
        foreach ([['case_seance', 'enseignant_id', 'enseignant_module'], ['case_seance', 'type_seance_id', 'type_seance'], ['type_seance_decoupage', 'type_seance_id', 'type_seance'], ['enseignant_module_type', 'type_seance_id', 'type_seance'], ['module_promotion', 'module_id', 'module']] as $x) {
            self::assertSame(0, (int) $cx->fetchOne($orphelins(...$x)), implode(' ', $x));
        }
        self::assertGreaterThan(0, $this->em()->getRepository(CaseSeance::class)->count([]), 'les autres modules gardent leurs séances');
        self::assertNull($this->module('Atelier web')->getJumeauDe());
        $j = $this->em()->getRepository(Modification::class)->findOneBy(['objet' => "mod-$id"]);
        self::assertSame(['suppression', 'R3.01 Dév web', '93 séance(s) sur 12 semaine(s) ; A. Durand, B. Martin, C. Petit'], [$j->getChamp(), $j->getNomObjet(), $j->getAvant()]);
        $this->client->request('GET', '/modules');
        self::assertSelectorTextContains('.message.info', 'Dév web');
    }

    public function testUnePromotionVerrouilleeRefuseLaSuppression(): void
    {
        $this->modifierPromo('S3 A FI', EtatPromotion::Verrouillee);
        $this->connecter('dleroy');
        $id = $this->module('Dév web')->getId();
        $this->client->request('GET', "/modules/$id");
        self::assertSelectorNotExists('#suppr-btn');
        [$statut, $r] = $this->json("/modules/$id/supprimer", ['perte' => null]);
        self::assertSame(403, $statut);
        self::assertStringContainsString('S3 A FI est verrouillée', $r['erreur']);
    }

    public function testRienNeSEcritDansUneAnneeQueLEcranNeMontrePas(): void
    {
        $this->connecter('dleroy');
        [$statut, $r] = $this->json('/modules/creer', ['annee' => '2027-2028', 'formation' => 1, 'semestre' => 3, 'choix' => []]);
        self::assertSame(409, $statut);
        self::assertStringContainsString('2026-2027', $r['erreur']);
    }
}
