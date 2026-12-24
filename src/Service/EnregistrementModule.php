<?php

namespace App\Service;

use App\Entity\CaseSeance;
use App\Entity\Decoupage;
use App\Entity\EnseignantModule;
use App\Entity\Module;
use App\Entity\Personne;
use App\Entity\Pole;
use App\Entity\Promotion;
use App\Entity\SemaineModule;
use App\Entity\SemainePromotion;
use App\Entity\TypeSalle;
use App\Entity\TypeSeance;
use App\Enum\NatureSeance;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\OptimisticLockException;

/**
 * Enregistrements de l'écran d'un module, toujours vérifiés par le serveur (NF1) :
 * - chaque case s'enregistre seule avec son numéro de version (T1) : une case modifiée entre-temps par quelqu'un d'autre
 *   n'est pas écrasée, le conflit est renvoyé au navigateur avec la valeur enregistrée ;
 * - les remarques et l'ordre d'une semaine ;
 * - l'entête (identité, promotions, types de séance, enseignants), avec le numéro de version de l'entête.
 * Une case vidée est gardée à 0 : son numéro de version continue (pas de retour à une ancienne version).
 */
class EnregistrementModule
{
    /** Identifiants provisoires donnés par le navigateur aux types et enseignants qu'il crée */
    public const PROVISOIRE = 1000000;

    public function __construct(private readonly EntityManagerInterface $em, private readonly EtatModule $etat, private readonly Enseignants $enseignants)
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
            $c->setNombre($n)->setSalle($salle)->setEvaluation(!empty($x['eval']))->setGroupes($grp)->marquerModifiee($moi);
            try {
                $this->em->flush();
            } catch (OptimisticLockException) {
                $this->em->refresh($c);
                $r['conflits'][$cle] = EtatModule::caseJson($c);
                continue;
            }
            $r['ok'][$cle] = $c->getVersion();
        }

        return $r;
    }

    /** @param list<array<string, mixed>> $semaines [{s: « 2026-09-21 », plan, peda, cmtd, tdtp}] */
    public function enregistrerSemaines(Module $m, array $semaines): void
    {
        $cal = $this->semaines($m);
        foreach (\array_slice($semaines, 0, 120) as $x) {
            $sem = $cal[(string) ($x['s'] ?? '')] ?? null;
            if (!$sem) {
                continue;
            }
            $sm = $this->em->getRepository(SemaineModule::class)->findOneBy(['module' => $m, 'lundi' => $sem['lundi']]);
            if (!$sm) {
                $this->em->persist($sm = new SemaineModule($m, $sem['lundi']));
            }
            $sm->setRemarquePlanification(mb_substr(trim((string) ($x['plan'] ?? '')), 0, 500))
                ->setRemarquePedagogique(mb_substr(trim((string) ($x['peda'] ?? '')), 0, 500))
                ->setCmAvantTd(!empty($x['cmtd']))->setTdAvantTp(!empty($x['tdtp']));
        }
        $this->em->flush();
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
        $m->setPole($pole && $pole->getFormation() === $m->getFormationPorteuse() ? $pole : $m->getPole());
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
        foreach ($m->getPromotions()->toArray() as $p) {
            if (!isset($promos[$p->getId()])) {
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

        return [
            'types' => array_map(static fn (TypeSeance $t) => $t->getId(), $corres['types']),
            'enseignants' => array_map(static fn (EnseignantModule $e) => $e->getIdNavigateur(), $corres['enseignants']),
        ];
    }
}
