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
        $code = $r && $r->hasSession() && $r->hasPreviousSession() ? $r->getSession()->get(self::CLE) : null;

        return ($code ? $this->em->getRepository(Annee::class)->findOneBy(['code' => $code]) : null) ?? $this->parDefaut();
    }

    public function exiger(): Annee
    {
        return $this->courante() ?? throw new NotFoundHttpException('Aucune année de travail.');
    }

    /** Ne vaut que pour la session (décidé le 29/11/2026). */
    public function choisir(Annee $a): void
    {
        $this->requetes->getSession()->set(self::CLE, $a->getCode());
    }
}
