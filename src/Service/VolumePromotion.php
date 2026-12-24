<?php

namespace App\Service;

use App\Entity\Promotion;
use App\Entity\VolumeMaximal;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Volume horaire maximal par semaine d'une promotion (1.2.5) : sa valeur propre (VolumeMaximal, nœud pro-ID), sinon celle du
 * niveau au-dessus, formation › département › composante, 33 h par défaut (R2). Promotion::volumeMaximal garde le résultat.
 */
class VolumePromotion
{
    private const DEFAUT = 33.0;

    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    public function propre(Promotion $p): ?float
    {
        return $this->saisi($p, 'pro-' . $p->getId())?->getValeur();
    }

    /** Valeur héritée et niveau d'où elle vient. @return array{0: float, 1: string} */
    public function herite(Promotion $p): array
    {
        $f = $p->getFormation();
        foreach (array_filter([$f, $f->getDepartementEn($p->getAnnee()), $f->getComposanteEn($p->getAnnee())]) as $n) {
            if ($v = $this->saisi($p, FicheDroits::cle($n))) {
                return [$v->getValeur(), FicheDroits::nom($n)];
            }
        }

        return [self::DEFAUT, 'valeur par défaut'];
    }

    /** Fixe la valeur propre de la promotion, ou la retire (null) : elle hérite alors du dessus. Sans flush. */
    public function fixer(Promotion $p, ?float $valeur): void
    {
        $v = $this->saisi($p, 'pro-' . $p->getId());
        if (null === $valeur) {
            if ($v) {
                $this->em->remove($v);
            }
        } elseif ($v) {
            $v->setValeur($valeur);
        } else {
            $this->em->persist(new VolumeMaximal($p->getAnnee(), 'pro-' . $p->getId(), (string) $valeur));
        }
        $p->setVolumeMaximal($valeur ?? $this->herite($p)[0]);
    }

    private function saisi(Promotion $p, string $noeud): ?VolumeMaximal
    {
        return $this->em->getRepository(VolumeMaximal::class)->findOneBy(['annee' => $p->getAnnee(), 'noeud' => $noeud]);
    }
}
