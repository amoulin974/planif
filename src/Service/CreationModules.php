<?php

namespace App\Service;

use App\Entity\Annee;
use App\Entity\CaseSeance;
use App\Entity\ChoixMaquette;
use App\Entity\Decoupage;
use App\Entity\ElementEtape;
use App\Entity\ElementMaquette;
use App\Entity\EnseignantModule;
use App\Entity\Formation;
use App\Entity\Maquette;
use App\Entity\Modification;
use App\Entity\Module;
use App\Entity\ModuleElement;
use App\Entity\Partage;
use App\Entity\Personne;
use App\Entity\Pole;
use App\Entity\Promotion;
use App\Entity\SemaineModule;
use App\Entity\TypeEnseignement;
use App\Entity\TypeSalle;
use App\Entity\TypeSeance;
use App\Enum\EtatPromotion;
use App\Enum\NatureElement;
use App\Enum\NatureSeance;
use App\Enum\TypeFormation;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Créer des modules (UC-21 ; 3.2.1 à 3.2.3), écran repris du wireframe /wireframes/creer-modules : les éléments de la maquette
 * des promotions d'un semestre qui n'ont pas encore de module, un module hors maquette, un module jumeau.
 * Créer demande la modification en planification sur la formation ou au-dessus ; sur un seul pôle, on ne crée que dans ce pôle.
 * Tout est recalculé et vérifié ici (NF1), en une transaction ; relancer est sans risque : ce qui a déjà un module est ignoré.
 */
class CreationModules
{
    /** Types dont la maquette porte les heures (ElementEtape::heures) */
    private const NATURES = [NatureSeance::CM, NatureSeance::TD, NatureSeance::TP];
    private const GROUPES = [NatureElement::Ressource->value => 'Ressources', NatureElement::Sae->value => 'SAÉ', NatureElement::Stage->value => 'Stages', NatureElement::Projet->value => 'Projets'];
    private const HORS_UE = 'Hors UE';

    /** @var array<int, array<string, true>> noms emploi du temps déjà pris, par promotion (3.4.1) */
    private array $noms = [];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Droits $droits,
        private readonly UrlGeneratorInterface $urls,
    ) {
    }

    // ---------- droits ----------

    /**
     * Pôles où la personne peut créer : tous ceux de la formation si elle en a la modification, sinon ceux qui lui sont donnés.
     *
     * @return list<Pole>
     */
    private function poles(Personne $moi, Annee $a, Formation $f): array
    {
        $tout = $this->droits->surNoeud($moi, $a, $f, true);
        $donnes = [];
        foreach ($this->droits->affectations($moi, $a) as $x) {
            if ($x->isModification() && $x->getNoeud() instanceof Pole) {
                $donnes[] = $x->getNoeud();
            }
        }

        return array_values(array_filter(
            $this->em->getRepository(Pole::class)->findBy(['formation' => $f, 'desactive' => false], ['nom' => 'ASC']),
            static fn (Pole $p) => $tout || \in_array($p, $donnes, true),
        ));
    }

    private function peutCreer(Personne $moi, Annee $a, Formation $f): bool
    {
        return !$a->isClose() && ($this->droits->surNoeud($moi, $a, $f, true) || $this->poles($moi, $a, $f));
    }

    /** Le bouton « Créer des modules » de la liste des modules. */
    public function peutCreerQuelquePart(Personne $moi, Annee $a): bool
    {
        foreach ($a->isClose() ? [] : $this->em->getRepository(Formation::class)->findAll() as $f) {
            if ($this->peutCreer($moi, $a, $f)) {
                return true;
            }
        }

        return false;
    }

    /** @return list<Formation> formations où la personne a un droit, un pôle ou un module */
    private function formations(Personne $moi, Annee $a): array
    {
        $avecModule = [];
        foreach ($this->em->getRepository(Module::class)->findBy(['annee' => $a]) as $m) {
            $f = $m->getFormationPorteuse();
            if (!isset($avecModule[$f->getId()]) && $this->droits->peutLire($moi, $m)) {
                $avecModule[$f->getId()] = true;
            }
        }

        return array_values(array_filter(
            $this->em->getRepository(Formation::class)->findBy([], ['nom' => 'ASC']),
            fn (Formation $f) => isset($avecModule[$f->getId()]) || $this->droits->surNoeud($moi, $a, $f, false) || $this->peutCreer($moi, $a, $f),
        ));
    }

    // ---------- lire ----------

    /**
     * État de l'écran pour une formation et un semestre ; à défaut, la première formation où l'on peut créer et son premier semestre qui a une promotion.
     *
     * @return array<string, mixed>
     */
    public function etat(Personne $moi, Annee $a, ?int $idFormation, ?int $semestre): array
    {
        $formations = $this->formations($moi, $a);
        if (!$formations) {
            throw new Refus('Aucune formation dans votre périmètre.', 403);
        }
        $trouver = static fn (callable $ok) => array_values(array_filter($formations, $ok))[0] ?? null;
        $f = null !== $idFormation
            ? ($trouver(static fn (Formation $x) => $x->getId() === $idFormation) ?? throw new Refus('Cette formation n\'est pas dans votre périmètre.', 403))
            : ($trouver(fn (Formation $x) => $this->peutCreer($moi, $a, $x) && $this->em->getRepository(Promotion::class)->findOneBy(['annee' => $a, 'formation' => $x]))
                ?? $trouver(fn (Formation $x) => $this->peutCreer($moi, $a, $x)) ?? $formations[0]);
        $semestres = $this->semestres($f, $a);
        if (!\in_array($semestre, $semestres, true)) {
            $avec = array_map(static fn (Promotion $p) => $p->getSemestre(), $this->em->getRepository(Promotion::class)->findBy(['annee' => $a, 'formation' => $f]));
            $semestre = array_values(array_intersect($semestres, $avec))[0] ?? $semestres[0];
        }
        $promos = $this->promotions($f, $a, $semestre);
        $choix = $this->em->getRepository(ChoixMaquette::class)->findOneBy(['formation' => $f, 'annee' => $a, 'semestre' => $semestre])?->getMaquette();
        $maquettes = array_filter(array_map(static fn (Promotion $p) => $p->getMaquette(), $promos)) ?: array_filter([$choix]);
        $modules = $this->modules($promos);
        $tout = $this->droits->surNoeud($moi, $a, $f, true);

        return [
            'annee' => $a->getCode(),
            'peut' => $this->peutCreer($moi, $a, $f),
            'raison' => $a->isClose() ? 'l\'année ' . $a->getCode() . ' est close.' : 'il faut la modification en planification sur la formation ou sur un pôle pour créer des modules.',
            'tout' => $tout, // sinon, seulement dans ses pôles, et rien n'est coché au départ
            'poles' => array_map(static fn (Pole $p) => ['id' => $p->getId(), 'nom' => $p->getNom()], $this->poles($moi, $a, $f)),
            'formations' => array_map(static fn (Formation $x) => ['id' => $x->getId(), 'nom' => $x->getNom()], $formations),
            'formation' => $f->getId(),
            'semestres' => $semestres,
            'semestre' => $semestre,
            'maquettes' => array_values(array_unique(array_map(static fn (Maquette $m) => $m->getNom(), $maquettes))),
            'promotions' => array_map(static fn (Promotion $p) => [
                'id' => $p->getId(), 'nom' => $p->getNomCourt(), 'maquette' => null !== $p->getEtape(),
                'verrouillee' => EtatPromotion::Verrouillee === $p->getEtat(),
                'groupes' => $p->getDecoupages()->exists(static fn ($i, Decoupage $d) => !$d->getGroupes()->isEmpty()),
            ], $promos),
            'elements' => array_map(fn (array $x) => $this->ligne($x['element'], $x['promotions']), $this->sansModule($promos, $modules)),
            'modules' => $this->existants($moi, $a, $promos, $modules),
        ];
    }

    /** @return list<int> */
    private function semestres(Formation $f, Annee $a): array
    {
        $s = array_merge(
            [],
            ...array_map(static fn (Maquette $m) => $m->getSemestres(), $this->em->getRepository(Maquette::class)->findBy(['formation' => $f])),
            ...array_map(static fn (Promotion $p) => [$p->getSemestre()], $this->em->getRepository(Promotion::class)->findBy(['formation' => $f, 'annee' => $a])),
        );
        $s = array_values(array_unique(array_filter($s)));
        sort($s);

        return $s ?: (TypeFormation::LicencePro === $f->getType() ? [5, 6] : range(1, 6));
    }

    /** @return list<Promotion> */
    private function promotions(Formation $f, Annee $a, int $semestre): array
    {
        return $this->em->getRepository(Promotion::class)->findBy(['formation' => $f, 'annee' => $a, 'semestre' => $semestre], ['nomCourt' => 'ASC']);
    }

    /**
     * Modules de l'année qui réunissent au moins une de ces promotions.
     *
     * @param list<Promotion> $promos
     *
     * @return list<Module>
     */
    private function modules(array $promos): array
    {
        if (!$promos) {
            return [];
        }
        $l = $this->em->createQuery('SELECT m FROM ' . Module::class . ' m WHERE EXISTS (SELECT p.id FROM ' . Promotion::class . ' p WHERE p MEMBER OF m.promotions AND p IN (:p))')
            ->setParameter('p', $promos)->getResult();
        usort($l, static fn (Module $x, Module $y) => [$x->getCode() ?: '~', $x->getNomUsuel(), $x->getId()] <=> [$y->getCode() ?: '~', $y->getNomUsuel(), $y->getId()]);

        return $l;
    }

    private static function dans(ElementMaquette $el, Promotion $p): ?ElementEtape
    {
        $x = $p->getEtape() ? $el->dans($p->getEtape()) : null;

        return $x && $x->getSemestre() === $p->getSemestre() ? $x : null;
    }

    /** @param list<Module> $modules */
    private static function aUnModule(ElementMaquette $el, Promotion $p, array $modules): bool
    {
        foreach ($modules as $m) {
            if ($m->getPromotions()->contains($p) && $m->getElements()->exists(static fn ($i, ModuleElement $me) => $me->getElement() === $el)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Éléments de la maquette suivie par ces promotions, avec celles qui n'ont pas encore de module pour eux (3.2.3).
     * Une promotion verrouillée est laissée de côté : sa planification est figée pour tous (1.2.9).
     *
     * @param list<Promotion> $promos
     * @param list<Module>    $modules
     *
     * @return list<array{element: ElementMaquette, promotions: list<Promotion>}>
     */
    private function sansModule(array $promos, array $modules): array
    {
        $r = [];
        foreach ($promos as $p) {
            if (EtatPromotion::Verrouillee === $p->getEtat()) {
                continue;
            }
            foreach ($p->getEtape()?->getElements() ?? [] as $x) {
                $el = $x->getElement();
                if ($x->getSemestre() === $p->getSemestre() && !self::aUnModule($el, $p, $modules)) {
                    $r[$el->getId()] ??= ['element' => $el, 'promotions' => []];
                    $r[$el->getId()]['promotions'][] = $p;
                }
            }
        }
        $ordre = [...array_values(self::GROUPES), self::HORS_UE];
        $cle = static fn (ElementMaquette $e) => [array_search(self::groupe($e), $ordre, true), $e->getRang(), $e->getCode(), $e->getId()];
        usort($r, static fn (array $x, array $y) => $cle($x['element']) <=> $cle($y['element']));

        return $r;
    }

    private static function groupe(ElementMaquette $e): string
    {
        return $e->isHorsUe() ? self::HORS_UE : self::GROUPES[$e->getNature()->value];
    }

    /**
     * @param list<Promotion> $promos
     *
     * @return array<string, mixed>
     */
    private function ligne(ElementMaquette $e, array $promos): array
    {
        $h = $this->heures($e, $promos);

        return [
            'id' => $e->getId(), 'code' => $e->getCode() ?? '', 'nom' => $e->getLibelle(), 'groupe' => self::groupe($e), 'horsUe' => $e->isHorsUe(),
            'heures' => (object) $h,
            'types' => array_map(fn (string $n) => ['nature' => $n, 'duree' => $this->duree(NatureSeance::from($n)), 'ensemble' => $this->ensemble($e, $promos, NatureSeance::from($n))], array_keys($h)),
            'promotions' => array_map(static fn (Promotion $p) => $p->getId(), $promos),
            'lots' => \count($this->lots($e, $promos, false)), // hors UE : un module par étape, sans choix
        ];
    }

    /**
     * @param list<Promotion> $promos
     * @param list<Module>    $modules
     *
     * @return list<array<string, mixed>>
     */
    private function existants(Personne $moi, Annee $a, array $promos, array $modules): array
    {
        $r = [];
        foreach ($modules as $m) {
            if (!$this->droits->peutLire($moi, $m)) {
                continue;
            }
            $concernees = array_filter($promos, static fn (Promotion $p) => $m->getElements()->exists(static fn ($i, ModuleElement $me) => null !== self::dans($me->getElement(), $p)));
            $r[] = [
                'id' => $m->getId(), 'url' => $this->urls->generate('module', ['id' => $m->getId()]), 'code' => $m->getCode(), 'nom' => $m->getNomUsuel(),
                'horsMaquette' => $m->getElements()->isEmpty(), 'jumeau' => $m->getJumeauDe() ? trim($m->getJumeauDe()->getCode() . ' ' . $m->getJumeauDe()->getNomUsuel()) : null,
                'promotions' => array_map(static fn (Promotion $p) => $p->getNomCourt(), $m->getPromotions()->getValues()),
                'pole' => $m->getPole()?->getNom() ?? '',
                // jumeau : seulement si l'élément concerne plusieurs promotions du semestre
                'jumeler' => !$a->isClose() && \count($concernees) > 1 && $this->droits->modificationDonnee($moi, $m),
                'jumeauPour' => array_map(static fn (Promotion $p) => ['id' => $p->getId(), 'nom' => $p->getNomCourt()], $this->jumeauPour($m, $promos, $modules)),
            ];
        }

        return $r;
    }

    /**
     * Promotions qu'un élément du module concerne et qui n'ont pas encore de module pour lui (3.2.2).
     *
     * @param list<Promotion> $promos
     * @param list<Module>    $modules
     *
     * @return list<Promotion>
     */
    private function jumeauPour(Module $m, array $promos, array $modules): array
    {
        return array_values(array_filter($promos, fn (Promotion $p) => EtatPromotion::Verrouillee !== $p->getEtat() && $this->elementsPour($m, $p, $modules)));
    }

    /** @return list<ElementMaquette> */
    private function elementsPour(Module $m, Promotion $p, array $modules): array
    {
        return array_values(array_filter(
            $m->getElements()->map(static fn (ModuleElement $me) => $me->getElement())->getValues(),
            static fn (ElementMaquette $el) => self::dans($el, $p) && !self::aUnModule($el, $p, $modules),
        ));
    }

    // ---------- ce que la maquette donne ----------

    /**
     * Heures étudiant par type : celles de l'étape de chaque promotion ; si elles diffèrent, les plus fortes.
     *
     * @param list<Promotion> $promos
     *
     * @return array<string, float>
     */
    private function heures(ElementMaquette $e, array $promos): array
    {
        $r = [];
        foreach (self::NATURES as $n) {
            $h = max(array_map(static fn (Promotion $p) => self::dans($e, $p)?->getHeure($n->value) ?? 0.0, $promos));
            if ($h > 0) {
                $r[$n->value] = $h;
            }
        }

        return $r;
    }

    /** Promotions ensemble : le CM d'office (3.4.6), et les types communs de la maquette quand toutes les promotions suivent le partage. */
    private function ensemble(ElementMaquette $e, array $promos, NatureSeance $n): bool
    {
        return \count($promos) > 1 && ($n->reunieParDefaut() || $this->commun($e, $promos, $n));
    }

    private function commun(ElementMaquette $e, array $promos, NatureSeance $n): bool
    {
        return \in_array($n->value, $this->partage($e, $promos)?->getTypesCommuns() ?? [], true);
    }

    /** Partage que suivent toutes ces promotions ; null si l'une n'en suit pas, ou si elles en suivent deux (initial et alternance). @param list<Promotion> $promos */
    private function partage(ElementMaquette $e, array $promos): ?Partage
    {
        $partages = array_map(static fn (Promotion $p) => self::dans($e, $p)?->getPartage(), $promos);

        return $partages && !array_filter($partages, static fn (?Partage $p) => $p !== $partages[0]) ? $partages[0] : null;
    }

    /** Durée standard : la première du type d'enseignement (1.5.4). */
    private function duree(NatureSeance $n): float
    {
        $d = $this->em->getRepository(TypeEnseignement::class)->findOneBy(['nature' => $n])?->getDurees()[0] ?? null;

        return $d ? (float) $d : (NatureSeance::TP === $n ? 3.0 : 1.5);
    }

    /** Salle par défaut : Amphi pour le CM et le contrôle, sinon la salle du nom du type (salle_defaut_type). */
    private function salle(NatureSeance $n): TypeSalle
    {
        $nom = \in_array($n, [NatureSeance::CM, NatureSeance::Controle], true) ? 'Amphi' : $n->value;
        $r = $this->em->getRepository(TypeSalle::class);

        return $r->findOneBy(['nom' => $nom, 'desactive' => false]) ?? $r->findOneBy(['desactive' => false], ['rang' => 'ASC'])
            ?? throw new Refus('Aucun type de salle n\'est défini : complétez d\'abord les référentiels.');
    }

    private static function decoupage(Promotion $p, NatureSeance $n, ?string $nom = null): ?Decoupage
    {
        $l = $p->getDecoupages()->filter(static fn (Decoupage $d) => $d->getNature() === $n)->getValues();
        foreach ($l as $d) {
            if ($d->getNom() === $nom) {
                return $d;
            }
        }

        return $l[0] ?? null;
    }

    /**
     * Promotions de chaque module à créer pour un élément : ensemble, ou une par une (jumeaux) ; hors UE, un module par étape.
     *
     * @param list<Promotion> $promos
     *
     * @return list<list<Promotion>>
     */
    private function lots(ElementMaquette $e, array $promos, bool $separer): array
    {
        if (!$e->isHorsUe()) {
            return $separer ? array_map(static fn (Promotion $p) => [$p], $promos) : [$promos];
        }
        $r = [];
        foreach ($promos as $p) {
            $r[$p->getEtape()->getId()][] = $p;
        }

        return array_values($r);
    }

    // ---------- créer ----------

    /**
     * Les modules des éléments cochés (3.2.3). Un élément qui a reçu son module entre-temps est ignoré.
     *
     * @param list<mixed> $choix [{id, separer, pole, promotions}] : ce que l'écran montrait
     *
     * @return array{crees: list<int>, sansPole: int, ignores: int}
     */
    public function creer(Personne $moi, Annee $a, int $formation, int $semestre, array $choix): array
    {
        [$f, $poles, $tout] = $this->exigerCreation($moi, $a, $formation);
        $demande = [];
        foreach ($choix as $x) {
            if (\is_array($x) && \is_int($x['id'] ?? null)) {
                $demande[$x['id']] = $x;
            }
        }
        if (!$demande) {
            throw new Refus('Cochez au moins un élément.');
        }

        return $this->em->wrapInTransaction(function () use ($moi, $a, $f, $semestre, $poles, $tout, $demande) {
            $this->verrouiller($f, $a);
            $promos = $this->promotions($f, $a, $semestre);
            $faits = [];
            $vus = [];
            foreach ($this->sansModule($promos, $this->modules($promos)) as ['element' => $e, 'promotions' => $libres]) {
                $x = $demande[$e->getId()] ?? null;
                $montrees = \is_array($x['promotions'] ?? null) ? $x['promotions'] : [];
                $libres = array_values(array_filter($libres, static fn (Promotion $p) => \in_array($p->getId(), $montrees, true)));
                if (!$x || !$libres) {
                    continue;
                }
                $vus[$e->getId()] = true;
                $pole = $this->pole($x['pole'] ?? null, $poles, $tout);
                $premier = null;
                foreach ($this->lots($e, $libres, true === ($x['separer'] ?? false)) as $lot) {
                    $faits[] = $m = $this->depuisElement($a, $f, $e, $lot)->setPole($pole)->setJumeauDe($premier);
                    $premier ??= $m;
                    $this->em->persist($m);
                }
            }
            $this->noter($moi, $a, $faits);

            return [
                'crees' => array_map(static fn (Module $m) => $m->getId(), $faits),
                'sansPole' => \count(array_filter($faits, static fn (Module $m) => !$m->getPole())),
                'ignores' => \count(array_diff_key($demande, $vus)),
            ];
        });
    }

    /**
     * Module hors maquette, comme « Événements divers » (3.2.1) : sans élément ni type ; signalé dans la comparaison avec la maquette (5.1.1).
     *
     * @param list<mixed> $idsPromos
     */
    public function horsMaquette(Personne $moi, Annee $a, int $formation, int $semestre, string $nom, array $idsPromos, ?int $pole): Module
    {
        [$f, $poles, $tout] = $this->exigerCreation($moi, $a, $formation);
        $nom = trim($nom);
        if ('' === $nom) {
            throw new Refus('Il faut un libellé.');
        }
        if (mb_strlen($nom) > 60) {
            throw new Refus('Le libellé ne peut pas dépasser 60 caractères.');
        }
        $p = $this->pole($pole, $poles, $tout);

        return $this->em->wrapInTransaction(function () use ($moi, $a, $f, $semestre, $nom, $idsPromos, $p) {
            $this->verrouiller($f, $a);
            $duSemestre = $this->promotions($f, $a, $semestre);
            $promos = array_values(array_filter($duSemestre, static fn (Promotion $x) => \in_array($x->getId(), $idsPromos, true)));
            if (!$promos) {
                throw new Refus('Cochez au moins une promotion.');
            }
            $this->exigerOuvertes($promos);
            foreach ($this->modules($duSemestre) as $m) {
                if (\in_array(self::plat($nom), [self::plat($m->getNomUsuel()), self::plat($m->getNomOfficiel()), self::plat($m->getNomEmploiDuTemps())], true)) {
                    throw new Refus('Un module de ce semestre porte déjà ce nom.');
                }
            }
            $m = (new Module($a, $f, $nom, $this->nomEdt($nom, $promos)))->setPole($p);
            array_map($m->ajouterPromotion(...), $promos);
            $this->em->persist($m);
            $this->noter($moi, $a, [$m]);

            return $m;
        });
    }

    /** Module jumeau (3.2.2) : même élément, mêmes types et mêmes enseignants, grille vide, pour une autre promotion que l'élément concerne. */
    public function jumeau(Personne $moi, Annee $a, int $module, int $promotion): Module
    {
        $m = $this->em->find(Module::class, $module);
        $p = $this->em->find(Promotion::class, $promotion);
        if (!$m || !$p || $m->getAnnee() !== $a || $p->getAnnee() !== $a) {
            throw new Refus('Module ou promotion introuvable : rechargez la page.', 404);
        }
        $this->exigerAnnee($a);
        if (!$this->droits->modificationDonnee($moi, $m)) {
            throw new Refus('Il faut la modification en planification sur ce module pour en créer un jumeau.', 403);
        }

        return $this->em->wrapInTransaction(function () use ($moi, $a, $m, $p) {
            $this->verrouiller($p->getFormation(), $a);
            $this->exigerOuvertes([$p]);
            if (!$elements = $this->elementsPour($m, $p, $this->modules([$p]))) {
                throw new Refus($p->getNomCourt() . ' a déjà un module pour cet élément, ou l\'élément ne la concerne pas.', 409);
            }
            $j = (new Module($a, $m->getFormationPorteuse(), $m->getNomUsuel(), $this->nomEdt($m->getNomEmploiDuTemps(), [$p])))
                ->setPole($m->getPole())->setCouleur($m->getCouleur())->setHorsPresence($m->isHorsPresence())->setJumeauDe($m)->ajouterPromotion($p);
            foreach ($elements as $e) {
                $j->ajouterElement(new ModuleElement($j, $e, self::dans($e, $p)->getCodeApogee() ?? ''));
            }
            $types = [];
            foreach ($m->getTypesSeance() as $t) {
                $types[$t->getId()] = $n = new TypeSeance($j, $t->getNature(), (string) $t->getDuree(), $t->getSalleParDefaut(), $t->getRang());
                $source = $t->getDecoupages()->first() ? $t->getDecoupages()->first()->getDecoupage()->getNom() : null;
                if ($d = self::decoupage($p, $t->getNature(), $source)) {
                    $n->choisirDecoupage($p, $d);
                }
                $j->ajouterTypeSeance($n);
            }
            foreach ($m->getEnseignants() as $x) {
                $n = new EnseignantModule($j, $x->getPersonne(), $x->getRang(), $x->estAPourvoir());
                foreach ($x->getTypesAssures() as $t) {
                    $n->assurer($types[$t->getId()]);
                }
                $j->ajouterEnseignant($n);
            }
            $this->em->persist($j);
            $this->noter($moi, $a, [$j]);

            return $j;
        });
    }

    /**
     * « Annuler » juste après une création : seulement des modules que personne n'a touchés depuis.
     *
     * @param list<mixed> $ids
     */
    public function annuler(Personne $moi, Annee $a, array $ids, SuppressionModule $suppression): int
    {
        $this->exigerAnnee($a);
        $modules = array_filter(array_map(fn ($id) => \is_int($id) ? $this->em->find(Module::class, $id) : null, $ids));

        return $this->em->wrapInTransaction(function () use ($moi, $a, $modules, $suppression) {
            $n = 0;
            foreach ($modules as $m) {
                $cree = $this->em->getRepository(Modification::class)->findOneBy(['objet' => FicheDroits::cle($m), 'champ' => 'création', 'auteur' => $moi]);
                if ($m->getAnnee() !== $a || !$cree) {
                    throw new Refus('Vous n\'avez pas créé ce module.', 403);
                }
                $touche = $m->getVersionEntete() > 1 || $this->em->getRepository(SemaineModule::class)->findOneBy(['module' => $m])
                    || $this->em->createQuery('SELECT COUNT(c) FROM ' . CaseSeance::class . ' c JOIN c.enseignant e WHERE e.module = :m')->setParameter('m', $m)->getSingleScalarResult();
                if ($touche) {
                    throw new Refus($m->getNomUsuel() . ' a été modifié depuis : supprimez-le depuis son écran si c\'est voulu.', 409);
                }
                $suppression->retirer($moi, $m);
                ++$n;
            }

            return $n;
        });
    }

    /** @param list<Promotion> $promos */
    private function depuisElement(Annee $a, Formation $f, ElementMaquette $e, array $promos): Module
    {
        $m = new Module($a, $f, self::couper($e->getLibelle()), $this->nomEdt(trim(($e->getCode() ?? '') . ' ' . $e->getLibelle()), $promos));
        $m->setHorsPresence($e->isHorsUe());
        array_map($m->ajouterPromotion(...), $promos);
        // code Apogée : celui de l'étape de sa promotion ; de l'étape qui porte s'il y en a plusieurs, modifiable dans l'entête du module
        $porteuse = array_values(array_filter($promos, static fn (Promotion $p) => self::dans($e, $p)?->isPartage() && self::dans($e, $p)->getPartage()->getEtapePorteuse() === $p->getEtape()))[0] ?? null;
        $m->ajouterElement(new ModuleElement($m, $e, self::dans($e, $porteuse ?? $promos[0])->getCodeApogee() ?? ''));
        foreach (array_keys($this->heures($e, $promos)) as $rang => $nature) {
            $n = NatureSeance::from($nature);
            $t = (new TypeSeance($m, $n, (string) $this->duree($n), $this->salle($n), $rang));
            if ($this->commun($e, $promos, $n) && \count($promos) > 1) {
                $t->setReunirPromotions(true)->setPromotionPorteuse($porteuse);
            }
            foreach ($promos as $p) {
                if ($d = self::decoupage($p, $n)) {
                    $t->choisirDecoupage($p, $d);
                }
            }
            $m->ajouterTypeSeance($t);
        }

        return $m;
    }

    // ---------- noms ----------

    /** Nom emploi du temps proposé, unique dans chaque promotion (3.4.1) : un numéro s'ajoute s'il est déjà pris. @param list<Promotion> $promos */
    private function nomEdt(string $nom, array $promos): string
    {
        foreach ($promos as $p) {
            if (!isset($this->noms[$p->getId()])) {
                $this->noms[$p->getId()] = [];
                foreach ($this->modules([$p]) as $m) {
                    $this->noms[$p->getId()][self::plat($m->getNomEmploiDuTemps())] = true;
                }
            }
        }
        $pris = fn (string $x) => array_filter($promos, fn (Promotion $p) => isset($this->noms[$p->getId()][self::plat($x)]));
        $propose = trim(mb_substr($nom, 0, 60));
        for ($i = 2; $pris($propose); ++$i) {
            $propose = trim(mb_substr($nom, 0, 60 - mb_strlen(" $i"))) . " $i";
        }
        foreach ($promos as $p) {
            $this->noms[$p->getId()][self::plat($propose)] = true;
        }

        return $propose;
    }

    private static function couper(string $nom): string
    {
        return mb_strlen($nom) > 60 ? trim(mb_substr($nom, 0, 59)) . '…' : $nom;
    }

    private static function plat(string $t): string
    {
        return trim((string) transliterator_transliterate('Any-Latin; Latin-ASCII; Lower()', $t));
    }

    // ---------- vérifications ----------

    /** @return array{0: Formation, 1: list<Pole>, 2: bool} */
    private function exigerCreation(Personne $moi, Annee $a, int $formation): array
    {
        $this->exigerAnnee($a);
        $f = $this->em->find(Formation::class, $formation) ?? throw new Refus('Formation introuvable : rechargez la page.', 404);
        if (!$this->peutCreer($moi, $a, $f)) {
            throw new Refus('Il faut la modification en planification sur la formation ou sur un pôle pour créer des modules.', 403);
        }

        return [$f, $this->poles($moi, $a, $f), $this->droits->surNoeud($moi, $a, $f, true)];
    }

    private function exigerAnnee(Annee $a): void
    {
        if ($a->isClose()) {
            throw new Refus('L\'année ' . $a->getCode() . ' est close : rien ne s\'y modifie.', 403);
        }
    }

    /** @param list<Promotion> $promos */
    private function exigerOuvertes(array $promos): void
    {
        foreach ($promos as $p) {
            if (EtatPromotion::Verrouillee === $p->getEtat()) {
                throw new Refus('La planification de ' . $p->getNomCourt() . ' est verrouillée.', 403);
            }
        }
    }

    /** @param list<Pole> $poles */
    private function pole(mixed $id, array $poles, bool $tout): ?Pole
    {
        if (null === $id && $tout) {
            return null;
        }
        foreach ($poles as $p) {
            if ($p->getId() === $id) {
                return $p;
            }
        }
        throw new Refus($tout ? 'Ce pôle n\'est pas proposé dans cette formation.' : 'Vous ne pouvez créer des modules que dans votre pôle.', $tout ? 422 : 403);
    }

    /** Deux créations au même moment pour les mêmes promotions passent l'une après l'autre : pas de module en double. */
    private function verrouiller(Formation $f, Annee $a): void
    {
        $this->noms = [];
        $this->em->createQuery('SELECT p FROM ' . Promotion::class . ' p WHERE p.formation = :f AND p.annee = :a ORDER BY p.id')
            ->setParameters(['f' => $f, 'a' => $a])->setLockMode(LockMode::PESSIMISTIC_WRITE)->getResult();
    }

    /** @param list<Module> $modules */
    private function noter(Personne $moi, Annee $a, array $modules): void
    {
        $this->em->flush(); // les modules reçoivent leur identifiant
        foreach ($modules as $m) {
            $promos = implode(', ', array_map(static fn (Promotion $p) => $p->getNomCourt(), $m->getPromotions()->getValues()));
            $this->em->persist(new Modification($moi, FicheDroits::cle($m), trim($m->getCode() . ' ' . $m->getNomUsuel()), 'création', null, $promos, $a));
        }
        $this->em->flush();
    }
}
