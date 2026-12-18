<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/** Pôle d'une formation (Développement, Réseaux…) : filtre de la liste des modules et niveau de droits. */
#[ORM\Entity]
class Pole
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    public function __construct(
        #[ORM\ManyToOne, ORM\JoinColumn(nullable: false)]
        private Formation $formation,
        #[ORM\Column(length: 80)]
        private string $nom,
    ) {
    }

    public function getId(): ?int { return $this->id; }
    public function getFormation(): Formation { return $this->formation; }
    public function getNom(): string { return $this->nom; }
}
