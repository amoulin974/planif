<?php

namespace App\Entity;

use App\Enum\EtatPromotion;
use App\Enum\Modalite;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

/**
 * Promotion : public réel d'étudiants pour une année (1.2), avec son calendrier et ses découpages en groupes.
 * Une nouvelle année crée une nouvelle promotion, reconduite de la précédente (1.2.7).
 */
#[ORM\Entity]
class Promotion
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 30, nullable: true)]
    private ?string $codeHyperplanning = null;

    #[ORM\Column(enumType: EtatPromotion::class)]
    private EtatPromotion $etat = EtatPromotion::Ouverte;

    /** Volume horaire maximal par semaine qui s'applique (1.2.5) : résultat de la cascade VolumeMaximal */
    #[ORM\Column(type: 'decimal', precision: 5, scale: 1)]
    private string $volumeMaximal = '33.0';

    #[ORM\Column]
    private int $effectif = 0;

    /** Parcours de la promotion (« A », « D ») ; null pour une promotion commune à tous les parcours */
    #[ORM\Column(length: 10, nullable: true)]
    private ?string $parcours = null;

    /** etape_promotion : l'étape suivie, donc sa maquette (maquette_suivie) */
    #[ORM\ManyToOne, ORM\JoinColumn(onDelete: 'RESTRICT')]
    private ?Etape $etape = null;

    #[ORM\Column(nullable: true)]
    private ?int $semestre = null;

    #[ORM\Column(length: 20, nullable: true, enumType: Modalite::class)]
    private ?Modalite $modalite = null;

    /** Suit une autre maquette que celle du semestre (ChoixMaquette), par exception */
    #[ORM\Column]
    private bool $maquetteParException = false;

    /** Date du dernier changement d'état (1.2.8) */
    #[ORM\Column(type: 'date_immutable', nullable: true)]
    private ?\DateTimeImmutable $etatDepuis = null;

    /** @var Collection<int, SemainePromotion> */
    #[ORM\OneToMany(targetEntity: SemainePromotion::class, mappedBy: 'promotion', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['lundi' => 'ASC'])]
    private Collection $semaines;

    /** @var Collection<int, Decoupage> */
    #[ORM\OneToMany(targetEntity: Decoupage::class, mappedBy: 'promotion', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['rang' => 'ASC'])]
    private Collection $decoupages;

    public function __construct(
        #[ORM\ManyToOne, ORM\JoinColumn(nullable: false)]
        private Annee $annee,
        #[ORM\ManyToOne, ORM\JoinColumn(nullable: false)]
        private Formation $formation,
        /** Nom court affiché partout : « S3 A FI » */
        #[ORM\Column(length: 30)]
        private string $nomCourt,
        #[ORM\Column(length: 120)]
        private string $libelle,
    ) {
        $this->semaines = new ArrayCollection();
        $this->decoupages = new ArrayCollection();
    }

    public function getId(): ?int { return $this->id; }
    public function getAnnee(): Annee { return $this->annee; }
    public function getFormation(): Formation { return $this->formation; }
    public function getNomCourt(): string { return $this->nomCourt; }
    public function getLibelle(): string { return $this->libelle; }
    public function getCodeHyperplanning(): ?string { return $this->codeHyperplanning; }
    public function setCodeHyperplanning(?string $c): static { $this->codeHyperplanning = $c; return $this; }
    public function getEtat(): EtatPromotion { return $this->etat; }
    public function setEtat(EtatPromotion $e): static { $this->etat = $e; return $this; }
    public function getVolumeMaximal(): float { return (float) $this->volumeMaximal; }
    public function getParcours(): ?string { return $this->parcours; }
    public function setParcours(?string $p): static { $this->parcours = $p; return $this; }
    public function getEffectif(): int { return $this->effectif; }
    public function setEffectif(int $n): static { $this->effectif = $n; return $this; }

    /** @return Collection<int, SemainePromotion> */
    public function getSemaines(): Collection { return $this->semaines; }
    public function ajouterSemaine(SemainePromotion $s): static { $this->semaines->add($s); return $this; }

    /** @return Collection<int, Decoupage> */
    public function getDecoupages(): Collection { return $this->decoupages; }
    public function retirerDecoupage(Decoupage $d): static { $this->decoupages->removeElement($d); return $this; }
    public function ajouterDecoupage(Decoupage $d): static { $this->decoupages->add($d); return $this; }
    public function getEtape(): ?Etape { return $this->etape; }
    public function setEtape(?Etape $e): static { $this->etape = $e; return $this; }
    public function getMaquette(): ?Maquette { return $this->etape?->getMaquette(); }
    public function getSemestre(): ?int { return $this->semestre; }
    public function setSemestre(?int $s): static { $this->semestre = $s; return $this; }
    public function getModalite(): ?Modalite { return $this->modalite; }
    public function setModalite(?Modalite $m): static { $this->modalite = $m; return $this; }
    public function isMaquetteParException(): bool { return $this->maquetteParException; }
    public function setMaquetteParException(bool $v): static { $this->maquetteParException = $v; return $this; }
    public function getEtatDepuis(): ?\DateTimeImmutable { return $this->etatDepuis; }
    public function setEtatDepuis(?\DateTimeImmutable $d): static { $this->etatDepuis = $d; return $this; }
    public function setNomCourt(string $v): static { $this->nomCourt = $v; return $this; }
    public function setLibelle(string $v): static { $this->libelle = $v; return $this; }
    public function setVolumeMaximal(float $v): static { $this->volumeMaximal = (string) $v; return $this; }
}
