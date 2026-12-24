<?php

namespace App\Entity;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

/**
 * Module : unité planifiée, pour une année (3.4). Trois noms (3.4.1, 18/12/2026) : officiel (repris de la maquette),
 * usuel (liste des modules, titre de l'écran), emploi du temps (envoyé à Hyperplanning et reconnu au retour du flux).
 */
#[ORM\Entity]
class Module
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    private ?Pole $pole = null;

    #[ORM\Column(length: 7, nullable: true)]
    private ?string $couleur = null;

    /** module_hors_eleves : suivi, encadrement */
    #[ORM\Column]
    private bool $horsPresence = false;

    /** Numéro de version de l'entête : une modification faite sur une version dépassée est refusée (T1) */
    #[ORM\Column(options: ['default' => 1])]
    private int $versionEntete = 1;

    /** module_jumeau_de (3.2.2) : même élément, pour un autre public */
    #[ORM\ManyToOne, ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?Module $jumeauDe = null;

    /** @var Collection<int, Promotion> */
    #[ORM\ManyToMany(targetEntity: Promotion::class)]
    #[ORM\JoinTable(name: 'module_promotion')]
    private Collection $promotions;

    /** @var Collection<int, ModuleElement> */
    #[ORM\OneToMany(targetEntity: ModuleElement::class, mappedBy: 'module', cascade: ['persist'], orphanRemoval: true)]
    private Collection $elements;

    /** @var Collection<int, TypeSeance> */
    #[ORM\OneToMany(targetEntity: TypeSeance::class, mappedBy: 'module', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['rang' => 'ASC'])]
    private Collection $typesSeance;

    /** @var Collection<int, EnseignantModule> */
    #[ORM\OneToMany(targetEntity: EnseignantModule::class, mappedBy: 'module', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['rang' => 'ASC'])]
    private Collection $enseignants;

    public function __construct(
        #[ORM\ManyToOne, ORM\JoinColumn(nullable: false)]
        private Annee $annee,
        /** formation_porteuse_module : place le module dans l'arbre des droits et dans son budget */
        #[ORM\ManyToOne, ORM\JoinColumn(nullable: false)]
        private Formation $formationPorteuse,
        #[ORM\Column(length: 60)]
        private string $nomUsuel,
        #[ORM\Column(length: 60)]
        private string $nomEmploiDuTemps,
    ) {
        $this->promotions = new ArrayCollection();
        $this->elements = new ArrayCollection();
        $this->typesSeance = new ArrayCollection();
        $this->enseignants = new ArrayCollection();
    }

    public function getId(): ?int { return $this->id; }
    public function getAnnee(): Annee { return $this->annee; }
    public function getFormationPorteuse(): Formation { return $this->formationPorteuse; }
    public function getNomUsuel(): string { return $this->nomUsuel; }
    public function setNomUsuel(string $n): static { $this->nomUsuel = $n; return $this; }
    public function getNomEmploiDuTemps(): string { return $this->nomEmploiDuTemps; }
    public function setNomEmploiDuTemps(string $n): static { $this->nomEmploiDuTemps = $n; return $this; }
    public function getPole(): ?Pole { return $this->pole; }
    public function setPole(?Pole $p): static { $this->pole = $p; return $this; }
    public function getCouleur(): ?string { return $this->couleur; }
    public function setCouleur(?string $c): static { $this->couleur = $c; return $this; }
    public function getVersionEntete(): int { return $this->versionEntete; }
    public function incrementerVersionEntete(): static { ++$this->versionEntete; return $this; }
    public function retirerPromotion(Promotion $p): static { $this->promotions->removeElement($p); return $this; }
    public function retirerTypeSeance(TypeSeance $t): static { $this->typesSeance->removeElement($t); return $this; }
    public function retirerEnseignant(EnseignantModule $e): static { $this->enseignants->removeElement($e); return $this; }
    public function isHorsPresence(): bool { return $this->horsPresence; }
    public function setHorsPresence(bool $v): static { $this->horsPresence = $v; return $this; }

    /** Élément de la formation porteuse : donne le code et le nom officiel */
    public function getElementPrincipal(): ?ElementMaquette { return $this->elements->first() ? $this->elements->first()->getElement() : null; }
    public function getNomOfficiel(): string { return $this->getElementPrincipal()?->getLibelle() ?? $this->nomUsuel; }
    public function getCode(): string { return $this->getElementPrincipal()?->getCode() ?? ''; }

    /** @return Collection<int, Promotion> */
    public function getPromotions(): Collection { return $this->promotions; }
    public function ajouterPromotion(Promotion $p): static { if (!$this->promotions->contains($p)) { $this->promotions->add($p); } return $this; }
    /** @return Collection<int, ModuleElement> */
    public function getElements(): Collection { return $this->elements; }
    public function ajouterElement(ModuleElement $e): static { $this->elements->add($e); return $this; }
    /** @return Collection<int, TypeSeance> */
    public function getTypesSeance(): Collection { return $this->typesSeance; }
    public function ajouterTypeSeance(TypeSeance $t): static { $this->typesSeance->add($t); return $this; }
    /** @return Collection<int, EnseignantModule> */
    public function getEnseignants(): Collection { return $this->enseignants; }
    public function ajouterEnseignant(EnseignantModule $e): static { $this->enseignants->add($e); return $this; }

    public function estEnseignant(Personne $p): bool
    {
        foreach ($this->enseignants as $e) {
            if ($e->getPersonne()?->getId() === $p->getId()) {
                return true;
            }
        }

        return false;
    }
    public function getJumeauDe(): ?Module { return $this->jumeauDe; }
    public function setJumeauDe(?Module $m): static { $this->jumeauDe = $m; return $this; }
}
