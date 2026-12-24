<?php

namespace App\Entity;

use App\Enum\NatureSeance;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

/**
 * Découpage en groupes d'une promotion pour une nature de séance (1.2.3, décidé le 18/12/2026) :
 * « TP standard », 3 groupes ; « TP dangereux », 6 groupes. Les types de séance des modules en choisissent un (3.4.6).
 */
#[ORM\Entity]
#[ORM\UniqueConstraint(columns: ['promotion_id', 'nom'])]
class Decoupage
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    /** @var Collection<int, Groupe> */
    #[ORM\OneToMany(targetEntity: Groupe::class, mappedBy: 'decoupage', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['rang' => 'ASC'])]
    private Collection $groupes;

    public function __construct(
        #[ORM\ManyToOne(inversedBy: 'decoupages'), ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Promotion $promotion,
        #[ORM\Column(length: 40)]
        private string $nom,
        #[ORM\Column(enumType: NatureSeance::class)]
        private NatureSeance $nature,
        #[ORM\Column]
        private int $rang = 0,
    ) {
        $this->groupes = new ArrayCollection();
    }

    public function getId(): ?int { return $this->id; }
    public function getPromotion(): Promotion { return $this->promotion; }
    public function getNom(): string { return $this->nom; }
    public function getNature(): NatureSeance { return $this->nature; }

    /** @return Collection<int, Groupe> */
    public function getGroupes(): Collection { return $this->groupes; }
    public function setNom(string $n): static { $this->nom = $n; return $this; }
    public function getRang(): int { return $this->rang; }
    public function retirerGroupe(Groupe $g): static { $this->groupes->removeElement($g); return $this; }
    public function ajouterGroupe(Groupe $g): static { $this->groupes->add($g); return $this; }
}
