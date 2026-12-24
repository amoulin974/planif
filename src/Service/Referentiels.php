<?php

namespace App\Service;

use App\Entity\Affectation;
use App\Entity\Annee;
use App\Entity\CaseSeance;
use App\Entity\Composante;
use App\Entity\Departement;
use App\Entity\Formation;
use App\Entity\Modification;
use App\Entity\Module;
use App\Entity\NombreSalles;
use App\Entity\Personne;
use App\Entity\PersonneAnnee;
use App\Entity\Pole;
use App\Entity\Statut;
use App\Entity\StatutAnnee;
use App\Entity\TypeEnseignement;
use App\Entity\TypeSalle;
use App\Entity\TypeSeance;
use App\Enum\NatureSeance;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Référentiels (UC-18 ; 1.5.1, 1.5.2, 1.5.4, 1.5.5), écran repris du wireframe /wireframes/referentiels. Coefficients (1.5.3) : itération 5.
 * Pôles : qui a la modification sur la formation ; statuts, types d'enseignement et types de salle : administrateurs ;
 * nombre de salles : qui a la modification sur la composante ou le département. Utilisé, un élément se désactive ; jamais utilisé, il se supprime.
 * Objets désignés par une clé : sta-1, typ-CM, sal-3, pol-4. Chaque champ s'enregistre seul, sans rien écraser (T1).
 */
class Referentiels
{
    /** Couleurs proposées pour un pôle : celles de la charte (--pl-type-1 à 8), dans l'ordre */
    public const COULEURS = ['#dbeafe', '#dcfce7', '#ccfbf1', '#e0f2fe', '#fae8d4', '#ede9fe', '#ecfccb', '#f1f5f9'];
    public const LIBELLES = ['CM' => 'Cours', 'TD' => 'Travaux dirigés', 'TP' => 'Travaux pratiques', 'Contrôle' => 'Contrôle'];
    private const TAILLES = [Statut::class => 60, TypeSalle::class => 40, Pole::class => 60];
    private const CHAMPS = [
        Statut::class => ['nom' => 'libellé', 'obligation' => 'obligation', 'plafond' => 'plafond', 'permanent' => 'permanent', 'budget' => 'compté dans le budget', 'facture' => 'payé sur facture'],
        TypeEnseignement::class => ['durees' => 'durées standard', 'avec' => 'regroupé avec'],
        TypeSalle::class => ['nom' => 'libellé', 'hp' => 'code Hyperplanning'],
        Pole::class => ['nom' => 'libellé', 'couleur' => 'couleur', 'groupe' => 'groupe de pôles'],
    ];

    public function __construct(private readonly EntityManagerInterface $em, private readonly Droits $droits)
    {
    }

    // ---------- lire ----------

    /** @return array<string, mixed> */
    public function etat(Personne $moi, Annee $a): array
    {
        $formations = array_values(array_filter($this->em->getRepository(Formation::class)->findBy([], ['nom' => 'ASC']), fn (Formation $f) => $this->droits->surNoeud($moi, $a, $f, false)));
        $annuels = [];
        foreach ($this->em->getRepository(StatutAnnee::class)->findBy(['annee' => $a]) as $x) {
            $annuels[$x->getStatut()->getId()] = $x;
        }
        [$personnes, $modulesType, $modulesSalle, $modulesPole, $droitsPole] = $this->usages();
        $nombres = [];
        foreach ($this->em->getRepository(NombreSalles::class)->findBy(['annee' => $a]) as $x) {
            $nombres[$x->getTypeSalle()->getId()][$x->getNoeud()] = (string) $x->getNombre();
        }

        return [
            'annee' => $a->getCode(),
            'close' => $a->isClose(),
            'admin' => $moi->isAdministrateur(),
            'statuts' => array_map(static fn (Statut $s) => [
                'cle' => 'sta-' . $s->getId(), 'nom' => $s->getNom(), 'desactive' => $s->isDesactive(), 'sert' => $personnes[$s->getId()] ?? 0,
                'obligation' => self::texte(($annuels[$s->getId()] ?? null)?->getObligation()), 'plafond' => self::texte(($annuels[$s->getId()] ?? null)?->getPlafond()),
                'permanent' => $s->isPermanent() ? '1' : '0', 'budget' => $s->isBudget() ? '1' : '0', 'facture' => $s->isFacture() ? '1' : '0',
            ], $this->em->getRepository(Statut::class)->findBy([], ['rang' => 'ASC', 'nom' => 'ASC'])),
            // les quatre types de la grille, même si leur ligne n'est pas encore en base
            'types' => array_map(function (NatureSeance $n) use ($modulesType) {
                $t = $this->em->getRepository(TypeEnseignement::class)->findOneBy(['nature' => $n]) ?? self::typeParDefaut($n);

                return ['cle' => 'typ-' . $n->name, 'nom' => self::LIBELLES[$n->value], 'abrege' => $n->value, 'desactive' => $t->isDesactive(), 'sert' => $modulesType[$n->value] ?? 0,
                    'durees' => self::durees($t->getDurees()), 'avec' => $t->getRegroupeAvec() ? 'typ-' . $t->getRegroupeAvec()->getNature()->name : ''];
            }, NatureSeance::cases()),
            'salles' => array_map(static fn (TypeSalle $s) => [
                'cle' => 'sal-' . $s->getId(), 'nom' => $s->getNom(), 'hp' => $s->getCodeHyperplanning() ?? '', 'desactive' => $s->isDesactive(), 'sert' => $modulesSalle[$s->getId()] ?? 0,
                'nombres' => (object) ($nombres[$s->getId()] ?? []),
            ], $this->em->getRepository(TypeSalle::class)->findBy([], ['rang' => 'ASC', 'nom' => 'ASC'])),
            'lieux' => $this->lieux($moi, $a, $formations),
            'formations' => array_map(fn (Formation $f) => [
                'id' => $f->getId(), 'nom' => $f->getNom(), 'modif' => $this->droits->surNoeud($moi, $a, $f, true),
                'poles' => array_map(static fn (Pole $p) => [
                    'cle' => 'pol-' . $p->getId(), 'nom' => $p->getNom(), 'desactive' => $p->isDesactive(), 'groupe' => $p->getGroupe() ?? '',
                    'couleur' => false === ($i = array_search(strtolower($p->getCouleur() ?? ''), self::COULEURS, true)) ? '' : (string) ($i + 1),
                    'sert' => $modulesPole[$p->getId()] ?? 0, 'droits' => $droitsPole[$p->getId()] ?? 0,
                ], $this->em->getRepository(Pole::class)->findBy(['formation' => $f], ['nom' => 'ASC'])),
            ], $formations),
        ];
    }

    /** Composantes et départements dont on voit les nombres de salles, avec le droit de les modifier. @param list<Formation> $formations */
    private function lieux(Personne $moi, Annee $a, array $formations): array
    {
        $visibles = [];
        foreach ($formations as $f) {
            array_push($visibles, $f->getComposanteEn($a), $f->getDepartementEn($a));
        }
        $r = [];
        foreach ($this->em->getRepository(Composante::class)->findBy(['archive' => false], ['nom' => 'ASC']) as $c) {
            foreach ([$c, ...$this->em->getRepository(Departement::class)->findBy(['composante' => $c, 'archive' => false], ['nom' => 'ASC'])] as $n) {
                if (\in_array($n, $visibles, true) || $this->droits->surNoeud($moi, $a, $n, false)) {
                    $r[] = ['cle' => FicheDroits::cle($n), 'nom' => $n->getNom(), 'parent' => $n === $c ? '' : FicheDroits::cle($c), 'modif' => $this->droits->surNoeud($moi, $a, $n, true)];
                }
            }
        }

        return $r;
    }

    /** Utilisations, toutes années : personnes par statut, modules par type, par type de salle et par pôle, droits par pôle. @return list<array<int|string, int>> */
    private function usages(): array
    {
        $compter = function (string $dql): array {
            $r = [];
            foreach ($this->em->createQuery($dql)->getArrayResult() as $l) {
                $r[$l['k'] instanceof \BackedEnum ? $l['k']->value : $l['k']] = (int) $l['n'];
            }

            return $r;
        };
        // une salle sert par défaut à un type de séance, ou à une case de la grille : modules distincts
        $salles = [];
        foreach ([
            'SELECT DISTINCT IDENTITY(t.salleParDefaut) AS s, IDENTITY(t.module) AS m FROM ' . TypeSeance::class . ' t',
            'SELECT DISTINCT IDENTITY(c.salle) AS s, IDENTITY(t.module) AS m FROM ' . CaseSeance::class . ' c JOIN c.typeSeance t WHERE c.salle IS NOT NULL',
        ] as $dql) {
            foreach ($this->em->createQuery($dql)->getArrayResult() as $l) {
                $salles[$l['s']][$l['m']] = true;
            }
        }

        return [
            $compter('SELECT IDENTITY(x.statut) AS k, COUNT(DISTINCT x.personne) AS n FROM ' . PersonneAnnee::class . ' x WHERE x.statut IS NOT NULL GROUP BY x.statut'),
            $compter('SELECT t.nature AS k, COUNT(DISTINCT t.module) AS n FROM ' . TypeSeance::class . ' t GROUP BY t.nature'),
            array_map('count', $salles),
            $compter('SELECT IDENTITY(m.pole) AS k, COUNT(m.id) AS n FROM ' . Module::class . ' m WHERE m.pole IS NOT NULL GROUP BY m.pole'),
            $compter('SELECT IDENTITY(x.pole) AS k, COUNT(x.id) AS n FROM ' . Affectation::class . ' x WHERE x.pole IS NOT NULL GROUP BY x.pole'),
        ];
    }

    // ---------- enregistrer ----------

    public function modifier(Personne $moi, Annee $a, string $cle, string $champ, string $avant, string $valeur): void
    {
        $x = $this->objet($cle);
        [$avant, $valeur] = [trim($avant), trim($valeur)];
        if ($x instanceof TypeSalle && preg_match('/^nombre-((?:cmp|dep)-\d+)$/', $champ, $m)) {
            $this->nombreDeSalles($moi, $a, $x, $m[1], $avant, $valeur);

            return;
        }
        $this->exigerDroit($moi, $a, $x);
        $classe = $this->classe($x);
        $this->exiger(isset(self::CHAMPS[$classe][$champ]), 'Champ inconnu.', 400);
        $annuel = $x instanceof Statut && \in_array($champ, ['obligation', 'plafond'], true) ? $this->em->getRepository(StatutAnnee::class)->findOneBy(['statut' => $x, 'annee' => $a]) : null;
        if (\in_array($champ, ['obligation', 'plafond'], true)) {
            [$avant, $valeur] = [self::nombre($avant), self::nombre($valeur)];
        } elseif ('durees' === $champ) {
            [$avant, $valeur] = [self::durees(self::lireDurees($avant)), self::durees(self::lireDurees($valeur))];
        }
        $actuel = $this->valeur($x, $annuel, $champ);
        if ($actuel === $valeur) {
            return;
        }
        if ($avant !== $actuel) {
            $qui = $this->em->getRepository(Modification::class)->findOneBy(['objet' => $cle, 'champ' => self::CHAMPS[$classe][$champ]], ['id' => 'DESC'])?->getAuteur()?->getNomComplet();
            throw new Refus('Modifié entre-temps' . ($qui ? " par $qui" : '') . '.', 409, ['actuel' => $actuel, 'actuelNom' => $this->lisible($x, $champ, $actuel)]);
        }
        $nom = $this->nomDe($x);
        match ($champ) {
            'nom' => $x->setNom($this->nomLibre($x, $valeur)),
            'obligation', 'plafond' => $this->poserAnnuel($x, $a, $annuel, $champ, $valeur),
            'permanent' => $x->setPermanent('1' === $valeur),
            'budget' => $x->setBudget('1' === $valeur),
            'facture' => $x->setFacture('1' === $valeur),
            'durees' => $x->setDurees(self::lireDurees($valeur)),
            'avec' => $x->setRegroupeAvec($this->regroupement($x, $valeur)),
            'hp' => $x->setCodeHyperplanning($this->court($valeur, 30, 'Le code Hyperplanning') ?: null),
            'couleur' => $x->setCouleur('' === $valeur ? null : (self::COULEURS[(int) $valeur - 1] ?? throw new Refus('Couleur inconnue.'))),
            'groupe' => $x->setGroupe($this->court($valeur, 60, 'Le groupe de pôles') ?: null),
        };
        if ($x instanceof TypeSalle && 'nom' === $champ && $x->getNomCourt() === mb_substr($nom, 0, 10)) {
            $x->setNomCourt(mb_substr($valeur, 0, 10));
        }
        $this->noter($moi, $cle, $nom, self::CHAMPS[$classe][$champ], $this->lisible($x, $champ, $actuel), $this->lisible($x, $champ, $valeur), \in_array($champ, ['obligation', 'plafond'], true) ? $a : null);
        $this->ecrire();
    }

    private function valeur(object $x, ?StatutAnnee $annuel, string $champ): string
    {
        return match ($champ) {
            'nom' => $x->getNom(),
            'obligation' => self::texte($annuel?->getObligation()),
            'plafond' => self::texte($annuel?->getPlafond()),
            'permanent' => $x->isPermanent() ? '1' : '0',
            'budget' => $x->isBudget() ? '1' : '0',
            'facture' => $x->isFacture() ? '1' : '0',
            'durees' => self::durees($x->getDurees()),
            'avec' => $x->getRegroupeAvec() ? 'typ-' . $x->getRegroupeAvec()->getNature()->name : '',
            'hp' => $x->getCodeHyperplanning() ?? '',
            'couleur' => false === ($i = array_search(strtolower($x->getCouleur() ?? ''), self::COULEURS, true)) ? '' : (string) ($i + 1),
            'groupe' => $x->getGroupe() ?? '',
        };
    }

    private function lisible(object $x, string $champ, string $v): string
    {
        return match (true) {
            \in_array($champ, ['permanent', 'budget', 'facture'], true) => '1' === $v ? 'oui' : 'non',
            'avec' === $champ && '' !== $v => $this->nomDe($this->objet($v)),
            'couleur' === $champ && '' !== $v => "couleur $v",
            default => str_replace([';', '.'], [' ; ', \in_array($champ, ['obligation', 'plafond', 'durees'], true) ? ',' : '.'], $v),
        };
    }

    private function poserAnnuel(Statut $s, Annee $a, ?StatutAnnee $x, string $champ, string $v): void
    {
        if ('obligation' === $champ) {
            $this->exiger('' !== $v, 'L\'obligation est obligatoire ; mettez 0 s\'il n\'y en a pas.', 422);
            $this->exiger(null === $x?->getPlafond() || (float) $v <= $x->getPlafond(), 'L\'obligation ne peut pas dépasser le plafond (' . self::virgule($x?->getPlafond()) . ' h).', 422);
            if (!$x) {
                $this->em->persist($x = new StatutAnnee($s, $a, $v));
            }
            $x->setObligation((float) $v);

            return;
        }
        $this->exiger(null !== $x, 'Saisissez d\'abord l\'obligation de l\'année.', 422);
        $this->exiger('' === $v || (float) $v >= $x->getObligation(), 'Le plafond ne peut pas être inférieur à l\'obligation (' . self::virgule($x->getObligation()) . ' h).', 422);
        $x->setPlafond('' === $v ? null : (float) $v);
    }

    /** Regroupement pour l'affichage des services : ni avec lui-même, ni en rond. */
    private function regroupement(TypeEnseignement $t, string $cle): ?TypeEnseignement
    {
        if ('' === $cle) {
            return null;
        }
        $vers = $this->objet($cle);
        $this->exiger($vers instanceof TypeEnseignement, 'Type inconnu.', 400);
        for ($y = $vers, $n = 0; $y && $n < 10; $y = $y->getRegroupeAvec(), ++$n) {
            $this->exiger($y !== $t, $vers === $t ? 'Un type ne se regroupe pas avec lui-même.' : $this->nomDe($vers) . ' est déjà regroupé avec ' . $this->nomDe($t) . '.', 422);
        }
        $this->exiger(!$vers->isDesactive(), $this->nomDe($vers) . ' est désactivé.', 422);

        return $vers;
    }

    /** nombre_salles_type (1.5.5) : pour l'année, à la composante ou au département ; vide, le département suit sa composante (R2). */
    private function nombreDeSalles(Personne $moi, Annee $a, TypeSalle $s, string $noeud, string $avant, string $v): void
    {
        [$genre, $id] = explode('-', $noeud);
        $n = $this->em->find('cmp' === $genre ? Composante::class : Departement::class, (int) $id) ?? throw new Refus('Élément introuvable : rechargez la page.', 404);
        $this->exiger($this->droits->surNoeud($moi, $a, $n, true), 'Le nombre de salles se saisit par qui a la modification sur ' . FicheDroits::nom($n) . '.');
        $this->anneeOuverte($a);
        $this->exiger((bool) preg_match('/^\d{0,4}$/', $v), "« $v » refusé : il faut un nombre entier.", 422);
        $v = '' === $v ? '' : (string) (int) $v;
        $x = $this->em->getRepository(NombreSalles::class)->findOneBy(['typeSalle' => $s, 'annee' => $a, 'noeud' => $noeud]);
        $actuel = $x ? (string) $x->getNombre() : '';
        if ($actuel === $v) {
            return;
        }
        $champ = 'nombre de salles, ' . mb_substr($n->getNom(), 0, 40);
        if ($avant !== $actuel) {
            $qui = $this->em->getRepository(Modification::class)->findOneBy(['objet' => 'sal-' . $s->getId(), 'champ' => $champ], ['id' => 'DESC'])?->getAuteur()?->getNomComplet();
            throw new Refus('Modifié entre-temps' . ($qui ? " par $qui" : '') . '.', 409, ['actuel' => $actuel, 'actuelNom' => $actuel]);
        }
        if ('' === $v) {
            $this->em->remove($x);
        } elseif ($x) {
            $x->setNombre((int) $v);
        } else {
            $this->em->persist(new NombreSalles($s, $a, $noeud, (int) $v));
        }
        $this->noter($moi, 'sal-' . $s->getId(), $s->getNom(), $champ, $actuel, $v, $a);
        $this->ecrire();
    }

    /** Rien n'est créé avant que le nom soit saisi. Rend la clé de l'élément créé. */
    public function creer(Personne $moi, Annee $a, string $genre, string $nom, string $formation = ''): string
    {
        $nom = trim($nom);
        if ('pole' === $genre) {
            $f = (ctype_digit($formation) ? $this->em->find(Formation::class, (int) $formation) : null) ?? throw new Refus('Formation introuvable : rechargez la page.', 404);
            $x = new Pole($f, $nom);
        } else {
            $x = match ($genre) {
                'statut' => (new Statut($nom))->setPermanent(false)->setRang($this->em->getRepository(Statut::class)->count([])),
                'salle' => new TypeSalle($nom, mb_substr($nom, 0, 10), null, $this->em->getRepository(TypeSalle::class)->count([])),
                default => throw new Refus('Les types d\'enseignement sont ceux de la grille : on n\'en ajoute pas.', 400),
            };
        }
        $this->exigerDroit($moi, $a, $x);
        $this->nomLibre($x, $nom);
        $this->em->wrapInTransaction(function () use ($x, $a, $moi, $nom) {
            $this->em->persist($x);
            if ($x instanceof Statut) {
                $this->em->persist(new StatutAnnee($x, $a, '0'));
            }
            $this->ecrire();
            $this->noter($moi, $this->cle($x), $nom, 'création', null, $nom);
            $this->ecrire();
        });

        return $this->cle($x);
    }

    /** Désactivé : n'est plus proposé ; ce qui l'utilise le garde. */
    public function desactiver(Personne $moi, Annee $a, string $cle, bool $oui): void
    {
        $x = $this->objet($cle);
        $this->exigerDroit($moi, $a, $x);
        if ($x->isDesactive() === $oui) {
            return;
        }
        $this->exiger(!$oui || $x instanceof TypeEnseignement || $this->utilisations($x) > 0, $this->nomDe($x) . ' n\'a jamais servi : supprimez-le.', 422);
        $x->setDesactive($oui);
        $this->noter($moi, $cle, $this->nomDe($x), 'désactivé', $oui ? 'non' : 'oui', $oui ? 'oui' : 'non');
        $this->ecrire();
    }

    public function supprimer(Personne $moi, Annee $a, string $cle): void
    {
        $x = $this->objet($cle);
        $this->exigerDroit($moi, $a, $x);
        $this->exiger(!$x instanceof TypeEnseignement, 'Un type d\'enseignement ne se supprime pas : désactivez-le.', 422);
        $this->exiger(0 === $this->utilisations($x), $this->nomDe($x) . ' est utilisé : il se désactive, il ne se supprime pas.', 422);
        foreach ($x instanceof Statut ? $this->em->getRepository(StatutAnnee::class)->findBy(['statut' => $x]) : ($x instanceof TypeSalle ? $this->em->getRepository(NombreSalles::class)->findBy(['typeSalle' => $x]) : []) as $y) {
            $this->em->remove($y);
        }
        $this->noter($moi, $cle, $this->nomDe($x), 'suppression', $this->nomDe($x), null);
        $this->em->remove($x);
        $this->ecrire();
    }

    // ---------- vérifications ----------

    /** Utilisations toutes années : un seul suffit pour interdire la suppression ; un droit donné sur un pôle compte. */
    private function utilisations(object $x): int
    {
        [$personnes, , $salles, $modules, $droits] = $this->usages();

        return match (true) {
            $x instanceof Statut => $personnes[$x->getId()] ?? 0,
            $x instanceof TypeSalle => $salles[$x->getId()] ?? 0,
            $x instanceof Pole => ($modules[$x->getId()] ?? 0) + ($droits[$x->getId()] ?? 0),
        };
    }

    private function exigerDroit(Personne $moi, Annee $a, Statut|TypeEnseignement|TypeSalle|Pole $x): void
    {
        if ($x instanceof Pole) {
            $this->exiger($this->droits->surNoeud($moi, $a, $x->getFormation(), true), 'Il faut la modification en planification sur ' . $x->getFormation()->getNom() . '.');
        } else {
            $this->exiger($moi->isAdministrateur(), 'Réservé aux administrateurs.');
        }
        $this->anneeOuverte($a);
    }

    private function anneeOuverte(Annee $a): void
    {
        $this->exiger(!$a->isClose(), 'Année close : lecture seule.');
    }

    private function exiger(bool $vrai, string $sinon, int $statut = 403): void
    {
        if (!$vrai) {
            throw new Refus($sinon, $statut);
        }
    }

    private function objet(string $cle): Statut|TypeEnseignement|TypeSalle|Pole
    {
        [$genre, $id] = explode('-', $cle, 2) + ['', ''];
        if ('typ' === $genre) {
            foreach (NatureSeance::cases() as $n) {
                if ($n->name === $id) {
                    $t = $this->em->getRepository(TypeEnseignement::class)->findOneBy(['nature' => $n]);
                    if (!$t) {
                        $this->em->persist($t = self::typeParDefaut($n));
                    }

                    return $t;
                }
            }
        }
        $classe = ['sta' => Statut::class, 'sal' => TypeSalle::class, 'pol' => Pole::class][$genre] ?? null;

        return ($classe && ctype_digit($id) ? $this->em->find($classe, (int) $id) : null) ?? throw new Refus('Élément introuvable : rechargez la page.', 404);
    }

    private function cle(object $x): string
    {
        return match (true) {
            $x instanceof Statut => 'sta-' . $x->getId(),
            $x instanceof TypeSalle => 'sal-' . $x->getId(),
            $x instanceof Pole => 'pol-' . $x->getId(),
        };
    }

    /** Classe de l'entité, même derrière un mandataire Doctrine. */
    private function classe(object $x): string
    {
        foreach (array_keys(self::CHAMPS) as $c) {
            if ($x instanceof $c) {
                return $c;
            }
        }
        throw new \LogicException('Référentiel inconnu.');
    }

    private function nomDe(object $x): string
    {
        return $x instanceof TypeEnseignement ? self::LIBELLES[$x->getNature()->value] : $x->getNom();
    }

    private function nomLibre(Statut|TypeSalle|Pole $x, string $nom): string
    {
        $classe = $this->classe($x);
        $this->exiger('' !== $nom, 'Le libellé est obligatoire.', 422);
        $this->court($nom, self::TAILLES[$classe], 'Le libellé');
        foreach ($this->em->getRepository($classe)->findBy($x instanceof Pole ? ['formation' => $x->getFormation()] : []) as $y) {
            $this->exiger($y === $x || self::plat($y->getNom()) !== self::plat($nom), "« $nom » existe déjà" . ($y->isDesactive() ? ', désactivé.' : '.'), 422);
        }

        return $nom;
    }

    private function court(string $v, int $max, string $lib): string
    {
        $this->exiger(mb_strlen($v) <= $max, "$lib ne peut pas dépasser $max caractères.", 422);

        return $v;
    }

    /** Type sans ligne en base : une durée de 1 h 30, à ajuster. */
    private static function typeParDefaut(NatureSeance $n): TypeEnseignement
    {
        return (new TypeEnseignement($n))->setDurees([1.5]);
    }

    /** @return list<float> dans l'ordre : la première est proposée d'office */
    private static function lireDurees(string $v): array
    {
        $r = [];
        foreach (array_filter(explode(';', $v), static fn (string $x) => '' !== trim($x)) as $x) {
            $n = (float) self::nombre(trim($x));
            if ($n < 0.5 || $n > 8) {
                throw new Refus('Une séance dure de 0,5 à 8 heures.');
            }
            if (\in_array($n, $r, true)) {
                throw new Refus(self::virgule($n) . ' h est déjà proposé.');
            }
            $r[] = $n;
        }

        return $r ?: throw new Refus('Il faut au moins une durée.');
    }

    private static function durees(array $l): string
    {
        return implode(';', array_map(static fn ($x) => (string) (float) $x, $l));
    }

    private static function nombre(string $v): string
    {
        if ('' === $v) {
            return '';
        }
        if (!preg_match('/^\d{1,4}([.,]\d{1,2})?$/', $v)) {
            throw new Refus("« $v » refusé : il faut un nombre.");
        }

        return (string) (float) str_replace(',', '.', $v);
    }

    private static function texte(?float $v): string
    {
        return null === $v ? '' : (string) $v;
    }

    private static function virgule(?float $v): string
    {
        return str_replace('.', ',', (string) $v);
    }

    private function noter(Personne $moi, string $cle, string $nom, string $champ, ?string $avant, ?string $apres, ?Annee $a = null): void
    {
        $this->em->persist(new Modification($moi, $cle, $nom, $champ, $avant, $apres, $a));
    }

    private function ecrire(): void
    {
        try {
            $this->em->flush();
        } catch (UniqueConstraintViolationException) {
            throw new Refus('Quelqu\'un vient d\'enregistrer la même chose : rechargez la page.', 409);
        } catch (ForeignKeyConstraintViolationException) {
            throw new Refus('Cet élément vient d\'être utilisé : rechargez la page.', 409);
        }
    }

    private static function plat(string $t): string
    {
        return trim((string) transliterator_transliterate('Any-Latin; Latin-ASCII; Lower()', $t));
    }
}
