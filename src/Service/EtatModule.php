<?php

namespace App\Service;

use App\Entity\CaseSeance;
use App\Entity\Decoupage;
use App\Entity\ElementMaquette;
use App\Entity\EnseignantModule;
use App\Entity\Groupe;
use App\Entity\Intervention;
use App\Entity\Module;
use App\Entity\ModuleElement;
use App\Entity\Personne;
use App\Entity\Pole;
use App\Entity\Presence;
use App\Entity\Promotion;
use App\Entity\SemaineModule;
use App\Entity\SemainePromotion;
use App\Entity\TypeEnseignement;
use App\Entity\TypeSalle;
use App\Entity\TypeSeance;
use App\Enum\EtatPromotion;
use App\Enum\NatureSeance;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * État complet de l'écran d'un module (UC-4), envoyé au navigateur en JSON : entête, calendrier, cases et leurs versions,
 * remarques, charge des promotions, maquette par élément (3.6.1) et personnes présentes.
 * Les semaines sont désignées par la date de leur lundi (« 2026-09-21 ») : une année peut dépasser 52 semaines (1.3.1), un numéro n'y est pas unique.
 * Colonnes particulières côté navigateur : « Autonomie » a l'identifiant 0, « À pourvoir » -1.
 */
class EtatModule
{
    /** Au-delà, une personne n'est plus considérée comme présente sur le module */
    public const PRESENCE_SECONDES = 20;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ListeModules $liste,
        private readonly UrlGeneratorInterface $url,
        private readonly HeuresMaquette $heures,
        private readonly AnneeTravail $annees,
    ) {
    }

    /** @return array<string, mixed> */
    public function etat(Module $m, Personne $moi): array
    {
        $promos = $m->getPromotions()->getValues();
        [$calendrier, $lundis, $etats] = $this->calendrier($promos);
        $autresPromos = array_values(array_filter(
            $this->em->getRepository(Promotion::class)->findBy(['annee' => $m->getAnnee()], ['nomCourt' => 'ASC']),
            static fn (Promotion $p) => !\in_array($p, $promos, true),
        ));
        $lecture = $this->liste->lectureSeule($m, $moi);
        $travail = $this->annees->courante();

        return [
            'id' => $m->getId(),
            'versionEntete' => $m->getVersionEntete(),
            'lecture' => $lecture ?: null,
            'lectureAide' => $lecture ? $this->aQuiSAdresser($lecture, $m) : null,
            'lectureEntete' => $lecture ? null : ($this->liste->lectureEntete($m, $moi) ?: null),
            'autreAnnee' => $travail && $travail !== $m->getAnnee() ? $m->getAnnee()->getCode() : null,
            'identite' => [
                'code' => $m->getCode(),
                'nomOfficiel' => $m->getNomOfficiel(),
                'nomUsuel' => $m->getNomUsuel(),
                'nomEdt' => $m->getNomEmploiDuTemps(),
                'porteuse' => $m->getFormationPorteuse()->getNom(),
                'pole' => $m->getPole()?->getId(),
                'couleur' => $m->getCouleur() ?? '#4f81bd',
                'horsPresence' => $m->isHorsPresence(),
                'elements' => array_map(fn (ModuleElement $me) => [
                    'id' => $me->getId(),
                    'maquette' => $me->getElement()->getMaquette()->getNom(),
                    'code' => $me->getElement()->getCode(),
                    'libelle' => $me->getElement()->getLibelle(),
                    'codeApogee' => $me->getCodeApogee(),
                    'codes' => $me->getElement()->getCodesApogee(),
                    'porteuse' => $me->getElement()->getFormation() === $m->getFormationPorteuse(),
                ], $m->getElements()->getValues()),
            ],
            'poles' => array_map(static fn (Pole $p) => ['id' => $p->getId(), 'nom' => $p->getNom()],
                array_values(array_filter($this->em->getRepository(Pole::class)->findBy(['formation' => $m->getFormationPorteuse()], ['nom' => 'ASC']), static fn (Pole $p) => !$p->isDesactive() || $p === $m->getPole()))),
            'salles' => $this->salles($m),
            'typesEnseignement' => $this->typesEnseignement(),
            'calendrier' => $calendrier,
            'promotions' => array_map(fn (Promotion $p) => $this->promotion($p, $lundis, $etats, true), $promos),
            'autresPromotions' => array_map(fn (Promotion $p) => $this->promotion($p, $lundis, $etats, false), $autresPromos),
            'decoupages' => $this->decoupages([...$promos, ...$autresPromos]),
            'types' => array_map(fn (TypeSeance $t) => [
                'id' => $t->getId(),
                'type' => $t->getNature()->value,
                'duree' => $t->getDuree(),
                'salle' => $t->getSalleParDefaut()->getNom(),
                'dec' => (object) array_filter(array_combine(
                    array_map(static fn (Promotion $p) => $p->getNomCourt(), $promos),
                    array_map(static fn (Promotion $p) => $t->decoupagePour($p)?->getNom(), $promos),
                ) ?: []),
                'reunir' => $t->isReunirPromotions(),
                'porteuse' => $t->getPorteuseEffective()?->getNomCourt(),
            ], $m->getTypesSeance()->getValues()),
            'enseignants' => array_map(static fn (EnseignantModule $e) => [
                'id' => $e->getIdNavigateur(),
                'personne' => $e->getPersonne()?->getId(),
                'nom' => $e->getNomCourt(),
                'complet' => $e->getNomComplet(),
                't' => array_map(static fn (TypeSeance $t) => $t->getId(), $e->getTypesAssures()->getValues()),
            ], $this->parRang($m->getEnseignants()->getValues())),
            'autresEnseignants' => $this->autresEnseignants($m),
            'cases' => $this->cases($m),
            'remarques' => $this->remarques($m),
            'charge' => $this->charge($m, $lundis),
            'plafond' => $this->plafonds($promos, $lundis),
            'elements' => $this->elements($m),
            'presence' => $this->presence($m, $moi),
        ];
    }

    /**
     * Calendrier commun des promotions : une ligne par semaine où l'une d'elles a un calendrier.
     *
     * @param list<Promotion> $promos
     *
     * @return array{0: list<array{0: string, 1: string, 2: ?string, 3: ?string}>, 1: array<string, \DateTimeImmutable>, 2: array<string, array<int, bool>>}
     */
    private function calendrier(array $promos): array
    {
        $parLundi = [];
        foreach ($promos as $p) {
            foreach ($p->getSemaines() as $s) {
                /** @var SemainePromotion $s */
                $parLundi[$s->getLundi()->format('Y-m-d')][] = $s;
            }
        }
        ksort($parLundi);
        $cal = [];
        $lundis = [];
        $etats = [];
        foreach ($parLundi as $sp) {
            $num = $sp[0]->getCle();
            $lundis[$num] = $sp[0]->getLundi();
            foreach ($sp as $s) {
                $etats[$num][$s->getPromotion()->getId()] = $s->aCours();
            }
            $toutesSans = !array_filter($sp, static fn (SemainePromotion $s) => $s->aCours());
            $note = null;
            foreach ($sp as $s) {
                $note ??= $s->getNote();
            }
            $cal[] = [$num, $sp[0]->getLundi()->format('d/m'), $toutesSans ? null : $note, $toutesSans ? ($note ?? 'Sans cours') : null];
        }

        return [$cal, $lundis, $etats];
    }

    /**
     * @param array<string, \DateTimeImmutable> $lundis
     * @param array<string, array<int, bool>>   $etats
     *
     * @return array<string, mixed>
     */
    private function promotion(Promotion $p, array $lundis, array $etats, bool $dansLeModule): array
    {
        $hors = [];
        $cours = [];
        foreach ($p->getSemaines() as $s) {
            $cours[$s->getCle()] = $s->aCours();
        }
        foreach (array_keys($lundis) as $num) {
            // promotion du module : semaine sans cours alors qu'une autre promotion du module a cours (sinon, ligne hachurée) ;
            // promotion candidate : ses semaines sans cours parmi celles du module ; une semaine absente de son calendrier est sans cours
            if (!($cours[$num] ?? false) && (!$dansLeModule || \in_array(true, $etats[$num] ?? [], true))) {
                $hors[] = $num;
            }
        }

        return [
            'id' => $p->getId(),
            'nom' => $p->getNomCourt(),
            'etat' => $p->getEtat()->value,
            'hors' => $hors,
            'prefixe' => $p->getCodeHyperplanning(),
            'formation' => $p->getFormation()->getNom(),
        ];
    }

    /**
     * Découpages en groupes de chaque promotion (1.2.3) avec les identifiants Hyperplanning de chaque groupe.
     *
     * @param list<Promotion> $promos
     *
     * @return array<string, list<array{id: ?int, nom: string, nature: string, n: int, ids: list<string>}>>
     */
    private function decoupages(array $promos): array
    {
        $r = [];
        foreach ($promos as $p) {
            $r[$p->getNomCourt()] = array_map(static fn (Decoupage $d) => [
                'id' => $d->getId(),
                'nom' => $d->getNom(),
                'nature' => $d->getNature()->value,
                'n' => $d->getGroupes()->count(),
                'ids' => array_map(static fn (Groupe $g) => implode(' + ', $g->getIdentifiantsHyperplanning()) ?: $g->getLibelle(), $d->getGroupes()->getValues()),
            ], $p->getDecoupages()->getValues());
        }

        return $r ?: (object) [];
    }

    /** Types de salle proposés ; désactivé (1.5.5), un type reste s'il sert déjà dans ce module. @return list<string> */
    private function salles(Module $m): array
    {
        $servies = [...array_map(static fn (TypeSeance $t) => $t->getSalleParDefaut(), $m->getTypesSeance()->getValues()), ...array_map(static fn (CaseSeance $c) => $c->getSalle(), $this->casesDuModule($m))];

        return array_values(array_map(static fn (TypeSalle $s) => $s->getNom(), array_filter($this->em->getRepository(TypeSalle::class)->findBy([], ['rang' => 'ASC']), static fn (TypeSalle $s) => !$s->isDesactive() || \in_array($s, $servies, true))));
    }

    /** Types d'enseignement proposés à l'ajout, avec leurs durées standard (1.5.4). @return list<array{type: string, durees: list<float>}> */
    private function typesEnseignement(): array
    {
        $l = [];
        foreach ($this->em->getRepository(TypeEnseignement::class)->findAll() as $t) {
            $l[$t->getNature()->value] = $t;
        }

        return array_values(array_map(static fn (NatureSeance $n) => ['type' => $n->value, 'durees' => isset($l[$n->value]) ? $l[$n->value]->getDurees() : [1, 1.5, 2, 3, 4]],
            array_filter(NatureSeance::cases(), static fn (NatureSeance $n) => !isset($l[$n->value]) || !$l[$n->value]->isDesactive())));
    }

    /** « f » : personne disponible dans la formation porteuse pour l'année (1.4.2), proposée d'abord (3.4.4). @return list<array{id: int, nom: string, complet: string, f: bool}> */
    private function autresEnseignants(Module $m): array
    {
        $formation = array_map(static fn (Intervention $i) => $i->getPersonne(), $this->em->getRepository(Intervention::class)->findBy(['formation' => $m->getFormationPorteuse(), 'annee' => $m->getAnnee()]));
        $dans = array_filter(array_map(static fn (EnseignantModule $e) => $e->getPersonne()?->getId(), $m->getEnseignants()->getValues()));

        return array_values(array_map(static fn (Personne $p) => ['id' => $p->getId(), 'nom' => $p->getNomCourt(), 'complet' => $p->getNomComplet(), 'f' => \in_array($p, $formation, true)],
            array_filter($this->em->getRepository(Personne::class)->findBy([], ['nom' => 'ASC', 'prenom' => 'ASC']), static fn (Personne $p) => !\in_array($p->getId(), $dans, true))));
    }

    public static function cleCase(CaseSeance $c): string
    {
        $e = $c->getEnseignant();

        return $c->getLundi()->format('Y-m-d') . '|' . $e->getIdNavigateur() . '|' . $c->getTypeSeance()->getId();
    }

    /** @return array<string, array<string, mixed>>|object */
    private function cases(Module $m): array|object
    {
        $r = [];
        foreach ($this->casesDuModule($m) as $c) {
            $r[self::cleCase($c)] = self::caseJson($c);
        }

        return $r ?: (object) [];
    }

    /** @return array<string, mixed> */
    public static function caseJson(CaseSeance $c): array
    {
        return [
            'n' => $c->getNombre(),
            'salle' => $c->getSalle()?->getNom(),
            'eval' => $c->isEvaluation(),
            'grp' => $c->getGroupes(),
            'v' => $c->getVersion(),
            'par' => $c->getModifieePar()?->getNomCourt(),
        ];
    }

    /** @return list<CaseSeance> */
    public function casesDuModule(Module $m): array
    {
        return $this->heures->casesDuModule($m);
    }

    /** @return array<string, array<string, mixed>>|object */
    private function remarques(Module $m): array|object
    {
        $r = [];
        foreach ($this->em->getRepository(SemaineModule::class)->findBy(['module' => $m]) as $sm) {
            $r[$sm->getLundi()->format('Y-m-d')] = [
                'plan' => $sm->getRemarquePlanification() ?? '',
                'peda' => $sm->getRemarquePedagogique() ?? '',
                'cmtd' => $sm->isCmAvantTd(),
                'tdtp' => $sm->isTdAvantTp(),
            ];
        }

        return $r ?: (object) [];
    }

    /**
     * Charge des autres modules pour les promotions de ce module, en heures étudiant par semaine :
     * la plus forte de ses promotions (4.1 ; modules hors présence des élèves exclus).
     *
     * @param array<string, \DateTimeImmutable> $lundis
     *
     * @return array<string, float>|object
     */
    private function charge(Module $m, array $lundis): array|object
    {
        $parPromo = [];
        $promos = $m->getPromotions()->toArray();
        if (!$promos) {
            return (object) [];
        }
        $autres = $this->em->createQueryBuilder()->select('x')->from(Module::class, 'x')->join('x.promotions', 'p')
            ->where('p IN (:p)')->andWhere('x != :m')->andWhere('x.horsPresence = false')
            ->setParameter('p', $promos)->setParameter('m', $m)->distinct()->getQuery()->getResult();
        foreach ($autres as $x) {
            /** @var Module $x */
            foreach ($this->casesDuModule($x) as $c) {
                $t = $c->getTypeSeance();
                $g = $t->getNombreGroupes();
                if (!$g || !$c->getNombre()) {
                    continue;
                }
                $num = $c->getLundi()->format('Y-m-d');
                foreach ($x->getPromotions() as $p) {
                    if (\in_array($p, $promos, true)) {
                        $parPromo[$num][$p->getId()] = ($parPromo[$num][$p->getId()] ?? 0) + $c->getNombre() * $t->getDuree() / $g;
                    }
                }
            }
        }
        $r = [];
        foreach ($parPromo as $num => $h) {
            if (isset($lundis[$num])) {
                $r[$num] = round(max($h), 1);
            }
        }

        return $r ?: (object) [];
    }

    /**
     * Plafond hebdomadaire de la promotion (volume maximal, ou plafond propre à la semaine) : le plus bas des promotions.
     *
     * @param list<Promotion>                   $promos
     * @param array<string, \DateTimeImmutable> $lundis
     *
     * @return array<string, float>|object
     */
    private function plafonds(array $promos, array $lundis): array|object
    {
        $r = [];
        foreach ($promos as $p) {
            foreach ($p->getSemaines() as $s) {
                $num = $s->getCle();
                if (isset($lundis[$num]) && $s->aCours()) {
                    $r[$num] = min($r[$num] ?? \PHP_FLOAT_MAX, $s->getPlafond());
                }
            }
        }

        return $r ?: (object) [];
    }

    /**
     * Maquette : pour chaque élément du module, les heures étudiant des autres modules du même élément avec le même code Apogée (même année).
     * Les heures de ce module sont recalculées dans le navigateur à chaque saisie, avec la même règle (21/12/2026) :
     * un type aux promotions réunies compte sur l'élément de la promotion qui porte, sinon sur l'élément de chaque promotion.
     *
     * @return list<array<string, mixed>>
     */
    private function elements(Module $m): array
    {
        $r = [];
        foreach ($m->getElements() as $me) {
            $el = $me->getElement();
            $autres = array_map(fn (Module $mod) => [
                'nom' => ($el->getCode() ? $el->getCode() . ' — ' : '') . $mod->getNomUsuel(),
                'url' => $this->url->generate('module', ['id' => $mod->getId()]),
                'heures' => (object) $this->heures->heuresSurElement($mod, $el),
            ], $this->heures->autresModules($me));
            $r[] = [
                'code' => $el->getCode(),
                'apogee' => $me->getCodeApogee(),
                'libelle' => $el->getLibelle(),
                'maquette' => $el->getMaquette()->getNom(),
                'formation' => $el->getFormation()->getNom(),
                'court' => explode(' ', $el->getMaquette()->getNom())[0],
                'porteuse' => $el->getFormation() === $m->getFormationPorteuse(),
                'heures' => (object) $me->getHeuresMaquette(),
                'autres' => $autres,
            ];
        }
        usort($r, static fn ($a, $b) => $b['porteuse'] <=> $a['porteuse']);

        return $r;
    }

    /** @return array<string, float> */
    public function heuresSurElement(Module $m, ElementMaquette $el): array
    {
        return $this->heures->heuresSurElement($m, $el);
    }

    /** @return list<array{nom: string, initiales: string, cle: ?string}> */
    private function presence(Module $m, Personne $moi): array
    {
        $depuis = new \DateTimeImmutable('-' . self::PRESENCE_SECONDES . ' seconds');
        $r = [];
        foreach ($this->em->getRepository(Presence::class)->findBy(['module' => $m]) as $p) {
            if ($p->getPersonne() === $moi || $p->getVuLe() < $depuis) {
                continue;
            }
            $per = $p->getPersonne();
            $r[] = ['nom' => $per->getNomComplet(), 'initiales' => mb_strtoupper(mb_substr($per->getPrenom(), 0, 1) . mb_substr($per->getNom(), 0, 1)), 'cle' => $p->getCle()];
        }

        return $r;
    }

    public function marquerPresence(Module $m, Personne $moi, ?string $cle): void
    {
        $p = $this->em->getRepository(Presence::class)->findOneBy(['module' => $m, 'personne' => $moi]);
        if (!$p) {
            $this->em->persist($p = new Presence($m, $moi));
        }
        $p->voir($cle);
        $this->em->flush();
    }

    /** Bandeau de lecture seule : la raison, puis à qui s'adresser (F43) */
    private function aQuiSAdresser(string $raison, Module $m): string
    {
        return match (true) {
            $m->getAnnee()->isClose() => 'Une année close reste consultable, mais ne se modifie plus.',
            str_contains($raison, 'verrouillée') => 'Seule la personne qui a verrouillé la planification peut la déverrouiller.',
            str_contains($raison, 'fermée') => 'Les personnes qui ont la modification sur le module ou au-dessus gardent la main.',
            default => 'Pour demander la modification : la ou le responsable du pôle ' . ($m->getPole()?->getNom() ?? 'du module') . '.',
        };
    }

    /** Une promotion verrouillée ou fermée : pour l'affichage de l'état dans l'entête */
    public static function estOuverte(Promotion $p): bool
    {
        return EtatPromotion::Ouverte === $p->getEtat();
    }

    /**
     * Ordre des colonnes (3.4.4) : la collection suit le rang au chargement, pas après un ajout dans la même requête.
     *
     * @param list<EnseignantModule> $l
     * @return list<EnseignantModule>
     */
    private function parRang(array $l): array
    {
        usort($l, static fn (EnseignantModule $a, EnseignantModule $b) => $a->getRang() <=> $b->getRang());

        return $l;
    }
}
