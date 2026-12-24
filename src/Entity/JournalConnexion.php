<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/** Connexions réussies et refusées (0.1.1), sans adresse ni mot de passe ; gardées douze mois. */
#[ORM\Entity]
#[ORM\Index(columns: ['date'])]
class JournalConnexion
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    private \DateTimeImmutable $date;

    public function __construct(
        #[ORM\Column(length: 50)]
        private string $identifiant,
        /** « compte local », « démonstration », plus tard « CAS » */
        #[ORM\Column(length: 20)]
        private string $moyen,
        #[ORM\Column]
        private bool $reussie,
        #[ORM\ManyToOne, ORM\JoinColumn(onDelete: 'SET NULL')]
        private ?Personne $personne = null,
    ) {
        $this->date = new \DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }
    public function getDate(): \DateTimeImmutable { return $this->date; }
    public function getIdentifiant(): string { return $this->identifiant; }
    public function getMoyen(): string { return $this->moyen; }
    public function isReussie(): bool { return $this->reussie; }
    public function getPersonne(): ?Personne { return $this->personne; }
}
