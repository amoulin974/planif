<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * Export Excel d'une étape (2.1.1) : la copie faite à ce moment-là sert à comparer au retour du fichier (2.1.2). Le numéro écrit dans le fichier est l'identifiant.
 */
#[ORM\Entity]
class ExportEtape
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    private \DateTimeImmutable $date;

    public function __construct(
        #[ORM\ManyToOne, ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Etape $etape,
        #[ORM\ManyToOne, ORM\JoinColumn(onDelete: 'SET NULL')]
        private ?Personne $auteur,
        /** copie_etape_exportee */
        #[ORM\Column(type: 'json')]
        private array $copie,
    ) {
        $this->date = new \DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }
    public function getEtape(): Etape { return $this->etape; }
    public function setEtape(Etape $v): static { $this->etape = $v; return $this; }
    public function getAuteur(): ?Personne { return $this->auteur; }
    public function setAuteur(?Personne $v): static { $this->auteur = $v; return $this; }
    public function getCopie(): array { return $this->copie; }
    public function setCopie(array $v): static { $this->copie = $v; return $this; }
    public function getDate(): \DateTimeImmutable { return $this->date; }
    public function setDate(\DateTimeImmutable $v): static { $this->date = $v; return $this; }
}
