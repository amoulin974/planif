<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * Personne disponible dans une formation pour une année (1.4.2) ; ne donne aucun droit.
 */
#[ORM\Entity]
#[ORM\UniqueConstraint(columns: ['personne_id', 'formation_id', 'annee_id'])]
class Intervention
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    public function __construct(
        #[ORM\ManyToOne, ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Personne $personne,
        #[ORM\ManyToOne, ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Formation $formation,
        #[ORM\ManyToOne, ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Annee $annee,
    ) {
    }

    public function getId(): ?int { return $this->id; }
    public function getPersonne(): Personne { return $this->personne; }
    public function setPersonne(Personne $v): static { $this->personne = $v; return $this; }
    public function getFormation(): Formation { return $this->formation; }
    public function setFormation(Formation $v): static { $this->formation = $v; return $this; }
    public function getAnnee(): Annee { return $this->annee; }
    public function setAnnee(Annee $v): static { $this->annee = $v; return $this; }
}
