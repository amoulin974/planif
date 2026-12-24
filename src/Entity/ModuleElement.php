<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/** Élément de maquette rattaché au module, avec le code Apogée choisi pour la saisie (3.4.1, 18/12/2026). */
#[ORM\Entity]
#[ORM\UniqueConstraint(columns: ['module_id', 'element_id'])]
class ModuleElement
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    public function __construct(
        #[ORM\ManyToOne(inversedBy: 'elements'), ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Module $module,
        #[ORM\ManyToOne, ORM\JoinColumn(nullable: false)]
        private ElementMaquette $element,
        #[ORM\Column(length: 20)]
        private string $codeApogee,
    ) {
    }

    public function getId(): ?int { return $this->id; }
    public function getModule(): Module { return $this->module; }
    public function getElement(): ElementMaquette { return $this->element; }
    /** Changement de maquette (1.2.1) : la ligne est gardée, l'ordre des éléments du module ne change pas */
    public function setElement(ElementMaquette $e): static { $this->element = $e; return $this; }
    public function getCodeApogee(): string { return $this->codeApogee; }
    public function setCodeApogee(string $c): static { $this->codeApogee = $c; return $this; }
}
