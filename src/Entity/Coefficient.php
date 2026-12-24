<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * Coefficient d'un élément dans une UE de son étape (coefficient_module_ue) ; pas de ligne : il ne compte pas dans cette UE.
 */
#[ORM\Entity]
#[ORM\UniqueConstraint(columns: ['ue_id', 'element_id'])]
class Coefficient
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    public function __construct(
        #[ORM\ManyToOne(inversedBy: 'coefficients'), ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Ue $ue,
        #[ORM\ManyToOne(inversedBy: 'coefficients'), ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private ElementEtape $element,
        #[ORM\Column(type: 'decimal', precision: 6, scale: 2)]
        private string $valeur,
    ) {
    }

    public function getId(): ?int { return $this->id; }
    public function getUe(): Ue { return $this->ue; }
    public function setUe(Ue $v): static { $this->ue = $v; return $this; }
    public function getElement(): ElementEtape { return $this->element; }
    public function setElement(ElementEtape $v): static { $this->element = $v; return $this; }
    public function getValeur(): float { return (float) $this->valeur; }
    public function setValeur(float $v): static { $this->valeur = (string) $v; return $this; }
}
