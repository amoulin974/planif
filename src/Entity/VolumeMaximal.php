<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * volume_maximal_semaine (1.2.5) saisi à un niveau, pour une année ; un niveau sans ligne hérite du dessus (R2).
 * Promotion::volumeMaximal garde la valeur qui en résulte pour chaque promotion.
 */
#[ORM\Entity]
#[ORM\UniqueConstraint(columns: ['annee_id', 'noeud'])]
class VolumeMaximal
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    public function __construct(
        #[ORM\ManyToOne, ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Annee $annee,
        /** cmp-1, dep-2, for-3 ou pro-4 */
        #[ORM\Column(length: 40)]
        private string $noeud,
        #[ORM\Column(type: 'decimal', precision: 5, scale: 1)]
        private string $valeur,
    ) {
    }

    public function getId(): ?int { return $this->id; }
    public function getAnnee(): Annee { return $this->annee; }
    public function setAnnee(Annee $v): static { $this->annee = $v; return $this; }
    public function getNoeud(): string { return $this->noeud; }
    public function setNoeud(string $v): static { $this->noeud = $v; return $this; }
    public function getValeur(): float { return (float) $this->valeur; }
    public function setValeur(float $v): static { $this->valeur = (string) $v; return $this; }
}
