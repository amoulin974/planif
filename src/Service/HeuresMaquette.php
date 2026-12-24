<?php

namespace App\Service;

use App\Entity\CaseSeance;
use App\Entity\ElementMaquette;
use App\Entity\Module;
use App\Entity\ModuleElement;
use App\Entity\Promotion;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Heures étudiant face à la maquette (3.6.1), même règle pour la liste des modules (3.1.1) et l'écran d'un module :
 * - par élément et code Apogée, tous les modules de ce code confondus (21/12/2026) ;
 * - un type aux promotions réunies compte sur l'élément de la promotion qui porte, sinon sur l'élément de chaque promotion.
 */
class HeuresMaquette
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    /** @return list<CaseSeance> */
    public function casesDuModule(Module $m): array
    {
        return $this->em->getRepository(CaseSeance::class)->createQueryBuilder('c')
            ->join('c.enseignant', 'e')->where('e.module = :m')->setParameter('m', $m)->getQuery()->getResult();
    }

    /**
     * Heures étudiant qu'un module compte sur un élément, par type d'enseignement.
     *
     * @return array<string, float>
     */
    public function heuresSurElement(Module $m, ElementMaquette $el): array
    {
        $f = $el->getFormation();
        $r = [];
        $parType = [];
        foreach ($this->casesDuModule($m) as $c) {
            $parType[$c->getTypeSeance()->getId()] = ($parType[$c->getTypeSeance()->getId()] ?? 0) + $c->getNombre();
        }
        foreach ($m->getTypesSeance() as $t) {
            $g = $t->getNombreGroupes();
            if (!$g || empty($parType[$t->getId()])) {
                continue;
            }
            $porte = $t->isReunirPromotions() && $m->getPromotions()->count() > 1
                ? (!$f || $t->getPorteuseEffective()?->getFormation() === $f)
                : (!$f || $m->getPromotions()->exists(static fn ($i, Promotion $p) => $p->getFormation() === $f));
            if ($porte) {
                $r[$t->getNature()->value] = round(($r[$t->getNature()->value] ?? 0) + $parType[$t->getId()] * $t->getDuree() / $g, 1);
            }
        }

        return $r;
    }

    /**
     * Les autres modules de la même année qui ont le même élément avec le même code Apogée ; tant qu'aucun code n'est saisi, ceux d'une même étape.
     *
     * @return list<Module>
     */
    public function autresModules(ModuleElement $me): array
    {
        $r = [];
        $code = $me->getCodeEffectif();
        $etapes = $me->getEtapes();
        foreach ($this->em->getRepository(ModuleElement::class)->findBy(['element' => $me->getElement()]) as $x) {
            $mod = $x->getModule();
            if ($mod === $me->getModule() || $mod->getAnnee() !== $me->getModule()->getAnnee() || $x->getCodeEffectif() !== $code) {
                continue;
            }
            $siennes = $x->getEtapes();
            if ('' !== $code || (!$etapes && !$siennes) || array_filter($etapes, static fn ($e) => \in_array($e, $siennes, true))) {
                $r[] = $mod;
            }
        }

        return $r;
    }

    /**
     * Heures planifiées sur l'élément principal du module, tous les modules du même code confondus, et heures de maquette.
     *
     * @return array{0: float, 1: float}
     */
    public function bilan(Module $m): array
    {
        $me = $m->getElements()->first();
        if (!$me) {
            return [0.0, 0.0];
        }
        $el = $me->getElement();
        $planifie = 0.0;
        foreach ([$m, ...$this->autresModules($me)] as $mod) {
            $planifie += array_sum($this->heuresSurElement($mod, $el));
        }

        return [round($planifie, 1), (float) array_sum($me->getHeuresMaquette())];
    }
}
