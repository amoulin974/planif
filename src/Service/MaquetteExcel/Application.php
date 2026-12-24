<?php

namespace App\Service\MaquetteExcel;

use App\Entity\Coefficient;
use App\Entity\ElementEtape;
use App\Entity\ElementMaquette;
use App\Entity\Etape;
use App\Entity\Maquette;
use App\Entity\Modification;
use App\Entity\Personne;
use App\Entity\Ue;
use App\Enum\Modalite;
use App\Enum\ModeSuivi;
use App\Enum\NatureElement;
use App\Service\CodesModules;
use Doctrine\ORM\EntityManagerInterface;

/** Reporte dans la maquette les changements retenus d'un fichier. N'écrit rien en base elle-même : l'appelant valide la transaction. */
class Application
{
    private Maquette $maquette;
    /** @var array<string, Etape> par clé */
    private array $etapes = [];
    /** @var array<string, Ue> par « étape|clé » */
    private array $ues = [];
    /** @var list<array{0: Etape, 1: string, 2: ?string, 3: ?string}> étape, champ, avant, après */
    private array $journal = [];
    /** @var array<int, ElementMaquette> éléments dont le partage a pu changer */
    private array $partages = [];
    /** @var array<int, array{porteuse: Etape, types: list<string>}|null> partage voulu, par ligne */
    private array $suivis = [];
    /** @var array<int, string> code commun voulu, par ligne */
    private array $codes = [];

    public function __construct(private readonly EntityManagerInterface $em, private readonly CodesModules $codesModules)
    {
    }

    /**
     * @param array<string, array>       $fichiers    état lu dans le fichier, par clé d'étape
     * @param list<array<string, mixed>> $changements ceux que la personne a retenus (Comparaison)
     */
    public function appliquer(Maquette $m, array $fichiers, array $changements, Personne $auteur): void
    {
        $this->maquette = $m;
        $this->etapes = $this->ues = $this->journal = $this->partages = $this->suivis = $this->codes = [];
        $codes = [];
        foreach ($m->getElements() as $el) {
            foreach ($el->getEtapes() as $x) {
                $codes[] = [$x, $x->getCodeApogee(), $x->getPartage()?->getCodeCommun()];
            }
        }
        foreach ($m->getEtapes() as $e) {
            $this->etapes[EtatEtape::cle($e)] = $e;
            foreach ($e->getUes() as $u) {
                $this->ues[EtatEtape::cle($e) . '|u' . $u->getId()] = $u;
            }
        }
        $retenus = ['etape' => [], 'ue' => [], 'mod' => [], 'hors' => []];
        foreach ($changements as $c) {
            $retenus[$c['g']][] = $c;
        }
        // les étapes, puis leurs UE, puis les lignes qui s'y rapportent ; les retraits en dernier
        foreach ($retenus['etape'] as $c) {
            $this->etape($c, $fichiers[$c['etape']]);
        }
        $retraits = [];
        foreach (['ue', 'hors', 'mod'] as $g) {
            foreach ($retenus[$g] as $c) {
                if ('retrait' === $c['sorte']) {
                    $retraits[] = $c;
                    continue;
                }
                $e = $this->etapes[$c['etape']] ?? null;
                if (!$e) {
                    continue;
                }
                $f = $fichiers[$c['etape']][$g][$c['ligne']];
                empty($c['nouveau']) ? $this->modifier($e, $c, $f) : $this->ajouter($e, $c, $f);
            }
        }
        // une étape nouvelle vient entière
        foreach ($retenus['etape'] as $c) {
            foreach (empty($c['nouveau']) ? [] : ['ue', 'mod', 'hors'] as $g) {
                foreach ($fichiers[$c['etape']][$g] as $cle => $f) {
                    $this->ajouter($this->etapes[$c['etape']], ['etape' => $c['etape'], 'g' => $g, 'ligne' => $cle], $f, false);
                }
            }
        }
        foreach ($retraits as $c) {
            $this->retirer($this->etapes[$c['etape']], $c);
        }
        $this->finirPartages();
        $this->suivreCodes($codes);
        $parcours = array_values(array_unique(array_filter([...$m->getParcours(), ...$m->getEtapes()->map(static fn (Etape $e) => $e->getParcours())->getValues()])));
        sort($parcours);
        if ($parcours !== $m->getParcours()) {
            $m->setParcours($parcours);
        }
        $this->em->flush(); // les étapes nouvelles reçoivent leur identifiant, qui sert de clé au journal
        foreach ($this->journal as [$e, $champ, $avant, $apres]) {
            $this->em->persist(new Modification($auteur, 'etp-' . $e->getId(), mb_substr($e->getLibelle(), 0, 150), mb_substr($champ, 0, 60), $avant, $apres));
        }
    }

    /** Les modules de l'année gardent un code qui existe, comme à l'écran. @param list<array{0: ElementEtape, 1: ?string, 2: ?string}> $avant */
    private function suivreCodes(array $avant): void
    {
        $changements = $elements = [];
        foreach ($avant as [$x, $code, $commun]) {
            $k = spl_object_id($x->getElement());
            $elements[$k] = $x->getElement();
            if ($code !== $x->getCodeApogee()) {
                $changements[$k][] = [$code, $x->getCodeApogee(), $x->getEtape()];
            }
            if ($commun !== $x->getPartage()?->getCodeCommun()) {
                $changements[$k][] = [$commun, $x->getPartage()?->getCodeCommun(), null];
            }
        }
        foreach ($changements as $k => $l) {
            $this->codesModules->suivre($elements[$k], $l);
        }
    }

    private function etape(array $c, array $f): void
    {
        if (empty($c['nouveau'])) {
            $e = $this->etapes[$c['etape']];
            $v = $c['valeur'];
            match ($c['champ']) {
                'code' => $e->setCode($v ?: null),
                'inscrits' => $e->setInscrits($v),
                'prevision' => $e->setPrevision($v),
                'voies' => $e->setVoies($v),
                'groupes' => $e->setGroupes($v),
            };
            $this->noter($e, $c['quoi'], $c['avant'], $c['apres']);

            return;
        }
        $e = (new Etape($this->maquette, $f['nom'], $f['semestres']))->setParcours($f['parcours'])->setModalite(Modalite::from($f['modalite']))->setCode($f['champs']['code'] ?: null)
            ->setInscrits($f['champs']['inscrits'])->setPrevision($f['champs']['prevision'])->setVoies($f['champs']['voies'])->setGroupes($f['champs']['groupes'])
            ->setRang(1 + max([-1, ...$this->maquette->getEtapes()->map(static fn (Etape $x) => $x->getRang())->getValues()]));
        $this->maquette->ajouterEtape($e);
        $this->etapes[$c['etape']] = $e;
        $this->noter($e, 'création', null, $c['apres']);
    }

    private function modifier(Etape $e, array $c, array $f): void
    {
        $v = $c['valeur'];
        [$champ, $i] = explode('.', $c['champ'], 2) + [1 => ''];
        if ('ue' === $c['g']) {
            $u = $this->ues[$c['etape'] . '|' . $c['ligne']];
            match ($champ) {
                'libelle' => $u->setLibelle($v),
                'code' => $u->setCode($v ?: null),
                'ects' => $u->setEcts($v),
                'caractere' => $u->setOptionnelle('optionnel' === $v),
            };
        } else {
            $x = $this->ligne($e, $c['ligne']);
            $el = $x->getElement();
            match ($champ) {
                'numero' => $el->setCode($v),
                'libelle' => $el->setLibelle($v),
                'code' => $x->setCodeApogee($v ?: null),
                'codeCommun' => $this->coder($x, $v),
                'cnu' => $x->setSectionCnu($v ?: null),
                'cnu2' => $x->setSectionCnu2($v ?: null),
                'evaluation' => $x->setEvaluation($v),
                'type' => $x->setTypeEnseignement($v),
                'commentaire' => $x->setCommentaire($v ?: null),
                'caractere' => $x->setOptionnel('optionnel' === $v),
                'teds' => $el->setTeds('oui' === $v),
                'mode' => $el->setModeSuivi(ModeSuivi::from($v)),
                'heures' => $x->setHeures(array_filter(['' === $i ? 'suivi' : $i => $v] + $x->getHeures())),
                'groupes' => $x->setGroupes(array_filter([$i => $v] + $x->getGroupes(), static fn ($n) => null !== $n)),
                'coef' => $this->coefficient($c['etape'], $x, $i, $v),
                'partage' => $this->partager($x, $v),
            };
        }
        $this->noter($e, "{$c['ou']}, {$c['quoi']}", $c['avant'], $c['apres']);
    }

    private function ajouter(Etape $e, array $c, array $f, bool $noter = true): void
    {
        if ('ue' === $c['g']) {
            $u = (new Ue($e, $f['s'], $f['libelle']))->setCode($f['code'] ?: null)->setEcts($f['ects'])->setOptionnelle('optionnel' === $f['caractere'])
                ->setCompetence($this->competence($f['libelle']))->setRang($e->getUes()->filter(static fn (Ue $x) => $x->getSemestre() === $f['s'])->count());
            $e->ajouterUe($u);
            $this->ues[$c['etape'] . '|' . $c['ligne']] = $u;
        } elseif ('hors' === $c['g']) {
            $el = (new ElementMaquette($this->maquette, null, $f['libelle'], NatureElement::Projet))->setHorsUe(true)->setModeSuivi(ModeSuivi::from($f['mode']))->setRang(1 + $this->maquette->getElements()->count());
            $this->maquette->ajouterElement($el);
            $this->rattacher($el, $e, $f)->setHeures(array_filter(['suivi' => $f['heures']]));
        } else {
            $el = $this->maquette->getElements()->findFirst(static fn ($i, ElementMaquette $x) => $x->getCode() === $f['numero']);
            if (!$el) {
                $el = (new ElementMaquette($this->maquette, $f['numero'], $f['libelle'], self::nature($f['numero'], $f['libelle'])))
                    ->setTeds('oui' === $f['teds'])->setRang(1 + $this->maquette->getElements()->count());
                $this->maquette->ajouterElement($el);
            }
            $x = $this->rattacher($el, $e, $f)->setHeures(array_filter(array_diff_key($f['heures'], $f['porte'] ?? [])))
                ->setGroupes(array_filter($f['groupes'], static fn ($n) => null !== $n))->setSectionCnu($f['cnu'] ?: null)->setSectionCnu2(($f['cnu2'] ?? '') ?: null)
                ->setEvaluation($f['evaluation'])->setTypeEnseignement($f['type'])->setCommentaire($f['commentaire'] ?: null)->setOptionnel('optionnel' === $f['caractere']);
            foreach ($f['coef'] as $ue => $v) {
                $this->coefficient($c['etape'], $x, $ue, $v);
            }
            if ($f['ecarte'] ?? false) {
                Partages::ecarter($x, true);
            }
            if ('' !== $f['codeCommun']) {
                $this->coder($x, $f['codeCommun']);
            }
            if (isset($f['partage'])) {
                $this->partager($x, $f['partage']);
            }
        }
        if ($noter) {
            $this->noter($e, "Semestre {$f['s']}, nouvelle ligne", null, trim(('mod' === $c['g'] ? $f['numero'] . ' ' : '') . $f['libelle']));
        }
    }

    private function rattacher(ElementMaquette $el, Etape $e, array $f): ElementEtape
    {
        $x = (new ElementEtape($el, $e, $f['s']))->setCodeApogee($f['code'] ?: null)->setRang($e->getElements()->count());
        $el->ajouterEtape($x);
        $e->ajouterElement($x);

        return $x;
    }

    private function retirer(Etape $e, array $c): void
    {
        if ('ue' === $c['g']) {
            $u = $this->ues[$c['etape'] . '|' . $c['ligne']];
            foreach ($u->getCoefficients()->getValues() as $k) {
                $k->getElement()->retirerCoefficient($k);
                $u->retirerCoefficient($k);
            }
            $e->retirerUe($u);
        } else {
            $x = $this->ligne($e, $c['ligne']);
            foreach ($x->getCoefficients()->getValues() as $k) {
                $k->getUe()->retirerCoefficient($k);
                $x->retirerCoefficient($k);
            }
            $el = $x->getElement();
            $e->retirerElement($x);
            $el->retirerEtape($x);
            $this->partages[spl_object_id($el)] = $el;
            if ($el->getEtapes()->isEmpty()) {
                foreach ($this->em->getRepository(ElementMaquette::class)->findBy(['copieDe' => $el]) as $copie) { // la base le ferait aussi
                    $copie->setCopieDe(null);
                }
                $this->maquette->retirerElement($el);
            }
        }
        $this->noter($e, "{$c['ou']}, ligne retirée", $c['ou'], null);
    }

    private function coefficient(string $etape, ElementEtape $x, string $ue, float $v): void
    {
        $u = $this->ues["$etape|$ue"] ?? null; // une UE nouvelle que la personne n'a pas reprise
        if (!$u) {
            return;
        }
        $k = $x->getCoefficients()->findFirst(static fn ($i, Coefficient $c) => $c->getUe() === $u);
        if ($k && !$v) {
            $x->retirerCoefficient($k);
            $u->retirerCoefficient($k);
        } elseif ($k) {
            $k->setValeur($v);
        } elseif ($v) {
            $k = new Coefficient($u, $x, (string) $v);
            $x->ajouterCoefficient($k);
            $u->ajouterCoefficient($k);
        }
    }

    private function coder(ElementEtape $x, string $code): void
    {
        $this->partages[spl_object_id($x->getElement())] = $x->getElement();
        $this->codes[spl_object_id($x)] = $code;
    }

    /** Retient le partage que suivra une ligne ; il s'écrit à la fin, avec tout son groupe. @param string $v EtatEtape::partage(), ou '' */
    private function partager(ElementEtape $x, string $v): void
    {
        // la clé d'une étape nouvelle est le nom de son onglet, qui peut contenir une espace
        $porteuse = preg_match('/^(.+?) (e\d+|n:.+)$/', $v, $m) ? $this->etapes[$m[2]] ?? null : null;
        $this->partages[spl_object_id($x->getElement())] = $x->getElement();
        $this->suivis[spl_object_id($x)] = $porteuse ? ['porteuse' => $porteuse, 'types' => explode(', ', $m[1])] : null;
    }

    /** Un partage par groupe d'étapes qui ont la même étape porteuse et les mêmes types ; seule, une étape ne partage rien. */
    private function finirPartages(): void
    {
        foreach ($this->partages as $el) {
            $groupes = [];
            foreach ($el->getEtapes() as $x) {
                $id = spl_object_id($x);
                $p = \array_key_exists($id, $this->suivis) ? $this->suivis[$id] : Partages::lire($x);
                if ($p && $p['porteuse'] !== $x->getEtape() && $el->dans($p['porteuse'])) {
                    $k = spl_object_id($p['porteuse']) . implode($p['types']);
                    $groupes[$k] ??= $p + ['avec' => [$el->dans($p['porteuse'])]];
                    $groupes[$k]['avec'][] = $x;
                }
            }
            usort($groupes, static fn ($a, $b) => \count($b['avec']) <=> \count($a['avec']));
            Partages::ecrire($el, $groupes, $this->codes);
        }
    }

    private function ligne(Etape $e, string $cle): ElementEtape
    {
        return $e->getElements()->findFirst(static fn ($i, ElementEtape $x) => 'x' . $x->getId() === $cle) ?? throw new \LogicException("Ligne $cle absente.");
    }

    private function competence(string $libelle): ?string
    {
        foreach ($this->maquette->getCompetences() as $c) {
            if (str_contains(EtatEtape::plat($libelle), EtatEtape::plat($c))) {
                return $c;
            }
        }

        return null;
    }

    public static function nature(string $numero, string $libelle): NatureElement
    {
        return match (true) {
            1 === preg_match('/\.St\b|^stage/iu', $numero) || 1 === preg_match('/^stage\b/iu', $libelle) => NatureElement::Stage,
            1 === preg_match('/^S(AÉ|AE)?\s?\d/u', $numero) => NatureElement::Sae,
            str_starts_with($numero, 'P') => NatureElement::Projet,
            default => NatureElement::Ressource,
        };
    }

    private function noter(Etape $e, string $champ, ?string $avant, ?string $apres): void
    {
        $this->journal[] = [$e, $champ, $avant, $apres];
    }
}
