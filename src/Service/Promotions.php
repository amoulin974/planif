<?php

namespace App\Service;

use App\Entity\Annee;
use App\Entity\ChoixMaquette;
use App\Entity\Decoupage;
use App\Entity\Etape;
use App\Entity\Formation;
use App\Entity\Groupe;
use App\Entity\Maquette;
use App\Entity\Module;
use App\Entity\Personne;
use App\Entity\Promotion;
use App\Entity\SemainePromotion;
use App\Entity\TypeSeance;
use App\Enum\EtatPromotion;
use App\Enum\Modalite;
use App\Enum\NatureSeance;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Promotions d'une année (UC-15 ; 1.2.1, 1.2.2, 1.2.6, 1.2.8), dans l'écran des formations et dans celui de toutes les promotions.
 * Une promotion par semestre et par étape. La maquette d'un semestre est choisie pour l'année (ChoixMaquette), jamais déduite ;
 * les promotions du semestre en héritent, sauf exception. Ce qui suit une création ou une action groupée s'annule (Annulation).
 */
class Promotions
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly AccesPromotion $acces,
        private readonly ChangementMaquette $changement,
        private readonly DecoupagesPromotion $decoupages,
        private readonly VolumePromotion $volumes,
        private readonly Annulation $annulation,
    ) {
    }

    // ---------- lire ----------

    /**
     * Ce que l'écran montre des promotions de chaque formation : maquettes, choix par semestre, promotions, et ce qu'on peut créer.
     *
     * @param list<Formation> $formations
     *
     * @return array<int, array<string, mixed>>
     */
    public function parFormation(Personne $moi, Annee $a, array $formations): array
    {
        $modules = [];
        foreach ($this->em->createQuery('SELECT p.id AS id, m.nomUsuel AS nom FROM App\Entity\Module m JOIN m.promotions p WHERE m.annee = :a ORDER BY m.nomUsuel')->setParameter('a', $a)->getArrayResult() as $l) {
            $modules[$l['id']][] = $l['nom'];
        }
        $sansId = [];
        foreach ($this->em->createQuery('SELECT p.id AS id, g.identifiantsHyperplanning AS ids FROM App\Entity\Groupe g JOIN g.decoupage d JOIN d.promotion p WHERE p.annee = :a')->setParameter('a', $a)->getArrayResult() as $l) {
            $sansId[$l['id']] = ($sansId[$l['id']] ?? 0) + ($l['ids'] ? 0 : 1);
        }
        $avant = $this->anneeAvant($a);
        $r = [];
        foreach ($formations as $f) {
            $maquettes = $this->em->getRepository(Maquette::class)->findBy(['formation' => $f], ['version' => 'DESC', 'id' => 'DESC']);
            $promos = $this->promotions($f, $a);
            $choix = $this->choix($f, $a);
            $modif = $this->acces->modifie($moi, $a, $f);
            $semestres = array_values(array_unique(array_filter([...array_merge([], ...array_map(static fn (Maquette $m) => $m->getSemestres(), $maquettes)), ...array_map(static fn (Promotion $p) => $p->getSemestre(), $promos)])));
            sort($semestres);
            $r[$f->getId()] = [
                'modifPromos' => $modif,
                'maquettes' => array_map(static fn (Maquette $m) => ['id' => (string) $m->getId(), 'nom' => $m->getNom(), 'an' => self::an($m), 'semestres' => $m->getSemestres()], $maquettes),
                'semestres' => $semestres,
                'choix' => (object) array_map(static fn (ChoixMaquette $c) => (string) $c->getMaquette()->getId(), $choix),
                'choixAvant' => $avant ? (object) array_map(static fn (ChoixMaquette $c) => (string) $c->getMaquette()->getId(), $this->choix($f, $avant)) : (object) [],
                'promotions' => array_map(fn (Promotion $p) => [
                    'id' => $p->getId(), 'nom' => $p->getLibelle(), 'court' => $p->getNomCourt(), 's' => $p->getSemestre(),
                    'parcours' => $p->getParcours() ?? '', 'modalite' => $p->getModalite()?->value ?? '',
                    'maquette' => (string) $p->getMaquette()?->getId(), 'exception' => $p->isMaquetteParException(),
                    // maquettes qu'elle peut suivre par exception : celles qui ont une étape pour son public
                    'possibles' => $modif ? array_values(array_map(static fn (Maquette $m) => (string) $m->getId(), array_filter($maquettes, static fn (Maquette $m) => (bool) ChangementMaquette::etapePour($m, $p)))) : [],
                    'effectif' => $p->getEffectif() ? (string) $p->getEffectif() : '', 'codeHyperplanning' => $p->getCodeHyperplanning() ?? '',
                    'sansId' => $sansId[$p->getId()] ?? 0, 'modules' => $modules[$p->getId()] ?? [],
                    'etat' => $p->getEtat()->value, 'depuis' => $p->getEtatDepuis()?->format('d/m') ?? '',
                    'modif' => $modif && EtatPromotion::Verrouillee !== $p->getEtat(),
                ], $promos),
                'publics' => $modif ? $this->publics($f, $choix, $promos) : [],
            ];
        }

        return $r;
    }

    /**
     * Les étapes de la maquette choisie pour chaque semestre : une promotion chacune. Un semestre sans maquette ne propose rien.
     *
     * @param array<int, ChoixMaquette> $choix
     * @param list<Promotion>           $promos
     */
    private function publics(Formation $f, array $choix, array $promos): array
    {
        $r = [];
        $pris = [];
        foreach ($choix as $s => $c) {
            foreach ($c->getMaquette()->getEtapes() as $e) {
                if (!\in_array($s, $e->getSemestres(), true)) {
                    continue;
                }
                $g = $e->getGroupes();
                $existe = $this->memePublic(self::avecEtape($promos), $s, $e);
                $aCompleter = $existe ? null : $this->sansEtape(array_filter($promos, static fn (Promotion $p) => !isset($pris[$p->getId()])), $s, $e);
                if ($aCompleter) {
                    $pris[$aCompleter->getId()] = true;
                }
                $r[] = [
                    's' => $s, 'etape' => (string) $e->getId(), 'maquette' => (string) $c->getMaquette()->getId(),
                    'etapeNom' => $e->getLibelle(), 'parcours' => $e->getParcours() ?? '', 'modalite' => $e->getModalite()->value,
                    'nom' => self::libellePropose($f, $s, $e), 'effectif' => (string) ($e->getPrevision() ?? $e->getInscrits() ?? ''),
                    'groupes' => array_filter(array_map(static fn (string $t) => ($g[$t] ?? 0) > 0 ? "$t {$g[$t]}" : '', ['CM', 'TD', 'TP'])),
                    'existe' => $existe?->getId(),
                    'completer' => $aCompleter?->getId(), // sans étape, elle est sans doute celle-ci : la compléter, pas la recréer
                    'recouvre' => $this->recouvre($promos, $s, $e)?->getLibelle() ?? '',
                ];
            }
        }

        return $r;
    }

    /** @return list<Promotion> par semestre, puis par nom */
    private function promotions(Formation $f, Annee $a): array
    {
        return $this->em->getRepository(Promotion::class)->findBy(['formation' => $f, 'annee' => $a], ['semestre' => 'ASC', 'libelle' => 'ASC']);
    }

    /** @return array<int, ChoixMaquette> par semestre */
    private function choix(Formation $f, Annee $a): array
    {
        $r = [];
        foreach ($this->em->getRepository(ChoixMaquette::class)->findBy(['formation' => $f, 'annee' => $a], ['semestre' => 'ASC']) as $c) {
            $r[$c->getSemestre()] = $c;
        }

        return $r;
    }

    private function anneeAvant(Annee $a): ?Annee
    {
        $l = array_filter($this->em->getRepository(Annee::class)->findBy([], ['code' => 'DESC']), static fn (Annee $x) => $x->getCode() < $a->getCode());

        return array_values($l)[0] ?? null;
    }

    /** Année d'application, courte et parlante (« 2022 »), sinon le nom de la maquette. */
    private static function an(Maquette $m): string
    {
        return $m->getPremiereAnnee() ? substr($m->getPremiereAnnee(), 0, 4) : $m->getNom();
    }

    // ---------- modifier, ouvrir, fermer ----------

    /** Un champ d'une promotion (1.2.2, 1.2.5). Rend un message, ou ''. */
    public function modifier(Personne $moi, string $id, string $champ, string $avant, string $valeur): string
    {
        $p = $this->acces->promotion($id);
        $this->acces->exiger($moi, $p);
        $cle = AccesPromotion::cle($p);
        [$actuel, $nouvelle] = match ($champ) {
            'effectif' => [(string) ($p->getEffectif() ?: ''), (string) (AccesPromotion::entier($valeur, $champ) ?: '')],
            'codeHyperplanning' => [$p->getCodeHyperplanning() ?? '', AccesPromotion::texte($valeur, 30, 'Le code Hyperplanning', $champ, false)],
            'libelle' => [$p->getLibelle(), AccesPromotion::texte($valeur, 80, 'Le libellé', $champ)],
            'nomCourt' => [$p->getNomCourt(), AccesPromotion::texte($valeur, 30, 'Le nom court', $champ)],
            'volume' => [AccesPromotion::nombre($this->volumes->propre($p)), AccesPromotion::nombre(AccesPromotion::heures($valeur, $champ))],
            default => throw new Refus('Champ inconnu.', 400),
        };
        if ($actuel === $nouvelle) {
            return '';
        }
        $this->acces->sansEcraser($cle, $champ, $avant, $actuel);
        match ($champ) {
            'libelle' => $this->libelleLibre($p->getFormation(), $p->getAnnee(), $nouvelle, $p),
            'nomCourt' => $this->nomCourtPris($p->getAnnee(), $nouvelle, $p) ? throw new Refus("« $nouvelle » est déjà le nom court d'une autre promotion de l'année.", 422, ['champ' => $champ]) : null,
            default => null,
        };
        $this->acces->noterPromo($moi, $p, $champ, $actuel, $nouvelle);
        match ($champ) {
            'effectif' => $p->setEffectif((int) $nouvelle),
            'codeHyperplanning' => $p->setCodeHyperplanning('' === $nouvelle ? null : $nouvelle),
            'libelle' => $p->setLibelle($nouvelle),
            'nomCourt' => $p->setNomCourt($nouvelle),
            'volume' => $this->volumes->fixer($p, AccesPromotion::heures($nouvelle, $champ)),
        };
        if ('nomCourt' === $champ) { // l'écran d'un module désigne ses promotions par ce nom : il doit se recharger
            foreach ($this->changement->modules($p) as $m) {
                $m->incrementerVersionEntete();
            }
        }
        $this->em->flush();

        return '';
    }

    /**
     * Ouvrir ou fermer à la modification, une ou plusieurs promotions (1.2.8).
     *
     * @param list<string> $ids
     *
     * @return array{message: string, annuler?: string}
     */
    public function changerEtat(Personne $moi, array $ids, string $etat): array
    {
        $vers = EtatPromotion::tryFrom($etat);
        if (!$ids || !$vers || EtatPromotion::Verrouillee === $vers) {
            throw new Refus('Demande inconnue.', 400);
        }
        $promos = array_map($this->acces->promotion(...), array_values(array_unique($ids)));
        foreach ($promos as $p) {
            $this->acces->exiger($moi, $p);
        }
        $changees = array_values(array_filter($promos, static fn (Promotion $p) => $p->getEtat() !== $vers));
        $avant = [];
        foreach ($changees as $p) {
            $avant[] = ['id' => $p->getId(), 'etat' => $p->getEtat()->value, 'depuis' => $p->getEtatDepuis()?->format('Y-m-d')];
            $this->acces->noterPromo($moi, $p, 'état', $p->getEtat()->value, $vers->value);
            $p->setEtat($vers)->setEtatDepuis(new \DateTimeImmutable('today'));
        }
        $this->em->flush();
        $n = \count($changees);
        $deja = \count($promos) - $n;
        $s = $n > 1 ? 's' : '';
        $message = ($n ? (1 === $n && !$deja ? $changees[0]->getLibelle() . " : {$vers->value} à la modification" : "$n promotion$s {$vers->value}$s à la modification") : 'Rien à changer')
            . ($deja ? ", $deja l'" . ($deja > 1 ? 'étaient' : 'était') . ' déjà' : '') . '.'
            . ($n && EtatPromotion::Fermee === $vers ? ' Les enseignants n\'y modifient plus leurs modules ; vous, si.' : '');

        return ['message' => $message] + ($n ? ['annuler' => $this->annulation->garder($moi, 'promos.etat', ['etat' => $vers->value, 'promos' => $avant])] : []);
    }

    // ---------- maquette de chaque semestre ----------

    /**
     * Choisir la maquette d'un semestre pour l'année. S'il a des promotions, ce qui change est d'abord montré (« confirmer »).
     *
     * @return array{message: string, annuler?: string}
     */
    public function choisirMaquette(Personne $moi, Annee $a, string $formation, string $semestre, string $avant, string $valeur, bool $confirme): array
    {
        $f = $this->formation($moi, $a, $formation);
        $s = (int) $semestre;
        $c = $this->choix($f, $a)[$s] ?? null;
        $actuel = (string) $c?->getMaquette()->getId();
        if ($actuel === $valeur) {
            return ['message' => ''];
        }
        $cle = FicheDroits::cle($f);
        $this->acces->sansEcraser($cle, "maquette S$s", $avant, $actuel, $c ? self::an($c->getMaquette()) : 'à choisir');
        $promos = array_values(array_filter($this->promotions($f, $a), static fn (Promotion $p) => $p->getSemestre() === $s));
        if ('' === $valeur) {
            if ($promos) {
                throw new Refus("Semestre $s : il faut une maquette tant qu'il a des promotions.");
            }
            $this->em->remove($c);
            $this->acces->noter($moi, $a, $cle, $f->getNom(), "maquette S$s", $c->getMaquette()->getNom(), null);
            $this->em->flush();

            return ['message' => "Semestre $s : maquette à choisir.", 'annuler' => $this->garderChoix($moi, $f, $a, [$s => $actuel], [$s => ''])];
        }
        $m = $this->maquette($f, $valeur);
        if (!\in_array($s, $m->getSemestres(), true)) {
            throw new Refus($m->getNom() . " n'a pas de semestre $s.");
        }
        $plan = $this->changement->plan(array_values(array_filter($promos, static fn (Promotion $p) => !$p->isMaquetteParException())), $m);
        foreach ([...array_column($plan['passent'], 0), ...$plan['restent']] as $p) {
            if (EtatPromotion::Verrouillee === $p->getEtat()) {
                throw new Refus('Impossible : ' . $p->getLibelle() . ' est verrouillée, sa maquette ne change pas.');
            }
        }
        if (($plan['passent'] || $plan['restent']) && !$confirme) {
            throw new Refus("Semestre $s : à confirmer.", 422, ['confirmer' => $this->resumer($plan) + ['de' => $c ? self::an($c->getMaquette()) : '', 'a' => self::an($m)]]);
        }

        return $this->em->wrapInTransaction(function () use ($moi, $a, $f, $s, $c, $m, $plan, $promos, $actuel, $valeur, $cle) {
            $photo = $this->changement->appliquer($moi, $plan);
            // une exception qui suivait déjà cette maquette n'en est plus une
            foreach ($promos as $p) {
                if ($p->isMaquetteParException() && $p->getMaquette() === $m) {
                    $photo['promos'][] = ['id' => $p->getId(), 'avant' => $p->getEtape()->getId(), 'exception' => true, 'apres' => $p->getEtape()->getId()];
                    $p->setMaquetteParException(false);
                }
            }
            $c ? $c->setMaquette($m) : $this->em->persist(new ChoixMaquette($f, $a, $s, $m));
            $this->acces->noter($moi, $a, $cle, $f->getNom(), "maquette S$s", $actuel ? $this->em->find(Maquette::class, (int) $actuel)->getNom() : null, $m->getNom());
            $this->em->flush();
            $sans = \count(array_filter($promos, static fn (Promotion $p) => !$p->getEtape()));

            return ['message' => "Semestre $s : maquette " . self::an($m) . ($plan['passent'] ? ', pour ses promotions aussi' : '') . '.' . $this->suite($plan)
                    . ($sans ? ' Il reste à choisir l\'étape de ' . (1 === $sans ? 'sa promotion' : "$sans promotions") . '.' : ''),
                'annuler' => $this->garderChoix($moi, $f, $a, [$s => $actuel], [$s => $valeur], $photo)];
        });
    }

    /** Reprendre, pour les semestres encore à choisir, les choix de l'année précédente (sur demande, 23/12/2026). */
    public function reprendreChoix(Personne $moi, Annee $a, string $formation): array
    {
        $f = $this->formation($moi, $a, $formation);
        $precedente = $this->anneeAvant($a);
        $choix = $this->choix($f, $a);
        $repris = [];
        foreach ($precedente ? $this->choix($f, $precedente) : [] as $s => $c) {
            if (!isset($choix[$s]) && \in_array($s, $c->getMaquette()->getSemestres(), true)) {
                $this->em->persist(new ChoixMaquette($f, $a, $s, $c->getMaquette()));
                $this->acces->noter($moi, $a, FicheDroits::cle($f), $f->getNom(), "maquette S$s", null, $c->getMaquette()->getNom());
                $repris[$s] = (string) $c->getMaquette()->getId();
            }
        }
        if (!$repris) {
            return ['message' => 'Rien à reprendre.'];
        }
        $this->em->flush();

        return ['message' => 'Choix de ' . $precedente->getCode() . ' repris. Changez les semestres où une autre maquette s\'applique.', 'annuler' => $this->garderChoix($moi, $f, $a, array_map(static fn () => '', $repris), $repris)];
    }

    /** Une promotion suit une autre maquette que son semestre, par exception ; '' : celle du semestre. */
    public function exception(Personne $moi, string $id, string $avant, string $valeur): array
    {
        $p = $this->acces->promotion($id);
        $this->acces->exiger($moi, $p);
        $actuel = $p->isMaquetteParException() ? (string) $p->getMaquette()?->getId() : '';
        if ($actuel === $valeur) {
            return ['message' => ''];
        }
        $this->acces->sansEcraser(AccesPromotion::cle($p), 'maquette', $avant, $actuel, $p->getMaquette()?->getNom());
        $f = $p->getFormation();
        $semestre = ($this->choix($f, $p->getAnnee())[$p->getSemestre()] ?? null)?->getMaquette();
        $m = '' === $valeur ? ($semestre ?? throw new Refus('Choisissez d\'abord la maquette du semestre.')) : $this->maquette($f, $valeur);
        $plan = $this->changement->plan([$p], $m);
        if ($plan['restent']) {
            throw new Refus($m->getNom() . ' n\'a pas d\'étape pour ce semestre et ce public.');
        }

        return $this->em->wrapInTransaction(function () use ($moi, $p, $m, $semestre, $plan) {
            $exception = $p->isMaquetteParException();
            $photo = $this->changement->appliquer($moi, $plan);
            if (!$photo['promos']) {
                $photo['promos'][] = ['id' => $p->getId(), 'avant' => $p->getEtape()->getId(), 'exception' => $exception, 'apres' => $p->getEtape()->getId()];
            }
            $p->setMaquetteParException($m !== $semestre);
            $this->em->flush();

            return ['message' => $p->getLibelle() . ' : suit la maquette ' . self::an($m) . ($m !== $semestre ? ', par exception' : ', comme son semestre') . '.' . $this->suite($plan),
                'annuler' => $this->annulation->garder($moi, 'promos.exception', $this->changement->sceller($photo))];
        });
    }

    /** @param array<string, mixed> $plan */
    private function resumer(array $plan): array
    {
        return [
            'promotions' => \count($plan['passent']),
            'restent' => array_map(static fn (Promotion $p) => $p->getLibelle(), $plan['restent']),
            'modules' => ChangementMaquette::nombreModules($plan),
            'sans' => ChangementMaquette::sansCorrespondance($plan),
        ];
    }

    /** @param array<string, mixed> $plan */
    private function suite(array $plan): string
    {
        $r = $this->resumer($plan);

        return ($r['modules'] ? " {$r['modules']} " . ($r['modules'] > 1 ? 'modules rattachés' : 'module rattaché') . ' aux éléments correspondants.' : '')
            . ($r['sans'] ? ' Sans correspondance, à revoir : ' . implode(', ', $r['sans']) . '.' : '')
            . ($r['restent'] ? ' Gardent leur maquette, par exception, faute d\'étape pour leur public : ' . implode(', ', $r['restent']) . '.' : '');
    }

    /** @param array<int, string> $avant @param array<int, string> $apres */
    private function garderChoix(Personne $moi, Formation $f, Annee $a, array $avant, array $apres, array $photo = ['promos' => [], 'liens' => []]): string
    {
        return $this->annulation->garder($moi, 'promos.choix', ['formation' => $f->getId(), 'annee' => $a->getId(), 'avant' => $avant, 'apres' => $apres, 'photo' => $this->changement->sceller($photo),
            'connues' => array_map(static fn (Promotion $p) => $p->getId(), $this->promotions($f, $a))]);
    }

    // ---------- créer, supprimer ----------

    /**
     * Crée des promotions depuis les étapes des maquettes choisies (1.2.1), en une fois : tout, ou rien.
     *
     * @param list<array<string, string>> $lignes etape, s, nom, effectif, hp ; sur=1 : on sait que le public en recouvre un autre
     */
    public function creer(Personne $moi, Annee $a, string $formation, array $lignes): array
    {
        $f = $this->formation($moi, $a, $formation);
        if (!$lignes) {
            throw new Refus('Aucune promotion à créer.', 400);
        }

        return $this->em->wrapInTransaction(function () use ($moi, $a, $f, $lignes) {
            $this->em->lock($f, LockMode::PESSIMISTIC_WRITE); // deux créations en même temps : la seconde voit les promotions de la première
            $promos = $this->promotions($f, $a);
            $choix = $this->choix($f, $a);
            $creees = [];
            $completees = [];
            foreach ($lignes as $i => $l) {
                try {
                    if ('' !== ($l['completer'] ?? '')) {
                        $completees[] = $this->completerUne($moi, $a, $f, $promos, $choix, $l);
                        continue;
                    }
                    $promos[] = $creees[] = $this->creerUne($a, $f, $promos, $choix, $l);
                } catch (Refus $e) {
                    throw new Refus($e->getMessage(), $e->statut, $e->details + ['ligne' => $i]);
                }
            }
            $this->em->flush();
            foreach ($creees as $p) {
                $this->acces->noterPromo($moi, $p, 'création', null, $p->getLibelle());
            }
            $this->em->flush();
            $n = \count($creees);
            $k = \count($completees);
            $message = trim((0 === $n ? '' : ($n > 1 ? "$n promotions créées avec leurs groupes, ouvertes à la modification." : $creees[0]->getLibelle() . ' : créée avec ses groupes, ouverte à la modification.'))
                . ($k ? ($k > 1 ? " $k promotions complétées" : " {$completees[0]['nom']} : complétée") . ' avec le semestre et l\'étape.' : ''));

            return ['message' => $message,
                'creees' => array_map(static fn (Promotion $p) => $p->getId(), $creees),
                'annuler' => $this->annulation->garder($moi, 'promos.creees', ['creees' => array_map(fn (Promotion $p) => ['id' => $p->getId(), 'etat' => $this->empreinte($p)], $creees), 'completees' => $completees])];
        });
    }

    // ---------- compléter une promotion d'avant les étapes ----------

    /** Semestres et étapes qu'une promotion sans étape peut prendre, celle qui lui correspond en premier choix. @return list<array{valeur: string, libelle: string, propose: bool}> */
    public function etapesPossibles(Promotion $p): array
    {
        $f = $p->getFormation();
        $r = [];
        foreach ($this->publics($f, $this->choix($f, $p->getAnnee()), $this->promotions($f, $p->getAnnee())) as $x) {
            if (!$x['existe'] && (!$p->getSemestre() || $x['s'] === $p->getSemestre())) { // semestre connu : seules ses étapes
                $r[] = ['valeur' => $x['s'] . '|' . $x['etape'], 'libelle' => "S{$x['s']}, {$x['etapeNom']}" . ($x['recouvre'] ? " (recouvre {$x['recouvre']})" : ''), 'propose' => $x['completer'] === $p->getId()];
            }
        }

        if (1 === \count($r)) {
            $r[0]['propose'] = true;
        }

        return $r;
    }

    /** Donner son semestre et son étape à une promotion qui n'en a pas ; parcours et modalité viennent de l'étape. */
    public function completer(Personne $moi, string $id, string $semestre, string $etape): array
    {
        $p = $this->acces->promotion($id);
        $this->acces->exiger($moi, $p);

        return $this->em->wrapInTransaction(function () use ($moi, $p, $semestre, $etape) {
            $f = $p->getFormation();
            $this->em->lock($f, LockMode::PESSIMISTIC_WRITE);
            $this->em->refresh($p);
            $x = $this->completerUne($moi, $p->getAnnee(), $f, $this->promotions($f, $p->getAnnee()), $this->choix($f, $p->getAnnee()), ['completer' => (string) $p->getId(), 's' => $semestre, 'etape' => $etape]);
            $this->em->flush();

            return ['message' => $p->getLibelle() . ' : complétée avec le semestre et l\'étape.', 'annuler' => $this->annulation->garder($moi, 'promos.creees', ['creees' => [], 'completees' => [$x]])];
        });
    }

    /** Sans flush. @param list<Promotion> $promos @param array<int, ChoixMaquette> $choix @param array<string, string> $l rend de quoi annuler */
    private function completerUne(Personne $moi, Annee $a, Formation $f, array $promos, array $choix, array $l): array
    {
        $p = $this->acces->promotion($l['completer']);
        if ($p->getFormation() !== $f || $p->getAnnee() !== $a) {
            throw new Refus('Cette promotion n\'est pas de cette formation et de cette année.', 400);
        }
        $this->acces->exiger($moi, $p);
        if ($p->getEtape()) {
            throw new Refus($p->getLibelle() . ' suit déjà une étape : rechargez la page.', 409);
        }
        [$s, $e] = $this->etape($choix, $l);
        if ($x = $this->memePublic(self::avecEtape($promos), $s, $e)) {
            throw new Refus('Cette promotion existe déjà en ' . $a->getCode() . ' : ' . $x->getLibelle() . '.', 422, ['ouvrir' => $x->getId(), 'champ' => 'public']);
        }
        $avant = ['id' => $p->getId(), 'nom' => $p->getLibelle(), 'semestre' => $p->getSemestre(), 'parcours' => $p->getParcours(), 'modalite' => $p->getModalite()?->value];
        $this->acces->noterPromo($moi, $p, 'étape', null, "S$s, " . $e->getLibelle() . ', ' . $e->getMaquette()->getNom());
        $p->setEtape($e)->setSemestre($s)->setParcours($e->getParcours())->setModalite($e->getModalite())->setMaquetteParException(false);

        return $avant + ['etat' => self::public($p)];
    }

    /** @param list<Promotion> $promos @return list<Promotion> */
    private static function avecEtape(array $promos): array
    {
        return array_values(array_filter($promos, static fn (Promotion $p) => (bool) $p->getEtape()));
    }

    private static function public(Promotion $p): array
    {
        return [$p->getEtape()?->getId(), $p->getSemestre(), $p->getParcours(), $p->getModalite()?->value, $p->isMaquetteParException()];
    }

    /** La promotion sans étape qui est sans doute celle-ci : même parcours, même semestre, et même modalité si l'un de ses noms la dit. @param iterable<Promotion> $promos */
    private function sansEtape(iterable $promos, int $s, Etape $e): ?Promotion
    {
        $trouvees = [];
        foreach ($promos as $p) {
            if ($p->getEtape() || ($p->getParcours() ?: null) !== ($e->getParcours() ?: null)) {
                continue;
            }
            $noms = $p->getNomCourt() . ' ' . $p->getLibelle();
            $semestre = $p->getSemestre() ?? (preg_match('/\b(?:S|semestre )(\d{1,2})\b/iu', $noms, $z) ? (int) $z[1] : null);
            $modalite = $p->getModalite() ?? match (true) {
                1 === preg_match('/\b(FA|alternan\w+|apprenti\w*)\b/iu', $noms) => 1 === preg_match('/\b(FI|initial\w*)\b/iu', $noms) ? Modalite::Commune : Modalite::Alternance,
                1 === preg_match('/\b(FI|initial\w*)\b/iu', $noms) => Modalite::Initial,
                default => null,
            };
            if ($semestre === $s && (null === $modalite || $modalite === $e->getModalite())) {
                $trouvees[null === $modalite ? 1 : 0] ??= $p;
            }
        }

        return $trouvees[0] ?? $trouvees[1] ?? null;
    }

    /** Le semestre et l'étape demandés, dans la maquette choisie pour ce semestre. @param array<int, ChoixMaquette> $choix @param array<string, string> $l @return array{0: int, 1: Etape} */
    private function etape(array $choix, array $l): array
    {
        $s = (int) ($l['s'] ?? 0);
        $m = ($choix[$s] ?? null)?->getMaquette() ?? throw new Refus("Choisissez d'abord la maquette du semestre $s.");

        return [$s, $m->getEtapes()->findFirst(static fn ($i, Etape $x) => (string) $x->getId() === ($l['etape'] ?? '') && \in_array($s, $x->getSemestres(), true))
            ?? throw new Refus('Cette étape n\'est pas dans la maquette du semestre : rechargez la page.', 409)];
    }

    /** @param list<Promotion> $promos @param array<int, ChoixMaquette> $choix @param array<string, string> $l */
    private function creerUne(Annee $a, Formation $f, array $promos, array $choix, array $l): Promotion
    {
        [$s, $e] = $this->etape($choix, $l);
        if ($x = $this->sansEtape($promos, $s, $e)) {
            throw new Refus($x->getLibelle() . ' semble être cette promotion, sans étape : complétez-la plutôt que de la recréer.', 422, ['ouvrir' => $x->getId(), 'champ' => 'public']);
        }
        if ($x = $this->memePublic($promos, $s, $e)) {
            throw new Refus('Cette promotion existe déjà en ' . $a->getCode() . ' : ' . $x->getLibelle() . '.', 422, ['ouvrir' => $x->getId(), 'champ' => 'public']);
        }
        $nom = AccesPromotion::texte($l['nom'] ?? '', 80, 'Le nom', 'nom');
        $effectif = AccesPromotion::entier($l['effectif'] ?? '', 'effectif') ?? 0;
        $hp = AccesPromotion::texte($l['hp'] ?? '', 30, 'Le code Hyperplanning', 'hp', false);
        foreach ($promos as $p) {
            if (AccesPromotion::plat($p->getLibelle()) === AccesPromotion::plat($nom)) {
                throw new Refus('Ce nom est déjà pris.', 422, ['champ' => 'nom']);
            }
        }
        if (($x = $this->recouvre($promos, $s, $e)) && '1' !== ($l['sur'] ?? '')) {
            throw new Refus('Elle recouvre ' . $x->getLibelle() . ' : une partie des étudiants serait dans deux promotions. Validez de nouveau pour la créer quand même.', 422, ['recouvre' => true]);
        }
        $p = (new Promotion($a, $f, $this->nomCourt($f, $a, $s, $e, $promos), $nom))
            ->setEtape($e)->setSemestre($s)->setParcours($e->getParcours())->setModalite($e->getModalite())
            ->setEffectif($effectif)->setCodeHyperplanning($hp ?: null)->setEtatDepuis(new \DateTimeImmutable('today'));
        $p->setVolumeMaximal($this->volumes->herite($p)[0]);
        foreach ($a->getLundis() as $lundi) {
            $p->ajouterSemaine(new SemainePromotion($p, $lundi));
        }
        // un découpage par type, avec les nombres de groupes de l'étape (23/12/2026) ; les identifiants Hyperplanning restent à saisir
        foreach ([NatureSeance::CM, NatureSeance::TD, NatureSeance::TP] as $rang => $nature) {
            if (($n = (int) ($e->getGroupes()[$nature->value] ?? 0)) > 0) {
                $d = new Decoupage($p, $nature->value, $nature, $rang);
                foreach (DecoupagesPromotion::libelles($nature, $n) as $i => $lib) {
                    $d->ajouterGroupe(new Groupe($d, $lib, $i));
                }
                $p->ajouterDecoupage($d);
            }
        }
        $this->em->persist($p);

        return $p;
    }

    /** Supprimer une promotion vide (1.2.6) ; sinon, dire ce qui la retient. */
    public function supprimer(Personne $moi, string $id): array
    {
        $p = $this->acces->promotion($id);
        $this->acces->exiger($moi, $p);
        $photo = $this->photo($p);
        $nom = $p->getLibelle();
        $this->retirer($moi, $p);
        $this->em->flush();

        return ['message' => "$nom : supprimée, avec ses groupes.", 'annuler' => $this->annulation->garder($moi, 'promos.supprimee', $photo)];
    }

    /** Sans flush. */
    private function retirer(Personne $moi, Promotion $p): void
    {
        if ($l = $this->changement->modules($p)) {
            $n = \count($l);
            throw new Refus($p->getLibelle() . " ne peut pas être supprimée : $n " . ($n > 1 ? 'modules rattachés' : 'module rattaché') . ' (' . implode(', ', array_map(static fn (Module $m) => $m->getNomUsuel(), $l)) . '). Elle reste dans son année ; il suffira de ne pas la reconduire.');
        }
        foreach ($this->em->getRepository(TypeSeance::class)->findBy(['promotionPorteuse' => $p]) as $t) {
            $t->setPromotionPorteuse(null);
        }
        $this->acces->noterPromo($moi, $p, 'suppression', $p->getLibelle(), null);
        $this->volumes->fixer($p, null);
        $this->em->remove($p);
    }

    /** Tout ce qu'il faut pour la recréer. */
    private function photo(Promotion $p): array
    {
        return [
            'annee' => $p->getAnnee()->getId(), 'formation' => $p->getFormation()->getId(), 'etape' => $p->getEtape()?->getId(), 'semestre' => $p->getSemestre(),
            'parcours' => $p->getParcours(), 'modalite' => $p->getModalite()?->value, 'exception' => $p->isMaquetteParException(),
            'nom' => $p->getLibelle(), 'court' => $p->getNomCourt(), 'effectif' => $p->getEffectif(), 'hp' => $p->getCodeHyperplanning(),
            'etat' => $p->getEtat()->value, 'depuis' => $p->getEtatDepuis()?->format('Y-m-d'), 'volume' => $this->volumes->propre($p),
            'semaines' => array_map(static fn (SemainePromotion $s) => [$s->getLundi()->format('Y-m-d'), $s->aCours(), $s->getNote(), $s->getPlafondPropre()], $p->getSemaines()->getValues()),
            'decoupages' => array_map(fn (Decoupage $d) => $this->decoupages->photo($d), $p->getDecoupages()->getValues()),
        ];
    }

    // ---------- annuler ----------

    /** @param array<string, mixed> $d */
    public function annuler(Personne $moi, string $genre, array $d): string
    {
        return $this->em->wrapInTransaction(function () use ($moi, $genre, $d) {
            match ($genre) {
                'promos.etat' => $this->annulerEtat($moi, $d),
                'promos.creees' => $this->annulerCreation($moi, $d),
                'promos.supprimee' => $this->recreer($moi, $d),
                'promos.exception' => $this->changement->defaire($moi, $d),
                'promos.choix' => $this->annulerChoix($moi, $d),
            };
            $this->em->flush();

            return 'Annulé.';
        });
    }

    private function annulerEtat(Personne $moi, array $d): void
    {
        foreach ($d['promos'] as $x) {
            $p = $this->acces->promotion((string) $x['id']);
            $this->acces->exiger($moi, $p);
            if ($p->getEtat()->value !== $d['etat']) {
                throw new Refus($p->getLibelle() . ' a changé d\'état depuis : rien n\'est annulé.', 409);
            }
            $this->acces->noterPromo($moi, $p, 'état', $p->getEtat()->value, $x['etat']);
            $p->setEtat(EtatPromotion::from($x['etat']))->setEtatDepuis($x['depuis'] ? new \DateTimeImmutable($x['depuis']) : null);
        }
    }

    /** Refusé dès qu'une des promotions a changé depuis : ce que d'autres y ont saisi ne disparaît pas. */
    private function annulerCreation(Personne $moi, array $d): void
    {
        foreach ($d['creees'] as $x) {
            $p = $this->acces->promotion((string) $x['id']);
            $this->acces->exiger($moi, $p);
            if ($this->empreinte($p) !== $x['etat']) {
                throw new Refus($p->getLibelle() . ' a été modifiée depuis sa création : rien n\'est annulé. Vous pouvez la supprimer tant qu\'elle est vide.', 409);
            }
            $this->retirer($moi, $p);
        }
        foreach ($d['completees'] as $x) {
            $p = $this->acces->promotion((string) $x['id']);
            $this->acces->exiger($moi, $p);
            if (self::public($p) !== $x['etat']) {
                throw new Refus($p->getLibelle() . ' a changé d\'étape ou de maquette depuis : rien n\'est annulé.', 409);
            }
            $this->acces->noterPromo($moi, $p, 'étape', $p->getEtape()?->getLibelle(), null);
            $p->setEtape(null)->setSemestre($x['semestre'])->setParcours($x['parcours'])->setModalite($x['modalite'] ? Modalite::from($x['modalite']) : null);
        }
    }

    private function empreinte(Promotion $p): string
    {
        return sha1(json_encode($this->photo($p), \JSON_THROW_ON_ERROR));
    }

    private function recreer(Personne $moi, array $d): void
    {
        $a = $this->em->find(Annee::class, $d['annee']);
        $f = $this->em->find(Formation::class, $d['formation']);
        $this->acces->exigerFormation($moi, $a, $f);
        $e = $d['etape'] ? $this->em->find(Etape::class, $d['etape']) : null;
        $promos = $this->promotions($f, $a);
        if (($e && $this->memePublic($promos, $d['semestre'], $e)) || $this->nomCourtPris($a, $d['court'])
            || array_filter($promos, static fn (Promotion $x) => AccesPromotion::plat($x->getLibelle()) === AccesPromotion::plat($d['nom'])) || ($d['etape'] && !$e)) {
            throw new Refus('Une autre promotion a pris sa place, ou son étape n\'existe plus : rien n\'est annulé.', 409);
        }
        $p = (new Promotion($a, $f, $d['court'], $d['nom']))->setEtape($e)->setSemestre($d['semestre'])->setParcours($d['parcours'])->setModalite($d['modalite'] ? Modalite::from($d['modalite']) : null)
            ->setMaquetteParException($d['exception'])->setEffectif($d['effectif'])->setCodeHyperplanning($d['hp'])->setEtat(EtatPromotion::from($d['etat']))->setEtatDepuis($d['depuis'] ? new \DateTimeImmutable($d['depuis']) : null);
        foreach ($d['semaines'] as [$lundi, $cours, $note, $plafond]) {
            $p->ajouterSemaine((new SemainePromotion($p, new \DateTimeImmutable($lundi), $cours, $note))->setPlafond($plafond));
        }
        $this->em->persist($p);
        $this->em->flush();
        foreach ($d['decoupages'] as $x) {
            $this->decoupages->recreer($p, $x);
        }
        $this->volumes->fixer($p, $d['volume']);
        $this->acces->noterPromo($moi, $p, 'création', null, $p->getLibelle());
    }

    private function annulerChoix(Personne $moi, array $d): void
    {
        $f = $this->em->find(Formation::class, $d['formation']);
        $a = $this->em->find(Annee::class, $d['annee']);
        $this->acces->exigerFormation($moi, $a, $f);
        $this->changement->defaire($moi, $d['photo']);
        $choix = $this->choix($f, $a);
        foreach ($this->promotions($f, $a) as $p) {
            if (isset($d['avant'][$p->getSemestre()]) && !\in_array($p->getId(), $d['connues'], true)) {
                throw new Refus($p->getLibelle() . ' a été ajoutée depuis au semestre ' . $p->getSemestre() . ' : rien n\'est annulé.', 409);
            }
        }
        foreach ($d['avant'] as $s => $avant) {
            $c = $choix[$s] ?? null;
            if ((string) $c?->getMaquette()->getId() !== $d['apres'][$s]) {
                throw new Refus("La maquette du semestre $s a changé depuis : rien n'est annulé.", 409);
            }
            $m = '' === $avant ? null : ($this->em->find(Maquette::class, (int) $avant) ?? throw new Refus('L\'ancienne maquette n\'existe plus : rien n\'est annulé.', 409));
            if (!$m && array_filter($this->promotions($f, $a), static fn (Promotion $p) => $p->getSemestre() === $s)) {
                throw new Refus("Le semestre $s a maintenant des promotions : rien n'est annulé.", 409);
            }
            $this->acces->noter($moi, $a, FicheDroits::cle($f), $f->getNom(), "maquette S$s", $c?->getMaquette()->getNom(), $m?->getNom());
            match (true) {
                !$m => $c && $this->em->remove($c),
                (bool) $c => $c->setMaquette($m),
                default => $this->em->persist(new ChoixMaquette($f, $a, $s, $m)),
            };
        }
    }

    // ---------- vérifications ----------

    private function formation(Personne $moi, Annee $a, string $id): Formation
    {
        $id = str_starts_with($id, 'for-') ? substr($id, 4) : $id;
        $f = (ctype_digit($id) ? $this->em->find(Formation::class, (int) $id) : null) ?? throw new Refus('Formation introuvable : rechargez la page.', 404);
        $this->acces->exigerFormation($moi, $a, $f);

        return $f;
    }

    private function maquette(Formation $f, string $id): Maquette
    {
        $m = ctype_digit($id) ? $this->em->find(Maquette::class, (int) $id) : null;

        return $m && $m->getFormation() === $f ? $m : throw new Refus('Cette maquette n\'est pas celle de la formation.');
    }

    /** @param list<Promotion> $promos */
    private function memePublic(array $promos, int $s, Etape $e): ?Promotion
    {
        foreach ($promos as $p) {
            if ($p->getSemestre() === $s && ($p->getEtape() === $e || (($p->getParcours() ?: null) === ($e->getParcours() ?: null) && $p->getModalite() === $e->getModalite()))) {
                return $p;
            }
        }

        return null;
    }

    /** Une promotion du semestre dont une partie du public est aussi celui de l'étape : tous parcours et un parcours, initiaux seuls et « initial et alternance ». @param list<Promotion> $promos */
    private function recouvre(array $promos, int $s, Etape $e): ?Promotion
    {
        if ($this->memePublic($promos, $s, $e)) {
            return null;
        }
        foreach ($promos as $p) {
            $parcours = !$p->getParcours() || !$e->getParcours() || $p->getParcours() === $e->getParcours();
            $modalite = \in_array(Modalite::Commune, [$p->getModalite(), $e->getModalite()], true) || $p->getModalite() === $e->getModalite();
            if ($p->getSemestre() === $s && $parcours && $modalite) {
                return $p;
            }
        }

        return null;
    }

    private function libelleLibre(Formation $f, Annee $a, string $nom, Promotion $sauf): void
    {
        foreach ($this->promotions($f, $a) as $p) {
            if ($p !== $sauf && AccesPromotion::plat($p->getLibelle()) === AccesPromotion::plat($nom)) {
                throw new Refus("« $nom » est déjà le nom d'une promotion de la formation.", 422, ['champ' => 'libelle']);
            }
        }
    }

    /** Le nom court désigne la promotion dans l'écran d'un module : unique dans l'année. */
    private function nomCourtPris(Annee $a, string $nom, ?Promotion $sauf = null): bool
    {
        foreach ($this->em->getRepository(Promotion::class)->findBy(['annee' => $a]) as $p) {
            if ($p !== $sauf && AccesPromotion::plat($p->getNomCourt()) === AccesPromotion::plat($nom)) {
                return true;
            }
        }

        return false;
    }

    private static function libellePropose(Formation $f, int $s, Etape $e): string
    {
        $fin = implode(' ', array_filter(["S$s", $e->getParcours() ? 'parcours ' . $e->getParcours() : '', Modalite::Commune === $e->getModalite() ? '' : $e->getModalite()->value]));

        return trim(mb_substr($f->getNom(), 0, 79 - mb_strlen($fin))) . ' ' . $fin;
    }

    /** « S3 A FI », comme partout ; si une autre formation l'a déjà, précédé du code ou du nom de la formation. @param list<Promotion> $promos déjà créées, pas encore enregistrées comprises */
    private function nomCourt(Formation $f, Annee $a, int $s, Etape $e, array $promos): string
    {
        $base = implode(' ', array_filter(["S$s", $e->getParcours() ?? '', [Modalite::Initial->value => 'FI', Modalite::Alternance->value => 'FA'][$e->getModalite()->value] ?? '']));
        $pris = array_map(static fn (Promotion $p) => AccesPromotion::plat($p->getNomCourt()), $promos);
        $avant = mb_substr($f->getCodeHyperplanning() ?? $f->getNom(), 0, 29 - mb_strlen($base));
        $essais = [$base, trim($avant) . " $base", ...array_map(static fn (int $n) => "$base ($n)", range(2, 50))];
        foreach ($essais as $x) {
            if (!\in_array(AccesPromotion::plat($x), $pris, true) && !$this->nomCourtPris($a, $x)) {
                return $x;
            }
        }

        throw new Refus('Aucun nom court libre pour cette promotion.');
    }
}
