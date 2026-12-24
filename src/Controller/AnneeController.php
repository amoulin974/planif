<?php

namespace App\Controller;

use App\Entity\Annee;
use App\Entity\Personne;
use App\Service\AnneeTravail;
use App\Service\Calendrier;
use App\Service\Droits;
use App\Service\GestionAnnees;
use App\Service\Refus;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Exception\ExceptionInterface as RoutingException;

/** Administration › Années (UC-30, UC-11) et Calendrier (UC-16). */
class AnneeController extends AbstractController
{
    public function __construct(
        private readonly AnneeTravail $travail,
        private readonly GestionAnnees $annees,
        private readonly Calendrier $calendrier,
        private readonly Droits $droits,
    ) {
    }

    // ---------- années ----------

    /** Ouvert à toute personne qui a accès à la planif une année au moins : c'est ici qu'on choisit son année de travail (11.1.3). */
    #[Route('/annees', name: 'annee', methods: ['GET'])]
    public function annees(): Response
    {
        if (!$this->droits->anneesAccessibles($this->moi()) && !$this->moi()->isAdministrateur()) {
            return $this->redirectToRoute('pas_encore_acces');
        }

        return $this->render('annee/annees.html.twig', ['etat' => $this->annees->etat($this->moi())]);
    }

    #[Route('/annees/choisir', name: 'annee_choisir', methods: ['POST'])]
    public function choisir(Request $request): JsonResponse
    {
        return $this->surLesAnnees($request, function (array $c) {
            $this->annees->choisir($this->moi(), $c['annee'] ?? '');

            return [];
        });
    }

    #[Route('/annees/ouvrir', name: 'annee_ouvrir', methods: ['POST'])]
    public function ouvrir(Request $request): JsonResponse
    {
        return $this->surLesAnnees($request, fn (array $c) => ['ajoutees' => $this->annees->ouvrir($this->moi(), $c['annee'] ?? '', $c['lundi'] ?? '', $c['trou'] ?? '')]);
    }

    #[Route('/annees/annuler', name: 'annee_annuler', methods: ['POST'])]
    public function annuler(Request $request): JsonResponse
    {
        return $this->surLesAnnees($request, function (array $c) {
            $this->annees->annulerOuverture($this->moi(), $c['annee'] ?? '', (int) ($c['rendre'] ?? 0));

            return [];
        });
    }

    #[Route('/annees/lundi', name: 'annee_lundi', methods: ['POST'])]
    public function lundi(Request $request): JsonResponse
    {
        return $this->surLesAnnees($request, function (array $c) {
            $this->annees->premierLundi($this->moi(), $c['annee'] ?? '', $c['avant'] ?? '', $c['valeur'] ?? '');

            return [];
        });
    }

    #[Route('/annees/prolonger', name: 'annee_prolonger', methods: ['POST'])]
    public function prolonger(Request $request): JsonResponse
    {
        return $this->surLesAnnees($request, function (array $c) {
            $this->annees->prolonger($this->moi(), $c['annee'] ?? '', $c['avant'] ?? '', (int) ($c['semaines'] ?? 0));

            return [];
        });
    }

    #[Route('/annees/retirer', name: 'annee_retirer', methods: ['POST'])]
    public function retirer(Request $request): JsonResponse
    {
        return $this->surLesAnnees($request, function (array $c) {
            $this->annees->retirer($this->moi(), $c['annee'] ?? '', $c['avant'] ?? '', (int) ($c['semaines'] ?? 0));

            return [];
        });
    }

    #[Route('/annees/defaut', name: 'annee_defaut', methods: ['POST'])]
    public function defaut(Request $request): JsonResponse
    {
        return $this->surLesAnnees($request, fn (array $c) => ['avertissement' => $this->annees->parDefaut($this->moi(), $c['annee'] ?? '', $c['avant'] ?? '')]);
    }

    // ---------- calendrier ----------

    #[Route('/calendrier', name: 'calendrier', methods: ['GET'])]
    public function calendrier(): Response
    {
        try { // l'écran d'une promotion, quand il existe ; le navigateur y met l'identifiant
            $promotion = $this->generateUrl('promotion', ['id' => 0]);
        } catch (RoutingException) {
            $promotion = null;
        }

        return $this->render('annee/calendrier.html.twig', ['etat' => $this->calendrier->etat($this->moi(), $this->travail->exiger()), 'promotion' => $promotion]);
    }

    #[Route('/calendrier/volume', name: 'calendrier_volume', methods: ['POST'])]
    public function volume(Request $request): JsonResponse
    {
        return $this->surLeCalendrier($request, fn (array $c, Annee $a) => $this->calendrier->volume($this->moi(), $a, $c['lieu'] ?? '', $c['avant'] ?? '', $c['valeur'] ?? ''));
    }

    #[Route('/calendrier/commentaire', name: 'calendrier_commentaire', methods: ['POST'])]
    public function commentaire(Request $request): JsonResponse
    {
        return $this->surLeCalendrier($request, fn (array $c, Annee $a) => $this->calendrier->commenter($this->moi(), $a, $c['lieu'] ?? '', $c['lundi'] ?? '', $c['avant'] ?? '', $c['valeur'] ?? ''));
    }

    #[Route('/calendrier/ferie', name: 'calendrier_ferie', methods: ['POST'])]
    public function ferie(Request $request): JsonResponse
    {
        return $this->surLeCalendrier($request, fn (array $c, Annee $a) => $this->calendrier->compter($this->moi(), $a, $c['date'] ?? '', '1' === ($c['avant'] ?? ''), '1' === ($c['valeur'] ?? '')));
    }

    #[Route('/calendrier/ferie/ajouter', name: 'calendrier_ferie_ajouter', methods: ['POST'])]
    public function ajouterFerie(Request $request): JsonResponse
    {
        return $this->surLeCalendrier($request, fn (array $c, Annee $a) => $this->calendrier->ajouterFerie($this->moi(), $a, $c['date'] ?? '', $c['nom'] ?? ''));
    }

    #[Route('/calendrier/ferie/retirer', name: 'calendrier_ferie_retirer', methods: ['POST'])]
    public function retirerFerie(Request $request): JsonResponse
    {
        return $this->surLeCalendrier($request, fn (array $c, Annee $a) => $this->calendrier->retirerFerie($this->moi(), $a, $c['date'] ?? ''));
    }

    // ---------- communs ----------

    /** @param callable(array<string, string>): array<string, mixed> $action */
    private function surLesAnnees(Request $request, callable $action): JsonResponse
    {
        return $this->enregistrer($request, $action, fn () => $this->annees->etat($this->moi()));
    }

    /** @param callable(array<string, string>, Annee): void $action */
    private function surLeCalendrier(Request $request, callable $action): JsonResponse
    {
        return $this->enregistrer($request, function (array $c) use ($action) {
            $a = $this->travail->exiger();
            if ($a->getCode() !== ($c['annee'] ?? '')) { // changée dans un autre onglet : on n'écrit pas dans une année que l'écran ne montre pas
                throw new Refus('Vous travaillez maintenant sur ' . $a->getCode() . ' : rechargez la page.', 409);
            }
            $action($c, $a);

            return [];
        }, fn () => $this->calendrier->etat($this->moi(), $this->travail->exiger()));
    }

    private function enregistrer(Request $request, callable $action, callable $etat): JsonResponse
    {
        if (!$this->isCsrfTokenValid('annees', (string) $request->headers->get('X-Jeton'))) {
            return new JsonResponse(['erreur' => 'Session expirée : rechargez la page.'], 403);
        }
        $corps = json_decode($request->getContent(), true);
        if (!\is_array($corps) || array_filter($corps, static fn ($v) => !\is_string($v))) {
            return new JsonResponse(['erreur' => 'Requête incomplète.'], 400);
        }
        try {
            $r = $action($corps);
        } catch (Refus $e) {
            // un conflit rend l'état à jour, pour que l'écran montre la valeur de l'autre personne
            return new JsonResponse(['erreur' => $e->getMessage()] + $e->details + (isset($e->details['actuel']) ? ['etat' => $etat()] : []), $e->statut);
        }

        return new JsonResponse($r + ['etat' => $etat()]);
    }

    private function moi(): Personne
    {
        /** @var Personne $p */
        $p = $this->getUser();

        return $p;
    }
}
