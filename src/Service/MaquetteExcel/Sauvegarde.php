<?php

namespace App\Service\MaquetteExcel;

use App\Entity\Coefficient;
use App\Entity\ElementEtape;
use App\Entity\ElementMaquette;
use App\Entity\Etape;
use App\Entity\Maquette;
use App\Entity\ModuleElement;
use App\Entity\Partage;
use App\Entity\Promotion;
use App\Entity\Ue;
use App\Service\Refus;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Annulation d'un import en une fois (2.1.2) : les lignes de la base touchées par l'import, avant et après, gardées dans
 * ImportMaquette::etatAvant. Annuler remet les lignes d'avant, avec leurs identifiants ; ce que l'import n'a pas touché ne bouge pas.
 */
class Sauvegarde
{
    /** Dans l'ordre où les lignes se créent ; elles se suppriment dans l'ordre inverse. Table => [classe, colonne du parent => table] */
    private const TABLES = [
        'maquette' => [Maquette::class, []],
        'etape' => [Etape::class, []],
        'element_maquette' => [ElementMaquette::class, []],
        'partage' => [Partage::class, ['element_id' => 'element_maquette', 'etape_porteuse_id' => 'etape']],
        'ue' => [Ue::class, ['etape_id' => 'etape']],
        'element_etape' => [ElementEtape::class, ['etape_id' => 'etape', 'element_id' => 'element_maquette']],
        'coefficient' => [Coefficient::class, ['ue_id' => 'ue', 'element_id' => 'element_etape']],
        // code Apogée des modules de planification, qui suit celui de la maquette ; une année close n'en fait pas partie
        'module_element' => [ModuleElement::class, []],
    ];

    private readonly Connection $db;

    public function __construct(private readonly EntityManagerInterface $em)
    {
        $this->db = $em->getConnection();
    }

    /** Toutes les lignes de la maquette. @return array<string, array<int, array<string, mixed>>> table => id => ligne */
    public function photo(int $maquette): array
    {
        $etapes = 'SELECT id FROM etape WHERE maquette_id = :m';
        $ou = [
            'maquette' => 'id = :m',
            'etape' => 'maquette_id = :m',
            // une autre version peut avoir des éléments copiés de celle-ci : leur lien compte aussi
            'element_maquette' => 'maquette_id = :m OR copie_de_id IN (SELECT id FROM (SELECT id FROM element_maquette WHERE maquette_id = :m) x)',
            'partage' => 'element_id IN (SELECT id FROM element_maquette WHERE maquette_id = :m)',
            'ue' => "etape_id IN ($etapes)",
            'element_etape' => "etape_id IN ($etapes)",
            'coefficient' => "ue_id IN (SELECT id FROM ue WHERE etape_id IN ($etapes))",
            'module_element' => "element_id IN (SELECT id FROM element_maquette WHERE maquette_id = :m) AND module_id IN (SELECT o.id FROM module o JOIN annee a ON a.id = o.annee_id WHERE a.etat <> 'close')",
        ];
        $r = [];
        foreach ($ou as $table => $condition) {
            $r[$table] = array_column($this->db->fetchAllAssociative("SELECT * FROM $table WHERE $condition", ['m' => $maquette]), null, 'id');
        }

        return $r;
    }

    /** Ce qui a changé entre deux photos. @return array{avant: array<string, array<int, array<string, mixed>>>, apres: array<string, array<int, array<string, mixed>>>} */
    public function difference(array $avant, array $apres): array
    {
        $r = ['avant' => [], 'apres' => []];
        foreach (array_keys(self::TABLES) as $t) {
            foreach (array_keys(($avant[$t] ?? []) + ($apres[$t] ?? [])) as $id) {
                if (($avant[$t][$id] ?? null) != ($apres[$t][$id] ?? null)) {
                    foreach (['avant' => $avant, 'apres' => $apres] as $k => $photo) {
                        if (isset($photo[$t][$id])) {
                            $r[$k][$t][$id] = $photo[$t][$id];
                        }
                    }
                }
            }
        }

        return $r;
    }

    /** Lignes touchées par l'import et changées depuis : les annuler effacerait la saisie de quelqu'un (T1). */
    public function changeesDepuis(int $maquette, array $difference): int
    {
        $photo = $this->photo($maquette);
        $n = 0;
        foreach (self::TABLES as $t => [, $parents]) {
            foreach (array_keys(($difference['avant'][$t] ?? []) + ($difference['apres'][$t] ?? [])) as $id) {
                $n += ($difference['apres'][$t][$id] ?? null) != ($photo[$t][$id] ?? null) ? 1 : 0;
            }
            // étapes venues depuis dans un partage que l'import avait créé
            foreach ('element_etape' === $t ? $photo[$t] : [] as $id => $l) {
                $n += !isset($difference['apres'][$t][$id]) && $this->creee($difference, 'partage', (int) $l['partage_id']) ? 1 : 0;
            }
            // lignes ajoutées depuis sous une ligne que l'import avait créée
            foreach ($photo[$t] as $id => $l) {
                foreach (isset($difference['apres'][$t][$id]) ? [] : $parents as $colonne => $parent) {
                    if ($this->creee($difference, $parent, (int) $l[$colonne])) {
                        ++$n;
                        break;
                    }
                }
            }
        }

        return $n;
    }

    /** À appeler dans une transaction ; les entités en mémoire ne valent plus rien ensuite. */
    public function restaurer(int $maquette, array $difference): void
    {
        $this->refuserSiUtilise($difference);
        $photo = $this->photo($maquette);
        foreach (array_reverse(self::TABLES, true) as $t => [, $parents]) {
            foreach ($photo[$t] as $id => $l) {
                if ($this->creee($difference, $t, $id) || array_filter($parents, fn ($p, $c) => $this->creee($difference, $p, (int) $l[$c]), \ARRAY_FILTER_USE_BOTH)) {
                    if ('partage' === $t) {
                        $this->db->update('element_etape', ['partage_id' => null], ['partage_id' => $id]);
                    }
                    if ('element_maquette' === $t) {
                        $this->db->update($t, ['copie_de_id' => null], ['copie_de_id' => $id]);
                    }
                    $this->db->delete($t, ['id' => $id]);
                    unset($photo[$t][$id]);
                }
            }
        }
        // les numéros sont uniques : les libérer avant de les remettre
        $ailleurs = static fn (string $t, array $l) => 'element_maquette' === $t && (int) $l['maquette_id'] !== $maquette;
        foreach ($difference['avant']['element_maquette'] ?? [] as $id => $l) {
            if (!$ailleurs('element_maquette', $l)) {
                $this->db->update('element_maquette', ['code' => null], ['id' => $id]);
            }
        }
        foreach (array_keys(self::TABLES) as $t) {
            foreach ($difference['avant'][$t] ?? [] as $id => $l) {
                if ($ailleurs($t, $l)) { // élément d'une autre maquette, copié de celle-ci : seul son lien avait été perdu
                    $this->db->executeStatement('UPDATE element_maquette SET copie_de_id = :de WHERE id = :id AND copie_de_id IS NULL', ['de' => $l['copie_de_id'], 'id' => $id]);
                    continue;
                }
                if ('module_element' === $t && !isset($photo[$t][$id])) { // module supprimé, ou année close depuis
                    continue;
                }
                isset($photo[$t][$id]) ? $this->db->update($t, array_diff_key($l, ['id' => 0]), ['id' => $id]) : $this->db->insert($t, $l);
            }
        }
    }

    /** Une étape suivie par une promotion ou un élément rattaché à un module, créés par l'import, ne se retirent pas (2.1.5). */
    private function refuserSiUtilise(array $difference): void
    {
        foreach ([['etape', Promotion::class, 'etape', 'une promotion suit une étape créée par l\'import'], ['element_maquette', ModuleElement::class, 'element', 'un module de planification est rattaché à un élément créé par l\'import']] as [$t, $classe, $champ, $raison]) {
            $ids = array_keys(array_diff_key($difference['apres'][$t] ?? [], $difference['avant'][$t] ?? []));
            if ($ids && $this->em->createQuery("SELECT COUNT(x.id) FROM $classe x WHERE x.$champ IN (:ids)")->setParameter('ids', $ids)->getSingleScalarResult()) {
                throw new Refus("Cet import ne peut plus être annulé : $raison.");
            }
        }
    }

    private function creee(array $difference, string $table, int $id): bool
    {
        return isset($difference['apres'][$table][$id]) && !isset($difference['avant'][$table][$id]);
    }
}
