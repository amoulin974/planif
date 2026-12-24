<?php

namespace App\Security;

use App\Entity\JournalConnexion;
use App\Entity\Personne;
use Doctrine\ORM\EntityManagerInterface;

/** Écrit chaque connexion réussie ou refusée au journal, et en retire celles de plus de douze mois. */
class TraceConnexions
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    public function noter(string $identifiant, string $moyen, bool $reussie, ?Personne $p = null): void
    {
        // caractères de contrôle et octets illisibles retirés : l'identifiant vient d'une page publique
        $propre = mb_substr((string) preg_replace('/[^\x20-\x7E]/', '?', $identifiant), 0, 50);
        $this->em->persist(new JournalConnexion($propre, $moyen, $reussie, $p));
        $this->em->flush();
        $this->em->createQuery('DELETE FROM ' . JournalConnexion::class . ' j WHERE j.date < :d')->execute(['d' => new \DateTimeImmutable('-12 months')]);
    }
}
