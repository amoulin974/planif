<?php

namespace App\Entity;

use App\Enum\EtatMaquette;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

/**
 * Maquette d'une formation (2.1.8) : ses étapes (VET), ses éléments, ses parcours et ses compétences.
 * Une nouvelle version est une nouvelle maquette, copiée de la précédente.
 */
#[ORM\Entity]
#[ORM\UniqueConstraint(columns: ['formation_id', 'nom'])]
class Maquette
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    /** annee_application_maquette, indicative : « 2026-2027 » */
    #[ORM\Column(length: 9, nullable: true)]
    private ?string $premiereAnnee = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $lienDocument = null;

    #[ORM\Column(length: 20, enumType: EtatMaquette::class)]
    private EtatMaquette $etat = EtatMaquette::Votee;

    /** @var list<string> parcours_maquette : « A », « D » */
    #[ORM\Column(type: 'json')]
    private array $parcours = [];

    /** @var list<string> competences_maquette */
    #[ORM\Column(type: 'json')]
    private array $competences = [];

    /** @var Collection<int, Etape> */
    #[ORM\OneToMany(targetEntity: Etape::class, mappedBy: 'maquette', cascade: ['persist'], orphanRemoval: true), ORM\OrderBy(['rang' => 'ASC', 'id' => 'ASC'])]
    private Collection $etapes;

    /** @var Collection<int, ElementMaquette> */
    #[ORM\OneToMany(targetEntity: ElementMaquette::class, mappedBy: 'maquette', cascade: ['persist'], orphanRemoval: true), ORM\OrderBy(['rang' => 'ASC', 'id' => 'ASC'])]
    private Collection $elements;

    public function __construct(
        #[ORM\ManyToOne, ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Formation $formation,
        #[ORM\Column(length: 80)]
        private string $nom,
        /** numero_version_maquette */
        #[ORM\Column]
        private int $version = 1,
    ) {
        $this->etapes = new ArrayCollection();
        $this->elements = new ArrayCollection();
    }

    public function getId(): ?int { return $this->id; }
    public function getFormation(): Formation { return $this->formation; }
    public function setFormation(Formation $v): static { $this->formation = $v; return $this; }
    public function getNom(): string { return $this->nom; }
    public function setNom(string $v): static { $this->nom = $v; return $this; }
    public function getVersion(): int { return $this->version; }
    public function setVersion(int $v): static { $this->version = $v; return $this; }
    public function getPremiereAnnee(): ?string { return $this->premiereAnnee; }
    public function setPremiereAnnee(?string $v): static { $this->premiereAnnee = $v; return $this; }
    public function getLienDocument(): ?string { return $this->lienDocument; }
    public function setLienDocument(?string $v): static { $this->lienDocument = $v; return $this; }
    public function getEtat(): EtatMaquette { return $this->etat; }
    public function setEtat(EtatMaquette $v): static { $this->etat = $v; return $this; }
    public function getParcours(): array { return $this->parcours; }
    public function setParcours(array $v): static { $this->parcours = $v; return $this; }
    public function getCompetences(): array { return $this->competences; }
    public function setCompetences(array $v): static { $this->competences = $v; return $this; }

    /** @return Collection<int, Etape> */
    public function getEtapes(): Collection { return $this->etapes; }
    public function ajouterEtape(Etape $x): static { if (!$this->etapes->contains($x)) { $this->etapes->add($x); } return $this; }
    public function retirerEtape(Etape $x): static { $this->etapes->removeElement($x); return $this; }

    /** @return Collection<int, ElementMaquette> */
    public function getElements(): Collection { return $this->elements; }
    public function ajouterElement(ElementMaquette $x): static { if (!$this->elements->contains($x)) { $this->elements->add($x); } return $this; }
    public function retirerElement(ElementMaquette $x): static { $this->elements->removeElement($x); return $this; }

    /** Semestres de ses étapes, dans l'ordre. @return list<int> */
    public function getSemestres(): array
    {
        $s = array_values(array_unique(array_merge([], ...$this->etapes->map(static fn (Etape $e) => $e->getSemestres())->getValues())));
        sort($s);

        return $s;
    }
}
