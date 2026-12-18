<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Security\Core\User\UserInterface;

/** Personne connue de l'outil, par son identifiant CAS (0.1.1, login_cas). */
#[ORM\Entity]
#[ORM\UniqueConstraint(columns: ['login_cas'])]
class Personne implements UserInterface
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 120, nullable: true)]
    private ?string $courriel = null;

    #[ORM\Column]
    private bool $administrateur = false;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $derniereConnexion = null;

    public function __construct(
        #[ORM\Column(length: 50)]
        private string $loginCas,
        #[ORM\Column(length: 80)]
        private string $prenom,
        #[ORM\Column(length: 80)]
        private string $nom,
    ) {
    }

    public function getId(): ?int { return $this->id; }
    public function getLoginCas(): string { return $this->loginCas; }
    public function getPrenom(): string { return $this->prenom; }
    public function getNom(): string { return $this->nom; }
    /** « A. Durand » : nom court des en-têtes de la grille */
    public function getNomCourt(): string { return mb_substr($this->prenom, 0, 1) . '. ' . $this->nom; }
    public function getNomComplet(): string { return $this->prenom . ' ' . $this->nom; }
    public function getCourriel(): ?string { return $this->courriel; }
    public function setCourriel(?string $c): static { $this->courriel = $c; return $this; }
    public function isAdministrateur(): bool { return $this->administrateur; }
    public function setAdministrateur(bool $v): static { $this->administrateur = $v; return $this; }
    public function setDerniereConnexion(\DateTimeImmutable $d): static { $this->derniereConnexion = $d; return $this; }

    public function getUserIdentifier(): string { return $this->loginCas; }
    public function getRoles(): array { return $this->administrateur ? ['ROLE_USER', 'ROLE_ADMIN'] : ['ROLE_USER']; }
    public function eraseCredentials(): void {}
}
