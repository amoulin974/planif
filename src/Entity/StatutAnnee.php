<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * Obligation de service et plafond d'un statut pour une année (1.5.2), en heures équivalent TD.
 */
#[ORM\Entity]
#[ORM\UniqueConstraint(columns: ['statut_id', 'annee_id'])]
class StatutAnnee
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    /** plafond_service_statut : vide, pas de plafond */
    #[ORM\Column(type: 'decimal', precision: 6, scale: 2, nullable: true)]
    private ?string $plafond = null;

    public function __construct(
        #[ORM\ManyToOne, ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Statut $statut,
        #[ORM\ManyToOne, ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Annee $annee,
        /** obligation_service */
        #[ORM\Column(type: 'decimal', precision: 6, scale: 2)]
        private string $obligation,
    ) {
    }

    public function getId(): ?int { return $this->id; }
    public function getStatut(): Statut { return $this->statut; }
    public function setStatut(Statut $v): static { $this->statut = $v; return $this; }
    public function getAnnee(): Annee { return $this->annee; }
    public function setAnnee(Annee $v): static { $this->annee = $v; return $this; }
    public function getObligation(): float { return (float) $this->obligation; }
    public function setObligation(float $v): static { $this->obligation = (string) $v; return $this; }
    public function getPlafond(): ?float { return null === $this->plafond ? null : (float) $this->plafond; }
    public function setPlafond(?float $v): static { $this->plafond = null === $v ? null : (string) $v; return $this; }
}
