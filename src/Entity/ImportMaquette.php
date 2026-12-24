<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * Journal des imports de maquette (2.1.2) ; l'état d'avant permet d'annuler l'import en une fois.
 */
#[ORM\Entity]
class ImportMaquette
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    private \DateTimeImmutable $date;

    #[ORM\Column]
    private bool $annule = false;

    public function __construct(
        #[ORM\ManyToOne, ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Maquette $maquette,
        #[ORM\ManyToOne, ORM\JoinColumn(onDelete: 'SET NULL')]
        private ?Personne $auteur,
        /** source_import_maquette : universite ou etape */
        #[ORM\Column(length: 20)]
        private string $source,
        /** nom du fichier */
        #[ORM\Column(length: 255)]
        private string $fichier,
        #[ORM\Column(type: 'json')]
        private array $etatAvant,
    ) {
        $this->date = new \DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }
    public function getMaquette(): Maquette { return $this->maquette; }
    public function setMaquette(Maquette $v): static { $this->maquette = $v; return $this; }
    public function getAuteur(): ?Personne { return $this->auteur; }
    public function setAuteur(?Personne $v): static { $this->auteur = $v; return $this; }
    public function getSource(): string { return $this->source; }
    public function setSource(string $v): static { $this->source = $v; return $this; }
    public function getFichier(): string { return $this->fichier; }
    public function setFichier(string $v): static { $this->fichier = $v; return $this; }
    public function getEtatAvant(): array { return $this->etatAvant; }
    public function setEtatAvant(array $v): static { $this->etatAvant = $v; return $this; }
    public function getDate(): \DateTimeImmutable { return $this->date; }
    public function setDate(\DateTimeImmutable $v): static { $this->date = $v; return $this; }
    public function isAnnule(): bool { return $this->annule; }
    public function setAnnule(bool $v): static { $this->annule = $v; return $this; }
}
