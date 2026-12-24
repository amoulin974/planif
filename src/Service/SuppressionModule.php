<?php

namespace App\Service;

use App\Entity\Affectation;
use App\Entity\CaseSeance;
use App\Entity\EnseignantModule;
use App\Entity\Modification;
use App\Entity\Module;
use App\Entity\Personne;
use App\Entity\Pole;
use App\Entity\Presence;
use App\Entity\SemaineModule;
use App\Enum\EtatPromotion;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Supprimer un module (3.3.1) : après une confirmation qui montre la planification perdue ; pas d'archivage, le module est propre à une année.
 *
 * À ajouter avec les itérations suivantes, quand ces données existeront :
 * - des séances réalisées rattachées au module : refus, l'outil explique pourquoi et le module reste dans son année ;
 * - un module déjà exporté vers Hyperplanning : rappel de le supprimer aussi dans Hyperplanning ;
 * - une fiche de service verrouillée qui le compte : elle passe dans « Fiches à revoir ».
 */
class SuppressionModule
{
    public function __construct(private readonly EntityManagerInterface $em, private readonly Droits $droits)
    {
    }

    /** Raison du refus, ou '' : il faut la modification en planification sur le pôle du module ou au-dessus (UC-21). */
    public function refus(Personne $moi, Module $m): string
    {
        $a = $m->getAnnee();
        if ($a->isClose()) {
            return 'L\'année ' . $a->getCode() . ' est close : rien ne s\'y modifie.';
        }
        $permis = $this->droits->surNoeud($moi, $a, $m->getFormationPorteuse(), true);
        foreach ($permis ? [] : $this->droits->affectations($moi, $a) as $x) {
            $permis = $permis || ($x->isModification() && $x->getNoeud() instanceof Pole && $x->getNoeud() === $m->getPole());
        }
        if (!$permis) {
            return 'Pour supprimer un module, il faut la modification en planification sur son pôle ou au-dessus.';
        }
        foreach ($m->getPromotions() as $p) {
            if (EtatPromotion::Verrouillee === $p->getEtat()) {
                return 'La planification de ' . $p->getNomCourt() . ' est verrouillée.';
            }
        }

        return '';
    }

    /**
     * Ce qui serait perdu.
     *
     * @return array{seances: float, semaines: int, enseignants: list<string>, remarques: int}
     */
    public function perte(Module $m): array
    {
        $seances = 0.0;
        $semaines = [];
        $cases = $this->em->createQuery('SELECT c FROM ' . CaseSeance::class . ' c JOIN c.enseignant e WHERE e.module = :m')->setParameter('m', $m)->getResult();
        foreach ($cases as $c) {
            if ($c->getNombre() > 0) {
                $seances += $c->getNombre();
                $semaines[$c->getLundi()->format('Y-m-d')] = true;
            }
        }

        return [
            'seances' => round($seances, 1),
            'semaines' => \count($semaines),
            'enseignants' => array_values(array_filter(array_map(static fn (EnseignantModule $e) => $e->getPersonne()?->getNomCourt(), $m->getEnseignants()->getValues()))),
            'remarques' => \count(array_filter($this->em->getRepository(SemaineModule::class)->findBy(['module' => $m]), static fn (SemaineModule $s) => $s->getRemarquePlanification() || $s->getRemarquePedagogique())),
        ];
    }

    /** @param mixed $montree la perte que la personne avait sous les yeux : si elle a changé, on redemande (T1) */
    public function supprimer(Personne $moi, Module $m, mixed $montree): void
    {
        if ($r = $this->refus($moi, $m)) {
            throw new Refus($r, 403);
        }
        $perte = $this->perte($m);
        if ($montree != $perte) {
            throw new Refus('La planification de ce module vient de changer : relisez ce qui serait perdu.', 409, ['perte' => $perte]);
        }
        $this->em->wrapInTransaction(fn () => $this->retirer($moi, $m));
    }

    /** Retire le module et tout ce qui en dépend, et l'écrit au journal ; à appeler dans une transaction. */
    public function retirer(Personne $moi, Module $m): void
    {
        if ($r = $this->refus($moi, $m)) {
            throw new Refus($r, 403);
        }
        $p = $this->perte($m);
        $h = static fn (float $n) => rtrim(rtrim(number_format($n, 1, ',', ''), '0'), ',');
        $avant = sprintf('%s séance(s) sur %d semaine(s) ; %s', $h($p['seances']), $p['semaines'], implode(', ', $p['enseignants']) ?: 'aucun enseignant');
        $this->em->persist(new Modification($moi, FicheDroits::cle($m), trim($m->getCode() . ' ' . $m->getNomUsuel()), 'suppression', $avant, null, $m->getAnnee()));

        $this->em->createQuery('DELETE FROM ' . CaseSeance::class . ' c WHERE c.enseignant IN (SELECT e.id FROM ' . EnseignantModule::class . ' e WHERE e.module = :m)')->execute(['m' => $m]);
        foreach ([SemaineModule::class, Presence::class, Affectation::class] as $classe) {
            $this->em->createQuery("DELETE FROM $classe x WHERE x.module = :m")->execute(['m' => $m]);
        }
        foreach ($this->em->getRepository(Module::class)->findBy(['jumeauDe' => $m]) as $j) {
            $j->setJumeauDe(null);
        }
        foreach ($m->getEnseignants() as $e) {
            foreach ($e->getTypesAssures()->toArray() as $t) {
                $e->nePlusAssurer($t);
            }
        }
        array_map($m->retirerPromotion(...), $m->getPromotions()->toArray());
        $this->em->flush();
        // éléments, types et leurs découpages, enseignants : retirés avec le module (orphanRemoval)
        $this->em->remove($m);
        $this->em->flush();
        $this->droits->oublier();
    }
}
