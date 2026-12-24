<?php

namespace App\Entity;

use App\Enum\ModeSuivi;
use App\Enum\NatureElement;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

/**
 * Élément pédagogique d'une maquette (2.1.3) : une ressource, une SAÉ, un stage… suivi par une ou plusieurs étapes (ElementEtape),
 * qui portent son code Apogée et ses heures. Le numéro (« R3.01 ») est unique dans la maquette ; vide pour un élément hors UE.
 */
#[ORM\Entity]
#[ORM\UniqueConstraint(columns: ['maquette_id', 'code'])]
class ElementMaquette
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    /** element_hors_ue : encadrement pédagogique, suivis ; une ligne par semestre et par étape */
    #[ORM\Column]
    private bool $horsUe = false;

    /** mode_calcul_suivi, pour un élément hors UE */
    #[ORM\Column(length: 20, enumType: ModeSuivi::class, nullable: true)]
    private ?ModeSuivi $modeSuivi = null;

    /** element_teds : compte pour l'obligation légale */
    #[ORM\Column]
    private bool $teds = false;

    /** @var list<string> types_communs_element : CM, TD, TP */
    #[ORM\Column(type: 'json')]
    private array $typesCommuns = [];

    /** etape_porteuse_element */
    #[ORM\ManyToOne, ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?Etape $etapePorteuse = null;

    /** code_apogee_commun */
    #[ORM\Column(length: 20, nullable: true)]
    private ?string $codeCommun = null;

    /** partage_ecarte */
    #[ORM\Column]
    private bool $partageEcarte = false;

    /** @var list<string>|null parcours_element ; null : tous ceux de ses étapes */
    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $parcours = null;

    /** @var list<string>|null modalite_element ; null : toutes celles de ses étapes */
    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $modalites = null;

    /** element_copie_de */
    #[ORM\ManyToOne, ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?ElementMaquette $copieDe = null;

    #[ORM\Column]
    private int $rang = 0;

    /** @var Collection<int, ElementEtape> */
    #[ORM\OneToMany(targetEntity: ElementEtape::class, mappedBy: 'element', cascade: ['persist'], orphanRemoval: true), ORM\OrderBy(['id' => 'ASC'])]
    private Collection $etapes;

    public function __construct(
        #[ORM\ManyToOne(inversedBy: 'elements'), ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Maquette $maquette,
        /** code_element : « R3.01 », « R5.A.14 = R5.D.12 » */
        #[ORM\Column(length: 40, nullable: true)]
        private ?string $code,
        /** Nom officiel */
        #[ORM\Column(length: 150)]
        private string $libelle,
        #[ORM\Column(enumType: NatureElement::class)]
        private NatureElement $nature,
    ) {
        $this->etapes = new ArrayCollection();
    }

    public function getId(): ?int { return $this->id; }
    public function getMaquette(): Maquette { return $this->maquette; }
    public function setMaquette(Maquette $v): static { $this->maquette = $v; return $this; }
    public function getCode(): ?string { return $this->code; }
    public function setCode(?string $v): static { $this->code = $v; return $this; }
    public function getLibelle(): string { return $this->libelle; }
    public function setLibelle(string $v): static { $this->libelle = $v; return $this; }
    public function getNature(): NatureElement { return $this->nature; }
    public function setNature(NatureElement $v): static { $this->nature = $v; return $this; }
    public function isHorsUe(): bool { return $this->horsUe; }
    public function setHorsUe(bool $v): static { $this->horsUe = $v; return $this; }
    public function getModeSuivi(): ?ModeSuivi { return $this->modeSuivi; }
    public function setModeSuivi(?ModeSuivi $v): static { $this->modeSuivi = $v; return $this; }
    public function isTeds(): bool { return $this->teds; }
    public function setTeds(bool $v): static { $this->teds = $v; return $this; }
    public function getTypesCommuns(): array { return $this->typesCommuns; }
    public function setTypesCommuns(array $v): static { $this->typesCommuns = $v; return $this; }
    public function getEtapePorteuse(): ?Etape { return $this->etapePorteuse; }
    public function setEtapePorteuse(?Etape $v): static { $this->etapePorteuse = $v; return $this; }
    public function getCodeCommun(): ?string { return $this->codeCommun; }
    public function setCodeCommun(?string $v): static { $this->codeCommun = $v; return $this; }
    public function isPartageEcarte(): bool { return $this->partageEcarte; }
    public function setPartageEcarte(bool $v): static { $this->partageEcarte = $v; return $this; }
    public function getParcours(): ?array { return $this->parcours; }
    public function setParcours(?array $v): static { $this->parcours = $v; return $this; }
    public function getModalites(): ?array { return $this->modalites; }
    public function setModalites(?array $v): static { $this->modalites = $v; return $this; }
    public function getCopieDe(): ?ElementMaquette { return $this->copieDe; }
    public function setCopieDe(?ElementMaquette $v): static { $this->copieDe = $v; return $this; }
    public function getRang(): int { return $this->rang; }
    public function setRang(int $v): static { $this->rang = $v; return $this; }

    /** @return Collection<int, ElementEtape> */
    public function getEtapes(): Collection { return $this->etapes; }
    public function ajouterEtape(ElementEtape $x): static { if (!$this->etapes->contains($x)) { $this->etapes->add($x); } return $this; }
    public function retirerEtape(ElementEtape $x): static { $this->etapes->removeElement($x); return $this; }

    public function getFormation(): Formation { return $this->maquette->getFormation(); }

    public function dans(Etape $e): ?ElementEtape
    {
        return $this->etapes->findFirst(static fn ($i, ElementEtape $x) => $x->getEtape() === $e);
    }

    /** Codes Apogée entre lesquels un module choisit (3.4.1). @return list<string> */
    public function getCodesApogee(): array
    {
        return array_values(array_unique(array_filter([...$this->etapes->map(static fn (ElementEtape $x) => $x->getCodeApogee())->getValues(), $this->codeCommun])));
    }

    /**
     * Heures étudiant par type de l'étape qui a ce code Apogée ; à défaut, de l'étape qui porte, sinon de la première (3.6.1).
     *
     * @return array<string, float>
     */
    public function getHeuresPour(?string $codeApogee): array
    {
        $x = $this->etapes->findFirst(static fn ($i, ElementEtape $y) => null !== $codeApogee && $y->getCodeApogee() === $codeApogee)
            ?? ($this->etapePorteuse ? $this->dans($this->etapePorteuse) : null) ?? ($this->etapes->first() ?: null);
        $r = [];
        foreach ($x ? ['CM', 'TD', 'TP'] : [] as $t) {
            if ($h = $x->getHeure($t)) {
                $r[$t] = $h;
            }
        }

        return $r;
    }
}
