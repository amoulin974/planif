<?php

namespace App\Entity;

use App\Enum\Modalite;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

/**
 * Étape d'une maquette (VET) : un onglet du fichier de l'université ; ses semestres, un parcours et une modalité.
 * L'initial et l'alternance peuvent avoir le même code Apogée.
 */
#[ORM\Entity]
class Etape
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    /** code_etape */
    #[ORM\Column(length: 20, nullable: true)]
    private ?string $code = null;

    /** parcours_etape : vide si commune à tous les parcours */
    #[ORM\Column(length: 20, nullable: true)]
    private ?string $parcours = null;

    #[ORM\Column(length: 20, enumType: Modalite::class)]
    private Modalite $modalite = Modalite::Commune;

    /** @var list<string> voies_acces_etape : etudiant, apprenti, pro, fc */
    #[ORM\Column(type: 'json')]
    private array $voies = [];

    /** effectif_etape : inscrits de l'année précédente */
    #[ORM\Column(nullable: true)]
    private ?int $inscrits = null;

    /** effectif_etape : prévision, proposée comme effectif de la promotion */
    #[ORM\Column(nullable: true)]
    private ?int $prevision = null;

    /** @var array<string, int> groupes_etape */
    #[ORM\Column(type: 'json')]
    private array $groupes = ['CM' => 1, 'TD' => 1, 'TP' => 1];

    #[ORM\Column]
    private int $rang = 0;

    /** @var Collection<int, Ue> */
    #[ORM\OneToMany(targetEntity: Ue::class, mappedBy: 'etape', cascade: ['persist'], orphanRemoval: true), ORM\OrderBy(['semestre' => 'ASC', 'rang' => 'ASC', 'id' => 'ASC'])]
    private Collection $ues;

    /** @var Collection<int, ElementEtape> */
    #[ORM\OneToMany(targetEntity: ElementEtape::class, mappedBy: 'etape', cascade: ['persist'], orphanRemoval: true), ORM\OrderBy(['id' => 'ASC'])]
    private Collection $elements;

    public function __construct(
        #[ORM\ManyToOne(inversedBy: 'etapes'), ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Maquette $maquette,
        #[ORM\Column(length: 80)]
        private string $libelle,
        /** @var list<int> semestres_etape : [3, 4] */
        #[ORM\Column(type: 'json')]
        private array $semestres,
    ) {
        $this->ues = new ArrayCollection();
        $this->elements = new ArrayCollection();
    }

    public function getId(): ?int { return $this->id; }
    public function getMaquette(): Maquette { return $this->maquette; }
    public function setMaquette(Maquette $v): static { $this->maquette = $v; return $this; }
    public function getLibelle(): string { return $this->libelle; }
    public function setLibelle(string $v): static { $this->libelle = $v; return $this; }
    public function getSemestres(): array { return $this->semestres; }
    public function setSemestres(array $v): static { $this->semestres = $v; return $this; }
    public function getCode(): ?string { return $this->code; }
    public function setCode(?string $v): static { $this->code = $v; return $this; }
    public function getParcours(): ?string { return $this->parcours; }
    public function setParcours(?string $v): static { $this->parcours = $v; return $this; }
    public function getModalite(): Modalite { return $this->modalite; }
    public function setModalite(Modalite $v): static { $this->modalite = $v; return $this; }
    public function getVoies(): array { return $this->voies; }
    public function setVoies(array $v): static { $this->voies = $v; return $this; }
    public function getInscrits(): ?int { return $this->inscrits; }
    public function setInscrits(?int $v): static { $this->inscrits = $v; return $this; }
    public function getPrevision(): ?int { return $this->prevision; }
    public function setPrevision(?int $v): static { $this->prevision = $v; return $this; }
    public function getGroupes(): array { return $this->groupes; }
    public function setGroupes(array $v): static { $this->groupes = $v; return $this; }
    public function getRang(): int { return $this->rang; }
    public function setRang(int $v): static { $this->rang = $v; return $this; }

    /** @return Collection<int, Ue> */
    public function getUes(): Collection { return $this->ues; }
    public function ajouterUe(Ue $x): static { if (!$this->ues->contains($x)) { $this->ues->add($x); } return $this; }
    public function retirerUe(Ue $x): static { $this->ues->removeElement($x); return $this; }

    /** @return Collection<int, ElementEtape> */
    public function getElements(): Collection { return $this->elements; }
    public function ajouterElement(ElementEtape $x): static { if (!$this->elements->contains($x)) { $this->elements->add($x); } return $this; }
    public function retirerElement(ElementEtape $x): static { $this->elements->removeElement($x); return $this; }
}
