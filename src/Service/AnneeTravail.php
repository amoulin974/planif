<?php

namespace App\Service;

use App\Entity\Annee;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** Année sur laquelle travaille la personne (11.1.3) : celle choisie pour la session, sinon l'année par défaut (11.1.5). Seule source de l'année pour tous les écrans. */
class AnneeTravail
{
    private const CLE = 'annee_travail';

    public function __construct(private readonly EntityManagerInterface $em, private readonly RequestStack $requetes)
    {
    }

    public function parDefaut(): ?Annee
    {
        return $this->em->getRepository(Annee::class)->findOneBy(['parDefaut' => true]);
    }

    public function courante(): ?Annee
    {
        $r = $this->requetes->getMainRequest();
        $session = $r && $r->hasSession() && $r->hasPreviousSession() ? $r->getSession() : null;
        $code = $session?->get(self::CLE);
        $annee = $code ? $this->em->getRepository(Annee::class)->findOneBy(['code' => $code]) : null;
        if (!$annee && $annee = $this->parDefaut()) {
            // retenue pour la session : une nouvelle année par défaut (11.1.5) ne vaut qu'à la connexion suivante,
            // jamais au milieu du travail de quelqu'un
            $session?->set(self::CLE, $annee->getCode());
        }

        return $annee;
    }

    public function exiger(): Annee
    {
        return $this->courante() ?? throw new NotFoundHttpException('Aucune année de travail.');
    }

    /** Année changée dans un autre onglet : on n'écrit pas dans une année que l'écran ne montre pas. */
    public function exigerAffichee(string $code): void
    {
        $a = $this->exiger();
        if ($a->getCode() !== $code) {
            throw new Refus('Vous travaillez maintenant sur ' . $a->getCode() . ' : rechargez la page.', 409);
        }
    }

    /** Ne vaut que pour la session (décidé le 29/11/2026). */
    public function choisir(Annee $a): void
    {
        $this->requetes->getSession()->set(self::CLE, $a->getCode());
    }
}
