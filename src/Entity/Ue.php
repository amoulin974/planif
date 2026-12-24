<?php

namespace App\Entity;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

/**
 * UE d'un semestre d'une étape (ue_maquette). Le même code peut servir dans plusieurs étapes.
 */
#[ORM\Entity]
class Ue
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    /** code_ue */
    #[ORM\Column(length: 20, nullable: true)]
    private ?string $code = null;

    /** ects_ue */
    #[ORM\Column(type: 'decimal', precision: 4, scale: 1)]
    private string $ects = '0';

    /** competence_ue : une compétence de la maquette */
    #[ORM\Column(length: 120, nullable: true)]
    private ?string $competence = null;

    /** element_optionnel */
    #[ORM\Column]
    private bool $optionnelle = false;

    #[ORM\Column]
    private int $rang = 0;

    /** @var Collection<int, Coefficient> */
    #[ORM\OneToMany(targetEntity: Coefficient::class, mappedBy: 'ue', cascade: ['persist'], orphanRemoval: true), ORM\OrderBy(['id' => 'ASC'])]
    private Collection $coefficients;

    public function __construct(
        #[ORM\ManyToOne(inversedBy: 'ues'), ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Etape $etape,
        #[ORM\Column]
        private int $semestre,
        #[ORM\Column(length: 120)]
        private string $libelle = '',
    ) {
        $this->coefficients = new ArrayCollection();
    }

    public function getId(): ?int { return $this->id; }
    public function getEtape(): Etape { return $this->etape; }
    public function setEtape(Etape $v): static { $this->etape = $v; return $this; }
    public function getSemestre(): int { return $this->semestre; }
    public function setSemestre(int $v): static { $this->semestre = $v; return $this; }
    public function getLibelle(): string { return $this->libelle; }
    public function setLibelle(string $v): static { $this->libelle = $v; return $this; }
    public function getCode(): ?string { return $this->code; }
    public function setCode(?string $v): static { $this->code = $v; return $this; }
    public function getEcts(): float { return (float) $this->ects; }
    public function setEcts(float $v): static { $this->ects = (string) $v; return $this; }
    public function getCompetence(): ?string { return $this->competence; }
    public function setCompetence(?string $v): static { $this->competence = $v; return $this; }
    public function isOptionnelle(): bool { return $this->optionnelle; }
    public function setOptionnelle(bool $v): static { $this->optionnelle = $v; return $this; }
    public function getRang(): int { return $this->rang; }
    public function setRang(int $v): static { $this->rang = $v; return $this; }

    /** @return Collection<int, Coefficient> */
    public function getCoefficients(): Collection { return $this->coefficients; }
    public function ajouterCoefficient(Coefficient $x): static { if (!$this->coefficients->contains($x)) { $this->coefficients->add($x); } return $this; }
    public function retirerCoefficient(Coefficient $x): static { $this->coefficients->removeElement($x); return $this; }
}
