<?php

namespace App\Controller;

use App\Entity\Annee;
use App\Entity\Personne;
use App\Service\AnneeTravail;
use App\Service\Droits;
use App\Service\FicheDroits;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Administration › Gérer les droits : liste des personnes et fiche des droits d'une personne (UC-1). */
class PersonneController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly AnneeTravail $annees,
        private readonly FicheDroits $fiche,
        private readonly Droits $droits,
    ) {
    }

    private function annee(): Annee
    {
        return $this->annees->exiger();
    }

    /** Qui peut donner des droits : la modification sur au moins un périmètre, ou administrateur. */
    private function verifierGestionnaire(Personne $moi, Annee $a): void
    {
        if ([] === $this->fiche->perimetre($moi, $a)) {
            throw $this->createAccessDeniedException("Vous n'avez de droit de modification sur aucun périmètre.");
        }
    }

    #[Route('/personnes', name: 'personnes', methods: ['GET'])]
    public function liste(): Response
    {
        /** @var Personne $moi */
        $moi = $this->getUser();
        $a = $this->annee();
        $this->verifierGestionnaire($moi, $a);
        $lignes = [];
        foreach ($this->em->getRepository(Personne::class)->findBy([], ['nom' => 'ASC', 'prenom' => 'ASC']) as $p) {
            $aff = $this->droits->affectations($p, $a);
            $lignes[] = [
                'personne' => $p,
                'droits' => implode(' ; ', array_map(static fn ($x) => ($x->isModification() ? 'modification' : 'lecture') . ' sur ' . FicheDroits::nom($x->getNoeud()), $aff)),
                'acces' => $this->droits->aUnAcces($p, $a),
            ];
        }

        return $this->render('personne/liste.html.twig', ['lignes' => $lignes, 'annee' => $a]);
    }

    #[Route('/personnes/{id}/droits', name: 'personne_droits', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function fiche(#[MapEntity] Personne $personne): Response
    {
        /** @var Personne $moi */
        $moi = $this->getUser();
        $a = $this->annee();
        if ($personne !== $moi) {
            $this->verifierGestionnaire($moi, $a);
        }

        return $this->render('personne/droits.html.twig', [
            'personne' => $personne,
            'etat' => $this->fiche->etat($personne, $moi, $a),
            'arbre' => $this->fiche->arbre($a),
        ]);
    }

    #[Route('/personnes/{id}/droits', name: 'personne_droits_enregistrer', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function enregistrer(#[MapEntity] Personne $personne, Request $request): JsonResponse
    {
        if (!$this->isCsrfTokenValid('droits', (string) $request->headers->get('X-Jeton'))) {
            return new JsonResponse(['erreur' => 'Session expirée : rechargez la page.'], 403);
        }
        /** @var Personne $moi */
        $moi = $this->getUser();
        $a = $this->annee();
        $corps = json_decode($request->getContent(), true);
        if (!\is_array($corps) || !\is_array($corps['lecture'] ?? null) || !\is_array($corps['modif'] ?? null)) {
            return new JsonResponse(['erreur' => 'Requête incomplète.'], 400);
        }
        if (isset($corps['annee']) && $corps['annee'] !== $a->getCode()) { // l'année de travail a changé dans un autre onglet
            return new JsonResponse(['erreur' => 'Vous travaillez maintenant sur ' . $a->getCode() . ' : rechargez la page.'], 409);
        }
        try {
            $this->fiche->enregistrer($personne, $moi, $a, array_map('strval', $corps['lecture']), array_map('strval', $corps['modif']), isset($corps['admin']) ? (bool) $corps['admin'] : null);
        } catch (\DomainException $e) {
            return new JsonResponse(['erreur' => $e->getMessage()], 403);
        }
        $this->droits->oublier();

        return new JsonResponse(['etat' => $this->fiche->etat($personne, $moi, $a)]);
    }
}
