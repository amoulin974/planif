<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * Statut d'une personne (1.5.2) : commun à toutes les années ; ses obligations sont dans StatutAnnee.
 */
#[ORM\Entity]
#[ORM\UniqueConstraint(columns: ['nom'])]
class Statut
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    /** statut_permanent */
    #[ORM\Column]
    private bool $permanent = true;

    /** statut_compte_budget */
    #[ORM\Column]
    private bool $budget = true;

    /** statut_paye_facture */
    #[ORM\Column]
    private bool $facture = false;

    /** referentiel_desactive */
    #[ORM\Column]
    private bool $desactive = false;

    #[ORM\Column]
    private int $rang = 0;

    public function __construct(
        #[ORM\Column(length: 60)]
        private string $nom,
    ) {
    }

    public function getId(): ?int { return $this->id; }
    public function getNom(): string { return $this->nom; }
    public function setNom(string $v): static { $this->nom = $v; return $this; }
    public function isPermanent(): bool { return $this->permanent; }
    public function setPermanent(bool $v): static { $this->permanent = $v; return $this; }
    public function isBudget(): bool { return $this->budget; }
    public function setBudget(bool $v): static { $this->budget = $v; return $this; }
    public function isFacture(): bool { return $this->facture; }
    public function setFacture(bool $v): static { $this->facture = $v; return $this; }
    public function isDesactive(): bool { return $this->desactive; }
    public function setDesactive(bool $v): static { $this->desactive = $v; return $this; }
    public function getRang(): int { return $this->rang; }
    public function setRang(int $v): static { $this->rang = $v; return $this; }
}
