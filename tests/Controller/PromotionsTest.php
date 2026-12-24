<?php

namespace App\Tests\Controller;

use App\Entity\Affectation;
use App\Entity\Annee;
use App\Entity\CaseSeance;
use App\Entity\ChoixMaquette;
use App\Entity\Decoupage;
use App\Entity\ElementMaquette;
use App\Entity\Etape;
use App\Entity\Formation;
use App\Entity\Maquette;
use App\Entity\Modification;
use App\Entity\Promotion;
use App\Entity\TypeSeance;
use App\Entity\VolumeMaximal;
use App\Enum\DomaineDroit;
use App\Enum\EtatAnnee;
use App\Enum\EtatPromotion;
use App\Enum\Modalite;
use App\Tests\AvecDonneesDeDemo;

/** Promotions (UC-15) : maquette de chaque semestre, création, champs, état, suppression, découpages, calendrier, volume ; droits, conflits, annulation. */
class PromotionsTest extends AvecDonneesDeDemo
{
    /** L'écran envoie l'année qu'il affiche. */
    protected function json(string $url, array $corps, string $jeton = 'csrf-token'): array
    {
        return parent::json($url, $corps + ['annee' => '2026-2027'], $jeton);
    }

    private function promo(string $court): ?Promotion
    {
        return $this->em()->getRepository(Promotion::class)->findOneBy(['nomCourt' => $court]);
    }

    private function but(): Formation
    {
        return $this->em()->getRepository(Formation::class)->findOneBy(['nom' => 'BUT Informatique']);
    }

    private function maquette(string $nom): Maquette
    {
        return $this->em()->getRepository(Maquette::class)->findOneBy(['nom' => $nom]);
    }

    private function etape(string $lib): Etape
    {
        return $this->em()->getRepository(Etape::class)->findOneBy(['libelle' => $lib]);
    }

    private function decoupage(Promotion $p, string $nom): Decoupage
    {
        return $this->em()->getRepository(Decoupage::class)->findOneBy(['promotion' => $p, 'nom' => $nom]);
    }

    private function dansEtat(array $r, string $formation = 'BUT Informatique'): array
    {
        return array_values(array_filter($r['etat']['formations'], static fn ($f) => $f['nom'] === $formation))[0];
    }

    private function ligne(string $etape, int $s, string $nom, array $plus = []): array
    {
        return $plus + ['etape' => (string) $this->etape($etape)->getId(), 's' => (string) $s, 'nom' => $nom, 'effectif' => '20', 'hp' => '', 'sur' => ''];
    }

    private function creer(array ...$lignes): array
    {
        return $this->json('/promotions/creer', ['formation' => 'for-' . $this->but()->getId(), 'lignes' => $lignes]);
    }

    private function champ(Promotion $p, string $champ, string $avant, string $valeur): array
    {
        return $this->json('/promotions/champ', ['id' => (string) $p->getId(), 'champ' => $champ, 'avant' => $avant, 'valeur' => $valeur]);
    }

    private function decouper(Promotion $p, array $c): array
    {
        return $this->json('/promotions/decoupages', ['page' => (string) $p->getId()] + $c);
    }

    private function choisir(int $semestre, string $avant, string $valeur, bool $confirme = false): array
    {
        return $this->json('/promotions/maquette', ['formation' => 'for-' . $this->but()->getId(), 'semestre' => (string) $semestre, 'avant' => $avant, 'valeur' => $valeur, 'confirme' => $confirme ? '1' : '']);
    }

    private function annuler(array $r, ?Promotion $page = null): array
    {
        self::assertArrayHasKey('annuler', $r);

        return $this->json('/promotions/annuler', ['jeton' => $r['annuler']] + ($page ? ['page' => (string) $page->getId()] : []));
    }

    // ---------- créer ----------

    public function testCreerDepuisLaMaquette(): void
    {
        $this->connecter('dleroy');
        [$statut, $r] = $this->creer($this->ligne('BUT 2 parcours A initial', 4, 'BUT Info S4 A', ['hp' => 'S4A']), $this->ligne('BUT 2 parcours D alternance', 4, 'BUT Info S4 D alt'));
        self::assertSame(200, $statut, json_encode($r));
        $p = $this->em()->find(Promotion::class, $r['creees'][0]);
        self::assertSame(['BUT Info S4 A', 'S4 A FI', 4, 'A', Modalite::Initial, EtatPromotion::Ouverte, 20, 'S4A', 33.0], [$p->getLibelle(), $p->getNomCourt(), $p->getSemestre(), $p->getParcours(), $p->getModalite(), $p->getEtat(), $p->getEffectif(), $p->getCodeHyperplanning(), $p->getVolumeMaximal()]);
        self::assertSame(['CM' => ['Promo'], 'TD' => ['TD1', 'TD2'], 'TP' => ['TP1', 'TP2', 'TP3', 'TP4']], array_combine(
            $p->getDecoupages()->map(static fn (Decoupage $d) => $d->getNom())->getValues(),
            $p->getDecoupages()->map(static fn (Decoupage $d) => $d->getGroupes()->map(static fn ($g) => $g->getLibelle())->getValues())->getValues(),
        ), 'les nombres de groupes de l\'étape');
        self::assertCount(52, $p->getSemaines());
        self::assertTrue($p->getSemaines()->forAll(static fn ($i, $s) => $s->aCours()), 'toutes les semaines cochées');

        // annuler : les promotions disparaissent, une seule fois
        self::assertSame(200, $this->annuler($r)[0]);
        self::assertNull($this->promo('S4 A FI'));
        self::assertSame(409, $this->annuler($r)[0]);
    }

    public function testCreationRefusee(): void
    {
        $this->connecter('dleroy');
        [$statut, $r] = $this->creer($this->ligne('BUT 2 parcours A initial', 4, 'Nouvelle'), $this->ligne('BUT 2 parcours A initial', 3, 'Autre'));
        self::assertSame(422, $statut);
        self::assertSame(1, $r['ligne']);
        self::assertStringContainsString('existe déjà en 2026-2027 : BUT Info S3 parcours A initial', $r['erreur']);
        self::assertSame($this->promo('S3 A FI')->getId(), $r['ouvrir']);
        self::assertNull($this->promo('S4 A FI'), 'tout ou rien');
        self::assertSame('effectif', $this->creer($this->ligne('BUT 2 parcours A initial', 4, 'x', ['effectif' => 'dix']))[1]['champ']);
        self::assertSame('nom', $this->creer($this->ligne('BUT 2 parcours A initial', 4, ''))[1]['champ']);
        self::assertSame('nom', $this->creer($this->ligne('BUT 2 parcours A initial', 4, 'but info s3 parcours a INITIAL'))[1]['champ'], 'nom déjà pris');
        // une étape qui n'est pas dans la maquette choisie, ou pas dans ce semestre
        self::assertSame(409, $this->creer($this->ligne('BUT 2 parcours A initial', 5, 'x'))[0]);
        self::assertSame(400, $this->json('/promotions/creer', ['formation' => 'for-' . $this->but()->getId(), 'lignes' => ['x']])[0]);
        self::assertSame(400, $this->creer()[0]);
    }

    public function testPublicQuiSeRecouvre(): void
    {
        $em = $this->em();
        $m = $this->maquette('BUT Informatique 2022');
        $m->ajouterEtape((new Etape($m, 'BUT 2 parcours A tous', [3, 4]))->setParcours('A')->setModalite(Modalite::Commune)->setRang(20));
        $em->flush();
        $this->connecter('dleroy');
        [, $r] = $this->creer($this->ligne('BUT 2 parcours A tous', 3, 'Tous'));
        self::assertTrue($r['recouvre']);
        self::assertStringContainsString('recouvre BUT Info S3 parcours A', $r['erreur']);
        [$statut, $r] = $this->creer($this->ligne('BUT 2 parcours A tous', 3, 'Tous', ['sur' => '1']));
        self::assertSame(200, $statut);
        self::assertSame('S3 A', $this->em()->find(Promotion::class, $r['creees'][0])->getNomCourt());
        // l'écran le signale avant : la ligne n'est pas cochée
        $l = array_values(array_filter($this->dansEtat($r)['publics'], static fn ($x) => 4 === $x['s'] && 'commune' === $x['modalite']))[0];
        self::assertSame('', $l['recouvre'], 'rien au semestre 4');
    }

    // ---------- maquette d'un semestre ----------

    public function testChangerLaMaquetteRattacheLesModules(): void
    {
        $em = $this->em();
        [$m22, $m26] = [$this->maquette('BUT Informatique 2022'), $this->maquette('BUT Informatique 2026')];
        $ancien = $em->getRepository(ElementMaquette::class)->findOneBy(['maquette' => $m22, 'code' => 'R1.01']);
        $e = $m26->getEtapes()->first();
        $copie = (new ElementMaquette($m26, 'R1.01', 'Initiation au développement', $ancien->getNature()))->setCopieDe($ancien);
        $copie->ajouterEtape((new \App\Entity\ElementEtape($copie, $e, 1))->setCodeApogee('N101'));
        $m26->ajouterElement($copie);
        $em->flush();
        [$v22, $v26] = [(string) $m22->getId(), (string) $m26->getId()];

        $this->connecter('dleroy');
        [$statut, $r] = $this->choisir(1, $v22, $v26);
        self::assertSame(422, $statut, 'à confirmer');
        self::assertSame([1, 1, ['Gestion des organisations (R1.08)'], []], [$r['confirmer']['promotions'], $r['confirmer']['modules'], $r['confirmer']['sans'], $r['confirmer']['restent']]);
        self::assertSame('BUT Informatique 2022', $this->promo('S1 FI')->getMaquette()->getNom(), 'rien n\'est fait');

        [$statut, $r] = $this->choisir(1, $v22, $v26, true);
        self::assertSame(200, $statut);
        self::assertStringContainsString('Sans correspondance, à revoir : Gestion des organisations (R1.08)', $r['message']);
        $this->em()->clear();
        self::assertSame('BUT Informatique 2026', $this->promo('S1 FI')->getMaquette()->getNom());
        $lien = $this->module('Initiation au dév.')->getElements()->first();
        self::assertSame(['BUT Informatique 2026', 'N101'], [$lien->getElement()->getMaquette()->getNom(), $lien->getCodeApogee()], 'élément « copié de »');
        self::assertSame('BUT Informatique 2022', $this->module('Gestion des organisations')->getElements()->first()->getElement()->getMaquette()->getNom());
    }

    public function testAnnulerLeChangementDeMaquette(): void
    {
        [$v22, $v26] = [(string) $this->maquette('BUT Informatique 2022')->getId(), (string) $this->maquette('BUT Informatique 2026')->getId()];
        $this->connecter('dleroy');
        [, $r] = $this->choisir(1, $v22, $v26, true);
        [$statut, $r] = $this->annuler($r);
        self::assertSame(200, $statut, json_encode($r['erreur'] ?? ''));
        self::assertSame($v22, $this->dansEtat($r)['choix']['1']);
        $this->em()->clear();
        self::assertSame('BUT Informatique 2022', $this->promo('S1 FI')->getMaquette()->getNom());
        // la maquette 2026 n'a que les semestres 1 et 2
        self::assertSame(422, $this->choisir(3, $v22, $v26)[0]);
        // un semestre qui a des promotions garde une maquette ; sans promotion, elle peut se retirer
        self::assertSame(422, $this->choisir(1, $v22, '')[0]);
        self::assertSame(200, $this->choisir(2, $v22, '')[0]);
        // quelqu'un d'autre l'a changée
        [$statut, $r] = $this->choisir(2, $v22, $v26);
        self::assertSame(409, $statut);
        self::assertStringContainsString('par Damien Leroy', $r['erreur']);
        self::assertSame(422, $this->creer($this->ligne('BUT 1', 2, 'x'))[0], 'semestre sans maquette');
    }

    /** Une promotion sans étape pour son public dans la nouvelle maquette garde la sienne ; une promotion verrouillée bloque le changement. */
    public function testPromotionsQuiNePassentPas(): void
    {
        $em = $this->em();
        $m = new Maquette($this->but(), 'BUT Informatique 2028', 3);
        $m->ajouterEtape((new Etape($m, 'BUT 2 A', [3, 4]))->setParcours('A')->setModalite(Modalite::Initial));
        $em->persist($m);
        $em->flush();
        [$v22, $v28] = [(string) $this->maquette('BUT Informatique 2022')->getId(), (string) $m->getId()];
        $this->connecter('dleroy');
        [$statut, $r] = $this->choisir(3, $v22, $v28, true);
        self::assertSame(422, $statut);
        self::assertStringContainsString('verrouillée', $r['erreur']);
        $this->promo('S3 D FA')->setEtat(EtatPromotion::Ouverte);
        $this->em()->flush();
        [$statut, $r] = $this->choisir(3, $v22, $v28, true);
        self::assertSame(200, $statut);
        self::assertStringContainsString('Gardent leur maquette, par exception', $r['message']);
        $parNom = array_column($this->dansEtat($r)['promotions'], null, 'court');
        self::assertSame([false, true, $v22], [$parNom['S3 A FI']['exception'], $parNom['S3 D FI']['exception'], $parNom['S3 D FI']['maquette']]);
        // « Dév web » est commun aux deux promotions : sans élément copié, il garde celui de 2022
        self::assertSame(200, $this->annuler($r)[0]);
        $this->em()->clear();
        self::assertFalse($this->promo('S3 D FI')->isMaquetteParException());
    }

    public function testExceptionPourUnePromotion(): void
    {
        $v26 = (string) $this->maquette('BUT Informatique 2026')->getId();
        $this->connecter('dleroy');
        $id = (string) $this->promo('S1 FI')->getId();
        [$statut, $r] = $this->json('/promotions/maquette', ['id' => $id, 'avant' => '', 'valeur' => $v26]);
        self::assertSame(200, $statut);
        self::assertStringContainsString('2026, par exception', $r['message']);
        self::assertTrue($this->dansEtat($r)['promotions'][0]['exception']);
        [$statut, $r] = $this->json('/promotions/maquette', ['id' => $id, 'avant' => $v26, 'valeur' => '']);
        self::assertSame(200, $statut);
        self::assertFalse($this->dansEtat($r)['promotions'][0]['exception']);
        self::assertSame(422, $this->json('/promotions/maquette', ['id' => (string) $this->promo('S3 A FI')->getId(), 'avant' => '', 'valeur' => $v26])[0], 'aucune étape pour ce public');
    }

    public function testReprendreLesChoixDeLAnneePrecedente(): void
    {
        $em = $this->em();
        $a = $em->getRepository(Annee::class)->findOneBy(['code' => '2026-2027']);
        $suivante = $em->getRepository(Annee::class)->findOneBy(['code' => '2027-2028']);
        $a->setParDefaut(false);
        $suivante->setParDefaut(true);
        $em->persist(new Affectation($this->personne('dleroy'), $suivante, DomaineDroit::Planification, $this->but(), true, $this->personne('ilambert'), new \DateTimeImmutable('2026-08-01')));
        $em->persist(new ChoixMaquette($this->but(), $suivante, 1, $this->maquette('BUT Informatique 2026')));
        $em->flush();
        $this->connecter('dleroy');
        [$statut, $r] = $this->json('/promotions/maquette', ['annee' => '2027-2028', 'reprendre' => '1', 'formation' => 'for-' . $this->but()->getId()]);
        self::assertSame(200, $statut);
        self::assertStringContainsString('Choix de 2026-2027 repris', $r['message']);
        $f = $this->dansEtat($r);
        self::assertCount(6, $f['choix']);
        self::assertSame((string) $this->maquette('BUT Informatique 2026')->getId(), $f['choix']['1'], 'le choix déjà fait reste');
        self::assertCount(1, $this->dansEtat($this->json('/promotions/annuler', ['annee' => '2027-2028', 'jeton' => $r['annuler']])[1])['choix']);
    }

    // ---------- tableau ----------

    public function testChampsEtConflits(): void
    {
        $this->connecter('dleroy');
        $p = $this->promo('S5 A FI');
        self::assertSame(200, $this->champ($p, 'effectif', '40', '42')[0]);
        [$statut, $r] = $this->champ($p, 'effectif', '40', '45');
        self::assertSame([409, '42'], [$statut, $r['actuel']]);
        self::assertSame(422, $this->champ($p, 'effectif', '42', '-3')[0]);
        self::assertSame(422, $this->champ($p, 'libelle', $p->getLibelle(), 'BUT Info S1 initial')[0], 'nom unique dans la formation');
        self::assertSame(422, $this->champ($p, 'nomCourt', 'S5 A FI', 's1 fi')[0], 'nom court unique dans l\'année');
        self::assertSame(400, $this->champ($p, 'etape', '', '1')[0]);
        $j = $this->em()->getRepository(Modification::class)->findOneBy(['objet' => 'pro-' . $p->getId()]);
        self::assertSame(['effectif', '40', '42', '2026-2027'], [$j->getChamp(), $j->getAvant(), $j->getApres(), $j->getAnnee()->getCode()]);
    }

    public function testVolumeMaximalEnCascade(): void
    {
        $em = $this->em();
        $a = $em->getRepository(Annee::class)->findOneBy(['parDefaut' => true]);
        $em->persist(new VolumeMaximal($a, 'for-' . $this->but()->getId(), '31.5'));
        $em->flush();
        $p = $this->promo('S5 A FI');
        $this->connecter('dleroy');
        self::assertSame(200, $this->champ($p, 'volume', '', '28,5')[0]);
        $this->em()->clear();
        self::assertSame(28.5, $this->promo('S5 A FI')->getVolumeMaximal());
        self::assertSame(28.5, $this->em()->getRepository(VolumeMaximal::class)->findOneBy(['noeud' => 'pro-' . $p->getId()])->getValeur());
        self::assertSame(200, $this->champ($p, 'volume', '28,5', '')[0]);
        $this->em()->clear();
        self::assertSame(31.5, $this->promo('S5 A FI')->getVolumeMaximal(), 'hérité de la formation');
        self::assertSame(422, $this->champ($p, 'volume', '', 'beaucoup')[0]);
    }

    public function testOuvrirEtFermerEnLot(): void
    {
        $this->connecter('dleroy');
        $ids = implode(',', array_map(fn (string $c) => $this->promo($c)->getId(), ['S1 FI', 'S3 A FI', 'S3 D FI']));
        [$statut, $r] = $this->json('/promotions/etat', ['ids' => $ids, 'etat' => 'fermée']);
        self::assertSame(200, $statut);
        self::assertStringStartsWith('2 promotions fermées à la modification, 1 l\'était déjà.', $r['message']);
        self::assertSame(200, $this->annuler($r)[0]);
        $this->em()->clear();
        self::assertSame([EtatPromotion::Fermee, EtatPromotion::Ouverte], [$this->promo('S1 FI')->getEtat(), $this->promo('S3 A FI')->getEtat()]);
        self::assertSame(403, $this->json('/promotions/etat', ['ids' => (string) $this->promo('S3 D FA')->getId(), 'etat' => 'ouverte'])[0], 'verrouillée');
        self::assertSame(400, $this->json('/promotions/etat', ['ids' => $ids, 'etat' => 'verrouillée'])[0], 'itération 7');
    }

    public function testSupprimerUnePromotionVide(): void
    {
        $this->connecter('dleroy');
        [$statut, $r] = $this->json('/promotions/supprimer', ['id' => (string) $this->promo('S5 A FI')->getId()]);
        self::assertSame(422, $statut);
        self::assertStringContainsString('1 module rattaché (Économie durable)', $r['erreur']);
        $this->promo('S3 D FA')->setEtat(EtatPromotion::Ouverte);
        $this->em()->flush();
        $p = $this->promo('S3 D FA');
        self::assertSame(200, $this->champ($p, 'volume', '', '20')[0]);
        [$statut, $r] = $this->json('/promotions/supprimer', ['id' => (string) $p->getId()]);
        self::assertSame(200, $statut, json_encode($r['erreur'] ?? ''));
        self::assertNull($this->promo('S3 D FA'));
        self::assertSame(0, $this->em()->getRepository(VolumeMaximal::class)->count(['noeud' => 'pro-' . $p->getId()]));
        self::assertSame(200, $this->annuler($r)[0]);
        $x = $this->promo('S3 D FA');
        self::assertSame([5, 22, 20.0, 'S3D-FA', 'Période en entreprise'], [$x->getDecoupages()->count(), $x->getSemaines()->count(), $x->getVolumeMaximal(), $x->getCodeHyperplanning(), $x->getSemaines()->findFirst(static fn ($i, $s) => 'S41' === $s->getNumero())->getNote()]);
        self::assertSame(['S3D-FA-TD1'], $x->getDecoupages()->get(1)->getGroupes()->first()->getIdentifiantsHyperplanning());
    }

    // ---------- page d'une promotion ----------

    public function testChangerLeNombreDeGroupes(): void
    {
        $this->connecter('dleroy');
        $p = $this->promo('S3 A FI');
        $id = (string) $this->decoupage($p, 'TP dangereux')->getId();
        $version = $this->module('Dév web')->getVersionEntete();
        $c = ['action' => 'nombre', 'decoupage' => $id, 'avant' => '4', 'valeur' => '5'];
        [$statut, $r] = $this->decouper($p, $c);
        self::assertSame(422, $statut);
        self::assertCount(1, $r['confirmer']['effet'], 'un seul module a des séances sur ce découpage');
        $x = $r['confirmer']['effet'][0];
        // 48 séances de 3 h : 4 groupes (S3 A) et 2 (S3 D) avant, 5 et 2 après ; maquette : 24 h de TP
        self::assertEquals(['R3.01 — Dév web', 48, 24, 20.6, 7, 24, true], [$x['module'], $x['n'], $x['avant'], $x['apres'], $x['groupes'], $x['maquette'], $x['inegal']]);
        [$statut, $r] = $this->decouper($p, $c + ['confirme' => '1']);
        self::assertSame(200, $statut);
        $this->em()->clear();
        self::assertSame('TP5', $this->decoupage($this->promo('S3 A FI'), 'TP dangereux')->getGroupes()->last()->getLibelle());
        self::assertGreaterThan($version, $this->module('Dév web')->getVersionEntete(), 'un écran ouvert du module se recharge');
        self::assertSame(409, $this->decouper($p, $c + ['confirme' => '1'])[0], 'l\'écran montrait 4 groupes');
        self::assertSame(200, $this->annuler($r, $p)[0]);
        $this->em()->clear();
        self::assertCount(4, $this->decoupage($this->promo('S3 A FI'), 'TP dangereux')->getGroupes());
    }

    public function testSupprimerUnDecoupageUtilise(): void
    {
        $this->connecter('dleroy');
        $p = $this->promo('S3 A FI');
        $id = (string) $this->decoupage($p, 'TD')->getId();
        [$statut, $r] = $this->decouper($p, ['action' => 'supprimer', 'decoupage' => $id]);
        self::assertSame(422, $statut);
        self::assertCount(4, $r['confirmer']['effet']);
        [$statut, $r] = $this->decouper($p, ['action' => 'supprimer', 'decoupage' => $id, 'confirme' => '1']);
        self::assertSame(200, $statut, json_encode($r['erreur'] ?? ''));
        $this->em()->clear();
        $td = $this->em()->getRepository(TypeSeance::class)->findOneBy(['module' => $this->module('Dév web'), 'nature' => 'TD']);
        self::assertNull($td->decoupagePour($this->promo('S3 A FI')), 'à choisir dans le module');
        self::assertNotNull($td->decoupagePour($this->promo('S3 D FI')));
        self::assertSame(200, $this->annuler($r, $p)[0]);
        $this->em()->clear();
        $td = $this->em()->getRepository(TypeSeance::class)->findOneBy(['module' => $this->module('Dév web'), 'nature' => 'TD']);
        self::assertSame(['TD', 2], [$td->decoupagePour($this->promo('S3 A FI'))->getNom(), $td->decoupagePour($this->promo('S3 A FI'))->getGroupes()->count()]);
    }

    public function testCreerUnDecoupageEtSesIdentifiants(): void
    {
        $this->connecter('dleroy');
        $p = $this->promo('S3 A FI');
        self::assertSame(422, $this->decouper($p, ['action' => 'creer', 'nom' => 'td', 'nature' => 'TD', 'nombre' => '2'])[0], 'nom déjà pris');
        self::assertSame('nombre', $this->decouper($p, ['action' => 'creer', 'nom' => 'Projet', 'nature' => 'TD', 'nombre' => '0'])[1]['champ']);
        [$statut, $r] = $this->decouper($p, ['action' => 'creer', 'nom' => 'Projet', 'nature' => 'TD', 'nombre' => '2']);
        self::assertSame(200, $statut);
        $g = array_values(array_filter($r['etat']['decoupages'], static fn ($d) => 'Projet' === $d['nom']))[0]['groupes'];
        self::assertSame(['TD1', 'TD2'], array_column($g, 'libelle'));
        [, $r] = $this->decouper($p, ['action' => 'ajouter', 'groupe' => (string) $g[0]['id'], 'valeur' => 'S3A-P1']);
        self::assertSame(['S3A-P1'], array_values(array_filter($r['etat']['decoupages'], static fn ($d) => 'Projet' === $d['nom']))[0]['groupes'][0]['ids']);
        [$statut, $r] = $this->decouper($p, ['action' => 'ajouter', 'groupe' => (string) $g[1]['id'], 'valeur' => 'S3A-P1']);
        self::assertSame(422, $statut);
        self::assertStringContainsString('déjà donné à TD1', $r['erreur']);
        self::assertSame(422, $this->decouper($p, ['action' => 'libelle', 'groupe' => (string) $g[1]['id'], 'avant' => 'TD2', 'valeur' => 'TD1'])[0]);
        self::assertSame(404, $this->decouper($this->promo('S3 D FI'), ['action' => 'libelle', 'groupe' => (string) $g[1]['id'], 'avant' => 'TD2', 'valeur' => 'x'])[0], 'groupe d\'une autre promotion');
    }

    /** Les groupes choisis à la main dans la grille d'un module portent le nom du groupe : ils le suivent quand il change. */
    public function testLesGroupesChoisisSuiventLeurNom(): void
    {
        $em = $this->em();
        $p = $this->promo('S3 A FI');
        $g = $this->decoupage($p, 'TP dangereux')->getGroupes()->first();
        $t = $em->getRepository(TypeSeance::class)->findOneBy(['module' => $this->module('Dév web'), 'nature' => 'TP'], ['id' => 'ASC']);
        $c = $em->getRepository(CaseSeance::class)->findOneBy(['typeSeance' => $t]);
        $c->setGroupes(['1:S3A-TP1a', '1:S3A-TP1b']);
        $em->flush();
        $this->connecter('dleroy');
        self::assertSame(200, $this->decouper($p, ['action' => 'ajouter', 'groupe' => (string) $g->getId(), 'valeur' => 'S3A-X'])[0]);
        $this->em()->clear();
        self::assertSame(['1:S3A-TP1a + S3A-X', '1:S3A-TP1b'], $this->em()->find(CaseSeance::class, $c->getId())->getGroupes());
    }

    public function testRetirerUneSemaine(): void
    {
        $this->connecter('dleroy');
        $p = $this->promo('S3 A FI');
        $c = ['page' => (string) $p->getId(), 'lundi' => '2026-09-21', 'champ' => 'cours', 'avant' => '1', 'valeur' => '0'];
        [$statut, $r] = $this->json('/promotions/semaine', $c);
        self::assertSame(422, $statut);
        self::assertSame('S39', $r['confirmer']['num']);
        self::assertContains('Dév web', array_column($r['confirmer']['modules'], 'nom'));
        $n = $this->em()->getRepository(CaseSeance::class)->count([]);
        [$statut, $r] = $this->json('/promotions/semaine', $c + ['confirme' => '1']);
        self::assertSame(200, $statut);
        self::assertSame($n, $this->em()->getRepository(CaseSeance::class)->count([]), 'les séances sont gardées, à replacer');
        [$statut, $r] = $this->annuler($r, $p);
        self::assertSame(200, $statut);
        self::assertTrue(array_column($r['etat']['semaines'], null, 'lundi')['2026-09-21']['cours']);
        // une semaine sans séance : sans confirmation ; plafond propre ; semaine hors de l'année
        self::assertSame(200, $this->json('/promotions/semaine', ['lundi' => '2027-01-25'] + $c)[0]);
        [, $r] = $this->json('/promotions/semaine', ['lundi' => '2027-05-03', 'avant' => '0', 'valeur' => '1'] + $c);
        self::assertTrue(array_column($r['etat']['semaines'], null, 'lundi')['2027-05-03']['cours'], 'une semaine absente du calendrier s\'ajoute');
        self::assertSame(200, $this->json('/promotions/semaine', ['champ' => 'plafond', 'avant' => '', 'valeur' => '30'] + $c)[0]);
        self::assertSame(409, $this->json('/promotions/semaine', ['champ' => 'plafond', 'avant' => '', 'valeur' => '25'] + $c)[0]);
        self::assertSame(422, $this->json('/promotions/semaine', ['lundi' => '2030-01-07'] + $c)[0]);
    }

    // ---------- relecture du 24/12/2026 ----------

    private function verrouiller(string $court): void
    {
        $this->promo($court)->setEtat(EtatPromotion::Verrouillee);
        $this->em()->flush();
    }

    /** Un module commun dont une promotion est verrouillée ne change pas depuis une autre (1.2.9). */
    public function testModuleCommunDUnePromotionVerrouillee(): void
    {
        $this->connecter('dleroy');
        $p = $this->promo('S3 A FI');
        $id = (string) $this->decoupage($p, 'TD')->getId();
        // supprimé avant le verrou, l'annulation ne touche plus le module après
        [, $supprime] = $this->decouper($p, ['action' => 'supprimer', 'decoupage' => (string) $this->decoupage($p, 'TP dangereux')->getId(), 'confirme' => '1']);
        $this->verrouiller('S3 D FI');
        foreach ([['action' => 'nombre', 'avant' => '2', 'valeur' => '3'], ['action' => 'supprimer']] as $c) {
            [$statut, $r] = $this->decouper($p, $c + ['decoupage' => $id, 'confirme' => '1']);
            self::assertSame(403, $statut);
            self::assertMatchesRegularExpression('/le module « .+ » est aussi celui de BUT Info S3 parcours D initial, qui est verrouillée/', $r['erreur']);
        }
        self::assertSame(403, $this->annuler($supprime, $p)[0]);
        self::assertSame(403, $this->json('/promotions/semaine', ['page' => (string) $p->getId(), 'lundi' => '2026-09-21', 'champ' => 'cours', 'avant' => '1', 'valeur' => '0', 'confirme' => '1'])[0]);
        $this->em()->clear();
        self::assertCount(2, $this->decoupage($this->promo('S3 A FI'), 'TD')->getGroupes());
        // un découpage qu'aucun de ces modules n'utilise reste modifiable
        self::assertSame(200, $this->decouper($p, ['action' => 'nombre', 'decoupage' => (string) $this->decoupage($p, 'Contrôle')->getId(), 'avant' => '1', 'valeur' => '2'])[0]);
    }

    public function testMaquetteEtModuleCommunVerrouille(): void
    {
        $em = $this->em();
        [$m22, $but] = [$this->maquette('BUT Informatique 2022'), $this->but()];
        $m = new Maquette($but, 'BUT Informatique 2028', 3);
        $m->ajouterEtape((new Etape($m, 'BUT 2 A', [3, 4]))->setParcours('A')->setModalite(Modalite::Initial));
        $ancien = $em->getRepository(ElementMaquette::class)->findOneBy(['maquette' => $m22, 'code' => 'R3.01']);
        $m->ajouterElement((new ElementMaquette($m, 'R3.01', 'Développement web', $ancien->getNature()))->setCopieDe($ancien));
        $em->persist($m);
        $em->flush();
        $this->verrouiller('S3 D FI');
        $this->connecter('dleroy');
        [$statut, $r] = $this->json('/promotions/maquette', ['id' => (string) $this->promo('S3 A FI')->getId(), 'avant' => '', 'valeur' => (string) $m->getId()]);
        self::assertSame(403, $statut);
        self::assertStringContainsString('BUT Info S3 parcours D initial, qui est verrouillée', $r['erreur']);
        $this->em()->clear();
        self::assertSame('BUT Informatique 2022', $this->promo('S3 A FI')->getMaquette()->getNom());
    }

    /** « Annuler » une création ne supprime pas ce que quelqu'un y a saisi depuis. */
    public function testAnnulerUneCreationModifieeDepuis(): void
    {
        $gestes = [
            'identifiant' => fn (Promotion $p) => $this->decouper($p, ['action' => 'ajouter', 'groupe' => (string) $p->getDecoupages()->first()->getGroupes()->first()->getId(), 'valeur' => 'S4A']),
            'note' => fn (Promotion $p) => $this->json('/promotions/semaine', ['page' => (string) $p->getId(), 'lundi' => '2026-09-21', 'champ' => 'note', 'avant' => '', 'valeur' => 'Forum']),
            'semaine' => fn (Promotion $p) => $this->json('/promotions/semaine', ['page' => (string) $p->getId(), 'lundi' => '2026-09-21', 'champ' => 'cours', 'avant' => '1', 'valeur' => '0']),
            'volume' => fn (Promotion $p) => $this->champ($p, 'volume', '', '30'),
            'découpage' => fn (Promotion $p) => $this->decouper($p, ['action' => 'creer', 'nom' => 'Projet', 'nature' => 'TD', 'nombre' => '1']),
        ];
        foreach ($gestes as $quoi => $geste) {
            $this->connecter('dleroy');
            [$statut, $cree] = $this->creer($this->ligne('BUT 2 parcours A initial', 4, 'S4'));
            self::assertSame(200, $statut);
            $p = $this->em()->find(Promotion::class, $cree['creees'][0]);
            self::assertSame(200, $geste($p)[0], $quoi);
            [$statut, $r] = $this->annuler($cree);
            self::assertSame(409, $statut, $quoi);
            self::assertStringContainsString('modifiée depuis sa création', $r['erreur']);
            self::assertNotNull($this->em()->find(Promotion::class, $p->getId()), $quoi);
            self::assertSame(200, $this->json('/promotions/supprimer', ['id' => (string) $p->getId()])[0]);
        }
    }

    public function testLesAutresAnnulationsRespectentCeQuiASuivi(): void
    {
        $this->connecter('dleroy');
        [$v22, $v26] = [(string) $this->maquette('BUT Informatique 2022')->getId(), (string) $this->maquette('BUT Informatique 2026')->getId()];
        // maquette du semestre : une promotion créée depuis
        [, $choix] = $this->choisir(2, $v22, $v26);
        [$statut, $cree] = $this->creer($this->ligne('BUT 1', 2, 'S2'));
        if (200 !== $statut) { // deux étapes « BUT 1 », une par maquette : celle de 2026
            $e = $this->maquette('BUT Informatique 2026')->getEtapes()->first();
            [$statut, $cree] = $this->creer(['etape' => (string) $e->getId()] + $this->ligne('BUT 1', 2, 'S2'));
        }
        self::assertSame(200, $statut);
        self::assertSame(409, $this->annuler($choix)[0]);
        // maquette par exception : le code Apogée d'un module changé depuis
        [, $exc] = $this->json('/promotions/maquette', ['id' => (string) $this->promo('S1 FI')->getId(), 'avant' => '', 'valeur' => $v26]);
        $this->module('Initiation au dév.')->getElements()->first()->setCodeApogee('AUTRE');
        $this->em()->flush();
        self::assertSame(409, $this->annuler($exc)[0]);
        // groupe ajouté, puis choisi à la main dans la grille d'un module
        $p = $this->promo('S3 A FI');
        [, $plus] = $this->decouper($p, ['action' => 'nombre', 'decoupage' => (string) $this->decoupage($p, 'TP dangereux')->getId(), 'avant' => '4', 'valeur' => '5', 'confirme' => '1']);
        $t = $this->em()->getRepository(TypeSeance::class)->findOneBy(['module' => $this->module('Dév web'), 'nature' => 'TP'], ['id' => 'ASC']);
        $this->em()->getRepository(CaseSeance::class)->findOneBy(['typeSeance' => $t])->setGroupes(['1:TP5']);
        $this->em()->flush();
        [$statut, $r] = $this->annuler($plus, $p);
        self::assertSame(409, $statut);
        self::assertStringContainsString('groupe TP5', $r['erreur']);
        // suppression : une promotion du même nom a été créée depuis
        [, $sup] = $this->json('/promotions/supprimer', ['id' => (string) $cree['creees'][0]]);
        self::assertSame(200, $this->champ($p, 'libelle', $p->getLibelle(), 'S2')[0]);
        self::assertSame(409, $this->annuler($sup)[0]);
    }

    /** Année de travail changée dans un autre onglet : rien ne s'écrit dans l'autre année. */
    public function testAnneeChangeeDansUnAutreOnglet(): void
    {
        $this->connecter('dleroy');
        $f = 'for-' . $this->but()->getId();
        $a = ['annee' => '2027-2028'];
        $v22 = (string) $this->maquette('BUT Informatique 2022')->getId();
        foreach ([
            ['creer', ['formation' => $f, 'lignes' => [$this->ligne('BUT 2 parcours A initial', 4, 'x')]]],
            ['maquette', ['formation' => $f, 'semestre' => '2', 'avant' => $v22, 'valeur' => '']],
            ['maquette', ['formation' => $f, 'reprendre' => '1']],
            ['champ', ['id' => (string) $this->promo('S3 A FI')->getId(), 'champ' => 'effectif', 'avant' => '52', 'valeur' => '50']],
        ] as [$quoi, $c]) {
            [$statut, $r] = $this->json("/promotions/$quoi", $c + $a);
            self::assertSame(409, $statut, $quoi);
            self::assertStringContainsString('rechargez la page', $r['erreur']);
        }
        self::assertSame(0, $this->em()->getRepository(Modification::class)->count([]));
    }

    /** Une promotion reprise de l'ancien modèle n'a pas d'étape : on la complète, on ne la recrée pas. */
    public function testCompleterUnePromotionSansEtape(): void
    {
        // la migration a trouvé semestre et modalité dans le nom court, ou rien
        foreach (['S3 A FI' => true, 'S5 A FI' => false] as $court => $trouve) {
            $p = $this->promo($court)->setEtape(null);
            if (!$trouve) {
                $p->setSemestre(null)->setModalite(null);
            }
        }
        $this->em()->flush();
        $this->connecter('dleroy');
        [$a3, $a5] = [$this->promo('S3 A FI'), $this->promo('S5 A FI')];
        [, $r] = $this->champ($a3, 'effectif', '52', '53');
        $publics = array_column(array_filter($this->dansEtat($r)['publics'], static fn ($x) => $x['completer']), 'etapeNom', 'completer');
        self::assertSame([$a3->getId() => 'BUT 2 parcours A initial', $a5->getId() => 'BUT 3 parcours A initial'], $publics);
        // recréer est refusé ; compléter en lot, avec une création
        self::assertSame($a3->getId(), $this->creer($this->ligne('BUT 2 parcours A initial', 3, 'Bis'))[1]['ouvrir']);
        [$statut, $lot] = $this->creer($this->ligne('BUT 2 parcours A initial', 4, 'S4'), $this->ligne('BUT 2 parcours A initial', 3, 'ignoré', ['completer' => (string) $a3->getId()]));
        self::assertSame(200, $statut, $lot['erreur'] ?? '');
        self::assertSame('S4 : créée avec ses groupes, ouverte à la modification. BUT Info S3 parcours A initial : complétée avec le semestre et l\'étape.', $lot['message']);
        $this->em()->clear();
        $p = $this->promo('S3 A FI');
        self::assertSame(['BUT 2 parcours A initial', 'BUT Info S3 parcours A initial', 53, 6], [$p->getEtape()->getLibelle(), $p->getLibelle(), $p->getEffectif(), $p->getDecoupages()->count()]);
        // depuis sa page
        $etape = $this->etape('BUT 3 parcours A initial');
        $c = ['page' => (string) $a5->getId(), 'id' => (string) $a5->getId(), 's' => '5'];
        self::assertSame(422, $this->json('/promotions/completer', ['s' => '3', 'etape' => (string) $this->etape('BUT 2 parcours A initial')->getId()] + $c)[0], 'doublon');
        [$statut, $r] = $this->json('/promotions/completer', $c + ['etape' => (string) $etape->getId()]);
        self::assertSame(200, $statut);
        self::assertSame([5, null], [$r['etat']['semestre'], $r['etat']['etapes']]);
        self::assertSame(409, $this->json('/promotions/completer', $c + ['etape' => (string) $etape->getId()])[0], 'déjà complétée');
        // annuler
        self::assertSame(200, $this->annuler($r, $a5)[0]);
        self::assertSame(200, $this->annuler($lot)[0]);
        $this->em()->clear();
        self::assertSame([null, null, null, 3], [$this->promo('S5 A FI')->getSemestre(), $this->promo('S5 A FI')->getEtape(), $this->promo('S3 A FI')->getEtape(), $this->promo('S3 A FI')->getSemestre()]);
        self::assertNull($this->promo('S4 A FI'));
    }

    public function testIdentifiantHyperplanning(): void
    {
        $this->connecter('dleroy');
        $p = $this->promo('S3 A FI');
        $g = (string) $this->decoupage($p, 'TD')->getGroupes()->first()->getId();
        foreach (["TD (1) & l'été / « é » #1", str_repeat('é', 30)] as $x) {
            [$statut, $r] = $this->decouper($p, ['action' => 'ajouter', 'groupe' => $g, 'valeur' => $x]);
            self::assertSame(200, $statut);
            self::assertContains($x, $r['etat']['decoupages'][1]['groupes'][0]['ids']);
        }
        foreach (["A\tB", "A\nB", "A\u{85}B", str_repeat('x', 31), ''] as $x) {
            self::assertSame(422, $this->decouper($p, ['action' => 'ajouter', 'groupe' => $g, 'valeur' => $x])[0]);
        }
    }

    // ---------- droits ----------

    public function testSansDroitToutEstRefuse(): void
    {
        $p = $this->promo('S3 A FI');
        $id = (string) $p->getId();
        $m = (string) $this->maquette('BUT Informatique 2022')->getId();
        $tout = fn () => [
            $this->champ($p, 'effectif', '52', '50')[0],
            $this->json('/promotions/etat', ['ids' => $id, 'etat' => 'fermée'])[0],
            $this->choisir(2, $m, '')[0],
            $this->json('/promotions/maquette', ['id' => $id, 'avant' => '', 'valeur' => $m])[0],
            $this->json('/promotions/maquette', ['reprendre' => '1', 'formation' => 'for-' . $this->but()->getId()])[0],
            $this->creer($this->ligne('BUT 2 parcours A initial', 4, 'x'))[0],
            $this->json('/promotions/supprimer', ['id' => $id])[0],
            $this->decouper($p, ['action' => 'creer', 'nom' => 'x', 'nature' => 'TD', 'nombre' => '1'])[0],
            $this->json('/promotions/semaine', ['page' => $id, 'lundi' => '2026-09-21', 'champ' => 'note', 'avant' => '', 'valeur' => 'x'])[0],
        ];
        $this->connecter('bmartin'); // lecture sur le département
        self::assertSame(array_fill(0, 9, 403), $tout());
        $this->client->request('GET', "/promotions/$id");
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('#mp a[aria-current="page"], h1', 'BUT Info S3 parcours A initial');

        // année close : même la ou le responsable ne modifie plus rien
        $this->em()->getRepository(Annee::class)->findOneBy(['parDefaut' => true])->setEtat(EtatAnnee::Close);
        $this->em()->flush();
        $this->connecter('dleroy');
        self::assertSame(array_fill(0, 9, 403), $tout());
        self::assertSame(0, $this->em()->getRepository(Modification::class)->count([]));
    }

    public function testVerrouilleeEtJeton(): void
    {
        $p = $this->promo('S3 D FA');
        $this->connecter('ilambert'); // administratrice comprise
        self::assertSame(403, $this->champ($p, 'effectif', '18', '19')[0]);
        self::assertSame(403, $this->decouper($p, ['action' => 'creer', 'nom' => 'x', 'nature' => 'TD', 'nombre' => '1'])[0]);
        self::assertSame(403, $this->json('/promotions/champ', ['id' => (string) $this->promo('S1 FI')->getId(), 'champ' => 'effectif', 'avant' => '84', 'valeur' => '85'], 'faux')[0], 'sans jeton');
        self::assertSame(404, $this->json('/promotions/supprimer', ['id' => '9999'])[0]);
        // hors de son périmètre : ni la page, ni son contenu par une demande sans effet
        $this->connecter('jnoel');
        $this->client->request('GET', '/promotions/' . $p->getId());
        self::assertResponseRedirects('/pas-encore-acces');
    }
}
