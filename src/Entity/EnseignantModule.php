<?php

namespace App\Entity;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

/**
 * Enseignant du module, à son rang (ordre des colonnes, 3.4.4), avec les types de séance qu'il assure.
 * Sans personne : la colonne « Sans enseignant » des séances en autonomie (3.5.3).
 */
#[ORM\Entity]
class EnseignantModule
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    /** @var Collection<int, TypeSeance> types_assures_enseignant */
    #[ORM\ManyToMany(targetEntity: TypeSeance::class)]
    #[ORM\JoinTable(name: 'enseignant_module_type')]
    private Collection $typesAssures;

    public function __construct(
        #[ORM\ManyToOne(inversedBy: 'enseignants'), ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Module $module,
        #[ORM\ManyToOne]
        private ?Personne $personne,
        #[ORM\Column]
        private int $rang = 0,
    ) {
        $this->typesAssures = new ArrayCollection();
    }

    public function getId(): ?int { return $this->id; }
    public function getModule(): Module { return $this->module; }
    public function getPersonne(): ?Personne { return $this->personne; }
    public function setPersonne(?Personne $p): static { $this->personne = $p; return $this; }
    public function getRang(): int { return $this->rang; }
    public function setRang(int $r): static { $this->rang = $r; return $this; }
    public function estSansEnseignant(): bool { return null === $this->personne; }
    public function getNomCourt(): string { return $this->personne?->getNomCourt() ?? 'Sans enseignant'; }

    /** @return Collection<int, TypeSeance> */
    public function getTypesAssures(): Collection { return $this->typesAssures; }
    public function assurer(TypeSeance $t): static { if (!$this->typesAssures->contains($t)) { $this->typesAssures->add($t); } return $this; }
    public function nePlusAssurer(TypeSeance $t): static { $this->typesAssures->removeElement($t); return $this; }
}
