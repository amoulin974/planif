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
    /** Étapes des promotions du module qui ont cet élément ; celle qui porte le partage d'abord. @return list<Etape> */
    public function getEtapes(): array
    {
        $r = [];
        foreach ($this->module->getPromotions() as $p) {
            $e = $p->getEtape();
            if ($e && !\in_array($e, $r, true) && $this->element->dans($e)) {
                $r[] = $e;
            }
        }
        $porte = fn (Etape $e) => $this->element->dans($e)->isPartage() && $this->element->dans($e)->getPartage()->getEtapePorteuse() === $e;
        usort($r, static fn (Etape $a, Etape $b) => $porte($b) <=> $porte($a));

        return $r;
    }

    /** Le code choisi ; à défaut, celui de l'étape de ses promotions ; '' s'il n'est pas encore saisi. */
    public function getCodeEffectif(): string
    {
        if ('' !== $this->codeApogee) {
            return $this->codeApogee;
        }
        foreach ($this->getEtapes() as $e) {
            if ($code = $this->element->dans($e)->getCodeApogee()) {
                return $code;
            }
        }

        return '';
    }

    /** Heures étudiant de la maquette pour ce module (3.6.1) : celles du code, sinon celles de l'étape de ses promotions. @return array<string, float> */
    public function getHeuresMaquette(): array
    {
        return $this->element->getHeuresPour($this->getCodeEffectif() ?: null, $this->getEtapes()[0] ?? null);
    }

    public function setCodeApogee(string $c): static { $this->codeApogee = $c; return $this; }
}
