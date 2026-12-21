<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * Case de la grille : séances d'une semaine, pour un enseignant et un type de séance (3.5.1).
 * Chaque case s'enregistre seule, avec un numéro de version qui détecte une modification concurrente (T1) :
 * jamais d'écrasement silencieux.
 */
#[ORM\Entity]
#[ORM\UniqueConstraint(columns: ['enseignant_id', 'type_seance_id', 'lundi'])]
class CaseSeance
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    /** nombre_seances : décimal accepté, un nombre non entier bloque l'export */
    #[ORM\Column(type: 'decimal', precision: 5, scale: 1)]
    private string $nombre = '0';

    /** type_salle_seance : vide = salle par défaut du type */
    #[ORM\ManyToOne]
    private ?TypeSalle $salle = null;

    /** evaluation_seance (3.5.8) */
    #[ORM\Column]
    private bool $evaluation = false;

    /**
     * @var list<string>|null groupes_seance : créneaux choisis « rang:groupe » (rang de la séance du groupe dans la semaine) ;
     *                        null = ordre des colonnes (3.4.6). Ne change jamais le nombre de séances : un écart est signalé.
     */
    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $groupes = null;

    #[ORM\Version, ORM\Column(type: 'integer')]
    private int $version = 1;

    #[ORM\Column]
    private \DateTimeImmutable $modifieeLe;

    #[ORM\ManyToOne]
    private ?Personne $modifieePar = null;

    public function __construct(
        #[ORM\ManyToOne, ORM\JoinColumn(name: 'enseignant_id', nullable: false, onDelete: 'CASCADE')]
        private EnseignantModule $enseignant,
        #[ORM\ManyToOne, ORM\JoinColumn(name: 'type_seance_id', nullable: false, onDelete: 'CASCADE')]
        private TypeSeance $typeSeance,
        #[ORM\Column(type: 'date_immutable')]
        private \DateTimeImmutable $lundi,
    ) {
        $this->modifieeLe = new \DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }
    public function getEnseignant(): EnseignantModule { return $this->enseignant; }
    public function getTypeSeance(): TypeSeance { return $this->typeSeance; }
    public function getLundi(): \DateTimeImmutable { return $this->lundi; }
    public function getNombre(): float { return (float) $this->nombre; }
    public function setNombre(float $n): static { $this->nombre = (string) $n; return $this; }
    public function getSalle(): ?TypeSalle { return $this->salle; }
    public function setSalle(?TypeSalle $s): static { $this->salle = $s; return $this; }
    public function isEvaluation(): bool { return $this->evaluation; }
    public function setEvaluation(bool $v): static { $this->evaluation = $v; return $this; }
    /** @return list<string>|null */
    public function getGroupes(): ?array { return $this->groupes; }
    /** @param list<string>|null $g */
    public function setGroupes(?array $g): static { $this->groupes = $g; return $this; }
    public function getVersion(): int { return $this->version; }
    public function getModifieeLe(): \DateTimeImmutable { return $this->modifieeLe; }
    public function getModifieePar(): ?Personne { return $this->modifieePar; }

    public function marquerModifiee(?Personne $par): static
    {
        $this->modifieeLe = new \DateTimeImmutable();
        $this->modifieePar = $par;

        return $this;
    }
}
