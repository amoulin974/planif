<?php

namespace App\Controller;

use App\Entity\Annee;
use App\Entity\Module;
use App\Entity\Personne;
use App\Service\FiltresListe;
use App\Service\GrilleModule;
use App\Service\ListeModules;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Liste des modules (UC-34 ; 3.1.1, 3.1.3) et écran d'un module (UC-4, à venir). */
class ModuleController extends AbstractController
{
    private const PAGE = 'modules';

    #[Route('/', name: 'accueil', methods: ['GET'])]
    public function accueil(): Response
    {
        return $this->redirectToRoute('modules');
    }

    #[Route('/modules', name: 'modules', methods: ['GET'])]
    public function liste(EntityManagerInterface $em, ListeModules $liste, FiltresListe $filtres): Response
    {
        /** @var Personne $moi */
        $moi = $this->getUser();
        $annee = $this->annee($em);
        $options = $liste->options($annee);
        $composante = $em->getRepository(\App\Entity\Composante::class)->findOneBy([]);
        [$valeurs, $ecartees, $premiere] = $filtres->charger($moi, self::PAGE, $options, $composante?->isFiltreMesModulesParDefaut() ?? false);

        return $this->render('module/liste.html.twig', [
            'annee' => $annee,
            'lignes' => $liste->lignes($annee, $moi),
            'options' => $options,
            'filtres' => $valeurs,
            'ecartees' => $ecartees,
            'premiere' => $premiere,
        ]);
    }

    /** Enregistre les filtres de la liste à chaque changement (appel du navigateur) */
    #[Route('/modules/filtres', name: 'modules_filtres', methods: ['POST'])]
    public function enregistrerFiltres(Request $request, FiltresListe $filtres): JsonResponse
    {
        if (!$this->isCsrfTokenValid('filtres', (string) $request->headers->get('X-Jeton'))) {
            return new JsonResponse(['erreur' => 'Jeton invalide : rechargez la page.'], 403);
        }
        $valeurs = json_decode($request->getContent(), true);
        if (!\is_array($valeurs)) {
            return new JsonResponse(['erreur' => 'Données illisibles.'], 400);
        }
        /** @var Personne $moi */
        $moi = $this->getUser();
        $filtres->enregistrer($moi, self::PAGE, $valeurs);

        return new JsonResponse(['ok' => true]);
    }

    /** Écran d'un module (UC-4) : entête et grille, en lecture pour l'instant ; la saisie arrive à l'étape suivante. */
    #[Route('/modules/{id}', name: 'module', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function voir(#[MapEntity] Module $module, ListeModules $liste, GrilleModule $grille): Response
    {
        /** @var Personne $moi */
        $moi = $this->getUser();

        return $this->render('module/voir.html.twig', [
            'module' => $module,
            'lecture' => $liste->lectureSeule($module, $moi),
            'g' => $grille->construire($module),
        ]);
    }

    private function annee(EntityManagerInterface $em): Annee
    {
        return $em->getRepository(Annee::class)->findOneBy(['parDefaut' => true]) ?? throw $this->createNotFoundException('Aucune année par défaut.');
    }
}
