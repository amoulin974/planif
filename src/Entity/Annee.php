<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/** Année universitaire (code_annee, AAAA-AAAA) : toutes les données annuelles s'y rattachent (T2). */
#[ORM\Entity]
#[ORM\UniqueConstraint(columns: ['code'])]
class Annee
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    public function __construct(
        #[ORM\Column(length: 9)]
        private string $code,
        #[ORM\Column]
        private bool $parDefaut = false,
    ) {
    }

    public function getId(): ?int { return $this->id; }
    public function getCode(): string { return $this->code; }
    public function isParDefaut(): bool { return $this->parDefaut; }
}
