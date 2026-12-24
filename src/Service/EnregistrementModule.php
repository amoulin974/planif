<?php

namespace App\Service;

use App\Entity\AvisDepartement;
use App\Entity\CaseSeance;
use App\Entity\Decoupage;
use App\Entity\EnseignantModule;
use App\Entity\Modification;
use App\Entity\Module;
use App\Entity\Personne;
use App\Entity\Pole;
use App\Entity\Promotion;
use App\Entity\SemaineModule;
use App\Entity\SemainePromotion;
use App\Entity\TypeSalle;
use App\Entity\TypeSeance;
use App\Enum\EtatPromotion;
use App\Enum\NatureSeance;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Enregistrements de l'écran d'un module, toujours vérifiés par le serveur (NF1) :
 * - chaque case s'enregistre seule avec son numéro de version (T1) : une case modifiée entre-temps par quelqu'un d'autre
 *   n'est pas écrasée, le conflit est renvoyé au navigateur avec la valeur enregistrée ;
 * - les remarques et l'ordre d'une semaine ;
 * - l'entête (identité, promotions, types de séance, enseignants), avec le numéro de version de l'entête.
 * Les écritures passent une à la fois (VerrouEcriture) ; tout va au journal, objet mod-7 (T1).
 * Une case vidée est gardée à 0 : son numéro de version continue (pas de retour à une ancienne version).
 */
class EnregistrementModule
{
    /** Identifiants provisoires donnés par le navigateur aux types et enseignants qu'il crée */
    public const PROVISOIRE = 1000000;

    public function __construct(private readonly EntityManagerInterface $em, private readonly Enseignants $enseignants, private readonly Droits $droits)
    {
    }

    /**
     * Semaines du module, par la date de leur lundi : lundi et état (cours, grisee : une promotion n'a pas cours, vacances : aucune n'a cours).
     *
     * @return array<string, array{lundi: \DateTimeImmutable, etat: string}>
     */
    public function semaines(Module $m): array
    {
        $r = [];
        foreach ($m->getPromotions() as $p) {
            foreach ($p->getSemaines() as $s) {
                /** @var SemainePromotion $s */
                $num = $s->getCle();
                $r[$num]['lundi'] = $s->getLundi();
                $r[$num]['cours'][] = $s->aCours();
            }
        }
        $promos = $m->getPromotions()->count();
        foreach ($r as $num => $x) {
            $avec = \count(array_filter($x['cours']));
            $r[$num] = ['lundi' => $x['lundi'], 'etat' => $avec === $promos && \count($x['cours']) === $promos ? 'cours' : ($avec ? 'grisee' : 'vacances')];
        }

        return $r;
    }

    private function enseignant(Module $m, int $id): ?EnseignantModule
    {
        foreach ($m->getEnseignants() as $e) {
            if ($e->getIdNavigateur() === $id) {
                return $e;
            }
        }

        return null;
    }

    private function type(Module $m, int $id): ?TypeSeance
    {
        return $m->getTypesSeance()->findFirst(static fn ($i, TypeSeance $t) => $t->getId() === $id);
    }

    /**
     * @param list<array<string, mixed>> $cases [{cle: « 2026-09-21|12|4 », n, salle, eval, grp, v}]
     *
     * @return array{ok: array<string, int>, conflits: array<string, array<string, mixed>>, refus: array<string, string>}
     */
    public function enregistrerCases(Module $m, Personne $moi, array $cases): array
    {
        $semaines = $this->semaines($m);
        $salles = [];
        foreach ($this->em->getRepository(TypeSalle::class)->findAll() as $s) {
            $salles[$s->getNom()] = $s;
        }
        $r = ['ok' => [], 'conflits' => [], 'refus' => []];
        foreach (\array_slice($cases, 0, 2000) as $x) {
            $cle = (string) ($x['cle'] ?? '');
            if (!preg_match('/^(\d{4}-\d\d-\d\d)\|(-1|\d+)\|(\d+)$/', $cle, $p)) { // -1 : colonne « À pourvoir »
                $r['refus'][$cle] = 'case inconnue';
                continue;
            }
            [, $num, $eId, $tId] = $p;
            $e = $this->enseignant($m, (int) $eId);
            $t = $this->type($m, (int) $tId);
            $sem = $semaines[$num] ?? null;
            $n = is_numeric($x['n'] ?? null) ? round((float) $x['n'], 1) : -1;
            if (!$e || !$t || !$sem) {
                $r['refus'][$cle] = "cette case n'existe plus (enseignant, type de séance ou semaine retiré)";
                continue;
            }
            if ($n < 0 || $n >= 100) {
                $r['refus'][$cle] = "nombre de séances invalide";
                continue;
            }
            if ($n > 0 && 'cours' !== $sem['etat']) {
                $r['refus'][$cle] = 'semaine sans cours pour une promotion du module';
                continue;
            }
            if ($n > 0 && !$e->getTypesAssures()->contains($t)) {
                $r['refus'][$cle] = "l'enseignant n'assure pas ce type de séance";
                continue;
            }
            $c = $this->em->getRepository(CaseSeance::class)->findOneBy(['enseignant' => $e, 'typeSeance' => $t, 'lundi' => $sem['lundi']]);
            if ((int) ($x['v'] ?? 0) !== ($c?->getVersion() ?? 0)) {
                $r['conflits'][$cle] = $c ? EtatModule::caseJson($c) : ['n' => 0, 'salle' => null, 'eval' => false, 'grp' => null, 'v' => 0, 'par' => null];
                continue;
            }
            $salle = isset($x['salle']) && \is_string($x['salle']) ? ($salles[$x['salle']] ?? null) : null;
            if ($salle === $t->getSalleParDefaut()) {
                $salle = null;
            }
            // « 2:S3A/TD1 » : rang de la séance et groupe ; une valeur illisible est refusée, jamais écartée en silence
            $grp = isset($x['grp']) && \is_array($x['grp']) ? array_values(array_unique($x['grp'], SORT_REGULAR)) : null;
            if (array_filter($grp ?? [], static fn ($g) => !\is_string($g) || !preg_match('/^\d{1,2}:[^\p{C}]{1,200}$/u', $g))) {
                $r['refus'][$cle] = 'un groupe choisi est illisible';
                continue;
            }
            if (!$c) {
                if (0.0 === $n && !$salle && empty($x['eval']) && null === $grp) {
                    $r['ok'][$cle] = 0;
                    continue;
                }
                $this->em->persist($c = new CaseSeance($e, $t, $sem['lundi']));
            }
            $avant = self::enClair($c);
            $c->setNombre($n)->setSalle($salle)->setEvaluation(!empty($x['eval']))->setGroupes($grp)->marquerModifiee($moi);
            $this->noter($moi, $m, 'séances ' . $num . ' ' . $e->getNomCourt() . ' ' . $t->getNature()->value . ' ' . str_replace('.', ',', (string) $t->getDuree()) . ' h', $avant, self::enClair($c));
            $this->em->flush();
            $r['ok'][$cle] = $c->getVersion();
        }

        return $r;
    }

    /** Une case en une ligne, pour le journal : « 3 · salle TD · évaluation · groupes 1:TD1 ». */
    private static function enClair(CaseSeance $c): string
    {
        return implode(' · ', array_filter([
            str_replace('.', ',', (string) $c->getNombre()),
            $c->getSalle() ? 'salle ' . $c->getSalle()->getNom() : '',
            $c->isEvaluation() ? 'évaluation' : '',
            $c->getGroupes() ? 'groupes ' . implode(' ', $c->getGroupes()) : '',
        ], static fn (string $x) => '' !== $x));
    }

    private function noter(Personne $moi, Module $m, string $champ, string $avant, string $apres): void
    {
        if ($avant !== $apres) {
            $this->em->persist(new Modification($moi, FicheDroits::cle($m), mb_substr(trim($m->getCode() . ' ' . $m->getNomUsuel()), 0, 150), mb_substr($champ, 0, 60), '' === $avant ? null : $avant, '' === $apres ? null : $apres, $m->getAnnee()));
        }
    }

    /**
     * Seul ce qui a changé dans le navigateur est écrit, et seulement si personne d'autre ne l'a changé entre-temps (T1).
     *
     * @param list<array<string, mixed>> $semaines [{s: « 2026-09-21 », plan, peda, cmtd, tdtp, avant: {plan, peda, cmtd, tdtp}}]
     *
     * @return array<string, array<string, mixed>> par semaine refusée : les valeurs enregistrées et leur auteur
     */
    public function enregistrerSemaines(Module $m, Personne $moi, array $semaines): array
    {
        $cal = $this->semaines($m);
        $lire = static fn (array $x): array => [
            'plan' => mb_substr(trim((string) ($x['plan'] ?? '')), 0, 500), 'peda' => mb_substr(trim((string) ($x['peda'] ?? '')), 0, 500),
            'cmtd' => !empty($x['cmtd']), 'tdtp' => !empty($x['tdtp']),
        ];
        $noms = ['plan' => 'remarque', 'peda' => 'remarque pédagogique', 'cmtd' => 'CM avant TD', 'tdtp' => 'TD avant TP'];
        $conflits = [];
        foreach (\array_slice($semaines, 0, 120) as $x) {
            $sem = $cal[(string) ($x['s'] ?? '')] ?? null;
            if (!$sem) {
                continue;
            }
            $sm = $this->em->getRepository(SemaineModule::class)->findOneBy(['module' => $m, 'lundi' => $sem['lundi']]);
            if (!$sm) {
                $this->em->persist($sm = new SemaineModule($m, $sem['lundi']));
            }
            $num = $sem['lundi']->format('Y-m-d');
            $actuel = ['plan' => $sm->getRemarquePlanification() ?? '', 'peda' => $sm->getRemarquePedagogique() ?? '', 'cmtd' => $sm->isCmAvantTd(), 'tdtp' => $sm->isTdAvantTp()];
            [$avant, $voulu] = [$lire((array) ($x['avant'] ?? [])), $lire($x)];
            $change = array_filter($voulu, static fn ($v, $k) => $v !== $avant[$k] && $v !== $actuel[$k], \ARRAY_FILTER_USE_BOTH);
            foreach (array_keys($change) as $k) {
                if ($avant[$k] !== $actuel[$k]) {
                    $qui = $this->em->getRepository(Modification::class)->findOneBy(['objet' => FicheDroits::cle($m), 'champ' => "séances $num {$noms[$k]}"], ['id' => 'DESC'])?->getAuteur();
                    $conflits[$num] = $actuel + ['par' => $qui?->getNomComplet()];
                    continue 2;
                }
            }
            foreach ($change as $k => $v) {
                $texte = static fn ($z) => \is_bool($z) ? ($z ? 'oui' : 'non') : $z;
                $this->noter($moi, $m, "séances $num {$noms[$k]}", $texte($actuel[$k]), $texte($v));
            }
            $final = $change + $actuel;
            $sm->setRemarquePlanification($final['plan'])->setRemarquePedagogique($final['peda'])->setCmAvantTd($final['cmtd'])->setTdAvantTp($final['tdtp']);
        }
        $this->em->flush();

        return $conflits;
    }

    /** L'entête en clair, partie par partie, pour le journal. @return array<string, string> */
    private function photo(Module $m): array
    {
        $noms = static fn (iterable $l, callable $f): string => implode(', ', array_map($f, $l instanceof \Traversable ? iterator_to_array($l, false) : $l));
        $types = $m->getTypesSeance()->getValues();
        usort($types, static fn (TypeSeance $a, TypeSeance $b) => $a->getRang() <=> $b->getRang());
        $ens = $m->getEnseignants()->getValues();
        usort($ens, static fn (EnseignantModule $a, EnseignantModule $b) => $a->getRang() <=> $b->getRang());
        $type = static fn (TypeSeance $t): string => $t->getNature()->value . ' ' . str_replace('.', ',', (string) $t->getDuree()) . ' h';

        return [
            'noms' => $m->getNomUsuel() . ' ; ' . $m->getNomEmploiDuTemps() . ($m->isHorsPresence() ? ' ; hors présence' : ''),
            'pôle' => $m->getPole()?->getNom() ?? '',
            'codes Apogée' => $noms($m->getElements(), static fn ($x) => (string) $x->getCodeApogee()),
            'promotions' => $noms($m->getPromotions(), static fn (Promotion $p) => $p->getNomCourt()),
            'types de séance' => $noms($types, static fn (TypeSeance $t) => $type($t) . ' en ' . $t->getSalleParDefaut()->getNom() . ($t->isReunirPromotions() ? ', promotions réunies' : '')
                . ' (' . $noms($m->getPromotions(), static fn (Promotion $p) => $t->decoupagePour($p)?->getNom() ?? 'à choisir') . ')'),
            'enseignants' => $noms($ens, static fn (EnseignantModule $e) => $e->getNomCourt() . ' (' . $noms($e->getTypesAssures(), $type) . ')'),
            'séances' => str_replace('.', ',', (string) round((float) $this->em->createQuery('SELECT SUM(c.nombre) FROM App\Entity\CaseSeance c JOIN c.enseignant e WHERE e.module = :m')->setParameter('m', $m)->getSingleScalarResult(), 1)) . ' séances',
        ];
    }

    /** Une promotion d'un autre département rejoint ou quitte le module : son département est prévenu (3.4.5, décidé le 24/12/2026). */
    private function prevenir(Personne $moi, Module $m, Promotion $p, bool $ajoutee): void
    {
        $d = $p->getFormation()->getDepartementEn($m->getAnnee());
        if ($d && $d !== $m->getFormationPorteuse()->getDepartementEn($m->getAnnee())) {
            $this->em->persist(new AvisDepartement($d, null, $m->getAnnee(), $moi, 'promotion ' . $p->getNomCourt(), $ajoutee ? null : 'rattachée', $ajoutee ? 'rattachée' : 'retirée', $m));
        }
    }

    private function supprimerCases(?EnseignantModule $e, ?TypeSeance $t): void
    {
        $qb = $this->em->createQueryBuilder()->delete(CaseSeance::class, 'c');
        if ($e) {
            $qb->andWhere('c.enseignant = :e')->setParameter('e', $e);
        }
        if ($t) {
            $qb->andWhere('c.typeSeance = :t')->setParameter('t', $t);
        }
        $qb->getQuery()->execute();
    }

    /**
     * Enregistre l'entête telle que le navigateur la montre.
     *
     * @param array<string, mixed> $d
     *
     * @return array{types: array<int, int>, enseignants: array<int, int>}
     *
     * @throws \DomainException message à afficher
     */
    public function enregistrerEntete(Module $m, Personne $moi, array $d): array
    {
        $photo = $this->photo($m);
        // identité (3.4.1)
        $id = \is_array($d['identite'] ?? null) ? $d['identite'] : [];
        $usuel = trim((string) ($id['nomUsuel'] ?? $m->getNomUsuel()));
        $edt = trim((string) ($id['nomEdt'] ?? $m->getNomEmploiDuTemps()));
        if ('' === $usuel || mb_strlen($usuel) > 60 || '' === $edt || mb_strlen($edt) > 60) {
            throw new \DomainException('Le nom usuel et le nom emploi du temps sont obligatoires (60 caractères au plus).');
        }
        $m->setNomUsuel($usuel)->setNomEmploiDuTemps($edt)->setHorsPresence(!empty($id['horsPresence']));
        if (isset($id['couleur']) && preg_match('/^#[0-9a-fA-F]{6}$/', (string) $id['couleur'])) {
            $m->setCouleur(strtolower($id['couleur']));
        }
        $pole = isset($id['pole']) ? $this->em->find(Pole::class, (int) $id['pole']) : null;
        if ($pole && $pole !== $m->getPole() && $pole->getFormation() === $m->getFormationPorteuse()) {
            // changer de pôle retire le module à l'un et le donne à l'autre : il faut la modification sur les deux
            foreach ([$m->getPole() ?? $pole, $pole] as $x) {
                if (!$this->droits->surPole($moi, $m->getAnnee(), $m->getFormationPorteuse(), $x)) {
                    throw new \DomainException('Pour changer le pôle du module, il faut la modification sur le pôle ' . $x->getNom() . '.');
                }
            }
            $m->setPole($pole);
        }
        foreach ($m->getElements() as $me) {
            $code = $id['codes'][(string) $me->getId()] ?? null;
            if (\is_string($code) && \in_array($code, $me->getElement()->getCodesApogee(), true)) {
                $me->setCodeApogee($code);
            }
        }

        // promotions (3.4.5) : au moins une, de la même année
        $promos = [];
        foreach ((array) ($d['promotions'] ?? []) as $pid) {
            $p = $this->em->find(Promotion::class, (int) $pid);
            if ($p && $p->getAnnee() === $m->getAnnee()) {
                $promos[$p->getId()] = $p;
            }
        }
        if (!$promos) {
            throw new \DomainException('Un module garde au moins une promotion.');
        }
        foreach ($promos as $p) {
            if (!$m->getPromotions()->contains($p)) {
                if (EtatPromotion::Verrouillee === $p->getEtat()) {
                    throw new \DomainException('La planification de ' . $p->getNomCourt() . ' est verrouillée : cette promotion ne peut pas rejoindre un module.');
                }
                $this->prevenir($moi, $m, $p, true);
            }
        }
        foreach ($m->getPromotions()->toArray() as $p) {
            if (!isset($promos[$p->getId()])) {
                $this->prevenir($moi, $m, $p, false);
                $m->retirerPromotion($p);
                foreach ($m->getTypesSeance() as $t) {
                    $t->retirerDecoupagePour($p);
                }
            }
        }
        foreach ($promos as $p) {
            $m->ajouterPromotion($p);
        }
        $parNom = [];
        foreach ($promos as $p) {
            $parNom[$p->getNomCourt()] = $p;
        }

        // types de séance (3.4.2, 3.4.3, 3.4.6)
        $salles = [];
        foreach ($this->em->getRepository(TypeSalle::class)->findAll() as $s) {
            $salles[$s->getNom()] = $s;
        }
        $corres = ['types' => [], 'enseignants' => []];
        $gardes = [];
        foreach (array_values((array) ($d['types'] ?? [])) as $rang => $x) {
            $nature = NatureSeance::tryFrom((string) ($x['type'] ?? ''));
            $duree = (float) ($x['duree'] ?? 0);
            $salle = $salles[(string) ($x['salle'] ?? '')] ?? null;
            if (!$nature || $duree < 0.5 || $duree > 8 || !$salle) {
                throw new \DomainException('Type de séance invalide (type, durée ou salle par défaut).');
            }
            $t = $this->type($m, (int) ($x['id'] ?? 0));
            if (!$t) {
                $m->ajouterTypeSeance($t = new TypeSeance($m, $nature, (string) $duree, $salle, $rang));
                $this->em->persist($t);
            }
            $t->setNature($nature)->setDuree($duree)->setSalleParDefaut($salle)->setRang($rang)->setReunirPromotions(!empty($x['reunir']));
            $t->setPromotionPorteuse($parNom[(string) ($x['porteuse'] ?? '')] ?? null);
            foreach ($promos as $p) {
                $nomDec = $x['dec'][$p->getNomCourt()] ?? null;
                $dec = $nomDec ? $p->getDecoupages()->findFirst(static fn ($i, Decoupage $z) => $z->getNom() === $nomDec && $z->getNature() === $nature) : null;
                if ($dec) {
                    $t->choisirDecoupage($p, $dec);
                } else {
                    $t->retirerDecoupagePour($p);
                }
            }
            $gardes[] = $t;
            $corres['types'][(int) ($x['id'] ?? 0)] = $t;
        }
        foreach ($m->getTypesSeance()->toArray() as $t) {
            if (!\in_array($t, $gardes, true)) {
                $this->supprimerCases(null, $t);
                foreach ($m->getEnseignants() as $e) {
                    $e->nePlusAssurer($t);
                }
                $m->retirerTypeSeance($t);
                $this->em->remove($t);
            }
        }
        $this->em->flush();

        // enseignants (3.4.4) : ordre de la liste = ordre des colonnes ; colonnes particulières : « Autonomie » (0, 3.5.3), « À pourvoir » (-1, 3.5.11)
        $gardesE = [];
        $dejaPersonnes = [];
        foreach (array_values((array) ($d['enseignants'] ?? [])) as $rang => $x) {
            $eid = (int) ($x['id'] ?? -2);
            $pers = isset($x['personne']) && null !== $x['personne'] ? $this->em->find(Personne::class, (int) $x['personne']) : null;
            $particuliere = EnseignantModule::AUTONOMIE === $eid || EnseignantModule::A_POURVOIR === $eid;
            if (!$particuliere && !$pers) {
                throw new \DomainException('Enseignant inconnu.');
            }
            if ($pers && isset($dejaPersonnes[$pers->getId()])) {
                throw new \DomainException($pers->getNomComplet() . ' figure deux fois parmi les enseignants.');
            }
            if ($pers) {
                $dejaPersonnes[$pers->getId()] = true;
                // une personne extérieure à la formation y est ajoutée pour l'année (3.4.4)
                $this->enseignants->rendreDisponible($moi, $pers, $m->getFormationPorteuse(), $m->getAnnee());
            }
            $e = $eid < self::PROVISOIRE ? $this->enseignant($m, $eid) : null;
            if (!$e) {
                $m->ajouterEnseignant($e = new EnseignantModule($m, EnseignantModule::AUTONOMIE === $eid ? null : $pers, $rang, EnseignantModule::A_POURVOIR === $eid && !$pers));
                $this->em->persist($e);
            } elseif (!$e->estAutonomie() && ($pers || !$e->estAPourvoir())) {
                $e->setPersonne($pers); // « Remplacer », ou « Attribuer » une colonne à pourvoir : la colonne et ses séances passent à la personne choisie
            }
            $e->setRang($rang);
            $voulus = [];
            foreach ((array) ($x['t'] ?? []) as $tid) {
                $t = $corres['types'][(int) $tid] ?? null;
                if ($t) {
                    $voulus[] = $t;
                }
            }
            foreach ($e->getTypesAssures()->toArray() as $t) {
                if (!\in_array($t, $voulus, true)) {
                    if ($e->getId()) {
                        $this->supprimerCases($e, $t);
                    }
                    $e->nePlusAssurer($t);
                }
            }
            foreach ($voulus as $t) {
                $e->assurer($t);
            }
            $gardesE[] = $e;
            $corres['enseignants'][$eid] = $e;
        }
        foreach ($m->getEnseignants()->toArray() as $e) {
            if (!\in_array($e, $gardesE, true)) {
                $this->supprimerCases($e, null);
                $m->retirerEnseignant($e);
                $this->em->remove($e);
            }
        }
        $m->incrementerVersionEntete();
        $this->em->flush();
        $apres = $this->photo($m);
        foreach ($photo as $quoi => $avant) {
            $this->noter($moi, $m, "entête : $quoi", $avant, $apres[$quoi]);
        }
        $this->em->flush();

        return [
            'types' => array_map(static fn (TypeSeance $t) => $t->getId(), $corres['types']),
            'enseignants' => array_map(static fn (EnseignantModule $e) => $e->getIdNavigateur(), $corres['enseignants']),
        ];
    }
}
