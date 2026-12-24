<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/** Pôle d'une formation (Développement, Réseaux…) : filtre de la liste des modules et niveau de droits. */
#[ORM\Entity]
class Pole
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    /** referentiel_desactive : n'est plus proposé, les années où il a servi le gardent */
    #[ORM\Column]
    private bool $desactive = false;

    #[ORM\Column(length: 7, nullable: true)]
    private ?string $couleur = null;

    /** groupe_poles : pour le suivi du budget */
    #[ORM\Column(length: 60, nullable: true)]
    private ?string $groupe = null;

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
    public function isDesactive(): bool { return $this->desactive; }
    public function setDesactive(bool $v): static { $this->desactive = $v; return $this; }
    public function setNom(string $n): static { $this->nom = $n; return $this; }
    public function getCouleur(): ?string { return $this->couleur; }
    public function setCouleur(?string $c): static { $this->couleur = $c; return $this; }
    public function getGroupe(): ?string { return $this->groupe; }
    public function setGroupe(?string $g): static { $this->groupe = $g; return $this; }
}
