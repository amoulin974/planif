<?php

namespace App\Service\MaquetteExcel;

use App\Entity\ElementEtape;
use App\Entity\ElementMaquette;
use App\Entity\Etape;

/**
 * SEUL endroit où les échanges Excel lisent et écrivent le partage d'un module entre étapes (2.2.1). Partout ailleurs, un partage est un
 * groupe d'étapes : celle qui porte, les types communs et les lignes qui le suivent ; un module peut en avoir plusieurs (l'initial et
 * l'alternance ont chacun le leur). Le modèle actuel n'en garde qu'un par module : les autres s'écrivent avec 0 groupe et le
 * commentaire « CM porté par… », relus ici comme un partage par commentaire().
 */
final class Partages
{
    /** Partage que suit une ligne, l'étape qui porte comprise. @return array{porteuse: Etape, types: list<string>}|null */
    public static function lire(ElementEtape $x): ?array
    {
        $el = $x->getElement();
        $p = $x->isPartage() ? $el->getEtapePorteuse() : null;

        return $p && $el->getTypesCommuns() ? ['porteuse' => $p, 'types' => array_values(array_intersect(EtatEtape::TYPES, $el->getTypesCommuns()))] : null;
    }

    public static function codeCommun(ElementEtape $x): string
    {
        return $x->getElement()->getCodeCommun() ?? '';
    }

    public static function ecrireCodeCommun(ElementEtape $x, string $code): void
    {
        $x->getElement()->setCodeCommun($code ?: null);
    }

    /** « Garder séparé » : commun d'après son numéro, mais pas partagé */
    public static function ecarter(ElementEtape $x, bool $oui): void
    {
        $x->getElement()->setPartageEcarte($oui);
    }

    /**
     * Remplace les partages d'un module, le plus suivi d'abord.
     *
     * @param list<array{porteuse: Etape, types: list<string>, avec: list<ElementEtape>}> $groupes avec : l'étape qui porte et celles qui suivent
     */
    public static function ecrire(ElementMaquette $el, array $groupes): void
    {
        $el->getEtapes()->map(static fn (ElementEtape $x) => $x->setPartage(false));
        $el->setEtapePorteuse($groupes[0]['porteuse'] ?? null)->setTypesCommuns($groupes[0]['types'] ?? []);
        foreach ($groupes as $i => ['porteuse' => $p, 'types' => $types, 'avec' => $avec]) {
            foreach ($avec as $x) {
                if (0 === $i) {
                    $x->setPartage(true);
                }
                if ($x->getEtape() === $p) {
                    continue;
                }
                $sans = array_flip($types);
                if (0 === $i) { // les types communs se lisent chez l'étape qui porte
                    $x->setHeures(array_diff_key($x->getHeures(), $sans))->setGroupes(array_diff_key($x->getGroupes(), $sans));
                } else {
                    $porteur = $el->dans($p);
                    $x->setHeures(array_filter(array_combine($types, array_map($porteur->getHeure(...), $types)) + $x->getHeures()))->setGroupes(array_fill_keys($types, 0) + $x->getGroupes());
                    $texte = implode('/', $types) . ' porté par ' . $p->getLibelle();
                    if (!str_contains((string) $x->getCommentaire(), $texte)) {
                        $x->setCommentaire(mb_substr($texte . ($x->getCommentaire() ? ' ; ' . $x->getCommentaire() : ''), 0, 255));
                    }
                }
            }
        }
    }

    /** Partage écrit dans le commentaire, faute de place dans le modèle. @return array{0: list<string>, 1: string, 2: string}|null */
    public static function commentaire(ElementEtape $x): ?array
    {
        $r = FichierUniversite::commentairePorte(explode(' ; ', (string) $x->getCommentaire())[0]);

        return $r && 'porte' === $r[1] ? $r : null;
    }
}
