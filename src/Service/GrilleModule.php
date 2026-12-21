<?php

namespace App\Service;

use App\Entity\CaseSeance;
use App\Entity\EnseignantModule;
use App\Entity\Module;
use App\Entity\ModuleElement;
use App\Entity\SemaineModule;
use App\Entity\SemainePromotion;
use App\Entity\TypeSeance;
use App\Enum\NatureSeance;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Données de l'écran d'un module (UC-4) : semaines, colonnes (enseignant × type assuré), cases,
 * séances par groupe (3.6.2), totaux et heures étudiant face à la maquette (3.6.1).
 */
class GrilleModule
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    /** @return array<string, mixed> */
    public function construire(Module $m): array
    {
        $types = $m->getTypesSeance()->toArray();
        $colonnes = [];
        foreach ($m->getEnseignants() as $e) {
            foreach ($types as $t) {
                if ($e->getTypesAssures()->contains($t)) {
                    $colonnes[] = ['e' => $e, 't' => $t];
                }
            }
        }

        // cases : [lundi][enseignant][type] => CaseSeance
        $cases = [];
        foreach ($this->em->getRepository(CaseSeance::class)->createQueryBuilder('c')
            ->join('c.enseignant', 'e')->where('e.module = :m')->setParameter('m', $m)->getQuery()->getResult() as $c) {
            /** @var CaseSeance $c */
            $cases[$c->getLundi()->format('Y-m-d')][$c->getEnseignant()->getId()][$c->getTypeSeance()->getId()] = $c;
        }
        $semainesModule = [];
        foreach ($this->em->getRepository(SemaineModule::class)->findBy(['module' => $m]) as $sm) {
            $semainesModule[$sm->getLundi()->format('Y-m-d')] = $sm;
        }

        // semaines : calendrier des promotions du module (3.4.5)
        $parLundi = [];
        foreach ($m->getPromotions() as $p) {
            foreach ($p->getSemaines() as $s) {
                /** @var SemainePromotion $s */
                $parLundi[$s->getLundi()->format('Y-m-d')][] = $s;
            }
        }
        ksort($parLundi);
        $semaines = [];
        $totCol = array_fill(0, \count($colonnes), 0.0);
        $parGroupeTotal = [];
        foreach ($parLundi as $lundi => $sp) {
            $sansCours = array_values(array_filter($sp, static fn (SemainePromotion $s) => !$s->aCours()));
            $etat = !$sansCours ? 'cours' : (\count($sansCours) === \count($sp) ? 'vacances' : 'grisee');
            $valeurs = [];
            foreach ($colonnes as $i => $col) {
                $c = $cases[$lundi][$col['e']->getId()][$col['t']->getId()] ?? null;
                $valeurs[$i] = $c;
                if ($c && 'cours' === $etat) {
                    $totCol[$i] += $c->getNombre();
                }
            }
            $parGroupe = [];
            foreach ($types as $t) {
                $n = 0.0;
                foreach ($colonnes as $i => $col) {
                    if ($col['t'] === $t && $valeurs[$i]) {
                        $n += $valeurs[$i]->getNombre();
                    }
                }
                $g = $t->getNombreGroupes();
                $parGroupe[$t->getId()] = $g && $n ? $n / $g : null;
                if ('cours' === $etat && $g) {
                    $parGroupeTotal[$t->getId()] = ($parGroupeTotal[$t->getId()] ?? 0) + $n / $g;
                }
            }
            $premiere = $sp[0];
            $semaines[] = [
                'lundi' => $premiere->getLundi(),
                'numero' => $premiere->getNumero(),
                'etat' => $etat,
                'note' => 'grisee' === $etat
                    ? implode(', ', array_map(static fn (SemainePromotion $s) => $s->getPromotion()->getNomCourt(), $sansCours)) . ' sans cours'
                    : ($premiere->getNote() ?? ('vacances' === $etat ? 'Sans cours' : null)),
                'cases' => $valeurs,
                'parGroupe' => $parGroupe,
                'remarques' => $semainesModule[$lundi] ?? null,
                'aReplacer' => 'grisee' === $etat ? array_sum(array_map(static fn ($c) => $c?->getNombre() ?? 0, $valeurs)) : 0,
            ];
        }

        return [
            'types' => $types,
            'colonnes' => $colonnes,
            'enTete' => $this->enTete($colonnes),
            'semaines' => $semaines,
            'totalColonnes' => $totCol,
            'parGroupeTotal' => $parGroupeTotal,
            'maquette' => $this->maquette($m),
        ];
    }

    /**
     * Première ligne d'en-tête : un enseignant et le nombre de ses colonnes.
     *
     * @param list<array{e: EnseignantModule, t: TypeSeance}> $colonnes
     *
     * @return list<array{e: EnseignantModule, n: int}>
     */
    private function enTete(array $colonnes): array
    {
        $r = [];
        foreach ($colonnes as $c) {
            $dernier = array_key_last($r);
            if (null !== $dernier && $r[$dernier]['e'] === $c['e']) {
                ++$r[$dernier]['n'];
            } else {
                $r[] = ['e' => $c['e'], 'n' => 1];
            }
        }

        return $r;
    }

    /**
     * Heures étudiant planifiées face à la maquette, par type d'enseignement, calculées sur l'élément du module
     * en additionnant tous les modules de l'année qui le portent (3.6.1).
     *
     * @return array{element: ?string, modules: list<array{module: Module, heures: array<string, float>}>, lignes: list<array{nature: string, planifie: float, maquette: float, reste: float}>}
     */
    public function maquette(Module $m): array
    {
        $el = $m->getElementPrincipal();
        if (!$el) {
            return ['element' => null, 'modules' => [], 'lignes' => []];
        }
        $modules = array_map(static fn (ModuleElement $me) => $me->getModule(), $this->em->getRepository(ModuleElement::class)->findBy(['element' => $el]));
        $modules = array_values(array_filter($modules, static fn (Module $x) => $x->getAnnee() === $m->getAnnee()));
        $parModule = [];
        foreach ($modules as $x) {
            $parModule[] = ['module' => $x, 'heures' => $this->heuresEtudiant($x)];
        }
        $natures = array_unique([...array_keys($el->getHeures()), ...array_merge(...array_map(static fn ($p) => array_keys($p['heures']), $parModule ?: [['heures' => []]]))]);
        $lignes = [];
        foreach (NatureSeance::cases() as $n) {
            if (!\in_array($n->value, $natures, true)) {
                continue;
            }
            $planifie = array_sum(array_map(static fn ($p) => $p['heures'][$n->value] ?? 0, $parModule));
            $maq = (float) ($el->getHeures()[$n->value] ?? 0);
            $lignes[] = ['nature' => $n->value, 'planifie' => round($planifie, 1), 'maquette' => $maq, 'reste' => round($maq - $planifie, 1)];
        }

        return ['element' => $el->getCode(), 'modules' => $parModule, 'lignes' => $lignes];
    }

    /** @return array<string, float> heures étudiant par type d'enseignement, toutes les séances du module */
    private function heuresEtudiant(Module $m): array
    {
        $r = [];
        foreach ($m->getTypesSeance() as $t) {
            $g = $t->getNombreGroupes();
            if (!$g) {
                continue;
            }
            $n = (float) $this->em->createQueryBuilder()->select('COALESCE(SUM(c.nombre), 0)')->from(CaseSeance::class, 'c')
                ->where('c.typeSeance = :t')->setParameter('t', $t)->getQuery()->getSingleScalarResult();
            $r[$t->getNature()->value] = ($r[$t->getNature()->value] ?? 0) + $n * $t->getDuree() / $g;
        }

        return $r;
    }
}
