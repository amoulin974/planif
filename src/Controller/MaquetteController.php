<?php

namespace App\Controller;

use App\Entity\Annee;
use App\Entity\Maquette;
use App\Entity\Personne;
use App\Enum\TypeFormation;
use App\Service\AnneeTravail;
use App\Service\EnregistrementMaquette;
use App\Service\EtatMaquette;
use App\Service\GestionMaquettes;
use App\Service\JournalMaquette;
use App\Service\Organisation;
use App\Service\Refus;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\RouterInterface;

/** Formations › Maquettes : liste (UC-33) et saisie d'une maquette (UC-20). */
class MaquetteController extends AbstractController
{
    /** identifiant remplacé dans le navigateur, pour les adresses d'une étape */
    private const MODELE = 999999999;

    public function __construct(
        private readonly AnneeTravail $annees,
        private readonly GestionMaquettes $gestion,
        private readonly EtatMaquette $etat,
        private readonly EnregistrementMaquette $enregistrement,
        private readonly JournalMaquette $journal,
        private readonly Organisation $organisation,
        private readonly EntityManagerInterface $em,
    ) {
    }

    // ---------- liste ----------

    #[Route('/maquettes', name: 'maquettes', methods: ['GET'])]
    public function liste(): Response
    {
        return $this->render('maquette/liste.html.twig', ['etat' => $this->gestion->etat($this->moi(), $this->annee()), 'modele' => self::MODELE]);
    }

    #[Route('/maquettes/creer', name: 'maquettes_creer', methods: ['POST'])]
    public function creer(Request $request): JsonResponse
    {
        return $this->repondre($request, function (array $c) {
            $m = $this->gestion->creer($this->moi(), $this->annee(), array_map(self::texte(...), $c));

            return ['url' => $this->generateUrl('maquette', ['id' => $m->getId()])];
        });
    }

    #[Route('/maquettes/{id}/caracteristique', name: 'maquette_caracteristique', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function caracteristique(Request $request, int $id): JsonResponse
    {
        return $this->repondre($request, function (array $c) use ($id) {
            $this->gestion->modifier($this->moi(), $this->annee(), $this->lisible($id), self::texte($c['champ'] ?? ''), self::texte($c['avant'] ?? ''), self::texte($c['valeur'] ?? ''));

            return ['etat' => $this->gestion->etat($this->moi(), $this->annee())];
        });
    }

    #[Route('/maquettes/{id}/supprimer', name: 'maquette_supprimer', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function supprimer(Request $request, int $id): JsonResponse
    {
        return $this->repondre($request, fn () => ['message' => $this->gestion->supprimer($this->moi(), $this->annee(), $this->lisible($id)), 'etat' => $this->gestion->etat($this->moi(), $this->annee())]);
    }

    // ---------- une maquette ----------

    #[Route('/maquettes/{id}', name: 'maquette', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function voir(int $id, RouterInterface $router): Response
    {
        try {
            $m = $this->lisible($id);
        } catch (Refus $e) {
            throw 404 === $e->statut ? $this->createNotFoundException($e->getMessage()) : $this->createAccessDeniedException($e->getMessage());
        }
        $a = $this->annee();
        // écrans du lot Excel : un bouton n'apparaît que si sa route existe
        $excel = [];
        foreach (['maquette_generer' => $id, 'maquette_importer' => $id, 'etape_exporter' => self::MODELE, 'etape_importer' => self::MODELE] as $route => $param) {
            $excel[$route] = $router->getRouteCollection()->get($route) ? $this->generateUrl($route, ['id' => $param]) : null;
        }

        return $this->render('maquette/voir.html.twig', [
            'maquette' => $m, 'etat' => $this->etat->etat($m), 'lecture' => !$this->journal->peutEcrire($this->moi(), $a, $m->getFormation()), 'close' => $a->isClose(),
            'but' => TypeFormation::But === $m->getFormation()->getType(), 'listes' => EtatMaquette::listes(), 'excel' => $excel, 'modele' => self::MODELE,
        ]);
    }

    /** Rafraîchissement régulier : ce que les autres ont enregistré. « connues » : version de chaque étape que le navigateur a déjà. */
    #[Route('/maquettes/{id}/etat', name: 'maquette_etat', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function etat(Request $request, int $id): JsonResponse
    {
        return $this->repondre($request, function (array $c) use ($id) {
            $m = $this->lisible($id);
            $lecture = !$this->journal->peutEcrire($this->moi(), $this->annee(), $m->getFormation());
            if (($c['v'] ?? null) === $this->etat->version()) {
                return ['lecture' => $lecture];
            }

            return ['lecture' => $lecture, 'etat' => $this->etat->etat($m, self::connues($c))];
        });
    }

    #[Route('/maquettes/{id}/champ', name: 'maquette_champ', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function champ(Request $request, int $id): JsonResponse
    {
        return $this->ecrire($request, $id, fn (Maquette $m, array $c) => $this->enregistrement->champ($this->moi(), $m, self::texte($c['cle'] ?? ''), self::texte($c['champ'] ?? ''), self::texte($c['avant'] ?? ''), self::texte($c['valeur'] ?? ''), self::texte($c['portee'] ?? '')));
    }

    #[Route('/maquettes/{id}/action', name: 'maquette_action', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function action(Request $request, int $id): JsonResponse
    {
        $moi = $this->moi();
        $e = $this->enregistrement;

        return $this->ecrire($request, $id, function (Maquette $m, array $c) use ($moi, $e, $request) {
            $cle = self::texte($c['cle'] ?? '');
            $semestre = (int) self::texte($c['semestre'] ?? '');
            $textes = static fn (string $k) => array_map(self::texte(...), array_values(\is_array($c[$k] ?? null) ? $c[$k] : []));
            $r = match (self::texte($c['action'] ?? '')) {
                'etape' => $e->ajouterEtape($moi, $m, $c),
                'modifier_etape' => $e->modifierEtape($moi, $m, $cle, $c),
                'copier' => $e->copierEtape($moi, $m, $cle, self::texte($c['source'] ?? '')),
                'ue' => $e->ajouterUe($moi, $m, $cle, $semestre),
                'module' => $e->ajouterModule($moi, $m, $cle, $semestre),
                'suivi' => $e->ajouterSuivi($moi, $m, $cle, $semestre),
                'retirer' => $e->retirer($moi, $m, $cle, true === ($c['confirme'] ?? false)),
                'defaire' => $e->restaurer($moi, $m, $this->copieGardee($request, $m)),
                'partager' => $e->partager($moi, $m, $cle, array_map('intval', $textes('avec')), $textes('types'), (int) self::texte($c['porte'] ?? ''), self::texte($c['code'] ?? ''), self::texte($c['empreinte'] ?? '')),
                'partager_numeros' => $e->partagerNumeros($moi, $m, $textes('cles'), $textes('types'), (int) self::texte($c['porte'] ?? '')),
                'separer' => $e->separer($moi, $m, $cle, self::texte($c['empreinte'] ?? '')),
                'garder_separe' => $e->garderSepare($moi, $m, $cle, self::texte($c['empreinte'] ?? '')),
                default => throw new Refus('Demande inconnue.', 400),
            };

            return $r;
        });
    }

    // ---------- outils ----------

    /** Ce qui vient d'être retiré est gardé dans la session, pour « Annuler ». */
    private const CLE_COPIE = 'maquette_retrait';

    private function copieGardee(Request $request, Maquette $m): array
    {
        [$id, $copie] = $request->getSession()->get(self::CLE_COPIE) ?? [null, null];
        if ($id !== $m->getId()) {
            throw new Refus('Il n\'y a plus rien à annuler.', 409);
        }

        return $copie;
    }

    /** @param callable(Maquette, array<string, mixed>): array<string, mixed> $action */
    private function ecrire(Request $request, int $id, callable $action): JsonResponse
    {
        return $this->repondre($request, function (array $c) use ($request, $id, $action) {
            $m = $this->lisible($id);
            $r = $this->journal->transaction($this->moi(), $this->annee(), $m, static fn (Maquette $m) => $action($m, $c));
            if (isset($r['copie'])) {
                $request->getSession()->set(self::CLE_COPIE, [$id, $r['copie']]);
                $r['defaire'] = true;
                unset($r['copie']);
            } elseif ('defaire' === ($c['action'] ?? null)) {
                $request->getSession()->remove(self::CLE_COPIE);
            }
            $this->em->clear(); // l'état rendu est relu en base

            return $r + ['etat' => $this->etat->etat($this->gestion->trouver($id), self::connues($c))];
        });
    }

    /** @param callable(array<string, mixed>): array<string, mixed> $action */
    private function repondre(Request $request, callable $action): JsonResponse
    {
        if (!$this->isCsrfTokenValid('maquette', (string) $request->headers->get('X-Jeton'))) {
            return new JsonResponse(['erreur' => 'Session expirée : rechargez la page.'], 403);
        }
        $corps = json_decode($request->getContent(), true);
        if (!\is_array($corps)) {
            return new JsonResponse(['erreur' => 'Requête incomplète.'], 400);
        }
        try {
            return new JsonResponse($action($corps));
        } catch (Refus $e) {
            return new JsonResponse(['erreur' => $e->getMessage()] + $e->details, $e->statut);
        }
    }

    /** Consulter une maquette : un droit dans sa formation, ou y enseigner (2.2.3). */
    private function lisible(int $id): Maquette
    {
        $m = $this->gestion->trouver($id);
        if (!$this->organisation->visible($this->moi(), $this->annee(), $m->getFormation())) {
            throw new Refus('Vous ne voyez pas les maquettes de cette formation.', 403);
        }

        return $m;
    }

    private static function texte(mixed $v): string
    {
        return \is_scalar($v) ? (string) $v : throw new Refus('Requête incomplète.', 400);
    }

    private static function connues(array $c): array
    {
        return \is_array($c['connues'] ?? null) ? $c['connues'] : [];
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
