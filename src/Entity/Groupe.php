<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/** Groupe d'un découpage : libellé, effectif et identifiants de groupe Hyperplanning (export, 6.1.1). */
#[ORM\Entity]
#[ORM\UniqueConstraint(columns: ['decoupage_id', 'libelle'])]
class Groupe
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\Column(nullable: true)]
    private ?int $effectif = null;

    /** @var list<string> un ou plusieurs ; aucun = bloque l'export des modules qui utilisent le découpage */
    #[ORM\Column(type: 'json')]
    private array $identifiantsHyperplanning = [];

    public function __construct(
        #[ORM\ManyToOne(inversedBy: 'groupes'), ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Decoupage $decoupage,
        #[ORM\Column(length: 30)]
        private string $libelle,
        #[ORM\Column]
        private int $rang = 0,
    ) {
    }

    public function getId(): ?int { return $this->id; }
    public function getDecoupage(): Decoupage { return $this->decoupage; }
    public function getLibelle(): string { return $this->libelle; }
    public function setLibelle(string $l): static { $this->libelle = $l; return $this; }
    public function getRang(): int { return $this->rang; }
    public function getEffectif(): ?int { return $this->effectif; }
    public function setEffectif(?int $n): static { $this->effectif = $n; return $this; }
    /** @return list<string> */
    public function getIdentifiantsHyperplanning(): array { return $this->identifiantsHyperplanning; }
    /** @param list<string> $ids */
    public function setIdentifiantsHyperplanning(array $ids): static { $this->identifiantsHyperplanning = array_values(array_unique($ids)); return $this; }
}
