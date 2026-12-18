<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/** Département : niveau facultatif entre la composante et la formation (T6, 1.1.6). */
#[ORM\Entity]
class Departement
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    public function __construct(
        #[ORM\ManyToOne, ORM\JoinColumn(nullable: false)]
        private Composante $composante,
        #[ORM\Column(length: 120)]
        private string $nom,
    ) {
    }

    public function getId(): ?int { return $this->id; }
    public function getComposante(): Composante { return $this->composante; }
    public function getNom(): string { return $this->nom; }
}
