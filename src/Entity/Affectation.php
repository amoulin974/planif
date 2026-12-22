<?php

namespace App\Entity;

use App\Enum\DomaineDroit;
use Doctrine\ORM\Mapping as ORM;

/**
 * Droit donné à une personne (0.3.1, 0.3.2) : un domaine, lecture ou modification, sur un seul nœud
 * de l'arborescence, pour une année. Modèle tranché le 21/12/2026 : une seule table, une colonne par niveau
 * (composante, département, formation, pôle, module) et une seule renseignée ; le droit vaut pour tout
 * ce que le nœud contient (service Droits). Retirer un droit clôt l'affectation : elle reste dans l'historique.
 */
#[ORM\Entity]
#[ORM\Index(columns: ['personne_id', 'annee_id', 'domaine'])]
class Affectation
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne, ORM\JoinColumn(onDelete: 'CASCADE')]
    private ?Composante $composante = null;

    #[ORM\ManyToOne, ORM\JoinColumn(onDelete: 'CASCADE')]
    private ?Departement $departement = null;

    #[ORM\ManyToOne, ORM\JoinColumn(onDelete: 'CASCADE')]
    private ?Formation $formation = null;

    #[ORM\ManyToOne, ORM\JoinColumn(onDelete: 'CASCADE')]
    private ?Pole $pole = null;

    #[ORM\ManyToOne, ORM\JoinColumn(onDelete: 'CASCADE')]
    private ?Module $module = null;

    #[ORM\Column(type: 'date_immutable')]
    private \DateTimeImmutable $debut;

    #[ORM\Column(type: 'date_immutable', nullable: true)]
    private ?\DateTimeImmutable $fin = null;

    /** Qui a retiré le droit (historique, UC-1) */
    #[ORM\ManyToOne, ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?Personne $retireePar = null;

    public function __construct(
        #[ORM\ManyToOne, ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Personne $personne,
        #[ORM\ManyToOne, ORM\JoinColumn(nullable: false)]
        private Annee $annee,
        #[ORM\Column(length: 20, enumType: DomaineDroit::class)]
        private DomaineDroit $domaine,
        Composante|Departement|Formation|Pole|Module $noeud,
        #[ORM\Column]
        private bool $modification,
        #[ORM\ManyToOne, ORM\JoinColumn(nullable: false)]
        private Personne $attribueePar,
        ?\DateTimeImmutable $debut = null,
    ) {
        if ($attribueePar === $personne) {
            throw new \DomainException('Pas d\'auto-attribution : on ne se donne pas de droits à soi-même.');
        }
        if (DomaineDroit::Financier === $domaine && ($noeud instanceof Pole || $noeud instanceof Module)) {
            throw new \DomainException('Un droit financier porte au minimum sur une formation.');
        }
        match (true) {
            $noeud instanceof Composante => $this->composante = $noeud,
            $noeud instanceof Departement => $this->departement = $noeud,
            $noeud instanceof Formation => $this->formation = $noeud,
            $noeud instanceof Pole => $this->pole = $noeud,
            $noeud instanceof Module => $this->module = $noeud,
        };
        $this->debut = $debut ?? new \DateTimeImmutable('today');
    }

    public function getId(): ?int { return $this->id; }
    public function getPersonne(): Personne { return $this->personne; }
    public function getAnnee(): Annee { return $this->annee; }
    public function getDomaine(): DomaineDroit { return $this->domaine; }
    public function isModification(): bool { return $this->modification; }
    public function getAttribueePar(): Personne { return $this->attribueePar; }
    public function getDebut(): \DateTimeImmutable { return $this->debut; }
    public function getFin(): ?\DateTimeImmutable { return $this->fin; }
    public function getRetireePar(): ?Personne { return $this->retireePar; }

    public function getNoeud(): Composante|Departement|Formation|Pole|Module
    {
        return $this->composante ?? $this->departement ?? $this->formation ?? $this->pole ?? $this->module;
    }

    /** Active le jour donné : commencée, pas encore close (la date de fin est le premier jour sans le droit). */
    public function estActive(\DateTimeImmutable $jour): bool
    {
        return $this->debut <= $jour && (null === $this->fin || $this->fin > $jour);
    }

    public function clore(\DateTimeImmutable $jour, ?Personne $par = null): static
    {
        $this->fin = $jour;
        $this->retireePar = $par;

        return $this;
    }
}
