<?php

namespace App\Controller;

use App\Service\AnneeTravail;
use App\Service\Enseignants;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Services › Enseignants : les enseignants d'une formation pour une année (UC-17 ; 1.4.1 à 1.4.5). */
class EnseignantController extends AbstractController
{
    use EnregistrementJson;

    public function __construct(private readonly AnneeTravail $annees, private readonly Enseignants $enseignants)
    {
    }

    #[Route('/enseignants', name: 'enseignants', methods: ['GET'])]
    public function index(): Response
    {
        $etat = $this->enseignants->etat($this->moi(), $this->annees->exiger());
        if (!$etat['formations'] && !$this->moi()->isAdministrateur()) {
            throw $this->createAccessDeniedException('Aucune formation dans votre périmètre.');
        }

        return $this->render('enseignant/index.html.twig', ['etat' => $etat]);
    }

    /** Recherche parmi toutes les personnes connues (1.4.1) : en POST, pour qu'aucun nom ne passe dans une adresse. */
    #[Route('/enseignants/chercher', name: 'enseignants_chercher', methods: ['POST'])]
    public function chercher(Request $request): JsonResponse
    {
        return $this->enregistrer($request, 'enseignants', function (array $c) {
            $this->memeAnnee($c, $this->annees->exiger());

            return $this->enseignants->chercher($this->moi(), $this->annees->exiger(), $c['formation'] ?? '', $c['q'] ?? '', '1' === ($c['anciennes'] ?? ''));
        });
    }

    #[Route('/enseignants/champ', name: 'enseignants_champ', methods: ['POST'])]
    public function champ(Request $request): JsonResponse
    {
        return $this->avecEtat($request, fn (array $c) => ['prevenus' => $this->enseignants->modifier($this->moi(), $this->annees->exiger(), $c['formation'] ?? '', $c['personne'] ?? '', $c['champ'] ?? '', $c['avant'] ?? '', $c['valeur'] ?? '')]);
    }

    #[Route('/enseignants/fiche', name: 'enseignants_fiche', methods: ['POST'])]
    public function fiche(Request $request): JsonResponse
    {
        return $this->avecEtat($request, function (array $c) {
            $this->enseignants->modifierFiche($this->moi(), $this->annees->exiger(), $c['formation'] ?? '', $c['personne'] ?? '', $c);

            return [];
        });
    }

    #[Route('/enseignants/ajouter', name: 'enseignants_ajouter', methods: ['POST'])]
    public function ajouter(Request $request): JsonResponse
    {
        return $this->avecEtat($request, function (array $c) {
            $this->enseignants->ajouter($this->moi(), $this->annees->exiger(), $c['formation'] ?? '', $c['personne'] ?? '');

            return [];
        });
    }

    #[Route('/enseignants/reprendre', name: 'enseignants_reprendre', methods: ['POST'])]
    public function reprendre(Request $request): JsonResponse
    {
        return $this->avecEtat($request, fn (array $c) => ['repris' => $this->enseignants->reprendre($this->moi(), $this->annees->exiger(), $c['formation'] ?? '', array_filter(explode(',', $c['personnes'] ?? '')))]);
    }

    #[Route('/enseignants/creer', name: 'enseignants_creer', methods: ['POST'])]
    public function creer(Request $request): JsonResponse
    {
        return $this->avecEtat($request, fn (array $c) => ['cree' => $this->enseignants->creer($this->moi(), $this->annees->exiger(), $c['formation'] ?? '', $c)]);
    }

    #[Route('/enseignants/retirer', name: 'enseignants_retirer', methods: ['POST'])]
    public function retirer(Request $request): JsonResponse
    {
        return $this->avecEtat($request, function (array $c) {
            $this->enseignants->retirer($this->moi(), $this->annees->exiger(), $c['formation'] ?? '', $c['personne'] ?? '');

            return [];
        });
    }

    #[Route('/enseignants/avis', name: 'enseignants_avis', methods: ['POST'])]
    public function avis(Request $request): JsonResponse
    {
        return $this->avecEtat($request, function (array $c) {
            $this->enseignants->marquerLus($this->moi(), $this->annees->exiger(), array_filter(explode(',', $c['avis'] ?? '')));

            return [];
        });
    }

    /** @param callable(array<string, string>): array<string, mixed> $action */
    private function avecEtat(Request $request, callable $action): JsonResponse
    {
        return $this->enregistrer($request, 'enseignants', function (array $c) use ($action) {
            $this->memeAnnee($c, $this->annees->exiger());

            return $action($c) + ['etat' => $this->enseignants->etat($this->moi(), $this->annees->exiger())];
        });
    }
}
