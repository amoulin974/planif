<?php

namespace App\Entity;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

/**
 * Un élément pédagogique dans une étape : son code Apogée, ses heures, ses groupes et ce que le fichier de l'université demande.
 * Les types d'heures communs de son partage se saisissent chez l'étape qui porte ; ailleurs, ils se lisent.
 */
#[ORM\Entity]
#[ORM\UniqueConstraint(columns: ['element_id', 'etape_id'])]
class ElementEtape
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    /** code_apogee_element */
    #[ORM\Column(length: 20, nullable: true)]
    private ?string $codeApogee = null;

    /** @var array<string, float> heures_maquette : heures étudiant par type, CM, TD, TP, perso ; pour un élément hors UE : suivi */
    #[ORM\Column(type: 'json')]
    private array $heures = [];

    /** @var array<string, int> groupes_type_etape : seulement les types qui ne suivent pas les groupes de l'étape */
    #[ORM\Column(type: 'json')]
    private array $groupes = [];

    /** Partage que suit l'étape pour cet élément ; une étape n'en suit qu'un */
    #[ORM\ManyToOne(cascade: ['persist']), ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?Partage $partage = null;

    /** partage_ecarte : commun d'après son numéro, mais gardé séparé dans cette étape */
    #[ORM\Column]
    private bool $partageEcarte = false;

    #[ORM\Column(length: 2, nullable: true)]
    private ?string $sectionCnu = null;

    /** section CNU secondaire */
    #[ORM\Column(length: 2, nullable: true)]
    private ?string $sectionCnu2 = null;

    /** modalite_evaluation */
    #[ORM\Column(length: 40)]
    private string $evaluation = 'CC intégral';

    /** type_enseignement_module */
    #[ORM\Column(length: 20)]
    private string $typeEnseignement = 'présentiel';

    /** commentaire_module_maquette */
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $commentaire = null;

    /** element_optionnel */
    #[ORM\Column]
    private bool $optionnel = false;

    #[ORM\Column]
    private int $rang = 0;

    /** @var Collection<int, Coefficient> */
    #[ORM\OneToMany(targetEntity: Coefficient::class, mappedBy: 'element', cascade: ['persist'], orphanRemoval: true), ORM\OrderBy(['id' => 'ASC'])]
    private Collection $coefficients;

    public function __construct(
        #[ORM\ManyToOne(inversedBy: 'etapes'), ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private ElementMaquette $element,
        #[ORM\ManyToOne(inversedBy: 'elements'), ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Etape $etape,
        #[ORM\Column]
        private int $semestre,
    ) {
        $this->coefficients = new ArrayCollection();
    }

    public function getId(): ?int { return $this->id; }
    public function getElement(): ElementMaquette { return $this->element; }
    public function setElement(ElementMaquette $v): static { $this->element = $v; return $this; }
    public function getEtape(): Etape { return $this->etape; }
    public function setEtape(Etape $v): static { $this->etape = $v; return $this; }
    public function getSemestre(): int { return $this->semestre; }
    public function setSemestre(int $v): static { $this->semestre = $v; return $this; }
    public function getCodeApogee(): ?string { return $this->codeApogee; }
    public function setCodeApogee(?string $v): static { $this->codeApogee = $v; return $this; }
    public function getHeures(): array { return $this->heures; }
    public function setHeures(array $v): static { $this->heures = $v; return $this; }
    public function getGroupes(): array { return $this->groupes; }
    public function setGroupes(array $v): static { $this->groupes = $v; return $this; }
    public function getPartage(): ?Partage { return $this->partage; }
    public function setPartage(?Partage $v): static { $this->partage = $v; return $this; }
    /** Partage des heures avec d'autres étapes ; un partage sans type commun ne garde qu'un code. */
    public function isPartage(): bool { return $this->partage?->isActif() ?? false; }
    public function isPartageEcarte(): bool { return $this->partageEcarte; }
    public function setPartageEcarte(bool $v): static { $this->partageEcarte = $v; return $this; }
    public function getSectionCnu(): ?string { return $this->sectionCnu; }
    public function setSectionCnu(?string $v): static { $this->sectionCnu = $v; return $this; }
    public function getSectionCnu2(): ?string { return $this->sectionCnu2; }
    public function setSectionCnu2(?string $v): static { $this->sectionCnu2 = $v; return $this; }
    public function getEvaluation(): string { return $this->evaluation; }
    public function setEvaluation(string $v): static { $this->evaluation = $v; return $this; }
    public function getTypeEnseignement(): string { return $this->typeEnseignement; }
    public function setTypeEnseignement(string $v): static { $this->typeEnseignement = $v; return $this; }
    public function getCommentaire(): ?string { return $this->commentaire; }
    public function setCommentaire(?string $v): static { $this->commentaire = $v; return $this; }
    public function isOptionnel(): bool { return $this->optionnel; }
    public function setOptionnel(bool $v): static { $this->optionnel = $v; return $this; }
    public function getRang(): int { return $this->rang; }
    public function setRang(int $v): static { $this->rang = $v; return $this; }

    /** @return Collection<int, Coefficient> */
    public function getCoefficients(): Collection { return $this->coefficients; }
    public function ajouterCoefficient(Coefficient $x): static { if (!$this->coefficients->contains($x)) { $this->coefficients->add($x); } return $this; }
    public function retirerCoefficient(Coefficient $x): static { $this->coefficients->removeElement($x); return $this; }

    /** Heures étudiant d'un type, là où elles sont saisies : chez l'étape qui porte si le type est commun (2.2.1). */
    public function getHeure(string $type): float
    {
        return (float) (($this->portePar($type) ?? $this)->heures[$type] ?? 0);
    }

    /** L'étape qui porte ce type pour celle-ci, ou null si elle le porte elle-même. */
    public function portePar(string $type): ?ElementEtape
    {
        if (!$this->partage || $this->partage->getEtapePorteuse() === $this->etape || !\in_array($type, $this->partage->getTypesCommuns(), true)) {
            return null;
        }

        return $this->partage->getLignePorteuse();
    }

    /** Groupes d'un type : ceux de l'élément s'ils sont précisés, sinon ceux de l'étape. */
    public function getGroupe(string $type): int
    {
        return (int) ($this->groupes[$type] ?? $this->etape->getGroupes()[$type] ?? 0);
    }
}
