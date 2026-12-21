<?php

namespace App\Entity;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

/**
 * Enseignant du module, à son rang (ordre des colonnes, 3.4.4), avec les types de séance qu'il assure.
 * Sans personne, deux colonnes particulières : « Autonomie » pour les séances sans enseignant (3.5.3)
 * et « À pourvoir » pour un enseignant à trouver (3.5.11), dont les séances bloquent l'export.
 */
#[ORM\Entity]
class EnseignantModule
{
    public const AUTONOMIE = 0;
    public const A_POURVOIR = -1;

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
        #[ORM\Column(options: ['default' => false])]
        private bool $aPourvoir = false,
    ) {
        $this->typesAssures = new ArrayCollection();
    }

    public function getId(): ?int { return $this->id; }
    public function getModule(): Module { return $this->module; }
    public function getPersonne(): ?Personne { return $this->personne; }
    /** Donner une personne à la colonne « À pourvoir » l'attribue : elle devient une colonne ordinaire. */
    public function setPersonne(?Personne $p): static { $this->personne = $p; if ($p) { $this->aPourvoir = false; } return $this; }
    public function getRang(): int { return $this->rang; }
    public function setRang(int $r): static { $this->rang = $r; return $this; }
    public function estAutonomie(): bool { return null === $this->personne && !$this->aPourvoir; }
    public function estAPourvoir(): bool { return null === $this->personne && $this->aPourvoir; }
    public function getNomCourt(): string { return $this->personne?->getNomCourt() ?? ($this->aPourvoir ? 'À pourvoir' : 'Autonomie'); }
    public function getNomComplet(): string
    {
        return $this->personne?->getNomComplet() ?? ($this->aPourvoir ? "À pourvoir : enseignant à trouver (bloque l'export)" : "Autonomie : séances sans enseignant");
    }

    /** Identifiant côté navigateur : 0 pour « Autonomie », -1 pour « À pourvoir ». */
    public function getIdNavigateur(): int { return $this->estAutonomie() ? self::AUTONOMIE : ($this->estAPourvoir() ? self::A_POURVOIR : (int) $this->id); }


    /** @return Collection<int, TypeSeance> */
    public function getTypesAssures(): Collection { return $this->typesAssures; }
    public function assurer(TypeSeance $t): static { if (!$this->typesAssures->contains($t)) { $this->typesAssures->add($t); } return $this; }
    public function nePlusAssurer(TypeSeance $t): static { $this->typesAssures->removeElement($t); return $this; }
}
