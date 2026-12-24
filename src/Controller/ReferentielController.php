<?php

namespace App\Controller;

use App\Service\AnneeTravail;
use App\Service\Referentiels;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Administration › Référentiels : pôles, statuts, types d'enseignement, types de salle (UC-18 ; 1.5.1, 1.5.2, 1.5.4, 1.5.5). */
class ReferentielController extends AbstractController
{
    use EnregistrementJson;

    public function __construct(private readonly AnneeTravail $annees, private readonly Referentiels $referentiels)
    {
    }

    #[Route('/referentiels', name: 'referentiels', methods: ['GET'])]
    public function index(): Response
    {
        $etat = $this->referentiels->etat($this->moi(), $this->annees->exiger());
        if (!$etat['formations'] && !$etat['admin']) {
            throw $this->createAccessDeniedException('Aucune formation dans votre périmètre.');
        }

        return $this->render('referentiel/index.html.twig', ['etat' => $etat]);
    }

    #[Route('/referentiels/champ', name: 'referentiels_champ', methods: ['POST'])]
    public function champ(Request $request): JsonResponse
    {
        return $this->avecEtat($request, function (array $c) {
            $this->referentiels->modifier($this->moi(), $this->annees->exiger(), $c['objet'] ?? '', $c['champ'] ?? '', $c['avant'] ?? '', $c['valeur'] ?? '');

            return [];
        });
    }

    #[Route('/referentiels/creer', name: 'referentiels_creer', methods: ['POST'])]
    public function creer(Request $request): JsonResponse
    {
        return $this->avecEtat($request, fn (array $c) => ['cree' => $this->referentiels->creer($this->moi(), $this->annees->exiger(), $c['genre'] ?? '', $c['nom'] ?? '', $c['formation'] ?? '')]);
    }

    #[Route('/referentiels/desactiver', name: 'referentiels_desactiver', methods: ['POST'])]
    public function desactiver(Request $request): JsonResponse
    {
        return $this->avecEtat($request, function (array $c) {
            $this->referentiels->desactiver($this->moi(), $this->annees->exiger(), $c['objet'] ?? '', '1' === ($c['desactive'] ?? ''));

            return [];
        });
    }

    #[Route('/referentiels/supprimer', name: 'referentiels_supprimer', methods: ['POST'])]
    public function supprimer(Request $request): JsonResponse
    {
        return $this->avecEtat($request, function (array $c) {
            $this->referentiels->supprimer($this->moi(), $this->annees->exiger(), $c['objet'] ?? '');

            return [];
        });
    }

    /** @param callable(array<string, string>): array<string, mixed> $action */
    private function avecEtat(Request $request, callable $action): JsonResponse
    {
        return $this->enregistrer($request, 'referentiels', function (array $c) use ($action) {
            $this->memeAnnee($c, $this->annees->exiger());

            return $action($c) + ['etat' => $this->referentiels->etat($this->moi(), $this->annees->exiger())];
        });
    }
}
