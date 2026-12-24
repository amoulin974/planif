<?php

namespace App\Entity;

use App\Enum\GenreRattachement;
use Doctrine\ORM\Mapping as ORM;

/**
 * Statut, décharge et rattachement d'une personne pour une année (1.4.4, 1.4.5).
 */
#[ORM\Entity]
#[ORM\UniqueConstraint(columns: ['personne_id', 'annee_id'])]
class PersonneAnnee
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne, ORM\JoinColumn(onDelete: 'RESTRICT')]
    private ?Statut $statut = null;

    /** 0 : pas de décharge ; vide : pas encore saisi */
    #[ORM\Column(type: 'decimal', precision: 6, scale: 2, nullable: true)]
    private ?string $decharge = null;

    #[ORM\Column(length: 120, nullable: true)]
    private ?string $motifDecharge = null;

    /** vide : pas encore saisi */
    #[ORM\Column(length: 20, enumType: GenreRattachement::class, nullable: true)]
    private ?GenreRattachement $rattachement = null;

    /** si le rattachement est géré dans l'outil */
    #[ORM\ManyToOne, ORM\JoinColumn(onDelete: 'RESTRICT')]
    private ?Composante $composante = null;

    #[ORM\ManyToOne, ORM\JoinColumn(onDelete: 'RESTRICT')]
    private ?Departement $departement = null;

    public function __construct(
        #[ORM\ManyToOne, ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Personne $personne,
        #[ORM\ManyToOne, ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Annee $annee,
    ) {
    }

    public function getId(): ?int { return $this->id; }
    public function getPersonne(): Personne { return $this->personne; }
    public function setPersonne(Personne $v): static { $this->personne = $v; return $this; }
    public function getAnnee(): Annee { return $this->annee; }
    public function setAnnee(Annee $v): static { $this->annee = $v; return $this; }
    public function getStatut(): ?Statut { return $this->statut; }
    public function setStatut(?Statut $v): static { $this->statut = $v; return $this; }
    public function getDecharge(): ?float { return null === $this->decharge ? null : (float) $this->decharge; }
    public function setDecharge(?float $v): static { $this->decharge = null === $v ? null : (string) $v; return $this; }
    public function getMotifDecharge(): ?string { return $this->motifDecharge; }
    public function setMotifDecharge(?string $v): static { $this->motifDecharge = $v; return $this; }
    public function getRattachement(): ?GenreRattachement { return $this->rattachement; }
    public function setRattachement(?GenreRattachement $v): static { $this->rattachement = $v; return $this; }
    public function getComposante(): ?Composante { return $this->composante; }
    public function setComposante(?Composante $v): static { $this->composante = $v; return $this; }
    public function getDepartement(): ?Departement { return $this->departement; }
    public function setDepartement(?Departement $v): static { $this->departement = $v; return $this; }
}
