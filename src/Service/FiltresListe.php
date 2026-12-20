<?php

namespace App\Service;

use App\Entity\FiltreListe;
use App\Entity\Personne;
use Doctrine\ORM\EntityManagerInterface;

/**
 * filtres_liste_par_page (3.1.1, décidé le 18/12/2026) : les filtres, le tri et le regroupement d'une liste
 * sont enregistrés pour chaque personne et chaque page, et retrouvés à la connexion suivante, sur tout poste.
 * Une valeur devenue invalide est écartée et signalée ; l'année n'en fait pas partie.
 */
class FiltresListe
{
    /** filtres reconnus et leur valeur par défaut */
    public const DEFAUTS = ['mes' => false, 'texte' => '', 'perimetre' => '', 'promo' => '', 'parcours' => '', 'nature' => '', 'pole' => '', 'groupe' => '', 'tri' => 'code', 'sens' => 1];
    public const TRIS = ['code', 'nom', 'promos', 'nature', 'pole', 'ens', 'heures', 'lecture'];

    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    /**
     * @param array<string, list<array{valeur: string, libelle: string}>> $options valeurs possibles de chaque liste
     *
     * @return array{0: array<string, mixed>, 1: list<string>, 2: bool} valeurs, libellés des valeurs écartées, première visite
     */
    public function charger(Personne $p, string $page, array $options, bool $mesParDefaut): array
    {
        $f = $this->em->getRepository(FiltreListe::class)->findOneBy(['personne' => $p, 'page' => $page]);
        $valeurs = self::DEFAUTS;
        if (!$f) {
            $valeurs['mes'] = $mesParDefaut; // première visite : réglage de la composante (3.1.3)

            return [$valeurs, [], true];
        }
        $ecartees = [];
        foreach ($f->getValeurs() as $cle => $v) {
            if (!\array_key_exists($cle, self::DEFAUTS)) {
                continue;
            }
            if (isset($options[$cle]) && '' !== $v && !\in_array($v, array_column($options[$cle], 'valeur'), true)) {
                $ecartees[] = (string) $v;
                continue;
            }
            $valeurs[$cle] = $v;
        }

        return [$this->nettoyer($valeurs), $ecartees, false];
    }

    /** @param array<string, mixed> $valeurs */
    public function enregistrer(Personne $p, string $page, array $valeurs): void
    {
        $f = $this->em->getRepository(FiltreListe::class)->findOneBy(['personne' => $p, 'page' => $page]) ?? new FiltreListe($p, $page);
        $f->setValeurs($this->nettoyer($valeurs));
        $this->em->persist($f);
        $this->em->flush();
    }

    /**
     * @param array<string, mixed> $v
     *
     * @return array<string, mixed>
     */
    private function nettoyer(array $v): array
    {
        $r = [];
        foreach (self::DEFAUTS as $cle => $defaut) {
            $x = $v[$cle] ?? $defaut;
            $r[$cle] = match (true) {
                \is_bool($defaut) => (bool) $x,
                \is_int($defaut) => (int) $x >= 0 ? 1 : -1,
                default => mb_substr(trim((string) $x), 0, 80),
            };
        }
        if (!\in_array($r['tri'], self::TRIS, true)) {
            $r['tri'] = 'code';
        }

        return $r;
    }
}
