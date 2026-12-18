<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * filtres_liste_par_page : filtres, tri et regroupement laissés par une personne sur une liste,
 * retrouvés à la connexion suivante, sur tout poste (3.1.1, décidé le 18/12/2026).
 */
#[ORM\Entity]
#[ORM\UniqueConstraint(columns: ['personne_id', 'page'])]
class FiltreListe
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    /** @var array<string, mixed> */
    #[ORM\Column(type: 'json')]
    private array $valeurs = [];

    public function __construct(
        #[ORM\ManyToOne, ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Personne $personne,
        #[ORM\Column(length: 40)]
        private string $page,
    ) {
    }

    /** @return array<string, mixed> */
    public function getValeurs(): array { return $this->valeurs; }
    /** @param array<string, mixed> $v */
    public function setValeurs(array $v): static { $this->valeurs = $v; return $this; }
}
