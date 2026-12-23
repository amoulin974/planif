<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * Rattachement qu'avait une formation une année passée (1.1.6) : écrit quand elle change de rattachement,
 * pour que les services, les paiements et les droits des années passées restent à l'ancien département.
 */
#[ORM\Entity]
#[ORM\UniqueConstraint(columns: ['formation_id', 'annee_id'])]
class RattachementPasse
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    public function __construct(
        #[ORM\ManyToOne(inversedBy: 'rattachementsPasses'), ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Formation $formation,
        #[ORM\ManyToOne, ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Annee $annee,
        #[ORM\ManyToOne, ORM\JoinColumn(nullable: false)]
        private Composante $composante,
        #[ORM\ManyToOne]
        private ?Departement $departement = null,
    ) {
    }

    public function getId(): ?int { return $this->id; }
    public function getFormation(): Formation { return $this->formation; }
    public function getAnnee(): Annee { return $this->annee; }
    public function getComposante(): Composante { return $this->composante; }
    public function getDepartement(): ?Departement { return $this->departement; }
}
