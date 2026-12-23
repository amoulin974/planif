<?php

namespace App\Entity;

use App\Enum\TypeFormation;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

/** Formation (BUT Informatique, LP…), rattachée à une composante et, s'il existe, à un département. */
#[ORM\Entity]
#[ORM\UniqueConstraint(columns: ['code_diplome'])]
class Formation
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 30, enumType: TypeFormation::class)]
    private TypeFormation $type = TypeFormation::Autre;

    /** code_diplome (Apogée, puis Pégase) : unique ; vide tant qu'il n'est pas saisi */
    #[ORM\Column(length: 20, nullable: true)]
    private ?string $codeDiplome = null;

    #[ORM\Column(length: 30, nullable: true)]
    private ?string $codeHyperplanning = null;

    /** @var Collection<int, RattachementPasse> */
    #[ORM\OneToMany(targetEntity: RattachementPasse::class, mappedBy: 'formation', cascade: ['persist'])]
    private Collection $rattachementsPasses;

    public function __construct(
        #[ORM\ManyToOne, ORM\JoinColumn(nullable: false)]
        private Composante $composante,
        #[ORM\Column(length: 120)]
        private string $nom,
        #[ORM\ManyToOne]
        private ?Departement $departement = null,
    ) {
        $this->rattachementsPasses = new ArrayCollection();
    }

    public function getId(): ?int { return $this->id; }
    public function getComposante(): Composante { return $this->composante; }
    public function getDepartement(): ?Departement { return $this->departement; }
    public function getNom(): string { return $this->nom; }
    public function setNom(string $n): static { $this->nom = $n; return $this; }
    public function getType(): TypeFormation { return $this->type; }
    public function setType(TypeFormation $t): static { $this->type = $t; return $this; }
    public function getCodeDiplome(): ?string { return $this->codeDiplome; }
    public function setCodeDiplome(?string $c): static { $this->codeDiplome = $c; return $this; }
    public function getCodeHyperplanning(): ?string { return $this->codeHyperplanning; }
    public function setCodeHyperplanning(?string $c): static { $this->codeHyperplanning = $c; return $this; }

    /** Composante et département de la formation pour une année : ceux d'alors, si elle a changé depuis (1.1.6). */
    public function getComposanteEn(Annee $a): Composante { return $this->rattachementPasse($a)?->getComposante() ?? $this->composante; }

    public function getDepartementEn(Annee $a): ?Departement
    {
        $r = $this->rattachementPasse($a);

        return $r ? $r->getDepartement() : $this->departement;
    }

    /** Change le rattachement ; les années passées gardent l'ancien. @param list<Annee> $passees */
    public function rattacher(Composante $c, ?Departement $d, array $passees): static
    {
        foreach ($passees as $a) {
            if (!$this->rattachementPasse($a)) {
                $this->rattachementsPasses->add(new RattachementPasse($this, $a, $this->composante, $this->departement));
            }
        }
        $this->composante = $c;
        $this->departement = $d;

        return $this;
    }

    private function rattachementPasse(Annee $a): ?RattachementPasse
    {
        return $this->rattachementsPasses->findFirst(static fn ($i, RattachementPasse $r) => $r->getAnnee() === $a);
    }
}
