<?php

namespace App\Service\MaquetteExcel;

use App\Entity\Coefficient;
use App\Entity\ElementEtape;
use App\Entity\Etape;
use App\Entity\ModuleElement;
use App\Entity\Ue;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Une étape sous une forme commune à la planif, à la copie gardée à l'export et aux fichiers Excel : c'est elle que l'on compare.
 *
 * cle (« e5 », « n:VET1 » si elle n'existe pas encore), id, nom, semestres, champs (code, inscrits, prevision, voies, groupes),
 * et trois genres de lignes, indexées par leur clé (« u12 », « x34 », « n1 » si nouvelle) :
 * - ue : s, libelle, code, ects, caractere ;
 * - mod (partage : heures communes ; porte : ce que l'étape ne porte pas elle-même) : s, numero, libelle, code, codeCommun, cnu, cnu2, evaluation, type, commentaire, caractere, teds, coef (clé d'UE => valeur),
 *   heures (CM, TD, TP, perso), groupes (null : ceux de l'étape), porte (type => clé de l'étape qui porte) ;
 * - hors : s, libelle, mode, heures, code.
 */
class EtatEtape
{
    public const TYPES = ['CM', 'TD', 'TP'];
    public const EVALUATIONS = ['CC intégral', 'Rapport et soutenance', 'Examen terminal'];
    public const ENSEIGNEMENTS = ['présentiel', 'distanciel', 'hybride'];
    public const CARACTERES = ['obligatoire', 'optionnel'];
    /** ModeSuivi => libellé */
    public const MODES = ['forfait' => 'forfait', 'groupe' => 'par groupe', 'etudiant' => 'par étudiant'];
    public const VOIES = ['etudiant' => 'étudiants', 'apprenti' => 'apprentis', 'pro' => 'contrats pro', 'fc' => 'autre formation continue'];
    /** Clé d'un champ => [libellé, taille maximale d'un texte] ; ects, heures… : nombres. L'ordre est celui de l'affichage. */
    public const CHAMPS = [
        'etape' => ['code' => ['code Apogée', 20], 'inscrits' => ['inscrits de l\'année précédente', 0], 'prevision' => ['effectif prévu', 0], 'voies' => ['voies d\'accès', 0], 'groupes' => ['nombre de groupes', 0]],
        'ue' => ['libelle' => ['libellé', 120], 'code' => ['code Apogée', 20], 'ects' => ['ECTS', 0], 'caractere' => ['caractère', 0]],
        'mod' => ['numero' => ['numéro', 40], 'libelle' => ['libellé', 150], 'code' => ['code Apogée', 20], 'codeCommun' => ['code Apogée commun', 20], 'cnu' => ['section CNU', 0], 'cnu2' => ['section CNU secondaire', 0],
            'evaluation' => ['évaluation', 40], 'type' => ['type d\'enseignement', 0], 'commentaire' => ['commentaire', 255], 'caractere' => ['caractère', 0], 'teds' => ['TEDS', 0], 'partage' => ['heures communes', 0]],
        'hors' => ['libelle' => ['libellé', 150], 'code' => ['code Apogée', 20], 'mode' => ['calcul', 0], 'heures' => ['heures', 0]],
    ];
    /** Champs d'un module enregistrés sur l'élément, donc communs à toutes les étapes qui l'ont */
    public const COMMUNS = ['numero', 'libelle', 'codeCommun', 'teds'];

    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    public static function cle(Etape $e): string
    {
        return 'e' . $e->getId();
    }

    /** Heures communes d'une ligne : « CM e5 », les types puis l'étape qui porte. @param list<string> $types */
    public static function partage(array $types, string $porteuse): string
    {
        return implode(', ', array_intersect(self::TYPES, $types)) . ' ' . $porteuse;
    }

    public function lire(Etape $e): array
    {
        $ue = $mod = $hors = [];
        foreach ($e->getUes() as $u) {
            $ue['u' . $u->getId()] = ['s' => $u->getSemestre(), 'libelle' => $u->getLibelle(), 'code' => $u->getCode() ?? '', 'ects' => $u->getEcts(), 'caractere' => self::CARACTERES[(int) $u->isOptionnelle()]];
        }
        $elements = $e->getElements()->getValues();
        usort($elements, static fn (ElementEtape $a, ElementEtape $b) => [$a->getSemestre(), $a->getRang(), $a->getId()] <=> [$b->getSemestre(), $b->getRang(), $b->getId()]);
        foreach ($elements as $x) {
            $el = $x->getElement();
            if ($el->isHorsUe()) {
                $hors['x' . $x->getId()] = ['s' => $x->getSemestre(), 'libelle' => $el->getLibelle(), 'code' => $x->getCodeApogee() ?? '', 'mode' => $el->getModeSuivi()->value ?? 'forfait', 'heures' => (float) ($x->getHeures()['suivi'] ?? 0)];
                continue;
            }
            $coef = array_fill_keys(array_keys($ue), 0.0);
            foreach ($x->getCoefficients() as $c) {
                /** @var Coefficient $c */
                $coef['u' . $c->getUe()->getId()] = $c->getValeur();
            }
            $heures = $groupes = $porte = [];
            foreach (self::TYPES as $t) {
                $heures[$t] = $x->getHeure($t);
                $groupes[$t] = isset($x->getGroupes()[$t]) ? (int) $x->getGroupes()[$t] : null;
                if ($p = $x->portePar($t)) {
                    $porte[$t] = self::cle($p->getEtape());
                }
            }
            $mod['x' . $x->getId()] = [
                's' => $x->getSemestre(), 'numero' => $el->getCode() ?? '', 'libelle' => $el->getLibelle(), 'code' => $x->getCodeApogee() ?? '', 'codeCommun' => $el->getCodeCommun() ?? '',
                'cnu' => $x->getSectionCnu() ?? '', 'cnu2' => $x->getSectionCnu2() ?? '', 'evaluation' => $x->getEvaluation(), 'type' => $x->getTypeEnseignement(), 'commentaire' => $x->getCommentaire() ?? '',
                'caractere' => self::CARACTERES[(int) $x->isOptionnel()], 'teds' => $el->isTeds() ? 'oui' : 'non', 'coef' => $coef, 'heures' => $heures + ['perso' => (float) ($x->getHeures()['perso'] ?? 0)], 'groupes' => $groupes, 'porte' => $porte,
                'partage' => $x->isPartage() && $el->getEtapePorteuse() && $el->getTypesCommuns() ? self::partage($el->getTypesCommuns(), self::cle($el->getEtapePorteuse())) : '',
            ];
        }

        return [
            'cle' => self::cle($e), 'id' => $e->getId(), 'nom' => $e->getLibelle(), 'semestres' => $e->getSemestres(),
            'champs' => ['code' => $e->getCode() ?? '', 'inscrits' => $e->getInscrits(), 'prevision' => $e->getPrevision(), 'voies' => $e->getVoies(), 'groupes' => $e->getGroupes()],
            'ue' => $ue, 'mod' => $mod, 'hors' => $hors,
        ];
    }

    /**
     * Ce qui empêche de retirer une ligne, et les étapes qui partagent l'élément.
     *
     * @return array<string, array{gardee: ?string, aussi: list<string>}> par clé de ligne
     */
    public function liens(Etape $e): array
    {
        $modules = [];
        foreach ($this->em->createQuery('SELECT me, m FROM ' . ModuleElement::class . ' me JOIN me.module m JOIN me.element el WHERE el.maquette = :m')->setParameter('m', $e->getMaquette())->getResult() as $me) {
            $modules[$me->getElement()->getId()][$me->getModule()->getId()] = $me->getModule()->getNomUsuel();
        }
        $r = [];
        foreach ($e->getElements() as $x) {
            $el = $x->getElement();
            $partage = $x->isPartage() && $el->getEtapePorteuse() === $e && $el->getEtapes()->exists(static fn ($i, ElementEtape $y) => $y !== $x && $y->isPartage());
            $m = array_unique($modules[$el->getId()] ?? []);
            $r['x' . $x->getId()] = [
                'gardee' => $partage ? 'gardé : il porte des heures communes' : ($m ? 'gardé : ' . (\count($m) > 1 ? 'des modules de planification y sont rattachés' : 'un module de planification y est rattaché') . ' (' . implode(', ', $m) . ')' : null),
                'aussi' => array_values($el->getEtapes()->filter(static fn (ElementEtape $y) => $y !== $x)->map(static fn (ElementEtape $y) => $y->getEtape()->getLibelle())->getValues()),
            ];
        }

        return $r;
    }

    /** « 3.1 » pour « 3.1 Réaliser… » ou « UE 3.1_Réaliser » ; à défaut le libellé, puis le code */
    public static function nomUe(array $u): string
    {
        $l = $u['libelle'] instanceof Valeur ? $u['libelle']->lue : $u['libelle'];

        return preg_match('/^(?:UE\s*)?(\d+(?:\.\w+)*)/u', $l, $m) ? $m[1] : (mb_strimwidth($l, 0, 30, '…') ?: ($u['code'] instanceof Valeur ? '' : $u['code']));
    }

    /** Texte sans accents, majuscules ni ponctuation, pour rapprocher deux écritures */
    public static function plat(string $t): string
    {
        return (string) preg_replace('/[^a-z0-9]+/', '', (string) transliterator_transliterate('Any-Latin; Latin-ASCII; Lower()', $t));
    }
}
