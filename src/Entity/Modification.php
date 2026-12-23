<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * Journal des modifications (T1) : objet et champ modifiés, ancienne et nouvelle valeur, auteur, date.
 * Ne se modifie pas ; le nom de l'objet y reste tel qu'il était (UC-14 : « l'historique garde l'ancien nom »).
 * Données modification_objet, modification_valeurs et modification_auteur du dictionnaire.
 */
#[ORM\Entity]
#[ORM\Index(columns: ['objet', 'champ'])]
class Modification
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    private \DateTimeImmutable $date;

    public function __construct(
        #[ORM\ManyToOne, ORM\JoinColumn(onDelete: 'SET NULL')]
        private ?Personne $auteur,
        /** Clé de l'objet : cmp-1, dep-2, for-3… (FicheDroits::cle) */
        #[ORM\Column(length: 40)]
        private string $objet,
        /** Nom de l'objet au moment de la modification */
        #[ORM\Column(length: 150)]
        private string $nomObjet,
        #[ORM\Column(length: 60)]
        private string $champ,
        #[ORM\Column(type: 'text', nullable: true)]
        private ?string $avant = null,
        #[ORM\Column(type: 'text', nullable: true)]
        private ?string $apres = null,
        /** Année de travail : le journal d'une année est supprimé à sa clôture (11.1.4) ; vide pour ce qui n'est pas annuel */
        #[ORM\ManyToOne, ORM\JoinColumn(onDelete: 'CASCADE')]
        private ?Annee $annee = null,
    ) {
        $this->date = new \DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }
    public function getDate(): \DateTimeImmutable { return $this->date; }
    public function getAuteur(): ?Personne { return $this->auteur; }
    public function getObjet(): string { return $this->objet; }
    public function getNomObjet(): string { return $this->nomObjet; }
    public function getChamp(): string { return $this->champ; }
    public function getAvant(): ?string { return $this->avant; }
    public function getApres(): ?string { return $this->apres; }
    public function getAnnee(): ?Annee { return $this->annee; }
}
