<?php

namespace App\Entity;

use App\Enum\NatureElement;
use Doctrine\ORM\Mapping as ORM;

/**
 * Élément pédagogique d'une maquette (étape 2), réduit à ce que l'itération 1 affiche :
 * code, nom officiel, nature, heures étudiant par type, codes Apogée possibles.
 */
#[ORM\Entity]
class ElementMaquette
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    /** @var array<string, float> heures_maquette : heures étudiant par type d'enseignement (« CM » => 9) */
    #[ORM\Column(type: 'json')]
    private array $heures = [];

    /** Formation dont la maquette contient l'élément : une promotion compte ses heures sur l'élément de sa formation (3.6.1) */
    #[ORM\ManyToOne]
    private ?Formation $formation = null;

    /** @var list<string> codes Apogée entre lesquels choisir (code_apogee_element_module) */
    #[ORM\Column(type: 'json')]
    private array $codesApogee = [];

    public function __construct(
        /** Nom de la maquette : « BUT Informatique 2022 » */
        #[ORM\Column(length: 120)]
        private string $maquette,
        #[ORM\Column(length: 20)]
        private string $code,
        /** Nom officiel du module */
        #[ORM\Column(length: 150)]
        private string $libelle,
        #[ORM\Column(enumType: NatureElement::class)]
        private NatureElement $nature,
    ) {
    }

    public function getId(): ?int { return $this->id; }
    public function getFormation(): ?Formation { return $this->formation; }
    public function setFormation(?Formation $f): static { $this->formation = $f; return $this; }
    public function getMaquette(): string { return $this->maquette; }
    public function getCode(): string { return $this->code; }
    public function getLibelle(): string { return $this->libelle; }
    public function getNature(): NatureElement { return $this->nature; }
    /** @return array<string, float> */
    public function getHeures(): array { return $this->heures; }
    /** @param array<string, float> $h */
    public function setHeures(array $h): static { $this->heures = $h; return $this; }
    /** @return list<string> */
    public function getCodesApogee(): array { return $this->codesApogee; }
    /** @param list<string> $c */
    public function setCodesApogee(array $c): static { $this->codesApogee = $c; return $this; }
}
