<?php

namespace App\Controller;

use App\Entity\Personne;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class ConnexionController extends AbstractController
{
    /** GET : page de connexion ; le POST est traité par ConnexionDemoAuthenticator */
    #[Route('/connexion', name: 'connexion', methods: ['GET', 'POST'])]
    public function connexion(EntityManagerInterface $em, #[Autowire('%env(bool:APP_DEMO)%')] bool $demo): Response
    {
        if ($this->getUser()) {
            return $this->redirectToRoute('modules');
        }

        return $this->render('securite/connexion.html.twig', [
            'personnes' => $demo ? $em->getRepository(Personne::class)->findBy([], ['nom' => 'ASC']) : [],
        ]);
    }

    #[Route('/deconnexion', name: 'deconnexion', methods: ['GET'])]
    public function deconnexion(): never
    {
        throw new \LogicException('Interceptée par le pare-feu.');
    }
}
