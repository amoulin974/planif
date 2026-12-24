<?php

namespace App\Controller;

use App\Entity\Annee;
use App\Entity\Etape;
use App\Entity\ImportMaquette;
use App\Entity\Maquette;
use App\Entity\Personne;
use App\Service\AnneeTravail;
use App\Service\MaquetteExcel\GenerationUniversite;
use App\Service\MaquetteExcel\ImportsMaquette;
use App\Service\Refus;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Exception\RouteNotFoundException;

/** Maquette et Excel (UC-3 ; 2.1.1, 2.1.2, 2.1.11) : fichier de travail d'une étape, fichier de l'université importé ou généré. */
class MaquetteExcelController extends AbstractController
{
    private const JETON = 'maquette-excel';

    public function __construct(private readonly AnneeTravail $annees, private readonly ImportsMaquette $imports, private readonly GenerationUniversite $generation)
    {
    }

    // ---------- fichier d'une étape : une seule page pour exporter et réimporter ----------

    #[Route('/etapes/{id}/exporter', name: 'etape_exporter', requirements: ['id' => '\d+'], methods: ['GET'])]
    #[Route('/etapes/{id}/importer', name: 'etape_importer', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function etape(Etape $etape): Response
    {
        $m = $etape->getMaquette();
        $this->lecture($m);

        return $this->render('maquette_excel/etape.html.twig', $this->commun($m) + [
            'etape' => $etape, 'fichier' => ImportsMaquette::nomFichier($etape), 'export' => $this->imports->dernierExport($etape)?->getDate(),
        ]);
    }

    /** L'export garde une copie de l'étape : il s'envoie en POST. */
    #[Route('/etapes/{id}/exporter', name: 'etape_exporter_fichier', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function exporter(Etape $etape, Request $request): Response
    {
        return $this->repondre($request, function () use ($etape) {
            [$nom, $contenu] = $this->imports->exporter($this->moi(), $this->annee(), $etape);

            return $this->fichier($nom, $contenu);
        });
    }

    #[Route('/etapes/{id}/importer/analyser', name: 'etape_importer_analyser', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function analyserEtape(Etape $etape, Request $request): Response
    {
        return $this->repondre($request, fn () => $this->imports->analyserEtape($this->moi(), $this->annee(), $etape, $this->envoye($request)[0]));
    }

    #[Route('/etapes/{id}/importer/appliquer', name: 'etape_importer_appliquer', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function appliquerEtape(Etape $etape, Request $request): Response
    {
        return $this->repondre($request, function () use ($etape, $request) {
            [$fichier, $nom] = $this->envoye($request);

            return $this->imports->appliquerEtape($this->moi(), $this->annee(), $etape, $fichier, $nom, $request->request->getString('empreinte'), $this->table($request, 'choix'));
        });
    }

    // ---------- fichier de l'université ----------

    #[Route('/maquettes/{id}/importer', name: 'maquette_importer', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function importer(Maquette $maquette): Response
    {
        $this->lecture($maquette);

        return $this->render('maquette_excel/importer.html.twig', $this->commun($maquette));
    }

    #[Route('/maquettes/{id}/importer/analyser', name: 'maquette_importer_analyser', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function analyser(Maquette $maquette, Request $request): Response
    {
        return $this->repondre($request, fn () => $this->imports->analyserUniversite($this->moi(), $this->annee(), $maquette, $this->envoye($request)[0], $this->table($request, 'reponses')));
    }

    #[Route('/maquettes/{id}/importer/appliquer', name: 'maquette_importer_appliquer', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function appliquer(Maquette $maquette, Request $request): Response
    {
        return $this->repondre($request, function () use ($maquette, $request) {
            [$fichier, $nom] = $this->envoye($request);

            return $this->imports->appliquerUniversite($this->moi(), $this->annee(), $maquette, $fichier, $nom, $request->request->getString('empreinte'), $this->table($request, 'reponses'), $this->table($request, 'choix'));
        });
    }

    #[Route('/maquettes/imports/{id}/annuler', name: 'maquette_import_annuler', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function annuler(ImportMaquette $import, Request $request): Response
    {
        return $this->repondre($request, fn () => $this->imports->annuler($this->moi(), $this->annee(), $import, '1' === $request->request->getString('confirme')));
    }

    #[Route('/maquettes/{id}/generer', name: 'maquette_generer', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function generer(Maquette $maquette): Response
    {
        $this->lecture($maquette);
        $controles = $this->generation->controles($maquette);

        return $this->render('maquette_excel/generer.html.twig', $this->commun($maquette) + ['controles' => $controles, 'pret' => $maquette->getEtapes()->count() && GenerationUniversite::pret($controles)]);
    }

    #[Route('/maquettes/{id}/generer', name: 'maquette_generer_fichier', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function genererFichier(Maquette $maquette, Request $request): Response
    {
        return $this->repondre($request, function () use ($maquette) {
            // droit de l'action 2.1.11 ; ne change rien à la maquette, donc possible aussi sur une année close
            $this->imports->peutGenerer($this->moi(), $this->annee(), $maquette) || throw new Refus('Vous n\'avez pas la modification sur ' . $maquette->getFormation()->getNom() . '.', 403);
            if ($maquette->getEtapes()->isEmpty()) {
                throw new Refus('La maquette n\'a pas encore d\'étape.');
            }
            $a = $this->annee();
            $controles = $this->generation->controles($maquette);
            $nom = 'maquette-' . ImportsMaquette::pourFichier($maquette->getNom()) . '-' . $a->getCode() . (GenerationUniversite::pret($controles) ? '' : '-brouillon') . '.xlsx';

            return $this->fichier($nom, $this->generation->ecrire($maquette, $a, $controles));
        });
    }

    // ---------- outils ----------

    /** @return array<string, mixed> */
    private function commun(Maquette $m): array
    {
        return [
            'maquette' => $m, 'jeton' => self::JETON, 'annee' => $this->annee(), 'modifiable' => $this->imports->peutModifier($this->moi(), $this->annee(), $m),
            'peutGenerer' => $this->imports->peutGenerer($this->moi(), $this->annee(), $m), 'imports' => $this->imports->journal($m),
            'lienMaquettes' => $this->lien('maquettes'), 'lienMaquette' => $this->lien('maquette', ['id' => $m->getId()]),
        ];
    }

    /** Adresse d'un écran, ou null tant qu'il n'existe pas */
    private function lien(string $route, array $p = []): ?string
    {
        try {
            return $this->generateUrl($route, $p);
        } catch (RouteNotFoundException) {
            return null;
        }
    }

    private function lecture(Maquette $m): void
    {
        if (!$this->imports->peutLire($this->moi(), $this->annee(), $m)) {
            throw $this->createAccessDeniedException('Cette maquette n\'est pas dans votre périmètre.');
        }
    }

    private function repondre(Request $request, callable $action): Response
    {
        if (!$this->isCsrfTokenValid(self::JETON, (string) $request->headers->get('X-Jeton'))) {
            return new JsonResponse(['erreur' => 'Session expirée : rechargez la page.'], 403);
        }
        try {
            $r = $action();
        } catch (Refus $e) {
            return new JsonResponse(['erreur' => $e->getMessage()] + $e->details, $e->statut);
        }

        return $r instanceof Response ? $r : new JsonResponse($r);
    }

    /** @return array{0: string, 1: string} chemin temporaire et nom d'origine */
    private function envoye(Request $request): array
    {
        $f = $request->files->get('fichier');
        if (!$f instanceof UploadedFile) {
            throw new Refus('Aucun fichier reçu.', 400);
        }
        if (!$f->isValid()) {
            throw new Refus(\in_array($f->getError(), [\UPLOAD_ERR_INI_SIZE, \UPLOAD_ERR_FORM_SIZE], true) ? 'Le fichier est trop gros pour le serveur.' : 'Le fichier n\'est pas arrivé en entier : recommencez.', 422);
        }
        if (!\in_array(strtolower($f->getClientOriginalExtension()), ['xlsx', 'xlsm'], true)) {
            throw new Refus('Choisissez un classeur Excel .xlsx ou .xlsm.');
        }

        return [$f->getPathname(), mb_scrub($f->getClientOriginalName(), 'UTF-8')];
    }

    /** @return array<string, string> */
    private function table(Request $request, string $champ): array
    {
        $t = json_decode($request->request->getString($champ) ?: '{}', true);
        if (!\is_array($t) || array_filter($t, static fn ($v) => !\is_string($v))) {
            throw new Refus('Requête incomplète.', 400);
        }

        return $t;
    }

    private function fichier(string $nom, string $contenu): Response
    {
        return new Response($contenu, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $nom),
            'Cache-Control' => 'no-store',
        ]);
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
