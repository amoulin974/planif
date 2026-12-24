<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * Commentaire d'une semaine pour toute la composante (1.3.5) ; celui d'une promotion est SemainePromotion::note.
 */
#[ORM\Entity]
#[ORM\UniqueConstraint(columns: ['annee_id', 'composante_id', 'lundi'])]
class CommentaireSemaine
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    public function __construct(
        #[ORM\ManyToOne, ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Annee $annee,
        #[ORM\ManyToOne, ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Composante $composante,
        #[ORM\Column(type: 'date_immutable')]
        private \DateTimeImmutable $lundi,
        #[ORM\Column(length: 255)]
        private string $texte,
    ) {
    }

    public function getId(): ?int { return $this->id; }
    public function getAnnee(): Annee { return $this->annee; }
    public function setAnnee(Annee $v): static { $this->annee = $v; return $this; }
    public function getComposante(): Composante { return $this->composante; }
    public function setComposante(Composante $v): static { $this->composante = $v; return $this; }
    public function getLundi(): \DateTimeImmutable { return $this->lundi; }
    public function setLundi(\DateTimeImmutable $v): static { $this->lundi = $v; return $this; }
    public function getTexte(): string { return $this->texte; }
    public function setTexte(string $v): static { $this->texte = $v; return $this; }
}
