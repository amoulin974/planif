<?php

namespace App\Controller;

use App\Entity\Annee;
use App\Entity\Module;
use App\Entity\Personne;
use App\Service\CreationModules;
use App\Service\Droits;
use App\Service\FiltresListe;
use App\Service\EnregistrementModule;
use App\Service\EtatModule;
use App\Service\ListeModules;
use App\Service\SuppressionModule;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Liste des modules (UC-34 ; 3.1.1, 3.1.3) et écran d'un module (UC-4 ; 3.4, 3.5, 3.6). */
class ModuleController extends AbstractController
{
    private const PAGE = 'modules';

    public function __construct(private readonly ListeModules $liste, private readonly Droits $droits)
    {
    }

    #[Route('/', name: 'accueil', methods: ['GET'])]
    public function accueil(): Response
    {
        return $this->redirectToRoute('modules');
    }

    #[Route('/modules', name: 'modules', methods: ['GET'])]
    public function liste(EntityManagerInterface $em, ListeModules $liste, FiltresListe $filtres, \App\Service\AnneeTravail $annees, CreationModules $creation): Response
    {
        /** @var Personne $moi */
        $moi = $this->getUser();
        $annee = $annees->exiger();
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
            'creer' => $creation->peutCreerQuelquePart($moi, $annee),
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

    /** Écran d'un module (UC-4) : entête, grille et détail ; les données arrivent en JSON et s'enregistrent case par case. */
    #[Route('/modules/{id}', name: 'module', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function voir(#[MapEntity] Module $module, EtatModule $etat, SuppressionModule $suppression): Response
    {
        /** @var Personne $moi */
        $moi = $this->getUser();
        if (!$this->droits->peutLire($moi, $module)) {
            throw $this->createAccessDeniedException("Ce module n'est pas dans vos droits.");
        }
        $etat->marquerPresence($module, $moi, null);

        return $this->render('module/voir.html.twig', [
            'module' => $module,
            'etat' => $etat->etat($module, $moi),
            'supprimer' => '' === $suppression->refus($moi, $module),
        ]);
    }

    /** Rafraîchissement (toutes les quelques secondes) : saisies des autres, présence, et la case où je suis */
    #[Route('/modules/{id}/etat', name: 'module_etat', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function etat(#[MapEntity] Module $module, Request $request, EtatModule $etat): JsonResponse
    {
        if ($r = $this->refus($request, false, $module)) {
            return $r;
        }
        /** @var Personne $moi */
        $moi = $this->getUser();
        $d = json_decode($request->getContent(), true);
        $etat->marquerPresence($module, $moi, \is_array($d) && \is_string($d['actif'] ?? null) ? $d['actif'] : null);

        return new JsonResponse($etat->etat($module, $moi));
    }

    #[Route('/modules/{id}/cases', name: 'module_cases', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function cases(#[MapEntity] Module $module, Request $request, EnregistrementModule $enr): JsonResponse
    {
        if ($r = $this->refus($request, true, $module)) {
            return $r;
        }
        $d = json_decode($request->getContent(), true);
        /** @var Personne $moi */
        $moi = $this->getUser();

        return new JsonResponse($enr->enregistrerCases($module, $moi, \is_array($d['cases'] ?? null) ? $d['cases'] : []));
    }

    #[Route('/modules/{id}/semaines', name: 'module_semaines', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function semaines(#[MapEntity] Module $module, Request $request, EnregistrementModule $enr): JsonResponse
    {
        if ($r = $this->refus($request, true, $module)) {
            return $r;
        }
        $d = json_decode($request->getContent(), true);
        /** @var Personne $moi */
        $moi = $this->getUser();

        return new JsonResponse(['conflits' => (object) $enr->enregistrerSemaines($module, $moi, \is_array($d['semaines'] ?? null) ? $d['semaines'] : [])]);
    }

    #[Route('/modules/{id}/entete', name: 'module_entete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function entete(#[MapEntity] Module $module, Request $request, EnregistrementModule $enr, EtatModule $etat, EntityManagerInterface $em): JsonResponse
    {
        if ($r = $this->refus($request, true, $module)) {
            return $r;
        }
        /** @var Personne $moi */
        $moi = $this->getUser();
        if ($lecture = $this->liste->lectureEntete($module, $moi)) {
            return new JsonResponse(['erreur' => "Entête en lecture seule : $lecture."], 403);
        }
        $d = json_decode($request->getContent(), true);
        if (!\is_array($d)) {
            return new JsonResponse(['erreur' => 'Données illisibles.'], 400);
        }
        if ((int) ($d['version'] ?? 0) !== $module->getVersionEntete()) {
            return new JsonResponse(['erreur' => "Quelqu'un d'autre vient de modifier l'entête : elle a été rechargée, refaites votre modification.", 'etat' => $etat->etat($module, $moi)], 409);
        }
        try {
            $corres = $em->wrapInTransaction(static fn () => $enr->enregistrerEntete($module, $moi, $d));
        } catch (\DomainException $e) {
            // rien n'est enregistré ; le navigateur recharge aussitôt l'état
            return new JsonResponse(['erreur' => $e->getMessage()], 422);
        }

        return new JsonResponse(['correspondances' => $corres, 'etat' => $etat->etat($module, $moi)]);
    }

    /** Droits vérifiés à chaque requête (NF1) : jeton, puis modification permise (UC-4, lecture seule) */
    private function refus(Request $request, bool $modifier, Module $module): ?JsonResponse
    {
        if (!$this->isCsrfTokenValid('module', (string) $request->headers->get('X-Jeton'))) {
            return new JsonResponse(['erreur' => 'Session expirée : rechargez la page.'], 403);
        }
        /** @var Personne $moi */
        $moi = $this->getUser();
        if (!$this->droits->peutLire($moi, $module)) {
            return new JsonResponse(['erreur' => "Ce module n'est pas dans vos droits."], 403);
        }
        if ($modifier) {
            $lecture = $this->liste->lectureSeule($module, $moi);
            if ($lecture) {
                return new JsonResponse(['erreur' => 'Lecture seule : ' . $lecture . '.'], 403);
            }
        }

        return null;
    }
}
