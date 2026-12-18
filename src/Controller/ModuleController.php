<?php

namespace App\Controller;

use App\Entity\Annee;
use App\Entity\Module;
use App\Entity\Personne;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Liste des modules (UC-34 ; 3.1.1, 3.1.3). Première version : les filtres arrivent dans l'étape suivante. */
class ModuleController extends AbstractController
{
    #[Route('/', name: 'accueil', methods: ['GET'])]
    public function accueil(): Response
    {
        return $this->redirectToRoute('modules');
    }

    #[Route('/modules', name: 'modules', methods: ['GET'])]
    public function liste(Request $request, EntityManagerInterface $em): Response
    {
        /** @var Personne $moi */
        $moi = $this->getUser();
        $annee = $em->getRepository(Annee::class)->findOneBy(['parDefaut' => true]);
        $modules = $em->getRepository(Module::class)->createQueryBuilder('m')
            ->leftJoin('m.promotions', 'p')->addSelect('p')
            ->leftJoin('m.enseignants', 'e')->addSelect('e')
            ->leftJoin('e.personne', 'pe')->addSelect('pe')
            ->where('m.annee = :annee')->setParameter('annee', $annee)
            ->orderBy('m.nomUsuel')
            ->getQuery()->getResult();
        $mes = $request->query->getBoolean('mes');
        if ($mes) {
            $modules = array_values(array_filter($modules, static fn (Module $m) => $m->estEnseignant($moi)));
        }

        return $this->render('module/liste.html.twig', ['modules' => $modules, 'annee' => $annee, 'mes' => $mes]);
    }
}
