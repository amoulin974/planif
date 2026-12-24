<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * maquette_semestre (1.2.1) : la maquette qui s'applique à un semestre d'une formation pour une année. Choisie, jamais déduite (23/12/2026).
 */
#[ORM\Entity]
#[ORM\UniqueConstraint(columns: ['formation_id', 'annee_id', 'semestre'])]
class ChoixMaquette
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    public function __construct(
        #[ORM\ManyToOne, ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Formation $formation,
        #[ORM\ManyToOne, ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Annee $annee,
        #[ORM\Column]
        private int $semestre,
        #[ORM\ManyToOne, ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Maquette $maquette,
    ) {
    }

    public function getId(): ?int { return $this->id; }
    public function getFormation(): Formation { return $this->formation; }
    public function setFormation(Formation $v): static { $this->formation = $v; return $this; }
    public function getAnnee(): Annee { return $this->annee; }
    public function setAnnee(Annee $v): static { $this->annee = $v; return $this; }
    public function getSemestre(): int { return $this->semestre; }
    public function setSemestre(int $v): static { $this->semestre = $v; return $this; }
    public function getMaquette(): Maquette { return $this->maquette; }
    public function setMaquette(Maquette $v): static { $this->maquette = $v; return $this; }
}
