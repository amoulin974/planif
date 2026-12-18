<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/** Ce qui se dit d'une semaine d'un module : remarques (3.5.5, 3.5.6) et ordre entre les types (3.5.4). */
#[ORM\Entity]
#[ORM\UniqueConstraint(columns: ['module_id', 'lundi'])]
class SemaineModule
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $remarquePlanification = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $remarquePedagogique = null;

    /** ordre_types_semaine */
    #[ORM\Column]
    private bool $cmAvantTd = false;

    #[ORM\Column]
    private bool $tdAvantTp = false;

    public function __construct(
        #[ORM\ManyToOne, ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Module $module,
        #[ORM\Column(type: 'date_immutable')]
        private \DateTimeImmutable $lundi,
    ) {
    }

    public function getModule(): Module { return $this->module; }
    public function getLundi(): \DateTimeImmutable { return $this->lundi; }
    public function getRemarquePlanification(): ?string { return $this->remarquePlanification; }
    public function setRemarquePlanification(?string $r): static { $this->remarquePlanification = $r ?: null; return $this; }
    public function getRemarquePedagogique(): ?string { return $this->remarquePedagogique; }
    public function setRemarquePedagogique(?string $r): static { $this->remarquePedagogique = $r ?: null; return $this; }
    public function isCmAvantTd(): bool { return $this->cmAvantTd; }
    public function setCmAvantTd(bool $v): static { $this->cmAvantTd = $v; return $this; }
    public function isTdAvantTp(): bool { return $this->tdAvantTp; }
    public function setTdAvantTp(bool $v): static { $this->tdAvantTp = $v; return $this; }
}
