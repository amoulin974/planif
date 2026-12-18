<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/** Découpage choisi pour un type de séance, dans une promotion du module (decoupage_type_module, 3.4.6). */
#[ORM\Entity]
#[ORM\UniqueConstraint(columns: ['type_seance_id', 'promotion_id'])]
class TypeSeanceDecoupage
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    public function __construct(
        #[ORM\ManyToOne(inversedBy: 'decoupages'), ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private TypeSeance $typeSeance,
        #[ORM\ManyToOne, ORM\JoinColumn(nullable: false)]
        private Promotion $promotion,
        #[ORM\ManyToOne, ORM\JoinColumn(nullable: false)]
        private Decoupage $decoupage,
    ) {
    }

    public function getTypeSeance(): TypeSeance { return $this->typeSeance; }
    public function getPromotion(): Promotion { return $this->promotion; }
    public function getDecoupage(): Decoupage { return $this->decoupage; }
    public function setDecoupage(Decoupage $d): static { $this->decoupage = $d; return $this; }
}
