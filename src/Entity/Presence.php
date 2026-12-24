<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/** Présence d'une personne sur l'écran d'un module, mise à jour à chaque rafraîchissement : qui travaille, sur quelle case (UC-4). */
#[ORM\Entity]
#[ORM\UniqueConstraint(columns: ['module_id', 'personne_id'])]
class Presence
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    private \DateTimeImmutable $vuLe;

    /** Case active (« c:2026-09-21|12|4 ») ou semaine (« r:2026-09-21 »), vide sinon */
    #[ORM\Column(length: 40, nullable: true)]
    private ?string $cle = null;

    public function __construct(
        #[ORM\ManyToOne, ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Module $module,
        #[ORM\ManyToOne, ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Personne $personne,
    ) {
        $this->vuLe = new \DateTimeImmutable();
    }

    public function getModule(): Module { return $this->module; }
    public function getPersonne(): Personne { return $this->personne; }
    public function getVuLe(): \DateTimeImmutable { return $this->vuLe; }
    public function getCle(): ?string { return $this->cle; }

    public function voir(?string $cle): static
    {
        $this->vuLe = new \DateTimeImmutable();
        $this->cle = $cle ? mb_substr($cle, 0, 40) : null;

        return $this;
    }
}
