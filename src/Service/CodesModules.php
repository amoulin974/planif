<?php

namespace App\Service;

use App\Entity\ElementMaquette;
use App\Entity\Etape;
use App\Entity\ModuleElement;
use Doctrine\ORM\EntityManagerInterface;

/** Le code Apogée choisi par les modules suit celui de la maquette (3.4.1), saisi à l'écran ou importé ; une année close ne change plus. */
class CodesModules
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    /**
     * À appeler quand les nouveaux codes sont dans l'élément. Un module qui n'avait pas de code reçoit celui de son étape.
     *
     * @param list<array{0: ?string, 1: ?string, 2: ?Etape}> $changements ancien code, nouveau code, étape (null : code commun d'un partage)
     */
    public function suivre(ElementMaquette $el, array $changements): void
    {
        if (!$changements || !$el->getId()) {
            return;
        }
        $codes = $el->getCodesApogee();
        $orphelins = [];
        foreach ($this->em->getRepository(ModuleElement::class)->findBy(['element' => $el]) as $me) {
            $code = $me->getCodeApogee();
            if ($me->getModule()->getAnnee()->isClose() || \in_array($code, $codes, true)) {
                continue;
            }
            if ('' === $code) {
                $me->setCodeApogee($me->getCodeEffectif());
                continue;
            }
            $l = array_values(array_filter($changements, static fn (array $c) => $c[0] === $code));
            usort($l, static fn (array $a, array $b) => \in_array($b[2], $me->getEtapes(), true) <=> \in_array($a[2], $me->getEtapes(), true));
            if ($nouveaux = array_values(array_filter(array_column($l, 1)))) {
                $me->setCodeApogee($nouveaux[0]);
            } elseif ($l) {
                $orphelins[$code][] = EnregistrementMaquette::nomPlanif($me->getModule());
            }
        }
        foreach ($orphelins as $code => $modules) {
            throw new Refus("Le code $code sert à des modules : " . implode(', ', $modules) . '. Remplacez-le, sans le vider.');
        }
    }
}
