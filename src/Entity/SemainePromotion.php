<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/** Semaine du calendrier d'une promotion (1.2.4) : cours ou non, plafond propre, signalement (férié…). */
#[ORM\Entity]
#[ORM\UniqueConstraint(columns: ['promotion_id', 'lundi'])]
class SemainePromotion
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    /** Plafond de la semaine, s'il diffère du volume maximal de la promotion (1.2.5) */
    #[ORM\Column(type: 'decimal', precision: 5, scale: 1, nullable: true)]
    private ?string $plafond = null;

    public function __construct(
        #[ORM\ManyToOne(inversedBy: 'semaines'), ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Promotion $promotion,
        #[ORM\Column(type: 'date_immutable')]
        private \DateTimeImmutable $lundi,
        #[ORM\Column]
        private bool $cours = true,
        /** Vacances, férié, semaine de rattrapages… */
        #[ORM\Column(length: 255, nullable: true)]
        private ?string $note = null,
    ) {
    }

    public function getId(): ?int { return $this->id; }
    public function getPromotion(): Promotion { return $this->promotion; }
    public function getLundi(): \DateTimeImmutable { return $this->lundi; }
    /** Clé technique : la date du lundi, seule sûre dans une année de plus de 52 semaines */
    public function getCle(): string { return $this->lundi->format('Y-m-d'); }
    /** Numéro de semaine ISO, pour l'affichage : « S41 » */
    public function getNumero(): string { return 'S' . (int) $this->lundi->format('W'); }
    public function aCours(): bool { return $this->cours; }
    public function getNote(): ?string { return $this->note; }
    public function getPlafond(): float { return null !== $this->plafond ? (float) $this->plafond : $this->promotion->getVolumeMaximal(); }
    public function setCours(bool $v): static { $this->cours = $v; return $this; }
    public function setNote(?string $n): static { $this->note = $n; return $this; }
    /** Plafond propre à la semaine, ou null */
    public function getPlafondPropre(): ?float { return null === $this->plafond ? null : (float) $this->plafond; }
    public function setPlafond(?float $v): static { $this->plafond = null === $v ? null : (string) $v; return $this; }
}
