<?php

namespace App\Service;

use App\Entity\ElementMaquette;
use App\Entity\Etape;
use App\Entity\Maquette;
use App\Entity\Module;
use App\Entity\ModuleElement;
use App\Entity\Personne;
use App\Entity\Promotion;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Faire passer des promotions d'une maquette à une autre (1.2.1, UC-15) : chaque promotion prend l'étape du même public, et ses modules
 * passent de l'élément de l'ancienne maquette à celui de la nouvelle qui en est copié (element_copie_de) ; ceux sans correspondance
 * gardent leur élément et sont listés. Une promotion dont le public n'a pas d'étape dans la nouvelle maquette garde la sienne, par exception.
 */
class ChangementMaquette
{
    public function __construct(private readonly EntityManagerInterface $em, private readonly AccesPromotion $acces)
    {
    }

    public static function etapePour(Maquette $m, Promotion $p): ?Etape
    {
        return $m->getEtapes()->findFirst(static fn ($i, Etape $e) => \in_array($p->getSemestre(), $e->getSemestres(), true) && ($e->getParcours() ?: null) === ($p->getParcours() ?: null) && $e->getModalite() === $p->getModalite());
    }

    /**
     * Ce que ferait le changement, sans rien écrire.
     *
     * @param list<Promotion> $promos
     *
     * @return array{passent: list<array{0: Promotion, 1: Etape}>, restent: list<Promotion>, elements: list<array{module: Module, lien: ModuleElement, vers: ?ElementMaquette, garder: bool, etape: Etape}>}
     */
    public function plan(array $promos, Maquette $vers): array
    {
        $r = ['passent' => [], 'restent' => [], 'elements' => []];
        $partantes = [];
        foreach ($promos as $p) {
            if ($p->getMaquette() === $vers) {
                continue;
            }
            if ($e = self::etapePour($vers, $p)) {
                $r['passent'][] = [$p, $e];
                $partantes[$p->getId()] = $p;
            } elseif ($p->getEtape()) { // sans étape, elle reste à compléter
                $r['restent'][] = $p;
            }
        }
        $vus = [];
        foreach ($r['passent'] as [$p, $etape]) {
            foreach ($this->modules($p) as $m) {
                foreach ($m->getElements() as $lien) {
                    if (null === $p->getMaquette() || $lien->getElement()->getMaquette() !== $p->getMaquette() || isset($vus[$lien->getId()])) {
                        continue;
                    }
                    $vus[$lien->getId()] = true;
                    $r['elements'][] = [
                        'module' => $m, 'lien' => $lien, 'vers' => $this->correspondant($lien->getElement(), $vers), 'etape' => $etape,
                        // une autre promotion du module suit encore l'ancienne maquette : le module garde les deux éléments
                        'garder' => $m->getPromotions()->exists(static fn ($i, Promotion $x) => !isset($partantes[$x->getId()]) && $x->getMaquette() === $lien->getElement()->getMaquette()),
                    ];
                }
            }
        }
        $this->acces->exigerModules(array_map(static fn (array $x) => $x['module'], array_filter($r['elements'], static fn (array $x) => (bool) $x['vers'])));

        return $r;
    }

    /** À la fin du changement, une fois enregistré : ce qui ne doit pas avoir bougé pour qu'on puisse l'annuler. @param array<string, mixed> $avant */
    public function sceller(array $avant): array
    {
        foreach ($avant['promos'] as &$x) {
            $p = $this->acces->promotion((string) $x['id']);
            $x['etat'] = $this->empreinte($p);
        }

        return $avant;
    }

    /** Étape, exception, et modules de la promotion avec leurs éléments de maquette. */
    private function empreinte(Promotion $p): string
    {
        $l = [];
        foreach ($this->modules($p) as $m) {
            $l[] = $m->getId() . ':';
            foreach ($m->getElements() as $x) {
                $l[] = $m->getId() . ':' . $x->getElement()->getId() . ':' . $x->getCodeApogee();
            }
        }
        sort($l);

        return sha1(json_encode([$p->getEtape()?->getId(), $p->isMaquetteParException(), $l], \JSON_THROW_ON_ERROR));
    }

    /** @param array<string, mixed> $plan rend de quoi annuler */
    public function appliquer(Personne $moi, array $plan): array
    {
        $avant = ['promos' => [], 'liens' => []];
        foreach ($plan['passent'] as [$p, $e]) {
            $avant['promos'][] = ['id' => $p->getId(), 'avant' => $p->getEtape()?->getId(), 'exception' => $p->isMaquetteParException(), 'apres' => $e->getId()];
            $this->acces->noterPromo($moi, $p, 'maquette', $p->getMaquette()?->getNom(), $e->getMaquette()->getNom());
            $p->setEtape($e);
        }
        foreach ($plan['restent'] as $p) {
            $avant['promos'][] = ['id' => $p->getId(), 'avant' => $p->getEtape()?->getId(), 'exception' => $p->isMaquetteParException(), 'apres' => $p->getEtape()?->getId()];
            $p->setMaquetteParException(true);
        }
        foreach ($plan['elements'] as ['module' => $m, 'lien' => $lien, 'vers' => $vers, 'garder' => $garder, 'etape' => $etape]) {
            if (!$vers) {
                continue;
            }
            $ancien = $lien->getElement();
            $deja = $m->getElements()->findFirst(static fn ($i, ModuleElement $x) => $x->getElement() === $vers);
            $code = $this->code($vers, $lien->getCodeApogee(), $etape);
            if ($deja && $garder) {
                continue;
            }
            $x = ['module' => $m->getId(), 'avant' => $ancien->getId(), 'code' => $lien->getCodeApogee(), 'vers' => $vers->getId()];
            if ($deja) { // l'élément d'arrivée y est déjà : l'ancien s'en va
                $m->getElements()->removeElement($lien);
                $x['genre'] = 'retire';
            } elseif ($garder) {
                $m->ajouterElement(new ModuleElement($m, $vers, $code));
                $x['genre'] = 'ajoute';
            } else {
                $lien->setElement($vers)->setCodeApogee($code);
                $x['genre'] = 'change';
            }
            $avant['liens'][] = $x;
            $this->acces->noter($moi, $m->getAnnee(), FicheDroits::cle($m), $m->getNomUsuel(), 'élément de maquette', self::nomElement($ancien), self::nomElement($vers));
            $m->incrementerVersionEntete();
        }

        return $avant;
    }

    /** @param array<string, mixed> $avant ce que appliquer() a rendu, scellé */
    public function defaire(Personne $moi, array $avant): void
    {
        foreach ($avant['promos'] as $x) { // tout vérifier avant de changer quoi que ce soit : des modules ont plusieurs promotions
            $p = $this->acces->promotion((string) $x['id']);
            $this->acces->exiger($moi, $p);
            if ($this->empreinte($p) !== $x['etat']) {
                throw new Refus($p->getLibelle() . ' ou les éléments de ses modules ont changé depuis : rien n\'est annulé.', 409);
            }
        }
        $this->acces->exigerModules(array_filter(array_map(fn (array $x) => $this->em->find(Module::class, $x['module']), $avant['liens'])));
        foreach ($avant['promos'] as $x) {
            $p = $this->acces->promotion((string) $x['id']);
            $e = $x['avant'] ? $this->em->find(Etape::class, $x['avant']) : null;
            if ($e !== $p->getEtape()) {
                $this->acces->noterPromo($moi, $p, 'maquette', $p->getMaquette()?->getNom(), $e?->getMaquette()->getNom());
            }
            $p->setEtape($e)->setMaquetteParException($x['exception']);
        }
        foreach ($avant['liens'] as $x) {
            $m = $this->em->find(Module::class, $x['module']);
            $ancien = $this->em->find(ElementMaquette::class, $x['avant']);
            $lien = $m?->getElements()->findFirst(static fn ($i, ModuleElement $y) => $y->getElement()->getId() === $x['vers']);
            if (!$m || !$ancien) {
                continue;
            }
            if ('retire' === $x['genre']) {
                $m->ajouterElement(new ModuleElement($m, $ancien, $x['code']));
            } elseif ($lien && 'ajoute' === $x['genre']) {
                $m->getElements()->removeElement($lien);
            } elseif ($lien) {
                $lien->setElement($ancien)->setCodeApogee($x['code']);
            }
            $this->acces->noter($moi, $m->getAnnee(), FicheDroits::cle($m), $m->getNomUsuel(), 'élément de maquette', $lien ? self::nomElement($lien->getElement()) : null, self::nomElement($ancien));
            $m->incrementerVersionEntete();
        }
    }

    /** Modules dont un élément n'a pas de correspondance : « Dév web (R3.01) ». @param array<string, mixed> $plan @return list<string> */
    public static function sansCorrespondance(array $plan): array
    {
        return array_values(array_unique(array_map(static fn (array $x) => $x['module']->getNomUsuel() . ' (' . ($x['lien']->getElement()->getCode() ?? $x['lien']->getElement()->getLibelle()) . ')', array_filter($plan['elements'], static fn (array $x) => !$x['vers']))));
    }

    /** @param array<string, mixed> $plan */
    public static function nombreModules(array $plan): int
    {
        return \count(array_unique(array_map(static fn (array $x) => $x['module']->getId(), array_filter($plan['elements'], static fn (array $x) => (bool) $x['vers']))));
    }

    /** @return list<Module> */
    public function modules(Promotion $p): array
    {
        return $this->em->createQuery('SELECT m FROM App\Entity\Module m JOIN m.promotions p WHERE p = :p ORDER BY m.nomUsuel')->setParameter('p', $p)->getResult();
    }

    /** L'élément de $vers copié de $el, directement ou de copie en copie ; dans l'autre sens, celui dont $el est la copie. */
    private function correspondant(ElementMaquette $el, Maquette $vers): ?ElementMaquette
    {
        for ($x = $el->getCopieDe(), $n = 0; $x && $n < 20; $x = $x->getCopieDe(), ++$n) {
            if ($x->getMaquette() === $vers) {
                return $x;
            }
        }

        return $vers->getElements()->findFirst(static function ($i, ElementMaquette $c) use ($el) {
            for ($x = $c->getCopieDe(), $n = 0; $x && $n < 20; $x = $x->getCopieDe(), ++$n) {
                if ($x === $el) {
                    return true;
                }
            }

            return false;
        });
    }

    /** Code Apogée du module : le même s'il existe dans la nouvelle maquette, sinon celui de l'étape suivie, sinon le premier. */
    private function code(ElementMaquette $el, string $actuel, Etape $e): string
    {
        $codes = $el->getCodesApogee();

        return \in_array($actuel, $codes, true) ? $actuel : ($el->dans($e)?->getCodeApogee() ?? $codes[0] ?? $actuel);
    }

    private static function nomElement(ElementMaquette $e): string
    {
        return trim(($e->getCode() ?? $e->getLibelle()) . ', ' . $e->getMaquette()->getNom());
    }
}
