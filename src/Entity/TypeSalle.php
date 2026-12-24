<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/** Type de salle demandé à Hyperplanning (Amphi, TD, TP, TP double…). */
#[ORM\Entity]
class TypeSalle
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    /** referentiel_desactive : n'est plus proposé, les années où il a servi le gardent */
    #[ORM\Column]
    private bool $desactive = false;

    public function __construct(
        #[ORM\Column(length: 40)]
        private string $nom,
        /** Nom court pour une case de la grille : « TP dbl » */
        #[ORM\Column(length: 10)]
        private string $nomCourt,
        #[ORM\Column(length: 30, nullable: true)]
        private ?string $codeHyperplanning = null,
        #[ORM\Column]
        private int $rang = 0,
    ) {
    }

    public function getId(): ?int { return $this->id; }
    public function getNom(): string { return $this->nom; }
    public function getNomCourt(): string { return $this->nomCourt; }
    public function getCodeHyperplanning(): ?string { return $this->codeHyperplanning; }
    public function isDesactive(): bool { return $this->desactive; }
    public function setDesactive(bool $v): static { $this->desactive = $v; return $this; }
    public function setNom(string $n): static { $this->nom = $n; return $this; }
    public function setNomCourt(string $n): static { $this->nomCourt = $n; return $this; }
    public function setCodeHyperplanning(?string $c): static { $this->codeHyperplanning = $c; return $this; }
}
