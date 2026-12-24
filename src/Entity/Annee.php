<?php

namespace App\Entity;

use App\Enum\EtatAnnee;
use Doctrine\ORM\Mapping as ORM;

/** Année universitaire (code_annee, AAAA-AAAA) : toutes les données annuelles s'y rattachent (T2). */
#[ORM\Entity]
#[ORM\UniqueConstraint(columns: ['code'])]
class Annee
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    /** semaines_ajoutees_annee : à la fin, seules à pouvoir se retirer (1.3.1) */
    #[ORM\Column]
    private int $semainesAjoutees = 0;

    public function __construct(
        #[ORM\Column(length: 9)]
        private string $code,
        #[ORM\Column]
        private bool $parDefaut = false,
        /** premier_lundi_annee */
        #[ORM\Column(type: 'date_immutable')]
        private ?\DateTimeImmutable $premierLundi = null,
        /** nombre_semaines_annee, semaines ajoutées comprises */
        #[ORM\Column]
        private int $nombreSemaines = 52,
        #[ORM\Column(length: 20, enumType: EtatAnnee::class)]
        private EtatAnnee $etat = EtatAnnee::Active,
    ) {
        // à défaut, le lundi de la semaine du 1er septembre
        $this->premierLundi ??= (new \DateTimeImmutable(substr($code, 0, 4) . '-09-01'))->modify('monday this week');
    }

    public function getId(): ?int { return $this->id; }
    public function getCode(): string { return $this->code; }
    public function isParDefaut(): bool { return $this->parDefaut; }
    public function setParDefaut(bool $v): static { $this->parDefaut = $v; return $this; }
    public function getPremierLundi(): \DateTimeImmutable { return $this->premierLundi; }
    public function setPremierLundi(\DateTimeImmutable $d): static { $this->premierLundi = $d; return $this; }
    public function getNombreSemaines(): int { return $this->nombreSemaines; }
    public function setNombreSemaines(int $n): static { $this->nombreSemaines = $n; return $this; }
    public function getSemainesAjoutees(): int { return $this->semainesAjoutees; }
    public function setSemainesAjoutees(int $n): static { $this->semainesAjoutees = $n; return $this; }
    public function getEtat(): EtatAnnee { return $this->etat; }
    public function setEtat(EtatAnnee $e): static { $this->etat = $e; return $this; }
    public function isClose(): bool { return EtatAnnee::Close === $this->etat; }

    /** Lundis de l'année, dans l'ordre. @return list<\DateTimeImmutable> */
    public function getLundis(): array
    {
        return array_map(fn (int $i) => $this->premierLundi->modify("+$i weeks"), range(0, $this->nombreSemaines - 1));
    }

    /** Dernier dimanche de l'année. */
    public function getFin(): \DateTimeImmutable { return $this->premierLundi->modify('+' . (7 * $this->nombreSemaines - 1) . ' days'); }
}
