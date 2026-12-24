<?php

namespace App\Controller;

use App\Entity\Departement;
use App\Entity\Personne;
use App\Service\AnneeTravail;
use App\Service\Droits;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Personne sans droit ni module (UC-10, variante ; 0.1.2) : rien d'autre n'est montré, seulement à qui s'adresser. */
class AccesController extends AbstractController
{
    #[Route('/pas-encore-acces', name: 'pas_encore_acces', methods: ['GET'])]
    public function pasEncoreAcces(EntityManagerInterface $em, Droits $droits, AnneeTravail $annees): Response
    {
        /** @var Personne $moi */
        $moi = $this->getUser();
        $annee = $annees->courante();
        if ($annee && $droits->aUnAcces($moi, $annee)) {
            return $this->redirectToRoute('accueil');
        }
        // décidé le 22/12/2026 : les responsables de département ; même message quand un accès a été retiré
        $responsables = array_values(array_filter(
            $em->getRepository(Departement::class)->findBy([], ['nom' => 'ASC']),
            static fn (Departement $d) => null !== $d->getResponsable(),
        ));

        return $this->render('acces/pas_encore.html.twig', ['departements' => $responsables, 'annee' => $annee, 'autres' => $droits->anneesAccessibles($moi)], new Response('', 403));
    }
}
