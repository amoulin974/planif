<?php

namespace App\Service;

use App\Entity\Affectation;
use App\Entity\Annee;
use App\Entity\Composante;
use App\Entity\Departement;
use App\Entity\Formation;
use App\Entity\Module;
use App\Entity\Personne;
use App\Entity\Pole;
use App\Enum\DomaineDroit;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Service unique de vérification des droits (0.1.1, 0.3.1 ; NF1) : recalculés par le serveur à chaque requête,
 * à partir des droits donnés (affectations) et des modules où la personne enseigne.
 * Les droits descendent l'arborescence : composante › département › formation › pôle › module ;
 * un module commun relève de sa formation porteuse. Pas de cache des droits effectifs (décidé le 21/12/2026).
 * Une année close est en lecture seule pour tout le monde (T2) : la modification y est toujours refusée.
 * L'administrateur (0.3.6) garde tous les droits, pour l'installation et le dépannage.
 */
class Droits
{
    /** @var array<string, list<Affectation>> affectations actives, par personne, année et domaine, le temps d'une requête */
    private array $memo = [];

    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    /** Après un enregistrement de droits, dans la même requête */
    public function oublier(): void
    {
        $this->memo = [];
    }

    /** @return list<Affectation> */
    public function affectations(Personne $p, Annee $a, DomaineDroit $d = DomaineDroit::Planification): array
    {
        $cle = $p->getId() . '|' . $a->getId() . '|' . $d->value;
        if (!isset($this->memo[$cle])) {
            $jour = new \DateTimeImmutable('today');
            $this->memo[$cle] = array_values(array_filter(
                $this->em->getRepository(Affectation::class)->findBy(['personne' => $p, 'annee' => $a, 'domaine' => $d]),
                static fn (Affectation $x) => $x->estActive($jour),
            ));
        }

        return $this->memo[$cle];
    }

    /** Nœuds qui contiennent le module, du plus haut au module lui-même. */
    public static function noeuds(Module $m): array
    {
        $f = $m->getFormationPorteuse();

        return array_values(array_filter([$f->getComposanteEn($m->getAnnee()), $f->getDepartementEn($m->getAnnee()), $f, $m->getPole(), $m]));
    }

    /** Modification de la planification du module par un droit donné (sans compter les modules où l'on enseigne). */
    public function modificationDonnee(Personne $p, Module $m): bool
    {
        return !$m->getAnnee()->isClose() && ($p->isAdministrateur() || $this->couvert($p, $m, true));
    }

    /** Droit donné sur une composante, un département ou une formation, ou au-dessus (1.1.1 à 1.1.6). */
    public function surNoeud(Personne $p, Annee $a, Composante|Departement|Formation $n, bool $modification): bool
    {
        if ($modification && $a->isClose()) {
            return false;
        }
        if ($p->isAdministrateur()) {
            return true;
        }
        $noeuds = match (true) {
            $n instanceof Formation => array_filter([$n->getComposanteEn($a), $n->getDepartementEn($a), $n]),
            $n instanceof Departement => [$n->getComposante(), $n],
            $n instanceof Composante => [$n],
        };
        foreach ($this->affectations($p, $a) as $x) {
            if ((!$modification || $x->isModification()) && \in_array($x->getNoeud(), $noeuds, true)) {
                return true;
            }
        }

        return false;
    }

    /** Voir le module : un droit donné, en lecture ou en modification, ou y enseigner. */
    public function peutLire(Personne $p, Module $m): bool
    {
        return $p->isAdministrateur() || $m->estEnseignant($p) || $this->couvert($p, $m, false);
    }

    /** Modification sur un pôle de la formation, ou au-dessus ; $pole vide : au-dessus seulement. */
    public function surPole(Personne $p, Annee $a, Formation $f, ?Pole $pole): bool
    {
        if ($this->surNoeud($p, $a, $f, true)) {
            return true;
        }
        foreach ($pole && !$a->isClose() ? $this->affectations($p, $a) : [] as $x) {
            if ($x->isModification() && $x->getNoeud() === $pole) {
                return true;
            }
        }

        return false;
    }

    /** A-t-elle accès à la planif pour l'année (0.1.2) : un droit, un module où elle enseigne, ou administrateur. */
    public function aUnAcces(Personne $p, Annee $a): bool
    {
        if ($p->isAdministrateur() || $this->affectations($p, $a) || $this->affectations($p, $a, DomaineDroit::Financier)) {
            return true;
        }

        return (bool) $this->em->createQuery('SELECT COUNT(e) FROM App\Entity\EnseignantModule e JOIN e.module m WHERE e.personne = :p AND m.annee = :a')
            ->setParameters(['p' => $p, 'a' => $a])->getSingleScalarResult();
    }

    /** A la modification en planification sur au moins une formation, ou au-dessus : son accueil est le tableau de bord (0.2.7). */
    public function modifieUneFormation(Personne $p, Annee $a): bool
    {
        if ($p->isAdministrateur()) {
            return true;
        }
        foreach ($this->affectations($p, $a) as $x) {
            $n = $x->getNoeud();
            if ($x->isModification() && ($n instanceof Composante || $n instanceof Departement || $n instanceof Formation)) {
                return true;
            }
        }

        return false;
    }

    /** Années où la personne a accès à la planif, de la plus récente à la plus ancienne : celles qu'elle peut choisir (11.1.3). @return list<Annee> */
    public function anneesAccessibles(Personne $p): array
    {
        return array_values(array_filter($this->em->getRepository(Annee::class)->findBy([], ['code' => 'DESC']), fn (Annee $a) => $this->aUnAcces($p, $a)));
    }

    private function couvert(Personne $p, Module $m, bool $modification): bool
    {
        $noeuds = self::noeuds($m);
        foreach ($this->affectations($p, $m->getAnnee()) as $x) {
            if ((!$modification || $x->isModification()) && \in_array($x->getNoeud(), $noeuds, true)) {
                return true;
            }
        }

        return false;
    }
}
