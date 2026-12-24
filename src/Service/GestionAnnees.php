<?php

namespace App\Service;

use App\Entity\Annee;
use App\Entity\Composante;
use App\Entity\Modification;
use App\Entity\NombreSalles;
use App\Entity\Personne;
use App\Entity\Promotion;
use App\Entity\SemainePromotion;
use App\Entity\StatutAnnee;
use App\Entity\VolumeMaximal;
use App\Enum\EtatAnnee;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Années universitaires (UC-30, UC-11 ; 1.3.1, 11.1.1, 11.1.3, 11.1.5), écran repris du wireframe /wireframes/calendrier?vue=annees.
 * Deux années peuvent se chevaucher, mais aucune semaine ne reste hors de toute année : prolonger ne déplace pas la suivante,
 * et seules les semaines ajoutées se retirent. Chaque demande porte la valeur affichée (T1) et va au journal (objet « ann-5 »).
 */
class GestionAnnees
{
    /** Au-delà, ce n'est plus un trou entre deux années mais une erreur de date */
    public const TROU_MAXIMAL = 4;
    public const SEMAINES = 52;
    /** Paramètres de la composante copiés à l'ouverture */
    private const REPRIS = [StatutAnnee::class, NombreSalles::class, VolumeMaximal::class];

    public function __construct(private readonly EntityManagerInterface $em, private readonly Droits $droits, private readonly AnneeTravail $travail)
    {
    }

    /**
     * Gérer les années : la modification en planification sur une composante, dans l'année de travail ou l'année par défaut.
     * L'année de travail peut être close ou à venir : l'année par défaut compte aussi, sinon on ne pourrait plus en sortir.
     */
    public function peutGerer(Personne $p): bool
    {
        if ($p->isAdministrateur()) {
            return true;
        }
        foreach (array_filter([$this->travail->courante(), $this->travail->parDefaut()]) as $a) {
            foreach ($a->isClose() ? [] : $this->droits->affectations($p, $a) as $x) {
                if ($x->isModification() && $x->getNoeud() instanceof Composante) {
                    return true;
                }
            }
        }

        return false;
    }

    /** @return list<Annee> dans l'ordre */
    public function toutes(): array
    {
        return $this->em->getRepository(Annee::class)->findBy([], ['code' => 'ASC']);
    }

    public function etat(Personne $moi): array
    {
        $annees = $this->toutes();
        $peut = $this->peutGerer($moi);
        $acces = $this->droits->anneesAccessibles($moi);
        $planifiees = $peut ? $this->planifiees() : [];
        $derniere = end($annees) ?: null;

        return [
            'peut' => $peut,
            'travail' => $this->travail->courante()?->getCode(),
            'defaut' => $this->travail->parDefaut()?->getCode(),
            'annees' => array_map(static fn (Annee $a) => [
                'lib' => $a->getCode(), 'lundi' => $a->getPremierLundi()->format('Y-m-d'), 'nbS' => $a->getNombreSemaines(), 'ajoutees' => $a->getSemainesAjoutees(),
                'close' => $a->isClose(), 'planifie' => isset($planifiees[$a->getId()]), 'acces' => \in_array($a, $acces, true),
            ], $annees),
            'prochaine' => $this->codeSuivant($derniere),
        ];
    }

    private function codeSuivant(?Annee $derniere): string
    {
        $y = $derniere ? (int) substr($derniere->getCode(), 0, 4) + 1 : (int) (new \DateTimeImmutable('-7 months'))->format('Y');

        return $y . '-' . ($y + 1);
    }

    /** Années où quelque chose est planifié : leur premier lundi ne bouge plus. Une séance, ou une remarque de semaine. @return array<int, true> */
    private function planifiees(): array
    {
        $r = [];
        foreach ([
            'SELECT DISTINCT a.id AS id FROM App\Entity\CaseSeance c JOIN c.typeSeance t JOIN t.module m JOIN m.annee a WHERE c.nombre > 0',
            'SELECT DISTINCT a.id AS id FROM App\Entity\SemaineModule s JOIN s.module m JOIN m.annee a WHERE s.remarquePlanification IS NOT NULL OR s.remarquePedagogique IS NOT NULL',
        ] as $dql) {
            foreach ($this->em->createQuery($dql)->getArrayResult() as $l) {
                $r[$l['id']] = true;
            }
        }

        return $r;
    }

    // ---------- choisir ----------

    /** Pour la session de la personne seulement (11.1.3) ; ouvert à qui a accès à la planif cette année-là. */
    public function choisir(Personne $moi, string $code): void
    {
        $a = $this->annee($code);
        $this->exiger($this->droits->aUnAcces($moi, $a), "Vous n'avez ni droit ni module en $code.");
        $this->travail->choisir($a);
    }

    /** Année ouverte à la connexion, pour tous (11.1.5). Rend un avertissement, ou ''. */
    public function parDefaut(Personne $moi, string $code, string $avant): string
    {
        return $this->enregistrer($moi, function () use ($moi, $code, $avant) {
            $a = $this->ouverte($code);
            $actuelle = $this->travail->parDefaut();
            if ($actuelle === $a) {
                return '';
            }
            $this->sansEcraser('ann', 'parDefaut', $avant, $actuelle?->getCode() ?? '');
            $actuelle?->setParDefaut(false);
            $a->setParDefaut(true);
            if (EtatAnnee::EnPreparation === $a->getEtat()) {
                $a->setEtat(EtatAnnee::Active);
            }
            $this->noter($moi, 'ann', 'Année par défaut', 'parDefaut', $actuelle?->getCode(), $code);
            // les droits se donnent pour une année : qui n'en a pas encore verrait « pas encore accès » à la connexion
            $perdus = 0;
            foreach ($actuelle ? $this->em->getRepository(Personne::class)->findAll() : [] as $p) {
                $perdus += (int) ($this->droits->aUnAcces($p, $actuelle) && !$this->droits->aUnAcces($p, $a));
            }

            return $perdus ? sprintf('⚠ %s en %s : %s ni droit ni module en %s, et ne %s pas entrer.', $perdus > 1 ? "$perdus personnes ont accès" : '1 personne a accès', $actuelle->getCode(), $perdus > 1 ? "elles n'ont" : "elle n'a", $code, $perdus > 1 ? 'pourraient' : 'pourrait') : '';
        });
    }

    // ---------- ouvrir ----------

    /**
     * Ouvre l'année qui suit la dernière et reprend les paramètres de la composante (UC-30) ; formations, promotions et modules n'en font pas partie.
     *
     * @param string $trou s'il manque des semaines après l'année précédente : « avant » (commencer plus tôt) ou « prol » (prolonger la précédente)
     *
     * @return int semaines ajoutées à l'année précédente, pour pouvoir annuler
     */
    public function ouvrir(Personne $moi, string $code, string $lundi, string $trou): int
    {
        return $this->enregistrer($moi, function () use ($moi, $code, $lundi, $trou) {
            if ($this->em->getRepository(Annee::class)->findOneBy(['code' => $code])) {
                throw new Refus("$code est déjà ouverte : rechargez la page.", 409);
            }
            $annees = $this->toutes();
            $p = end($annees) ?: null;
            $this->exiger($code === $this->codeSuivant($p), 'Les années s\'ouvrent dans l\'ordre.', 422);
            $d = $this->lundi($lundi);
            $ajoutees = 0;
            if ($p) {
                $this->apres($code, $d, $p);
                $trouS = $this->semainesEntre($this->suite($p), $d);
                if ($trouS > self::TROU_MAXIMAL) {
                    throw new Refus(sprintf('%s finit le %s : il manquerait %d semaines entre les deux années.', $p->getCode(), $this->long($p->getFin()), $trouS), 422, ['champ' => 'n-lundi']);
                }
                if ($trouS > 0 && 'avant' === $trou) {
                    $d = $this->suite($p);
                } elseif ($trouS > 0 && 'prol' === $trou) {
                    $this->exiger(!$p->isClose(), $p->getCode() . ' est close : commencez plutôt ' . $code . ' plus tôt.');
                    $this->allonger($p, $trouS);
                    $this->noter($moi, 'ann-' . $p->getId(), $p->getCode(), 'nombreSemaines', (string) ($p->getNombreSemaines() - $trouS), (string) $p->getNombreSemaines());
                    $ajoutees = $trouS;
                } elseif ($trouS > 0) {
                    throw new Refus('Des semaines ne seraient dans aucune année : choisissez de commencer plus tôt ou de prolonger ' . $p->getCode() . '.', 422, ['champ' => 'n-lundi']);
                }
            }
            $a = new Annee($code, null === $p, $d, self::SEMAINES, null === $p ? EtatAnnee::Active : EtatAnnee::EnPreparation);
            $this->em->persist($a);
            if ($p) {
                $this->reprendre($p, $a);
            }
            $this->em->flush(); // l'identifiant sert de clé au journal
            $this->noter($moi, 'ann-' . $a->getId(), $code, 'création', null, $a->getPremierLundi()->format('Y-m-d'));

            return $ajoutees;
        });
    }

    /** Statuts (obligation, plafond), nombre de salles et volume maximal de la composante, à ajuster ensuite (UC-18, UC-16). */
    private function reprendre(Annee $de, Annee $vers): void
    {
        foreach ($this->em->getRepository(StatutAnnee::class)->findBy(['annee' => $de]) as $s) {
            $this->em->persist((new StatutAnnee($s->getStatut(), $vers, (string) $s->getObligation()))->setPlafond($s->getPlafond()));
        }
        foreach ($this->em->getRepository(NombreSalles::class)->findBy(['annee' => $de]) as $n) {
            $this->em->persist(new NombreSalles($n->getTypeSalle(), $vers, $n->getNoeud(), $n->getNombre()));
        }
        foreach ($this->em->getRepository(VolumeMaximal::class)->findBy(['annee' => $de]) as $v) {
            if (str_starts_with($v->getNoeud(), 'cmp-')) { // ceux des formations et des promotions viennent avec la reconduction (11.1.2)
                $this->em->persist(new VolumeMaximal($vers, $v->getNoeud(), (string) $v->getValeur()));
            }
        }
    }

    /** Annule une ouverture, tant que rien d'autre que les paramètres repris n'y a été mis. */
    public function annulerOuverture(Personne $moi, string $code, int $rendre): void
    {
        $this->enregistrer($moi, function () use ($moi, $code, $rendre) {
            $a = $this->ouverte($code);
            $annees = $this->toutes();
            $this->exiger(end($annees) === $a && EtatAnnee::EnPreparation === $a->getEtat() && !$a->isParDefaut(), "$code ne peut plus être retirée.", 422);
            // la suppression emporterait tout ce qui est annuel : chaque table liée à une année compte, présente ou à venir.
            // Les paramètres repris n'y comptent pas, mais les avoir modifiés laisse une trace au journal de l'année, qui compte.
            foreach ($this->em->getMetadataFactory()->getAllMetadata() as $m) {
                foreach (\in_array($m->getName(), self::REPRIS, true) ? [] : $m->getAssociationNames() as $champ) {
                    if (Annee::class === $m->getAssociationTargetClass($champ)) {
                        $this->exiger(0 === $this->em->getRepository($m->getName())->count([$champ => $a]), "$code est déjà utilisée : elle ne peut plus être retirée.", 422);
                    }
                }
            }
            foreach (self::REPRIS as $classe) {
                foreach ($this->em->getRepository($classe)->findBy(['annee' => $a]) as $x) {
                    $this->em->remove($x);
                }
            }
            $this->noter($moi, 'ann-' . $a->getId(), $code, 'création', $a->getPremierLundi()->format('Y-m-d'), null);
            $this->em->flush();
            $this->em->remove($a);
            $this->em->flush();
            $p = $annees[\count($annees) - 2] ?? null;
            if ($rendre > 0 && $p) {
                $this->raccourcir($moi, $p, $rendre);
            }

            return null;
        });
    }

    // ---------- premier lundi, prolonger ----------

    /** Tant que rien n'est planifié ; la fin suit, sans laisser de semaine avant l'année suivante. */
    public function premierLundi(Personne $moi, string $code, string $avant, string $valeur): void
    {
        $this->enregistrer($moi, function () use ($moi, $code, $avant, $valeur) {
            $a = $this->ouverte($code);
            $actuel = $a->getPremierLundi()->format('Y-m-d');
            if ($actuel === $valeur) {
                return null;
            }
            $this->sansEcraser('ann-' . $a->getId(), 'premierLundi', $avant, $actuel);
            $this->exiger(!isset($this->planifiees()[$a->getId()]), "Le premier lundi de $code est fixé : des séances sont planifiées.", 422);
            $d = $this->lundi($valeur);
            if ($d->format('Y') !== substr($code, 0, 4)) {
                throw new Refus("$code commence en " . substr($code, 0, 4) . '.', 422, ['champ' => 'lundi']);
            }
            [$p, $s] = $this->voisines($a);
            if ($p) {
                $this->apres($code, $d, $p);
                if (($n = $this->semainesEntre($this->suite($p), $d)) > 0) {
                    throw new Refus(($n > 1 ? "$n semaines ne seraient" : '1 semaine ne serait') . ' dans aucune année : prolongez d\'abord ' . $p->getCode() . '.', 422, ['champ' => 'lundi']);
                }
            }
            if ($s && $d >= $s->getPremierLundi()) {
                throw new Refus(sprintf('%s doit commencer avant %s, le %s.', $code, $s->getCode(), $this->long($s->getPremierLundi())), 422, ['champ' => 'lundi']);
            }
            $anciens = $this->lundis($a);
            $ajoutees = $this->suite($a)->modify('-' . $a->getSemainesAjoutees() . ' weeks'); // sans cours par défaut à partir d'ici
            $base = self::SEMAINES + $a->getSemainesAjoutees();
            $a->setPremierLundi($d)->setNombreSemaines($s ? max($base, $this->semainesEntre($d, $s->getPremierLundi())) : $base);
            $nouveaux = $this->lundis($a);
            $reglees = [];
            foreach ($this->em->getRepository(Promotion::class)->findBy(['annee' => $a], ['nomCourt' => 'ASC']) as $promo) {
                foreach ($promo->getSemaines()->toArray() as $x) {
                    if (!isset($nouveaux[$x->getCle()])) {
                        if ($x->aCours() !== ($x->getLundi() < $ajoutees) || $x->getNote() || null !== $x->getPlafondPropre()) {
                            $reglees[$promo->getId()] = $promo->getNomCourt();
                        }
                        $promo->getSemaines()->removeElement($x);
                    }
                }
                // semaines_promotion : toutes les semaines de l'année par défaut, sauf celles ajoutées à la fin
                $finNormale = $a->getSemainesAjoutees() ? $d->modify('+' . (7 * ($a->getNombreSemaines() - $a->getSemainesAjoutees())) . ' days') : null;
                foreach (array_diff_key($nouveaux, $anciens) as $l) {
                    $promo->ajouterSemaine(new SemainePromotion($promo, $l, !$finNormale || $l < $finNormale));
                }
            }
            if ($reglees) { // jamais de perte silencieuse
                throw new Refus(sprintf('Impossible : %s %s réglé sur des semaines qui sortiraient de %s (cours, plafond ou commentaire). Défaites-le d\'abord dans le calendrier de la promotion.', implode(', ', $reglees), \count($reglees) > 1 ? 'ont quelque chose de' : 'a quelque chose de', $code), 422, ['champ' => 'lundi']);
            }
            $this->noter($moi, 'ann-' . $a->getId(), $code, 'premierLundi', $actuel, $valeur);

            return null;
        });
    }

    /** De 1 à 4 semaines à la fin, même si des séances sont planifiées ; l'année suivante ne bouge pas (1.3.1). */
    public function prolonger(Personne $moi, string $code, string $avant, int $semaines): void
    {
        $this->enregistrer($moi, function () use ($moi, $code, $avant, $semaines) {
            $a = $this->ouverte($code);
            $this->exiger($semaines >= 1 && $semaines <= 4, 'On prolonge une année de 1 à 4 semaines à la fois.', 422);
            $n = $a->getNombreSemaines();
            $this->sansEcraser('ann-' . $a->getId(), 'nombreSemaines', $avant, (string) $n);
            $this->allonger($a, $semaines);
            $this->noter($moi, 'ann-' . $a->getId(), $code, 'nombreSemaines', (string) $n, (string) $a->getNombreSemaines());

            return null;
        });
    }

    public function retirer(Personne $moi, string $code, string $avant, int $semaines): void
    {
        $this->enregistrer($moi, function () use ($moi, $code, $avant, $semaines) {
            $a = $this->ouverte($code);
            $this->sansEcraser('ann-' . $a->getId(), 'nombreSemaines', $avant, (string) $a->getNombreSemaines());
            $this->raccourcir($moi, $a, $semaines);

            return null;
        });
    }

    /** Aucune promotion n'a cours les semaines ajoutées tant qu'on ne les coche pas dans son calendrier (1.2.4). */
    private function allonger(Annee $a, int $n): void
    {
        $debut = $this->suite($a);
        $a->setNombreSemaines($a->getNombreSemaines() + $n)->setSemainesAjoutees($a->getSemainesAjoutees() + $n);
        foreach ($this->em->getRepository(Promotion::class)->findBy(['annee' => $a]) as $promo) {
            $deja = [];
            foreach ($promo->getSemaines() as $x) {
                $deja[$x->getCle()] = true;
            }
            for ($i = 0; $i < $n; ++$i) {
                $l = $debut->modify("+$i weeks");
                if (!isset($deja[$l->format('Y-m-d')])) {
                    $promo->ajouterSemaine(new SemainePromotion($promo, $l, false));
                }
            }
        }
    }

    private function raccourcir(Personne $moi, Annee $a, int $n): void
    {
        $this->exiger($n >= 1 && $n <= $a->getSemainesAjoutees(), 'Seules les semaines ajoutées peuvent se retirer.', 422);
        $debut = $this->suite($a)->modify("-$n weeks"); // première semaine retirée
        [, $s] = $this->voisines($a);
        if ($s && $debut < $s->getPremierLundi()) {
            throw new Refus('Impossible : une semaine ne serait plus dans aucune année.');
        }
        $occupees = [];
        foreach ($this->em->getRepository(Promotion::class)->findBy(['annee' => $a], ['nomCourt' => 'ASC']) as $promo) {
            foreach ($promo->getSemaines()->toArray() as $x) {
                if ($x->getLundi() < $debut) {
                    continue;
                }
                if ($x->aCours() || $x->getNote() || null !== $x->getPlafondPropre()) {
                    $occupees[$promo->getId()] = $promo->getNomCourt();
                }
                $promo->getSemaines()->removeElement($x);
            }
        }
        $seances = (int) $this->em->createQuery('SELECT COUNT(c) FROM App\Entity\CaseSeance c JOIN c.typeSeance t JOIN t.module m WHERE m.annee = :a AND c.lundi >= :d AND c.nombre > 0')
            ->setParameter('a', $a)->setParameter('d', $debut, 'date_immutable')->getSingleScalarResult();
        // jamais de perte silencieuse : on défait d'abord ce qui s'y trouve
        if ($occupees) {
            throw new Refus(sprintf('Impossible : %s %s réglé à partir du %s (cours, plafond ou commentaire). Défaites-le d\'abord dans le calendrier de la promotion.', implode(', ', $occupees), \count($occupees) > 1 ? 'ont quelque chose de' : 'a quelque chose de', $this->long($debut)));
        }
        if ($seances) {
            throw new Refus('Impossible : des séances sont planifiées à partir du ' . $this->long($debut) . '. Déplacez-les d\'abord.');
        }
        $avant = $a->getNombreSemaines();
        $a->setNombreSemaines($avant - $n)->setSemainesAjoutees($a->getSemainesAjoutees() - $n);
        $this->noter($moi, 'ann-' . $a->getId(), $a->getCode(), 'nombreSemaines', (string) $avant, (string) $a->getNombreSemaines());
    }

    // ---------- outils ----------

    /** @template T @param callable(): T $faire @return T */
    private function enregistrer(Personne $moi, callable $faire): mixed
    {
        $this->exiger($this->peutGerer($moi), 'Les années se gèrent avec la modification en planification sur la composante.');
        $cx = $this->em->getConnection();
        $cx->beginTransaction();
        try {
            // deux personnes en même temps : la seconde attend, puis relit la valeur que la première a laissée
            foreach ($this->toutes() as $a) {
                $this->em->refresh($a, LockMode::PESSIMISTIC_WRITE);
            }
            $r = $faire();
            $this->em->flush();
            $cx->commit();

            return $r;
        } catch (UniqueConstraintViolationException) {
            $cx->rollBack();
            throw new Refus('Quelqu\'un vient de faire la même chose : rechargez la page.', 409);
        } catch (\Throwable $e) {
            $cx->rollBack();
            if ($this->em->isOpen()) {
                $this->em->clear(); // ce qui a été préparé avant le refus ne doit pas rester en mémoire
                $this->droits->oublier();
            }
            throw $e;
        }
    }

    /** @return array{0: ?Annee, 1: ?Annee} année précédente et suivante */
    private function voisines(Annee $a): array
    {
        $l = $this->toutes();
        $i = (int) array_search($a, $l, true);

        return [$l[$i - 1] ?? null, $l[$i + 1] ?? null];
    }

    /** @return array<string, \DateTimeImmutable> */
    private function lundis(Annee $a): array
    {
        $r = [];
        foreach ($a->getLundis() as $l) {
            $r[$l->format('Y-m-d')] = $l;
        }

        return $r;
    }

    /** Lundi qui suit la fin de l'année. */
    private function suite(Annee $a): \DateTimeImmutable
    {
        return $a->getPremierLundi()->modify('+' . $a->getNombreSemaines() . ' weeks');
    }

    private function semainesEntre(\DateTimeImmutable $de, \DateTimeImmutable $a): int
    {
        return intdiv((int) $de->diff($a)->format('%r%a'), 7);
    }

    private function apres(string $code, \DateTimeImmutable $d, Annee $p): void
    {
        if ($d <= $p->getPremierLundi()) {
            throw new Refus(sprintf('%s doit commencer après %s, le %s.', $code, $p->getCode(), $this->long($p->getPremierLundi())), 422, ['champ' => 'lundi']);
        }
    }

    private function lundi(string $v): \DateTimeImmutable
    {
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $v);
        if (!$d || $d->format('Y-m-d') !== $v || '1' !== $d->format('N')) {
            throw new Refus('Ce n\'est pas un lundi.', 422, ['champ' => 'lundi']);
        }

        return $d;
    }

    private function long(\DateTimeImmutable $d): string
    {
        return $d->format('d/m/Y');
    }

    private function annee(string $code): Annee
    {
        return $this->em->getRepository(Annee::class)->findOneBy(['code' => $code]) ?? throw new Refus('Année introuvable : rechargez la page.', 404);
    }

    private function ouverte(string $code): Annee
    {
        $a = $this->annee($code);
        $this->exiger(!$a->isClose(), "Année $code close : lecture seule.");

        return $a;
    }

    private function exiger(bool $vrai, string $sinon, int $statut = 403): void
    {
        if (!$vrai) {
            throw new Refus($sinon, $statut);
        }
    }

    private function sansEcraser(string $objet, string $champ, string $avant, string $actuel): void
    {
        if ($avant !== $actuel) {
            $qui = $this->em->getRepository(Modification::class)->findOneBy(['objet' => $objet, 'champ' => $champ], ['id' => 'DESC'])?->getAuteur()?->getNomComplet();
            throw new Refus('Modifié entre-temps' . ($qui ? " par $qui" : '') . ' : l\'écran est à jour, vérifiez avant de recommencer.', 409, ['champ' => $champ, 'actuel' => $actuel]);
        }
    }

    /** Sans année : l'histoire des années elles-mêmes survit à leur clôture. */
    private function noter(Personne $moi, string $objet, string $nom, string $champ, ?string $avant, ?string $apres): void
    {
        $this->em->persist(new Modification($moi, $objet, $nom, $champ, $avant, $apres));
    }
}
