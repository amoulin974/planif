<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/** Formation (BUT Informatique, LP…), rattachée à une composante et, s'il existe, à un département. */
#[ORM\Entity]
class Formation
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    public function __construct(
        #[ORM\ManyToOne, ORM\JoinColumn(nullable: false)]
        private Composante $composante,
        #[ORM\Column(length: 120)]
        private string $nom,
        #[ORM\ManyToOne]
        private ?Departement $departement = null,
    ) {
    }

    public function getId(): ?int { return $this->id; }
    public function getComposante(): Composante { return $this->composante; }
    public function getDepartement(): ?Departement { return $this->departement; }
    public function getNom(): string { return $this->nom; }
}
