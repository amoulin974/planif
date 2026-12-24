<?php

namespace App\Service;

use App\Entity\ElementEtape;
use App\Entity\ElementMaquette;
use App\Entity\Etape;
use App\Entity\Maquette;
use App\Entity\Modification;
use App\Entity\Partage;
use App\Entity\Ue;
use App\Enum\Modalite;
use App\Enum\ModeSuivi;
use App\Enum\NatureElement;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Ce que contient une maquette et ce qui y manque (UC-33, UC-20 ; 2.1.11, 2.2.1), sans rien enregistrer :
 * état de chaque étape pour l'écran, heures équivalent TD, partage entre étapes, contrôles.
 * Trois niveaux de contrôle, jamais mélangés : « bloquant » (à corriger), « remplir » (pas encore saisi), « attention » (à vérifier, n'empêche rien).
 */
class EtatMaquette
{
    public const TYPES = ['CM', 'TD', 'TP'];
    private const HETD = ['CM' => 1.5, 'TD' => 1.0, 'TP' => 1.0];
    public const ENCADREMENT = 'Encadrement pédagogique (projet)';
    public const VOIES = ['etudiant' => 'étudiants', 'apprenti' => 'apprentis', 'pro' => 'contrats pro', 'fc' => 'autre formation continue'];
    public const EVALUATIONS = ['CC intégral', 'Rapport et soutenance', 'Examen terminal'];
    public const ENSEIGNEMENTS = ['présentiel', 'distanciel', 'hybride'];
    /** Sections du Conseil national des universités, libellés abrégés d'après l'annexe du ministère ; 38 à 59 et 75 n'existent pas. */
    public const CNU = [
        '01' => 'Droit privé et sciences criminelles', '02' => 'Droit public', '03' => 'Histoire du droit et des institutions', '04' => 'Science politique', '05' => 'Sciences économiques',
        '06' => 'Sciences de gestion', '07' => 'Sciences du langage', '08' => 'Langues et littératures anciennes', '09' => 'Langue et littérature françaises', '10' => 'Littératures comparées',
        '11' => 'Études anglophones', '12' => 'Études germaniques et scandinaves', '13' => 'Études slaves et baltes', '14' => 'Études romanes', '15' => 'Langues africaines, asiatiques et autres',
        '16' => 'Psychologie et ergonomie', '17' => 'Philosophie', '18' => 'Architecture et arts', '19' => 'Sociologie, démographie', '20' => 'Anthropologie, ethnologie, préhistoire',
        '21' => 'Histoire ancienne et médiévale', '22' => 'Histoire moderne et contemporaine', '23' => 'Géographie', '24' => 'Aménagement de l\'espace, urbanisme',
        '25' => 'Mathématiques', '26' => 'Mathématiques appliquées', '27' => 'Informatique', '28' => 'Milieux denses et matériaux', '29' => 'Constituants élémentaires', '30' => 'Milieux dilués et optique',
        '31' => 'Chimie théorique, physique, analytique', '32' => 'Chimie organique, minérale, industrielle', '33' => 'Chimie des matériaux', '34' => 'Astronomie, astrophysique', '35' => 'Structure et évolution de la Terre',
        '36' => 'Terre solide', '37' => 'Enveloppes fluides de la Terre et des autres planètes', '60' => 'Mécanique, génie mécanique, génie civil', '61' => 'Génie informatique, automatique', '62' => 'Énergétique, génie des procédés',
        '63' => 'Génie électrique, électronique', '64' => 'Biochimie et biologie moléculaire', '65' => 'Biologie cellulaire', '66' => 'Physiologie', '67' => 'Biologie des populations et écologie',
        '68' => 'Biologie des organismes', '69' => 'Neurosciences', '70' => 'Sciences de l\'éducation', '71' => 'Information et communication', '72' => 'Épistémologie, histoire des sciences',
        '73' => 'Cultures et langues régionales', '74' => 'STAPS', '76' => 'Théologie catholique', '77' => 'Théologie protestante',
    ];

    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    // ---------- lire une étape ----------

    /** Charge la maquette et son contenu en quelques requêtes, au lieu d'une par ligne. */
    public function precharger(Maquette $m): void
    {
        foreach ([
            'SELECT m, e, u FROM App\Entity\Maquette m LEFT JOIN m.etapes e LEFT JOIN e.ues u WHERE m = :m',
            'SELECT m, el FROM App\Entity\Maquette m LEFT JOIN m.elements el WHERE m = :m',
            'SELECT el, x, c FROM App\Entity\ElementMaquette el LEFT JOIN el.etapes x LEFT JOIN x.coefficients c WHERE el.maquette = :m',
            'SELECT el, p FROM App\Entity\ElementMaquette el LEFT JOIN el.partages p WHERE el.maquette = :m',
            'SELECT e, x FROM App\Entity\Etape e LEFT JOIN e.elements x WHERE e.maquette = :m',
        ] as $dql) {
            $this->em->createQuery($dql)->setParameter('m', $m)->getResult();
        }
    }

    /** Modules d'un semestre (éléments qui comptent dans des UE), dans l'ordre. @return list<ElementEtape> */
    public function modules(Etape $e, ?int $semestre = null): array
    {
        return $this->lignes($e, $semestre, false);
    }

    /** Encadrement pédagogique et suivis, hors UE. @return list<ElementEtape> */
    public function suivis(Etape $e, ?int $semestre = null): array
    {
        return $this->lignes($e, $semestre, true);
    }

    /** @return list<ElementEtape> */
    private function lignes(Etape $e, ?int $semestre, bool $horsUe): array
    {
        $l = $e->getElements()->filter(static fn (ElementEtape $x) => $x->getElement()->isHorsUe() === $horsUe && (null === $semestre || $x->getSemestre() === $semestre))->getValues();
        usort($l, static fn (ElementEtape $a, ElementEtape $b) => [$a->getSemestre(), $a->getRang(), $a->getId()] <=> [$b->getSemestre(), $b->getRang(), $b->getId()]);

        return $l;
    }

    /** @return list<Ue> */
    public function ues(Etape $e, int $semestre): array
    {
        return $e->getUes()->filter(static fn (Ue $u) => $u->getSemestre() === $semestre)->getValues();
    }

    /** « BUT 3 » pour « BUT 3 parcours A alternance » : le libellé sans son parcours ni sa modalité. */
    public static function base(Etape $e): string
    {
        $l = $e->getLibelle();
        foreach (array_filter([Modalite::Commune !== $e->getModalite() ? $e->getModalite()->value : null, $e->getParcours() ? 'parcours ' . $e->getParcours() : null]) as $fin) {
            $l = str_ends_with($l, " $fin") ? substr($l, 0, -\strlen(" $fin")) : $l;
        }

        return $l;
    }

    public static function libelle(string $base, ?string $parcours, Modalite $modalite): string
    {
        return implode(' ', array_filter([$base, $parcours ? "parcours $parcours" : null, Modalite::Commune !== $modalite ? $modalite->value : null]));
    }

    /** « parcours A alternance » ; à défaut, le libellé. */
    public static function court(Etape $e): string
    {
        return self::libelle('', $e->getParcours(), $e->getModalite()) ?: $e->getLibelle();
    }

    // ---------- heures équivalent TD ----------

    /** Un type porté par une autre étape ne compte pas ici. */
    public function hetd(ElementEtape $x): float
    {
        if ($x->getElement()->isHorsUe()) {
            return round(($x->getHeures()['suivi'] ?? 0) * match ($x->getElement()->getModeSuivi()) {
                ModeSuivi::ParEtudiant => $x->getEtape()->getPrevision() ?? 0,
                ModeSuivi::ParGroupe => $x->getEtape()->getGroupes()['TD'] ?? 0,
                default => 1,
            }, 2);
        }
        $t = 0.0;
        foreach (self::HETD as $type => $k) {
            $t += $x->portePar($type) ? 0 : $x->getHeure($type) * $x->getGroupe($type) * $k;
        }

        return round($t, 2);
    }

    public function hetdEtape(Etape $e, ?int $semestre = null): float
    {
        return round(array_sum(array_map($this->hetd(...), [...$this->modules($e, $semestre), ...$this->suivis($e, $semestre)])), 2);
    }

    // ---------- partage entre étapes ----------

    /** Commun aux parcours d'après son numéro : deux numéros de parcours (« R5.A.14 = R5.D.12 ») ou aucun (« R5.03 »). */
    public static function communParNumero(?string $numero): bool
    {
        return null !== $numero && (str_contains($numero, '=') || preg_match('/^(R|S|P|SAÉ|SAE)\s?\d\.\d/u', $numero));
    }

    /** Le même module dans les autres étapes, au même semestre. @return list<ElementEtape> */
    public function voisines(ElementEtape $x): array
    {
        return $x->getElement()->getEtapes()->filter(static fn (ElementEtape $y) => $y !== $x && $y->getSemestre() === $x->getSemestre())->getValues();
    }

    /** Étapes du même semestre et de la même modalité, dans un autre parcours. @return list<Etape> */
    public function soeurs(Etape $e, int $semestre): array
    {
        return $e->getMaquette()->getEtapes()->filter(static fn (Etape $x) => $x !== $e && $x->getModalite() === $e->getModalite()
            && $x->getParcours() !== $e->getParcours() && \in_array($semestre, $x->getSemestres(), true))->getValues();
    }

    /** Lignes à qui proposer le partage : module commun d'après son numéro, pas partagé ici ni gardé séparé. @return list<ElementEtape> */
    public function aPartager(ElementEtape $x): array
    {
        $el = $x->getElement();
        if ($x->isPartage() || $x->isPartageEcarte() || !self::communParNumero($el->getCode())) {
            return [];
        }
        $soeurs = $this->soeurs($x->getEtape(), $x->getSemestre());

        return array_values(array_filter($this->voisines($x), static fn (ElementEtape $y) => !$y->isPartageEcarte() && \in_array($y->getEtape(), $soeurs, true)));
    }

    /** Partages d'heures d'un élément, tels que l'écran les montre. @return list<array{types: list<string>, porte: int, avec: list<int>, code: string}> */
    public function partages(ElementMaquette $el): array
    {
        return array_values($el->getPartages()->filter(static fn (Partage $p) => $p->isActif())->map($this->partage(...))->toArray());
    }

    /** @return array{types: list<string>, porte: int, avec: list<int>, code: string} */
    public function partage(Partage $p): array
    {
        $avec = array_map(static fn (ElementEtape $x) => $x->getEtape()->getId(), $p->getLignes());
        sort($avec);

        return ['types' => array_values(array_intersect(self::TYPES, $p->getTypesCommuns())), 'porte' => $p->getEtapePorteuse()->getId(), 'avec' => $avec, 'code' => $p->getCodeCommun() ?? ''];
    }

    /** Change dès qu'un partage de l'élément change : sert à ne pas écraser le choix d'un autre (T1). */
    public function empreinte(ElementMaquette $el): string
    {
        $partages = $el->getPartages()->map($this->partage(...))->getValues();
        sort($partages);
        $ecartes = $el->getEtapes()->filter(static fn (ElementEtape $x) => $x->isPartageEcarte())->map(static fn (ElementEtape $x) => $x->getEtape()->getId())->getValues();
        sort($ecartes);

        return substr(md5(json_encode([$partages, $ecartes], \JSON_THROW_ON_ERROR)), 0, 12);
    }

    // ---------- contrôles ----------

    /**
     * Tout ce qui reste à corriger, à remplir ou à vérifier avant le fichier de l'université.
     *
     * @return list<array{etape: int, etapeNom: string, semestre: int, pas: string, niveau: string, texte: string, cle: ?string}>
     *         pas : ue, modules, coef ou heures ; cle : la case en cause (« ele-12:heures.CM »)
     */
    public function controles(Maquette $m): array
    {
        return array_merge([], ...$m->getEtapes()->map($this->controlesEtape(...))->getValues());
    }

    /** @return list<array{etape: int, etapeNom: string, semestre: int, pas: string, niveau: string, texte: string, cle: ?string}> */
    public function controlesEtape(Etape $e): array
    {
        $r = [];
        $semestres = $e->getSemestres();
        foreach ($semestres as $s) {
            $add = static function (string $pas, string $niveau, string $texte, ?string $cle = null) use (&$r, $e, $s): void {
                $r[] = ['etape' => $e->getId(), 'etapeNom' => $e->getLibelle(), 'semestre' => $s, 'pas' => $pas, 'niveau' => $niveau, 'texte' => $texte, 'cle' => $cle];
            };
            if ($s === $semestres[0] && !$e->getCode()) {
                $add('ue', 'remplir', 'code Apogée de l\'étape', 'etp-' . $e->getId() . ':code');
            }
            $ues = $this->ues($e, $s);
            $modules = $this->modules($e, $s);
            $this->controlerUes($e, $ues, $add);
            if (!$modules) {
                foreach (['modules', 'coef', 'heures'] as $p) {
                    $add($p, 'remplir', 'aucun module');
                }
                continue;
            }
            foreach ($this->suivis($e, $s) as $x) {
                if (empty($x->getHeures()['suivi'])) {
                    $add('modules', 'remplir', 'heures de « ' . ($x->getElement()->getLibelle() ?: 'suivi sans nom') . ' »', "ele-{$x->getId()}:heures.suivi");
                }
            }
            $totaux = $this->totaux($ues, $modules);
            foreach ($ues as $k => $u) {
                $t = $totaux[$u->getId()];
                if (abs($t - 100) > 0.01) {
                    $add('coef', $t ? 'bloquant' : 'remplir', 'UE ' . self::numeroUe($u, $k) . ($t ? ' : les coefficients font ' . self::nbr($t) . ', pas 100' : ''), "ele-{$modules[0]->getId()}:coef.{$u->getId()}");
                }
            }
            $complets = !array_filter($totaux, static fn (float $t) => abs($t - 100) > 0.01);
            foreach ($modules as $k => $x) {
                $this->controlerModule($x, $k, $complets, $add);
            }
        }

        return $r;
    }

    /** @param list<Ue> $ues */
    private function controlerUes(Etape $e, array $ues, callable $add): void
    {
        if (!$ues) {
            $add('ue', 'remplir', 'aucune UE');

            return;
        }
        $ects = array_sum(array_map(static fn (Ue $u) => $u->getEcts(), $ues));
        if (abs($ects - 30) > 0.01) {
            $add('ue', 'bloquant', 'les ECTS du semestre font ' . self::nbr($ects) . ', pas 30', "ue-{$ues[0]->getId()}:ects");
        }
        $codes = array_count_values(array_filter($e->getUes()->map(static fn (Ue $u) => (string) $u->getCode())->getValues()));
        foreach ($ues as $k => $u) {
            if ('' === $u->getLibelle()) {
                $add('ue', 'remplir', 'libellé de l\'UE ' . ($k + 1), "ue-{$u->getId()}:libelle");
            }
            if (!$u->getCode()) {
                $add('ue', 'remplir', 'code de l\'UE ' . self::numeroUe($u, $k), "ue-{$u->getId()}:code");
            } elseif ($codes[$u->getCode()] > 1) {
                $add('ue', 'bloquant', 'le code ' . $u->getCode() . ' sert à deux UE de l\'étape', "ue-{$u->getId()}:code");
            }
        }
    }

    private function controlerModule(ElementEtape $x, int $k, bool $complets, callable $add): void
    {
        $el = $x->getElement();
        $id = 'ele-' . $x->getId();
        $nom = $el->getCode() ?: ($el->getLibelle() ?: 'module ' . ($k + 1));
        $portes = array_filter(self::TYPES, static fn (string $t) => null !== $x->portePar($t));
        $ailleurs = $portes && !array_filter(self::TYPES, static fn (string $t) => $x->getHeure($t) && !$x->portePar($t));
        foreach (['numero' => [$el->getCode(), 'numéro de '], 'libelle' => [$el->getLibelle(), 'libellé de '], 'codeApogee' => [$x->getCodeApogee(), 'code Apogée de ']] as $champ => [$v, $t]) {
            if (!$v) {
                $add('modules', 'remplir', $t . $nom, "$id:$champ");
            }
        }
        if (!$x->getSectionCnu()) {
            $add('modules', $ailleurs ? 'attention' : 'remplir', $ailleurs ? "$nom : section CNU absente (facultative, le module est porté par {$x->getPartage()->getEtapePorteuse()->getLibelle()})" : "section CNU de $nom", "$id:sectionCnu");
        }
        if ($complets && $x->getCoefficients()->isEmpty() && $u = $this->ues($x->getEtape(), $x->getSemestre())[0] ?? null) {
            $add('coef', 'attention', "$nom ne compte dans aucune UE", "$id:coef.{$u->getId()}");
        }
        if (!array_filter(self::TYPES, $x->getHeure(...))) {
            $add('heures', 'remplir', "heures de $nom", $x->portePar('CM') ? "$id:partage" : "$id:heures.CM");
        }
        foreach (self::TYPES as $t) {
            if (!$x->portePar($t) && $x->getHeure($t) && !$x->getGroupe($t)) {
                $add('heures', 'bloquant', "$nom : " . self::nbr($x->getHeure($t)) . " h de $t sans groupe, comptées pour 0", "$id:groupes.$t");
            }
        }
        if ($x->isPartage() && !$x->getPartage()->getLignePorteuse()) {
            $add('heures', 'bloquant', "$nom : partagé, mais aucune étape ne porte les heures communes", "$id:partage");
        } elseif ($this->aPartager($x)) {
            $add('heures', 'bloquant', "$nom : commun aux parcours d'après son numéro ; le partager ou le garder séparé", "$id:partage");
        }
    }

    /**
     * Total des coefficients de chaque UE.
     *
     * @param list<Ue>           $ues
     * @param list<ElementEtape> $modules
     *
     * @return array<int, float>
     */
    private function totaux(array $ues, array $modules): array
    {
        $r = array_fill_keys(array_map(static fn (Ue $u) => $u->getId(), $ues), 0.0);
        foreach ($modules as $x) {
            foreach ($x->getCoefficients() as $c) {
                $r[$c->getUe()->getId()] = round(($r[$c->getUe()->getId()] ?? 0) + $c->getValeur(), 2);
            }
        }

        return $r;
    }

    /** « 3.1 » pour « 3.1 Réaliser » ; à défaut son rang. */
    private static function numeroUe(Ue $u, int $k): string
    {
        return explode(' ', $u->getLibelle())[0] ?: (string) ($k + 1);
    }

    public static function nbr(float $x): string
    {
        return str_replace('.', ',', (string) round($x, 2));
    }

    // ---------- état pour l'écran ----------

    /**
     * Maquette entière pour le navigateur. Une étape dont il a déjà la dernière version n'est rendue que par son identifiant.
     *
     * @param array<int|string, mixed> $connues version de chaque étape connue du navigateur
     */
    public function etat(Maquette $m, array $connues = []): array
    {
        $v = $this->version(); // lue avant le contenu : au pire, on renvoie une fois de trop
        $this->precharger($m);
        $etapes = array_map($this->etape(...), $m->getEtapes()->getValues());

        return [
            'v' => $v, 'id' => $m->getId(), 'nom' => $m->getNom(), 'etat' => $m->getEtat()->value, 'parcours' => $m->getParcours(),
            'hetd' => round(array_sum(array_column($etapes, 'hetd')), 2),
            'etapes' => array_map(static fn (array $e) => ($connues[$e['id']] ?? null) === $e['v'] ? ['id' => $e['id'], 'v' => $e['v']] : $e, $etapes),
        ];
    }

    /** Change dès qu'une modification est enregistrée dans l'outil : évite de tout recalculer à chaque rafraîchissement. */
    public function version(): string
    {
        $x = $this->em->createQuery('SELECT COUNT(j.id) AS n, MAX(j.id) AS d FROM ' . Modification::class . " j WHERE j.champ NOT LIKE 'séances%'")->getSingleResult(); // les séances ne changent aucune maquette

        return $x['n'] . '-' . $x['d'];
    }

    /** Une étape : caractéristiques, semestres (UE, modules, suivis), heures équivalent TD, contrôles ; « v » change avec le contenu. */
    public function etape(Etape $e): array
    {
        $source = $this->modules($e) ? null : $this->sourceDeCopie($e);
        $r = [
            'id' => $e->getId(), 'nom' => $e->getLibelle(), 'base' => self::base($e), 'court' => self::court($e), 'parcours' => $e->getParcours() ?? '', 'modalite' => $e->getModalite()->value,
            'code' => $e->getCode() ?? '', 'voies' => $e->getVoies(), 'prevision' => $e->getPrevision(), 'groupes' => $e->getGroupes(), 'hetd' => $this->hetdEtape($e),
            'copier' => $source ? ['id' => $source->getId(), 'nom' => $source->getLibelle(), 'court' => self::court($source)] : null,
            'semestres' => array_map(fn (int $s) => $this->semestre($e, $s), $e->getSemestres()),
            'controles' => array_map(static fn (array $c) => array_diff_key($c, ['etape' => 0, 'etapeNom' => 0]), $this->controlesEtape($e)),
        ];

        return $r + ['v' => substr(md5(json_encode($r, \JSON_THROW_ON_ERROR)), 0, 12)];
    }

    private function semestre(Etape $e, int $s): array
    {
        $ues = $this->ues($e, $s);
        $modules = $this->modules($e, $s);
        $totaux = $this->totaux($ues, $modules);

        return [
            's' => $s, 'hetd' => $this->hetdEtape($e, $s),
            'soeurs' => array_map(static fn (Etape $x) => $x->getId(), $this->soeurs($e, $s)),
            'ects' => round(array_sum(array_map(static fn (Ue $u) => $u->getEcts(), $ues)), 1),
            'ues' => array_map(static fn (Ue $u) => ['id' => $u->getId(), 'libelle' => $u->getLibelle(), 'code' => $u->getCode() ?? '', 'opt' => $u->isOptionnelle(), 'ects' => $u->getEcts(), 'total' => $totaux[$u->getId()]], $ues),
            'modules' => array_map($this->module(...), $modules),
            'suivis' => array_map(fn (ElementEtape $x) => ['id' => $x->getId(), 'nom' => $x->getElement()->getLibelle(), 'mode' => ($x->getElement()->getModeSuivi() ?? ModeSuivi::Forfait)->value, 'h' => $x->getHeures()['suivi'] ?? 0, 'hetd' => $this->hetd($x)], $this->suivis($e, $s)),
        ];
    }

    private function module(ElementEtape $x): array
    {
        $el = $x->getElement();
        $coef = [];
        foreach ($x->getCoefficients() as $c) {
            $coef[$c->getUe()->getId()] = $c->getValeur();
        }
        $types = [];
        foreach (self::TYPES as $t) {
            $types[$t] = ['h' => $x->getHeure($t), 'g' => $x->getGroupes()[$t] ?? null, 'porte' => $x->portePar($t)?->getEtape()->getId()];
        }

        return [
            'id' => $x->getId(), 'num' => $el->getCode() ?? '', 'nom' => $el->getLibelle(), 'nature' => $el->getNature()->value, 'code' => $x->getCodeApogee() ?? '',
            'opt' => $x->isOptionnel(), 'teds' => $el->isTeds(), 'cnu' => $x->getSectionCnu() ?? '', 'eval' => $x->getEvaluation(), 'type' => $x->getTypeEnseignement(), 'com' => $x->getCommentaire() ?? '',
            'perso' => $x->getHeures()['perso'] ?? 0, 'types' => $types, 'coef' => (object) $coef, 'hetd' => $this->hetd($x),
            'partage' => $x->isPartage() ? $this->partage($x->getPartage()) : null, 'partages' => $this->partages($el), 'commun' => $x->getPartage()?->getCodeCommun() ?? '', 'empreinte' => $this->empreinte($el),
            'voisines' => array_map(static fn (ElementEtape $y) => $y->getEtape()->getId(), $this->voisines($x)),
            'proposer' => array_map(static fn (ElementEtape $y) => $y->getEtape()->getId(), $this->aPartager($x)),
        ];
    }

    /** Étape à copier dans une étape sans module : mêmes semestres, de préférence le même parcours. */
    private function sourceDeCopie(Etape $e): ?Etape
    {
        $l = $e->getMaquette()->getEtapes()->filter(fn (Etape $x) => $x !== $e && $x->getSemestres() === $e->getSemestres() && $this->modules($x))->getValues();
        usort($l, static fn (Etape $a, Etape $b) => ($b->getParcours() === $e->getParcours()) <=> ($a->getParcours() === $e->getParcours()));

        return $l[0] ?? null;
    }

    /** Listes de choix de l'écran. */
    public static function listes(): array
    {
        return [
            'cnu' => array_map(static fn ($k, string $v) => [str_pad((string) $k, 2, '0', \STR_PAD_LEFT), $v], array_keys(self::CNU), self::CNU),
            'evaluations' => self::EVALUATIONS, 'enseignements' => self::ENSEIGNEMENTS, 'natures' => array_column(NatureElement::cases(), 'value'),
            'voies' => array_map(null, array_keys(self::VOIES), array_values(self::VOIES)),
        ];
    }
}
