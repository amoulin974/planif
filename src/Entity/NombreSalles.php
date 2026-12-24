<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * nombre_salles_type (1.5.5) : nombre de salles d'un type pour une année, saisi par la composante ou un département, en cascade (R2).
 */
#[ORM\Entity]
#[ORM\UniqueConstraint(columns: ['type_salle_id', 'annee_id', 'noeud'])]
class NombreSalles
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    public function __construct(
        #[ORM\ManyToOne, ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private TypeSalle $typeSalle,
        #[ORM\ManyToOne, ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Annee $annee,
        /** cmp-1 ou dep-2 */
        #[ORM\Column(length: 40)]
        private string $noeud,
        #[ORM\Column]
        private int $nombre,
    ) {
    }

    public function getId(): ?int { return $this->id; }
    public function getTypeSalle(): TypeSalle { return $this->typeSalle; }
    public function setTypeSalle(TypeSalle $v): static { $this->typeSalle = $v; return $this; }
    public function getAnnee(): Annee { return $this->annee; }
    public function setAnnee(Annee $v): static { $this->annee = $v; return $this; }
    public function getNoeud(): string { return $this->noeud; }
    public function setNoeud(string $v): static { $this->noeud = $v; return $this; }
    public function getNombre(): int { return $this->nombre; }
    public function setNombre(int $v): static { $this->nombre = $v; return $this; }
}
