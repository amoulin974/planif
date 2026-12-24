<?php

namespace App\Controller;

use App\Entity\Annee;
use App\Entity\Personne;
use App\Entity\Promotion;
use App\Service\AccesPromotion;
use App\Service\AnneeTravail;
use App\Service\Annulation;
use App\Service\DecoupagesPromotion;
use App\Service\Organisation;
use App\Service\PagePromotion;
use App\Service\Promotions;
use App\Service\Refus;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Promotions de l'année et page d'une promotion (UC-15). Les mêmes adresses servent à l'écran des formations, qui montre aussi les promotions. */
class PromotionController extends AbstractController
{
    public function __construct(
        private readonly AnneeTravail $annees,
        private readonly Organisation $organisation,
        private readonly Promotions $promotions,
        private readonly PagePromotion $page,
        private readonly DecoupagesPromotion $decoupages,
        private readonly AccesPromotion $acces,
        private readonly Annulation $annulation,
    ) {
    }

    #[Route('/promotions', name: 'promotions', methods: ['GET'])]
    public function index(): Response
    {
        $etat = $this->organisation->etat($this->moi(), $this->annee());
        if (!$etat['formations'] && !$etat['admin'] && !$etat['departements']) {
            throw $this->createAccessDeniedException('Aucune formation dans votre périmètre.');
        }

        return $this->render('promotion/index.html.twig', ['etat' => $etat]);
    }

    #[Route('/promotions/{id}', name: 'promotion', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function voir(#[MapEntity] Promotion $promotion): Response
    {
        if (!$this->organisation->visible($this->moi(), $promotion->getAnnee(), $promotion->getFormation())) {
            throw $this->createAccessDeniedException('Cette promotion n\'est pas dans votre périmètre.');
        }

        return $this->render('promotion/voir.html.twig', ['etat' => $this->page->etat($this->moi(), $promotion), 'promotion' => $promotion]);
    }

    #[Route('/promotions/champ', name: 'promotions_champ', methods: ['POST'])]
    public function champ(Request $request): JsonResponse
    {
        return $this->enregistrer($request, fn (array $c) => ['message' => $this->promotions->modifier($this->moi(), $c['id'] ?? '', $c['champ'] ?? '', $c['avant'] ?? '', $c['valeur'] ?? '')]);
    }

    #[Route('/promotions/etat', name: 'promotions_etat', methods: ['POST'])]
    public function changerEtat(Request $request): JsonResponse
    {
        return $this->enregistrer($request, fn (array $c) => $this->promotions->changerEtat($this->moi(), array_filter(explode(',', $c['ids'] ?? '')), $c['etat'] ?? ''));
    }

    #[Route('/promotions/maquette', name: 'promotions_maquette', methods: ['POST'])]
    public function maquette(Request $request): JsonResponse
    {
        return $this->enregistrer($request, fn (array $c) => match (true) {
            isset($c['reprendre']) => $this->promotions->reprendreChoix($this->moi(), $this->annee(), $c['formation'] ?? ''),
            isset($c['id']) => $this->promotions->exception($this->moi(), $c['id'], $c['avant'] ?? '', $c['valeur'] ?? ''),
            default => $this->promotions->choisirMaquette($this->moi(), $this->annee(), $c['formation'] ?? '', $c['semestre'] ?? '', $c['avant'] ?? '', $c['valeur'] ?? '', '1' === ($c['confirme'] ?? '')),
        });
    }

    #[Route('/promotions/creer', name: 'promotions_creer', methods: ['POST'])]
    public function creer(Request $request): JsonResponse
    {
        return $this->enregistrer($request, fn (array $c) => $this->promotions->creer($this->moi(), $this->annee(), $c['formation'] ?? '', $c['lignes'] ?? []));
    }

    #[Route('/promotions/completer', name: 'promotions_completer', methods: ['POST'])]
    public function completer(Request $request): JsonResponse
    {
        return $this->enregistrer($request, fn (array $c) => $this->promotions->completer($this->moi(), $c['id'] ?? '', $c['s'] ?? '', $c['etape'] ?? ''));
    }

    #[Route('/promotions/supprimer', name: 'promotions_supprimer', methods: ['POST'])]
    public function supprimer(Request $request): JsonResponse
    {
        return $this->enregistrer($request, fn (array $c) => $this->promotions->supprimer($this->moi(), $c['id'] ?? ''));
    }

    #[Route('/promotions/decoupages', name: 'promotions_decoupages', methods: ['POST'])]
    public function decoupages(Request $request): JsonResponse
    {
        return $this->enregistrer($request, fn (array $c) => $this->decoupages->agir($this->moi(), $this->acces->promotion($c['page'] ?? ''), $c));
    }

    #[Route('/promotions/semaine', name: 'promotions_semaine', methods: ['POST'])]
    public function semaine(Request $request): JsonResponse
    {
        return $this->enregistrer($request, fn (array $c) => $this->page->semaine($this->moi(), $this->acces->promotion($c['page'] ?? ''), $c));
    }

    #[Route('/promotions/annuler', name: 'promotions_annuler', methods: ['POST'])]
    public function annuler(Request $request): JsonResponse
    {
        return $this->enregistrer($request, function (array $c) {
            ['genre' => $genre, 'donnees' => $d] = $this->annulation->prendre($this->moi(), $c['jeton'] ?? '');
            $message = match ($genre) {
                'decoupage' => $this->decoupages->annuler($this->moi(), $d),
                'semaine' => $this->page->annulerSemaine($this->moi(), $d),
                default => $this->promotions->annuler($this->moi(), $genre, $d),
            };
            $this->annulation->oublier($c['jeton']);

            return ['message' => $message];
        });
    }

    /**
     * Vérifie le jeton et la forme de la demande, puis rend l'état à jour : celui de la promotion si la demande vient de sa page
     * (« page » : son identifiant), sinon celui de toutes les formations visibles.
     *
     * @param callable(array<string, mixed>): array<string, mixed> $action
     */
    private function enregistrer(Request $request, callable $action): JsonResponse
    {
        if (!$this->isCsrfTokenValid('promotions', (string) $request->headers->get('X-Jeton'))) {
            return new JsonResponse(['erreur' => 'Session expirée : rechargez la page.'], 403);
        }
        $c = json_decode($request->getContent(), true);
        $textes = static fn ($t) => \is_array($t) && !array_filter($t, static fn ($v) => !\is_string($v));
        $lignes = \is_array($c) ? $c['lignes'] ?? [] : null;
        if (!\is_array($c) || !\is_array($lignes) || !array_is_list($lignes) || \count($lignes) > 60 || array_filter($lignes, static fn ($l) => !$textes($l)) || !$textes(array_diff_key($c, ['lignes' => 1]))) {
            return new JsonResponse(['erreur' => 'Requête incomplète.'], 400);
        }
        try {
            if (!isset($c['page'])) {
                $this->annees->exigerAffichee($c['annee'] ?? '');
            }
            $r = $action($c);
            $p = isset($c['page']) ? $this->acces->promotion($c['page']) : null;
            if ($p && !$this->organisation->visible($this->moi(), $p->getAnnee(), $p->getFormation())) {
                throw new Refus('Cette promotion n\'est pas dans votre périmètre.', 403);
            }
            $etat = $p ? $this->page->etat($this->moi(), $p) : $this->organisation->etat($this->moi(), $this->annee());
        } catch (Refus $e) {
            return new JsonResponse(['erreur' => $e->getMessage()] + $e->details, $e->statut);
        }

        return new JsonResponse($r + ['etat' => $etat]);
    }

    private function moi(): Personne
    {
        /** @var Personne $p */
        $p = $this->getUser();

        return $p;
    }

    private function annee(): Annee
    {
        return $this->annees->exiger();
    }
}
