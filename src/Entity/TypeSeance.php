<?php

namespace App\Entity;

use App\Enum\NatureSeance;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

/**
 * Type de séance d'un module : triplet (type, durée, découpage) (3.4.2, 18/12/2026), avec sa salle par défaut (3.4.3)
 * et, pour un module commun, la case « Réunir les promotions » (3.4.6).
 */
#[ORM\Entity]
class TypeSeance
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    /** reunir_promotions_type : oui d'office pour le CM et le contrôle */
    #[ORM\Column]
    private bool $reunirPromotions;

    /** @var Collection<int, TypeSeanceDecoupage> un découpage choisi par promotion du module */
    #[ORM\OneToMany(targetEntity: TypeSeanceDecoupage::class, mappedBy: 'typeSeance', cascade: ['persist'], orphanRemoval: true)]
    private Collection $decoupages;

    public function __construct(
        #[ORM\ManyToOne(inversedBy: 'typesSeance'), ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Module $module,
        #[ORM\Column(enumType: NatureSeance::class)]
        private NatureSeance $nature,
        /** duree_seance_type, en heures */
        #[ORM\Column(type: 'decimal', precision: 4, scale: 2)]
        private string $duree,
        #[ORM\ManyToOne, ORM\JoinColumn(nullable: false)]
        private TypeSalle $salleParDefaut,
        #[ORM\Column]
        private int $rang = 0,
    ) {
        $this->reunirPromotions = $nature->reunieParDefaut();
        $this->decoupages = new ArrayCollection();
    }

    public function getId(): ?int { return $this->id; }
    public function getModule(): Module { return $this->module; }
    public function getNature(): NatureSeance { return $this->nature; }
    public function getDuree(): float { return (float) $this->duree; }
    public function setDuree(float $d): static { $this->duree = (string) $d; return $this; }
    public function getSalleParDefaut(): TypeSalle { return $this->salleParDefaut; }
    public function setSalleParDefaut(TypeSalle $s): static { $this->salleParDefaut = $s; return $this; }
    public function isReunirPromotions(): bool { return $this->reunirPromotions; }
    public function setReunirPromotions(bool $v): static { $this->reunirPromotions = $v; return $this; }
    public function getRang(): int { return $this->rang; }

    /** @return Collection<int, TypeSeanceDecoupage> */
    public function getDecoupages(): Collection { return $this->decoupages; }

    public function choisirDecoupage(Promotion $p, Decoupage $d): static
    {
        foreach ($this->decoupages as $x) {
            if ($x->getPromotion() === $p) {
                $x->setDecoupage($d);

                return $this;
            }
        }
        $this->decoupages->add(new TypeSeanceDecoupage($this, $p, $d));

        return $this;
    }

    public function decoupagePour(Promotion $p): ?Decoupage
    {
        foreach ($this->decoupages as $x) {
            if ($x->getPromotion()->getId() === $p->getId()) {
                return $x->getDecoupage();
            }
        }

        return null;
    }

    /**
     * nombre_groupes_type : somme des groupes des découpages (promotions additionnées) ou leur maximum (réunies) ;
     * null si une promotion n'a pas encore de découpage choisi (bloque l'export).
     */
    public function getNombreGroupes(): ?int
    {
        $n = [];
        foreach ($this->module->getPromotions() as $p) {
            $d = $this->decoupagePour($p);
            if (null === $d) {
                return null;
            }
            $n[] = $d->getGroupes()->count();
        }
        if (!$n) {
            return null;
        }

        return $this->reunirPromotions && \count($n) > 1 ? max($n) : array_sum($n);
    }

    /** « TP 3 h » ; le découpage s'ajoute quand un autre type du module a le même couple (« TP 3 h · dangereux ») */
    public function getLibelle(): string
    {
        $h = rtrim(rtrim(number_format($this->getDuree(), 2, ',', ''), '0'), ',');
        $lib = $this->nature->value . ' ' . $h . ' h';
        foreach ($this->module->getTypesSeance() as $autre) {
            if ($autre !== $this && $autre->getNature() === $this->nature && $autre->getDuree() === $this->getDuree()) {
                $p = $this->module->getPromotions()->first();
                $d = $p ? $this->decoupagePour($p)?->getNom() : null;
                if ($d) {
                    $court = str_starts_with(mb_strtolower($d), mb_strtolower($this->nature->value) . ' ') ? mb_substr($d, mb_strlen($this->nature->value) + 1) : $d;
                    $lib .= ' · ' . $court;
                }
                break;
            }
        }

        return $lib;
    }
}
