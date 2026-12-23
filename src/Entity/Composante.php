<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/** Composante (IUT) : sommet de l'organisation (1.1.6) ; porte les réglages par défaut des écrans. */
#[ORM\Entity]
class Composante
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 120)]
    private string $nom;

    /** filtre_mes_modules_par_defaut : à la première visite seulement (3.1.3) */
    #[ORM\Column]
    private bool $filtreMesModulesParDefaut = false;

    /** afficher_salles_par_defaut (3.5.7) */
    #[ORM\Column]
    private bool $afficherSallesParDefaut = false;

    /** afficher_remarques_pedagogiques_par_defaut (3.5.7) */
    #[ORM\Column]
    private bool $afficherRemarquesPedagogiquesParDefaut = true;

    /** Archivé (1.1.6) : n'est plus proposé, ses années passées restent consultables ; on ne supprime pas */
    #[ORM\Column]
    private bool $archive = false;

    public function __construct(string $nom)
    {
        $this->nom = $nom;
    }

    public function getId(): ?int { return $this->id; }
    public function getNom(): string { return $this->nom; }
    public function setNom(string $n): static { $this->nom = $n; return $this; }
    public function isArchive(): bool { return $this->archive; }
    public function setArchive(bool $v): static { $this->archive = $v; return $this; }
    public function isFiltreMesModulesParDefaut(): bool { return $this->filtreMesModulesParDefaut; }
    public function setFiltreMesModulesParDefaut(bool $v): static { $this->filtreMesModulesParDefaut = $v; return $this; }
    public function isAfficherSallesParDefaut(): bool { return $this->afficherSallesParDefaut; }
    public function isAfficherRemarquesPedagogiquesParDefaut(): bool { return $this->afficherRemarquesPedagogiquesParDefaut; }
}
