<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * Personne connue de l'outil, par son identifiant (0.1.1, login_cas) : celui du CAS de l'université,
 * ou celui d'un compte local quand la personne a un mot de passe (connexion locale, tant que le CAS n'est pas joignable).
 */
#[ORM\Entity]
#[ORM\UniqueConstraint(columns: ['login_cas'])]
#[ORM\UniqueConstraint(columns: ['identifiant_rh'])]
#[ORM\UniqueConstraint(columns: ['code_hyperplanning'])]
class Personne implements UserInterface, PasswordAuthenticatedUserInterface
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 120, nullable: true)]
    private ?string $courriel = null;

    #[ORM\Column]
    private bool $administrateur = false;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $derniereConnexion = null;

    /** Empreinte du mot de passe du compte local (jamais le mot de passe lui-même) ; vide : pas de connexion locale. */
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $motDePasse = null;

    /** identifiant_rh : obligatoire pour une personne sans compte CAS (1.4.3) */
    #[ORM\Column(length: 30, nullable: true)]
    private ?string $identifiantRh = null;

    #[ORM\Column(length: 20, nullable: true)]
    private ?string $telephone = null;

    /** code_hyperplanning_personne : un seul, pour toutes les années */
    #[ORM\Column(length: 30, nullable: true)]
    private ?string $codeHyperplanning = null;

    public function __construct(
        /** Vide pour un vacataire extérieur sans compte : il ne se connecte pas (1.4.3) */
        #[ORM\Column(length: 50, nullable: true)]
        private ?string $loginCas,
        #[ORM\Column(length: 80)]
        private string $prenom,
        #[ORM\Column(length: 80)]
        private string $nom,
    ) {
    }

    public function getId(): ?int { return $this->id; }
    public function getLoginCas(): ?string { return $this->loginCas; }
    /** Seulement quand il manque : il ne se modifie pas et ne s'enlève jamais (1.4.3, 1.4.4) */
    public function setLoginCas(string $v): static { $this->loginCas ??= $v; return $this; }
    public function getPrenom(): string { return $this->prenom; }
    public function getNom(): string { return $this->nom; }
    public function setPrenom(string $v): static { $this->prenom = $v; return $this; }
    public function setNom(string $v): static { $this->nom = $v; return $this; }
    public function getIdentifiantRh(): ?string { return $this->identifiantRh; }
    public function setIdentifiantRh(?string $v): static { $this->identifiantRh = $v; return $this; }
    public function getTelephone(): ?string { return $this->telephone; }
    public function setTelephone(?string $v): static { $this->telephone = $v; return $this; }
    public function getCodeHyperplanning(): ?string { return $this->codeHyperplanning; }
    public function setCodeHyperplanning(?string $v): static { $this->codeHyperplanning = $v; return $this; }
    /** « A. Durand » : nom court des en-têtes de la grille */
    public function getNomCourt(): string { return mb_substr($this->prenom, 0, 1) . '. ' . $this->nom; }
    public function getNomComplet(): string { return $this->prenom . ' ' . $this->nom; }
    public function getCourriel(): ?string { return $this->courriel; }
    public function setCourriel(?string $c): static { $this->courriel = $c; return $this; }
    public function isAdministrateur(): bool { return $this->administrateur; }
    public function setAdministrateur(bool $v): static { $this->administrateur = $v; return $this; }
    public function getPassword(): ?string { return $this->motDePasse; }
    public function setMotDePasse(?string $empreinte): static { $this->motDePasse = $empreinte; return $this; }
    public function setDerniereConnexion(\DateTimeImmutable $d): static { $this->derniereConnexion = $d; return $this; }

    public function getUserIdentifier(): string { return $this->loginCas ?? throw new \LogicException('Personne sans compte.'); }
    public function getRoles(): array { return $this->administrateur ? ['ROLE_USER', 'ROLE_ADMIN'] : ['ROLE_USER']; }
    public function eraseCredentials(): void {}
}
