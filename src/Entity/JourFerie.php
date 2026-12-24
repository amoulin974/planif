<?php

namespace App\Entity;

use App\Enum\CorrectionFerie;
use Doctrine\ORM\Mapping as ORM;

/**
 * Correction du calendrier des jours fériés (1.3.2) : les fériés français sont calculés ; seuls les retraits et les ajouts sont enregistrés.
 */
#[ORM\Entity]
#[ORM\UniqueConstraint(columns: ['annee_id', 'date'])]
class JourFerie
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    public function __construct(
        #[ORM\ManyToOne, ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Annee $annee,
        #[ORM\Column(type: 'date_immutable')]
        private \DateTimeImmutable $date,
        #[ORM\Column(length: 60)]
        private string $nom,
        #[ORM\Column(length: 20, enumType: CorrectionFerie::class)]
        private CorrectionFerie $correction,
    ) {
    }

    public function getId(): ?int { return $this->id; }
    public function getAnnee(): Annee { return $this->annee; }
    public function setAnnee(Annee $v): static { $this->annee = $v; return $this; }
    public function getDate(): \DateTimeImmutable { return $this->date; }
    public function setDate(\DateTimeImmutable $v): static { $this->date = $v; return $this; }
    public function getNom(): string { return $this->nom; }
    public function setNom(string $v): static { $this->nom = $v; return $this; }
    public function getCorrection(): CorrectionFerie { return $this->correction; }
    public function setCorrection(CorrectionFerie $v): static { $this->correction = $v; return $this; }
}
