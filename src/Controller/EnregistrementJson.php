<?php

namespace App\Controller;

use App\Entity\Personne;
use App\Service\Refus;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

/** Enregistrements demandés par le navigateur en JSON (valeurs en texte), avec le jeton dans l'en-tête X-Jeton ; un Refus devient sa réponse. */
trait EnregistrementJson
{
    /** @param callable(array<string, string>): array<string, mixed> $action */
    private function enregistrer(Request $request, string $jeton, callable $action): JsonResponse
    {
        if (!$this->isCsrfTokenValid($jeton, (string) $request->headers->get('X-Jeton'))) {
            return new JsonResponse(['erreur' => 'Session expirée : rechargez la page.'], 403);
        }
        $corps = json_decode($request->getContent(), true);
        if (!\is_array($corps) || array_filter($corps, static fn ($v) => !\is_string($v))) {
            return new JsonResponse(['erreur' => 'Requête incomplète.'], 400);
        }
        try {
            return new JsonResponse($action($corps));
        } catch (Refus $e) {
            return new JsonResponse(['erreur' => $e->getMessage()] + $e->details, $e->statut);
        }
    }

    private function moi(): Personne
    {
        /** @var Personne $p */
        $p = $this->getUser();

        return $p;
    }
}
