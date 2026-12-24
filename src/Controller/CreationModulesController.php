<?php

namespace App\Controller;

use App\Entity\Annee;
use App\Entity\Module;
use App\Entity\Personne;
use App\Service\AnneeTravail;
use App\Service\CreationModules;
use App\Service\Refus;
use App\Service\SuppressionModule;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Modules › Créer (UC-21 ; 3.2.1 à 3.2.3) et suppression d'un module (3.3.1). */
class CreationModulesController extends AbstractController
{
    public function __construct(private readonly AnneeTravail $annees, private readonly CreationModules $creation, private readonly SuppressionModule $suppression)
    {
    }

    /** ?formation=3&semestre=4 ; la formation accepte aussi sa clé, for-3 */
    #[Route('/modules/creer', name: 'modules_creer', methods: ['GET'])]
    public function index(Request $request): Response
    {
        try {
            $etat = $this->creation->etat($this->moi(), $this->annee(), ...$this->lieu($request));
        } catch (Refus $e) {
            throw $this->createAccessDeniedException($e->getMessage());
        }

        return $this->render('module/creer.html.twig', ['etat' => $etat]);
    }

    /** Autre formation ou autre semestre, sans recharger la page */
    #[Route('/modules/creer/etat', name: 'modules_creer_etat', methods: ['GET'])]
    public function etat(Request $request): JsonResponse
    {
        try {
            return new JsonResponse($this->creation->etat($this->moi(), $this->annee(), ...$this->lieu($request)));
        } catch (Refus $e) {
            return new JsonResponse(['erreur' => $e->getMessage()], $e->statut);
        }
    }

    #[Route('/modules/creer', name: 'modules_creer_lot', methods: ['POST'])]
    public function creer(Request $request): JsonResponse
    {
        return $this->enregistrer($request, fn (array $c, int $f, int $s) => $this->creation->creer($this->moi(), $this->annee(), $f, $s, \is_array($c['elements'] ?? null) ? $c['elements'] : []));
    }

    #[Route('/modules/creer/hors-maquette', name: 'modules_creer_hors', methods: ['POST'])]
    public function horsMaquette(Request $request): JsonResponse
    {
        return $this->enregistrer($request, fn (array $c, int $f, int $s) => ['crees' => [$this->creation->horsMaquette(
            $this->moi(), $this->annee(), $f, $s,
            \is_string($c['nom'] ?? null) ? $c['nom'] : '',
            \is_array($c['promotions'] ?? null) ? $c['promotions'] : [],
            \is_int($c['pole'] ?? null) ? $c['pole'] : null,
        )->getId()]]);
    }

    #[Route('/modules/creer/jumeau', name: 'modules_creer_jumeau', methods: ['POST'])]
    public function jumeau(Request $request): JsonResponse
    {
        return $this->enregistrer($request, fn (array $c) => ['crees' => [$this->creation->jumeau($this->moi(), $this->annee(), (int) ($c['module'] ?? 0), (int) ($c['promotion'] ?? 0))->getId()]]);
    }

    #[Route('/modules/creer/annuler', name: 'modules_creer_annuler', methods: ['POST'])]
    public function annuler(Request $request): JsonResponse
    {
        return $this->enregistrer($request, fn (array $c) => ['retires' => $this->creation->annuler($this->moi(), $this->annee(), \is_array($c['modules'] ?? null) ? $c['modules'] : [], $this->suppression)]);
    }

    /** Ce que la suppression ferait perdre, à montrer avant de confirmer (3.3.1) */
    #[Route('/modules/{id}/suppression', name: 'module_suppression', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function perte(#[MapEntity] Module $module): JsonResponse
    {
        if ($r = $this->suppression->refus($this->moi(), $module)) {
            return new JsonResponse(['erreur' => $r], 403);
        }

        return new JsonResponse(['perte' => $this->suppression->perte($module)]);
    }

    #[Route('/modules/{id}/supprimer', name: 'module_supprimer', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function supprimer(#[MapEntity] Module $module, Request $request): JsonResponse
    {
        $nom = $module->getNomUsuel();
        $r = $this->executer($request, function (array $c) use ($module) {
            $this->suppression->supprimer($this->moi(), $module, $c['perte'] ?? null);

            return [];
        });
        if (200 === $r->getStatusCode()) {
            $this->addFlash('succes', $nom . "\u{A0}: module supprimé.");
        }

        return $r;
    }

    /** @param callable(array<string, mixed>, int, int): array<string, mixed> $action ; la réponse porte l'état à jour */
    private function enregistrer(Request $request, callable $action): JsonResponse
    {
        return $this->executer($request, function (array $c) use ($action) {
            if (!\is_int($c['formation'] ?? null) || !\is_int($c['semestre'] ?? null)) {
                throw new Refus('Requête incomplète.', 400);
            }

            return $action($c, $c['formation'], $c['semestre']) + ['etat' => $this->creation->etat($this->moi(), $this->annee(), $c['formation'], $c['semestre'])];
        });
    }

    /** @param callable(array<string, mixed>): array<string, mixed> $action */
    private function executer(Request $request, callable $action): JsonResponse
    {
        if (!$this->isCsrfTokenValid('modules', (string) $request->headers->get('X-Jeton'))) {
            return new JsonResponse(['erreur' => 'Session expirée : rechargez la page.'], 403);
        }
        $corps = json_decode($request->getContent(), true);
        if (!\is_array($corps)) {
            return new JsonResponse(['erreur' => 'Requête incomplète.'], 400);
        }
        if (isset($corps['annee']) && $corps['annee'] !== $this->annee()->getCode()) { // changée dans un autre onglet
            return new JsonResponse(['erreur' => 'Vous travaillez maintenant sur ' . $this->annee()->getCode() . ' : rechargez la page.'], 409);
        }
        try {
            return new JsonResponse($action($corps));
        } catch (Refus $e) {
            return new JsonResponse(['erreur' => $e->getMessage()] + $e->details, $e->statut);
        }
    }

    /** @return array{0: ?int, 1: ?int} */
    private function lieu(Request $request): array
    {
        $f = $request->query->getString('formation');
        $s = $request->query->getString('semestre');

        return [preg_match('/^(?:for-)?(\d+)$/', $f, $m) ? (int) $m[1] : null, ctype_digit($s) ? (int) $s : null];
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
