<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * Avis au département d'un changement fait par une autre formation sur la fiche d'une personne (1.4.4), affiché dans son tableau de bord, sans courriel (24/12/2026).
 */
#[ORM\Entity]
class AvisDepartement
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    private \DateTimeImmutable $date;

    #[ORM\Column]
    private bool $lu = false;

    public function __construct(
        #[ORM\ManyToOne, ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Departement $departement,
        /** la personne concernée, ou le module (promotion rattachée ou retirée par une autre formation, 3.4.5) */
        #[ORM\ManyToOne, ORM\JoinColumn(onDelete: 'CASCADE')]
        private ?Personne $personne,
        #[ORM\ManyToOne, ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Annee $annee,
        #[ORM\ManyToOne, ORM\JoinColumn(onDelete: 'SET NULL')]
        private ?Personne $auteur,
        #[ORM\Column(length: 60)]
        private string $champ,
        #[ORM\Column(length: 150, nullable: true)]
        private ?string $avant,
        #[ORM\Column(length: 150, nullable: true)]
        private ?string $apres,
        #[ORM\ManyToOne, ORM\JoinColumn(onDelete: 'CASCADE')]
        private ?Module $module = null,
    ) {
        $this->date = new \DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }
    public function getDepartement(): Departement { return $this->departement; }
    public function setDepartement(Departement $v): static { $this->departement = $v; return $this; }
    public function getPersonne(): ?Personne { return $this->personne; }
    public function setPersonne(?Personne $v): static { $this->personne = $v; return $this; }
    public function getModule(): ?Module { return $this->module; }
    public function getAnnee(): Annee { return $this->annee; }
    public function setAnnee(Annee $v): static { $this->annee = $v; return $this; }
    public function getAuteur(): ?Personne { return $this->auteur; }
    public function setAuteur(?Personne $v): static { $this->auteur = $v; return $this; }
    public function getChamp(): string { return $this->champ; }
    public function setChamp(string $v): static { $this->champ = $v; return $this; }
    public function getAvant(): ?string { return $this->avant; }
    public function setAvant(?string $v): static { $this->avant = $v; return $this; }
    public function getApres(): ?string { return $this->apres; }
    public function setApres(?string $v): static { $this->apres = $v; return $this; }
    public function getDate(): \DateTimeImmutable { return $this->date; }
    public function setDate(\DateTimeImmutable $v): static { $this->date = $v; return $this; }
    public function isLu(): bool { return $this->lu; }
    public function setLu(bool $v): static { $this->lu = $v; return $this; }
}
