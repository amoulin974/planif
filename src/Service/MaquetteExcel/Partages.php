<?php

namespace App\Service\MaquetteExcel;

use App\Entity\ElementEtape;
use App\Entity\ElementMaquette;
use App\Entity\Etape;
use App\Entity\Partage;

/**
 * SEUL endroit où les échanges Excel lisent et écrivent le partage d'un module entre étapes (2.2.1) : un groupe d'étapes, celle qui porte,
 * les types communs et le code Apogée commun. Un module peut en avoir plusieurs, l'initial et l'alternance ont souvent chacun le leur.
 * Un code commun sans heures communes est gardé par un partage sans type.
 */
final class Partages
{
    /** Partage que suit une ligne, l'étape qui porte comprise. @return array{porteuse: Etape, types: list<string>}|null */
    public static function lire(ElementEtape $x): ?array
    {
        $p = $x->isPartage() ? $x->getPartage() : null;

        return $p ? ['porteuse' => $p->getEtapePorteuse(), 'types' => array_values(array_intersect(EtatEtape::TYPES, $p->getTypesCommuns()))] : null;
    }

    public static function codeCommun(ElementEtape $x): string
    {
        return $x->getPartage()?->getCodeCommun() ?? '';
    }

    /** « Garder séparé » : commun d'après son numéro, mais pas partagé */
    public static function ecarter(ElementEtape $x, bool $oui): void
    {
        $x->setPartageEcarte($oui);
    }

    /**
     * Remplace les partages d'un module.
     *
     * @param list<array{porteuse: Etape, types: list<string>, avec: list<ElementEtape>}> $groupes avec : l'étape qui porte et celles qui suivent ; le plus suivi d'abord
     * @param array<int, string>                                                          $codes   code commun voulu, par spl_object_id de ligne ; les autres gardent le leur
     */
    public static function ecrire(ElementMaquette $el, array $groupes, array $codes = []): void
    {
        $avant = $heures = [];
        foreach ($el->getEtapes() as $x) {
            $avant[spl_object_id($x)] = self::codeCommun($x);
            $lues = []; // une étape qui quitte un partage garde les heures qu'elle y lisait
            foreach (EtatEtape::TYPES as $t) {
                if ($x->portePar($t)) {
                    $lues[$t] = $x->getHeure($t);
                }
            }
            $heures[spl_object_id($x)] = array_filter($x->getHeures() + $lues);
        }
        foreach ($el->getEtapes() as $x) {
            $x->setHeures($heures[spl_object_id($x)])->setPartage(null);
        }
        $libres = $el->getPartages()->getValues();
        foreach ($groupes as ['porteuse' => $porteuse, 'types' => $types, 'avec' => $avec]) {
            $p = self::reprendre($libres, static fn (Partage $p) => $p->isActif() && $p->getEtapePorteuse() === $porteuse) ?? new Partage($el, $porteuse);
            $ids = array_map(spl_object_id(...), $avec);
            $voulus = array_intersect_key($codes, array_flip($ids));
            $code = $voulus ? implode('', \array_slice(array_filter($voulus), 0, 1)) : implode('', \array_slice(array_filter(array_intersect_key($avant, array_flip($ids))), 0, 1));
            $el->ajouterPartage($p->setTypesCommuns($types)->setCodeCommun($code ?: null));
            foreach ($avec as $x) {
                if ($x->getEtape() !== $porteuse) { // les types communs se lisent chez l'étape qui porte
                    $sans = array_flip($types);
                    $x->setHeures(array_diff_key($x->getHeures(), $sans))->setGroupes(array_diff_key($x->getGroupes(), $sans));
                }
                if (!$x->getPartage()) { // une étape peut porter deux groupes aux types différents : elle suit le premier
                    $x->setPartage($p)->setPartageEcarte(false);
                }
            }
        }
        foreach ($el->getEtapes() as $x) {
            $code = $codes[spl_object_id($x)] ?? $avant[spl_object_id($x)];
            if ($x->getPartage() || '' === $code) {
                continue;
            }
            $p = $el->getPartages()->findFirst(static fn ($i, Partage $p) => !$p->isActif() && $p->getCodeCommun() === $code) ?? (new Partage($el, $x->getEtape()))->setCodeCommun($code);
            $el->ajouterPartage($p);
            $x->setPartage($p);
        }
        foreach ($el->getPartages()->getValues() as $p) {
            if (!$el->getEtapes()->exists(static fn ($i, ElementEtape $x) => $x->getPartage() === $p)) {
                $el->retirerPartage($p);
            }
        }
    }

    /** @param list<Partage> $libres */
    private static function reprendre(array &$libres, callable $regle): ?Partage
    {
        foreach ($libres as $i => $p) {
            if ($regle($p)) {
                unset($libres[$i]);

                return $p;
            }
        }

        return null;
    }
}
