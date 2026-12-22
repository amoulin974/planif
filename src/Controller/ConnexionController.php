<?php

namespace App\Controller;

use App\Entity\Annee;
use App\Entity\Personne;
use App\Service\Droits;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class ConnexionController extends AbstractController
{
    /** GET : page de connexion ; le POST est traité par ConnexionDemoAuthenticator */
    #[Route('/connexion', name: 'connexion', methods: ['GET', 'POST'])]
    public function connexion(EntityManagerInterface $em, Droits $droits, #[Autowire('%env(bool:APP_DEMO)%')] bool $demo): Response
    {
        if ($this->getUser()) {
            return $this->redirectToRoute('accueil');
        }
        $personnes = $demo ? $em->getRepository(Personne::class)->findBy([], ['nom' => 'ASC']) : [];
        $annee = $em->getRepository(Annee::class)->findOneBy(['parDefaut' => true]);
        // démonstration : le rôle de chaque personne fictive, d'après ses droits
        $roles = [];
        foreach ($annee ? $personnes : [] as $p) {
            $roles[$p->getLoginCas()] = match (true) {
                $p->isAdministrateur() => 'administration',
                $droits->modifieUneFormation($p, $annee) => 'responsable de département',
                !$droits->aUnAcces($p, $annee) => "sans accès pour l'instant",
                [] !== array_filter($droits->affectations($p, $annee), static fn ($x) => $x->isModification()) => 'responsable de pôle',
                [] === $em->getRepository(\App\Entity\EnseignantModule::class)->findBy(['personne' => $p], null, 1) => 'consultation (direction)',
                default => 'enseignant',
            };
        }

        return $this->render('securite/connexion.html.twig', ['personnes' => $personnes, 'roles' => $roles]);
    }

    #[Route('/deconnexion', name: 'deconnexion', methods: ['GET'])]
    public function deconnexion(): never
    {
        throw new \LogicException('Interceptée par le pare-feu.');
    }
}
