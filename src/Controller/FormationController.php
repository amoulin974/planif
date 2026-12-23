<?php

namespace App\Controller;

use App\Entity\Annee;
use App\Entity\Personne;
use App\Service\Organisation;
use App\Service\Refus;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Administration › Formations : composantes, départements et formations (UC-13, UC-14). */
class FormationController extends AbstractController
{
    public function __construct(private readonly EntityManagerInterface $em, private readonly Organisation $organisation)
    {
    }

    #[Route('/formations', name: 'formations', methods: ['GET'])]
    public function index(): Response
    {
        $etat = $this->organisation->etat($this->moi(), $this->annee());
        if (!$etat['composantes'] && !$etat['departements'] && !$etat['formations'] && !$etat['admin']) {
            throw $this->createAccessDeniedException('Aucune formation dans votre périmètre.');
        }

        return $this->render('formation/index.html.twig', ['etat' => $etat]);
    }

    #[Route('/formations/champ', name: 'formations_champ', methods: ['POST'])]
    public function champ(Request $request): JsonResponse
    {
        return $this->enregistrer($request, fn (array $c) => ['message' => $this->organisation->modifier($this->moi(), $this->annee(), $c['cle'] ?? '', $c['champ'] ?? '', $c['avant'] ?? '', $c['valeur'] ?? '')]);
    }

    #[Route('/formations/creer', name: 'formations_creer', methods: ['POST'])]
    public function creer(Request $request): JsonResponse
    {
        return $this->enregistrer($request, fn (array $c) => ['cree' => $this->organisation->creer($this->moi(), $this->annee(), $c['genre'] ?? '', $c)]);
    }

    #[Route('/formations/archiver', name: 'formations_archiver', methods: ['POST'])]
    public function archiver(Request $request): JsonResponse
    {
        return $this->enregistrer($request, fn (array $c) => ['message' => $this->organisation->archiver($this->moi(), $this->annee(), $c['cle'] ?? '', '1' === ($c['archive'] ?? ''))]);
    }

    /** @param callable(array<string, string>): array<string, mixed> $action */
    private function enregistrer(Request $request, callable $action): JsonResponse
    {
        if (!$this->isCsrfTokenValid('formations', (string) $request->headers->get('X-Jeton'))) {
            return new JsonResponse(['erreur' => 'Session expirée : rechargez la page.'], 403);
        }
        $corps = json_decode($request->getContent(), true);
        if (!\is_array($corps) || array_filter($corps, static fn ($v) => !\is_string($v))) {
            return new JsonResponse(['erreur' => 'Requête incomplète.'], 400);
        }
        try {
            $r = $action($corps);
        } catch (Refus $e) {
            return new JsonResponse(['erreur' => $e->getMessage()] + $e->details, $e->statut);
        }

        return new JsonResponse($r + ['etat' => $this->organisation->etat($this->moi(), $this->annee())]);
    }

    private function moi(): Personne
    {
        /** @var Personne $p */
        $p = $this->getUser();

        return $p;
    }

    private function annee(): Annee
    {
        return $this->em->getRepository(Annee::class)->findOneBy(['parDefaut' => true]) ?? throw $this->createNotFoundException('Aucune année de travail.');
    }
}
