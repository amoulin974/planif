<?php

namespace App\Service;

use App\Entity\Annee;
use App\Entity\Formation;
use App\Entity\Maquette;
use App\Entity\Modification;
use App\Entity\Personne;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

/** Droit d'écrire, transaction, conflit (T1) et journal, communs à tout ce qui modifie une maquette. */
class JournalMaquette
{
    public function __construct(private readonly EntityManagerInterface $em, private readonly Droits $droits)
    {
    }

    public function peutEcrire(Personne $moi, Annee $a, Formation $f): bool
    {
        return !$a->isClose() && $this->droits->surNoeud($moi, $a, $f, true);
    }

    public function exigerEcriture(Personne $moi, Annee $a, Formation $f): void
    {
        if ($a->isClose()) {
            throw new Refus('L\'année ' . $a->getCode() . ' est close : rien ne s\'y modifie.', 403);
        }
        if (!$this->droits->surNoeud($moi, $a, $f, true)) {
            throw new Refus('Vous n\'avez pas la modification sur ' . $f->getNom() . '.', 403);
        }
    }

    /**
     * Exécute une écriture dans une transaction. La maquette est verrouillée : deux enregistrements au même moment passent l'un après l'autre,
     * et le second voit ce que le premier a écrit.
     *
     * @template T
     *
     * @param callable(Maquette): T $action
     *
     * @return T
     */
    public function transaction(Personne $moi, Annee $a, Maquette $m, callable $action): mixed
    {
        $this->exigerEcriture($moi, $a, $m->getFormation());
        $cx = $this->em->getConnection();
        $cx->beginTransaction();
        try {
            $this->em->refresh($m, LockMode::PESSIMISTIC_WRITE);
            $r = $action($m);
            $this->em->flush();
            $cx->commit();
        } catch (\Throwable $e) {
            $cx->rollBack();
            throw $e instanceof UniqueConstraintViolationException ? new Refus('Quelqu\'un vient d\'enregistrer la même chose : rechargez la page.', 409) : $e;
        }

        return $r;
    }

    public function noter(Personne $moi, string $objet, string $nom, string $champ, ?string $avant, ?string $apres): void
    {
        $this->em->persist(new Modification($moi, $objet, mb_substr($nom, 0, 150), mb_substr($champ, 0, 60), $avant, $apres));
    }

    /** La valeur enregistrée n'est plus celle que l'écran montrait : on ne l'écrase pas en silence. */
    public function sansEcraser(string $objet, string $champ, string $avant, string $actuel, ?string $affiche = null): void
    {
        if ($avant !== $actuel) {
            $qui = $this->em->getRepository(Modification::class)->findOneBy(['objet' => $objet, 'champ' => $champ], ['id' => 'DESC'])?->getAuteur()?->getNomComplet();
            throw new Refus('Modifié entre-temps' . ($qui ? " par $qui" : '') . '.', 409, ['champ' => $champ, 'actuel' => $actuel, 'actuelNom' => $affiche ?? $actuel]);
        }
    }

    /** Pour comparer des noms et des numéros sans tenir compte des majuscules ni des accents, comme MariaDB. */
    public static function plat(string $t): string
    {
        return trim((string) transliterator_transliterate('Any-Latin; Latin-ASCII; Lower()', $t));
    }
}
