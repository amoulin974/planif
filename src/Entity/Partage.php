<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * Partage d'un élément entre des étapes (2.2.1) : les types d'heures communs se saisissent chez l'étape qui porte et se lisent dans les autres.
 * Un même numéro peut en avoir plusieurs, indépendants : par exemple un pour l'initial et un pour l'alternance. Une étape n'en suit qu'un (ElementEtape::partage).
 * Sans type commun, il ne porte que le code Apogée commun : les heures restent à chaque étape.
 */
#[ORM\Entity]
class Partage
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    /** @var list<string> types_communs_element : CM, TD, TP */
    #[ORM\Column(type: 'json')]
    private array $typesCommuns = [];

    /** code_apogee_commun */
    #[ORM\Column(length: 20, nullable: true)]
    private ?string $codeCommun = null;

    public function __construct(
        #[ORM\ManyToOne(inversedBy: 'partages'), ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private ElementMaquette $element,
        /** etape_porteuse_element */
        #[ORM\ManyToOne, ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Etape $etapePorteuse,
    ) {
    }

    public function getId(): ?int { return $this->id; }
    public function getElement(): ElementMaquette { return $this->element; }
    public function getEtapePorteuse(): Etape { return $this->etapePorteuse; }
    public function setEtapePorteuse(Etape $v): static { $this->etapePorteuse = $v; return $this; }
    public function getTypesCommuns(): array { return $this->typesCommuns; }
    public function setTypesCommuns(array $v): static { $this->typesCommuns = $v; return $this; }
    public function getCodeCommun(): ?string { return $this->codeCommun; }
    public function setCodeCommun(?string $v): static { $this->codeCommun = $v; return $this; }

    /** Des heures sont communes ; sinon, il ne garde qu'un code. */
    public function isActif(): bool { return [] !== $this->typesCommuns; }

    /** L'élément dans chacune des étapes qui suivent ce partage. @return list<ElementEtape> */
    public function getLignes(): array
    {
        return $this->element->getEtapes()->filter(fn (ElementEtape $x) => $x->getPartage() === $this)->getValues();
    }

    public function getLignePorteuse(): ?ElementEtape
    {
        return $this->element->dans($this->etapePorteuse);
    }
}
