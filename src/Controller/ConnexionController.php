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
    /** GET : page de connexion ; le POST est traité par ConnexionLocaleAuthenticator (compte local) ou ConnexionDemoAuthenticator */
    #[Route('/connexion', name: 'connexion', methods: ['GET', 'POST'])]
    public function connexion(EntityManagerInterface $em, Droits $droits, #[Autowire('%env(bool:APP_DEMO)%')] bool $demo, #[Autowire('%env(bool:APP_CAS)%')] bool $cas): Response
    {
        if ($this->getUser()) {
            return $this->redirectToRoute('accueil');
        }
        // une personne sans compte (identifiant RH seulement) ne se connecte pas (1.4.3)
        $personnes = $demo ? array_values(array_filter($em->getRepository(Personne::class)->findBy([], ['nom' => 'ASC']), static fn (Personne $p) => null !== $p->getLoginCas())) : [];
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

        return $this->render('securite/connexion.html.twig', ['personnes' => $personnes, 'roles' => $roles, 'cas' => $cas]);
    }

    /** Connexion par le CAS de l'université (0.1.1) : désactivée tant que le CAS n'est pas joignable (APP_CAS=0). */
    #[Route('/connexion/cas', name: 'connexion_cas', methods: ['GET'])]
    public function cas(#[Autowire('%env(bool:APP_CAS)%')] bool $cas): Response
    {
        $this->addFlash('erreur', $cas
            ? "La connexion par le CAS de l'université n'est pas encore branchée : utilisez un compte local."
            : "La connexion par le CAS de l'université est désactivée sur ce serveur : utilisez un compte local.");

        return $this->redirectToRoute('connexion');
    }

    #[Route('/deconnexion', name: 'deconnexion', methods: ['GET'])]
    public function deconnexion(): never
    {
        throw new \LogicException('Interceptée par le pare-feu.');
    }
}
