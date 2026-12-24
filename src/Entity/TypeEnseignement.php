<?php

namespace App\Entity;

use App\Enum\NatureSeance;
use Doctrine\ORM\Mapping as ORM;

/**
 * Type d'enseignement (1.5.4) : durées standard et regroupement dans l'affichage des services. Pour l'instant, les quatre types de NatureSeance.
 */
#[ORM\Entity]
#[ORM\UniqueConstraint(columns: ['nature'])]
class TypeEnseignement
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    /** @var list<float> durees_standard_type, la première est proposée */
    #[ORM\Column(type: 'json')]
    private array $durees = [];

    /** type_regroupe_avec */
    #[ORM\ManyToOne, ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?TypeEnseignement $regroupeAvec = null;

    #[ORM\Column]
    private bool $desactive = false;

    public function __construct(
        #[ORM\Column(length: 20, enumType: NatureSeance::class)]
        private NatureSeance $nature,
    ) {
    }

    public function getId(): ?int { return $this->id; }
    public function getNature(): NatureSeance { return $this->nature; }
    public function setNature(NatureSeance $v): static { $this->nature = $v; return $this; }
    public function getDurees(): array { return $this->durees; }
    public function setDurees(array $v): static { $this->durees = $v; return $this; }
    public function getRegroupeAvec(): ?TypeEnseignement { return $this->regroupeAvec; }
    public function setRegroupeAvec(?TypeEnseignement $v): static { $this->regroupeAvec = $v; return $this; }
    public function isDesactive(): bool { return $this->desactive; }
    public function setDesactive(bool $v): static { $this->desactive = $v; return $this; }
}
