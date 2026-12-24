<?php

namespace App\Service\MaquetteExcel;

use App\Entity\Annee;
use App\Entity\ElementMaquette;
use App\Entity\Etape;
use App\Entity\ExportEtape;
use App\Entity\ImportMaquette;
use App\Entity\Maquette;
use App\Entity\Modification;
use App\Entity\Personne;
use App\Enum\EtatAnnee;
use App\Service\Droits;
use App\Service\Refus;
use App\Service\Xlsx\ClasseurIllisible;
use App\Service\Xlsx\LectureClasseur;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Échanges d'une maquette avec Excel (UC-3 ; 2.1.1, 2.1.2) : exporter une étape, analyser un fichier, reporter ce que la personne retient, annuler.
 * Le fichier n'est jamais gardé : le navigateur l'envoie pour l'analyse, puis de nouveau avec les réponses. L'empreinte de l'analyse
 * garantit que ce qui est appliqué est ce qui a été relu ; si la maquette a changé entre-temps, rien n'est écrit (T1).
 */
class ImportsMaquette
{
    public function __construct(private readonly EntityManagerInterface $em, private readonly Droits $droits, private readonly EtatEtape $etats, private readonly FichierEtape $fichierEtape,
        private readonly FichierUniversite $fichierUniversite, private readonly Application $application, private readonly Sauvegarde $sauvegarde)
    {
    }

    // ---------- droits ----------

    public function peutLire(Personne $moi, Annee $a, Maquette $m): bool
    {
        return $this->droits->surNoeud($moi, $a, $m->getFormation(), false);
    }

    public function peutModifier(Personne $moi, Annee $a, Maquette $m): bool
    {
        return EtatAnnee::Close !== $a->getEtat() && $this->droits->surNoeud($moi, $a, $m->getFormation(), true);
    }

    public function peutGenerer(Personne $moi, Annee $a, Maquette $m): bool
    {
        return $this->droits->surNoeud($moi, $a, $m->getFormation(), true);
    }

    private function exiger(Personne $moi, Annee $a, Maquette $m, bool $modification = true): void
    {
        if (EtatAnnee::Close === $a->getEtat()) {
            throw new Refus('Année close : lecture seule.', 403);
        }
        if (!($modification ? $this->peutModifier($moi, $a, $m) : $this->peutLire($moi, $a, $m))) {
            throw new Refus('Vous n\'avez pas ' . ($modification ? 'la modification' : 'la lecture') . ' sur ' . $m->getFormation()->getNom() . '.', 403);
        }
    }

    // ---------- une étape ----------

    /** Classeur de l'étape ; la copie du moment est gardée pour comparer au retour. @return array{0: string, 1: string} nom et contenu */
    public function exporter(Personne $moi, Annee $a, Etape $e): array
    {
        $this->exiger($moi, $a, $e->getMaquette(), false);
        $etat = $this->etats->lire($e);
        $this->em->persist($x = new ExportEtape($e, $moi, $etat));
        $this->em->flush();

        return [self::nomFichier($e), $this->fichierEtape->ecrire($etat, $e->getMaquette()->getId(), $x->getId(), $this->noms($e->getMaquette()))];
    }

    public static function nomFichier(Etape $e): string
    {
        return 'maquette-' . self::pourFichier($e->getMaquette()->getNom()) . '-' . self::pourFichier($e->getLibelle()) . '.xlsx';
    }

    public static function pourFichier(string $t): string
    {
        return trim((string) preg_replace('/[^a-z0-9]+/', '-', (string) transliterator_transliterate('Any-Latin; Latin-ASCII; Lower()', $t)), '-');
    }

    public function dernierExport(Etape $e): ?ExportEtape
    {
        return $this->em->getRepository(ExportEtape::class)->findOneBy(['etape' => $e], ['id' => 'DESC']);
    }

    public function analyserEtape(Personne $moi, Annee $a, Etape $e, string $fichier): array
    {
        $this->exiger($moi, $a, $e->getMaquette());

        return $this->pourEcran($this->lireEtape($e, $fichier));
    }

    /** @param array<string, string> $choix clé de changement => fichier ou planif */
    public function appliquerEtape(Personne $moi, Annee $a, Etape $e, string $fichier, string $nom, string $empreinte, array $choix): array
    {
        $this->exiger($moi, $a, $e->getMaquette());

        return $this->appliquer($moi, $e->getMaquette(), 'etape', $nom, $empreinte, $choix, fn () => $this->lireEtape($e, $fichier), ', dans ' . $e->getLibelle());
    }

    private function lireEtape(Etape $e, string $fichier): array
    {
        $m = $e->getMaquette();
        $c = $this->ouvrir($fichier);
        $i = $this->protege(fn () => $this->fichierEtape->identite($c));
        if ($i['etape'] !== $e->getId() || $i['maquette'] !== $m->getId()) {
            throw new Refus("Ce fichier est celui d'une autre étape, « {$i['nom']} » : réimportez-le depuis cette étape-là.");
        }
        $x = $this->em->find(ExportEtape::class, $i['export']);
        if (!$x || $x->getEtape() !== $e) {
            throw new Refus('La copie faite à l\'export de ce fichier n\'existe plus : exportez de nouveau l\'étape, puis reportez-y vos modifications.');
        }
        $planif = $this->etats->lire($e);
        $numeros = array_values(array_filter($m->getElements()->map(static fn (ElementMaquette $el) => $el->getCode())->getValues()));
        [$etat, $avis] = $this->protege(fn () => $this->fichierEtape->lire($c, $planif, $x->getCopie(), $numeros));
        $liens = $this->etats->liens($e);
        $communs = [];

        return [
            'fichiers' => [$planif['cle'] => $etat], 'questions' => [],
            'changements' => Comparaison::faire($planif, $etat, $x->getCopie(), $liens, $communs, $this->noms($m)),
            'avis' => array_map(static fn ($v) => "{$v['ou']}, {$v['quoi']} : {$v['pourquoi']}.", $avis),
            'empreinte' => self::empreinte($fichier, [$planif, $liens]),
        ];
    }

    // ---------- le fichier de l'université ----------

    /** @param array<string, string> $reponses question => réponse */
    public function analyserUniversite(Personne $moi, Annee $a, Maquette $m, string $fichier, array $reponses): array
    {
        $this->exiger($moi, $a, $m);

        return $this->pourEcran($this->lireUniversite($m, $fichier, $reponses));
    }

    /** @param array<string, string> $reponses @param array<string, string> $choix */
    public function appliquerUniversite(Personne $moi, Annee $a, Maquette $m, string $fichier, string $nom, string $empreinte, array $reponses, array $choix): array
    {
        $this->exiger($moi, $a, $m);

        return $this->appliquer($moi, $m, 'universite', $nom, $empreinte, $choix, fn () => $this->lireUniversite($m, $fichier, $reponses), ', dans ' . $m->getNom());
    }

    private function lireUniversite(Maquette $m, string $fichier, array $reponses): array
    {
        $c = $this->ouvrir($fichier);
        $lu = $this->protege(fn () => $this->fichierUniversite->lire($c, $reponses));
        $planif = $liens = [];
        foreach ($m->getEtapes() as $e) {
            $x = $this->etats->lire($e);
            $planif[$x['cle']] = $x + ['parcours' => $e->getParcours(), 'modalite' => $e->getModalite()->value];
            $liens[$x['cle']] = $this->etats->liens($e);
        }
        $fichiers = Rapprochement::faire($lu['etapes'], $planif);
        $noms = $this->noms($m) + array_map(static fn ($f) => $f['nom'], $fichiers);
        $changements = $communs = $etapes = [];
        foreach ($fichiers as $cle => $f) {
            $l = Comparaison::faire($planif[$cle] ?? ['cle' => $cle, 'id' => null], $f, null, $liens[$cle] ?? [], $communs, $noms);
            array_push($changements, ...array_map(static fn ($x) => isset($planif[$cle]) && 'etape' !== $x['g'] ? ['ou' => "{$f['nom']}, " . lcfirst($x['ou'])] + $x : $x, $l));
            $etapes[] = ['nom' => $f['nom'], 'onglet' => $f['onglet'], 'nouvelle' => !isset($planif[$cle]), 'ue' => \count($f['ue']), 'modules' => \count($f['mod']), 'hors' => \count($f['hors'])];
        }
        foreach (array_diff_key($planif, $fichiers) as $p) {
            $lu['avis'][] = "{$p['nom']} : absente du fichier, elle ne change pas.";
        }

        return ['fichiers' => $fichiers, 'questions' => $lu['questions']->liste(), 'changements' => $changements, 'avis' => $lu['avis'], 'etapes' => $etapes, 'empreinte' => self::empreinte($fichier, [$planif, $liens, $reponses])];
    }

    // ---------- appliquer, annuler ----------

    private function appliquer(Personne $moi, Maquette $m, string $source, string $nom, string $empreinte, array $choix, callable $lire, string $ou): array
    {
        $db = $this->em->getConnection();
        $db->beginTransaction();
        try {
            $this->em->lock($m, LockMode::PESSIMISTIC_WRITE); // un import à la fois ; tout est relu ensuite
            $r = $lire();
            if (array_filter($r['questions'], static fn ($q) => null === $q['reponse'])) {
                throw new Refus('Il reste des points sans réponse : rien n\'est importé.', 422, ['analyse' => $this->pourEcran($r)]);
            }
            if ($empreinte !== $r['empreinte']) {
                throw new Refus('La maquette a changé pendant votre relecture : rien n\'est enregistré. Vérifiez de nouveau les changements.', 409, ['analyse' => $this->pourEcran($r)]);
            }
            $retenus = [];
            foreach ($r['changements'] as $c) {
                $x = $choix[$c['cle']] ?? null;
                if (\in_array($c['sorte'], ['conflit', 'retrait', 'erreur'], true) && !\in_array($x, 'erreur' === $c['sorte'] ? ['planif'] : ['planif', 'fichier'], true)) {
                    throw new Refus('Il reste des points à décider : rien n\'est enregistré.', 422);
                }
                if (('modif' === $c['sorte'] && 'planif' !== $x) || (\in_array($c['sorte'], ['conflit', 'retrait'], true) && 'fichier' === $x)) {
                    $retenus[] = $c;
                }
            }
            if (!$retenus) {
                throw new Refus('Aucun changement à enregistrer.');
            }
            $avant = $this->sauvegarde->photo($m->getId());
            $this->application->appliquer($m, $r['fichiers'], $retenus, $moi);
            $this->em->flush();
            $import = new ImportMaquette($m, $moi, $source, mb_substr($nom ?: 'fichier Excel', 0, 255), $this->sauvegarde->difference($avant, $this->sauvegarde->photo($m->getId())));
            $this->em->persist($import);
            $n = \count($retenus);
            $this->em->persist(new Modification($moi, 'maq-' . $m->getId(), $m->getNom(), 'import Excel', null, mb_substr($nom, 0, 200) . " : $n changement" . ($n > 1 ? 's' : '')));
            $this->em->flush();
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();
            throw $e;
        }

        return ['message' => $n . ($n > 1 ? ' changements repris' : ' changement repris') . ' du fichier' . $ou . '.', 'import' => $import->getId(), 'imports' => $this->journal($m)];
    }

    /** Remet la maquette comme avant l'import, en une fois. Si des lignes importées ont changé depuis, il faut le confirmer. */
    public function annuler(Personne $moi, Annee $a, ImportMaquette $import, bool $confirme): array
    {
        $m = $import->getMaquette();
        $this->exiger($moi, $a, $m);
        [$id, $maquette, $personne, $nom] = [$import->getId(), $m->getId(), $moi->getId(), $m->getNom()];
        $db = $this->em->getConnection();
        $db->beginTransaction();
        try {
            $this->em->lock($m, LockMode::PESSIMISTIC_WRITE);
            $this->em->refresh($import);
            if ($import->isAnnule()) {
                throw new Refus('Cet import est déjà annulé.', 409);
            }
            $n = $this->sauvegarde->changeesDepuis($maquette, $import->getEtatAvant());
            if ($n && !$confirme) {
                throw new Refus(($n > 1 ? "$n lignes importées ont changé" : 'Une ligne importée a changé') . ' depuis. Annuler l\'import effacerait aussi ' . ($n > 1 ? 'ces changements' : 'ce changement') . '.', 409, ['confirmer' => true]);
            }
            $this->sauvegarde->restaurer($maquette, $import->getEtatAvant());
            $this->em->clear(); // la base a changé sous les entités
            $import = $this->em->find(ImportMaquette::class, $id)->setAnnule(true);
            $this->em->persist(new Modification($this->em->find(Personne::class, $personne), "maq-$maquette", $nom, 'import Excel annulé', $import->getFichier(), null));
            $this->em->flush();
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();
            throw $e;
        }

        return ['message' => 'Import annulé : la maquette est comme avant.', 'imports' => $this->journal($this->em->find(Maquette::class, $maquette))];
    }

    /** Derniers imports, pour les annuler. @return list<array{id: int, date: string, auteur: string, fichier: string, source: string, annule: bool}> */
    public function journal(Maquette $m): array
    {
        return array_map(static fn (ImportMaquette $i) => [
            'id' => $i->getId(), 'date' => $i->getDate()->format('d/m/Y H:i'), 'auteur' => $i->getAuteur()?->getNomComplet() ?? 'personne supprimée', 'fichier' => $i->getFichier(),
            'source' => 'etape' === $i->getSource() ? 'fichier d\'une étape' : 'fichier de l\'université', 'annule' => $i->isAnnule(),
        ], $this->em->getRepository(ImportMaquette::class)->findBy(['maquette' => $m], ['id' => 'DESC'], 5));
    }

    // ---------- outils ----------

    /** @return array<string, string> clé d'étape => nom */
    private function noms(Maquette $m): array
    {
        $r = [];
        foreach ($m->getEtapes() as $e) {
            $r[EtatEtape::cle($e)] = $e->getLibelle();
        }

        return $r;
    }

    private function ouvrir(string $fichier): LectureClasseur
    {
        return $this->protege(static fn () => new LectureClasseur($fichier));
    }

    private function protege(callable $f): mixed
    {
        try {
            return $f();
        } catch (ClasseurIllisible $e) {
            throw new Refus($e->getMessage());
        }
    }

    private static function empreinte(string $fichier, array $planif): string
    {
        return hash('xxh128', hash_file('sha256', $fichier) . json_encode($planif, \JSON_THROW_ON_ERROR));
    }

    private function pourEcran(array $r): array
    {
        return [
            'empreinte' => $r['empreinte'], 'questions' => $r['questions'], 'avis' => $r['avis'], 'etapes' => $r['etapes'] ?? [],
            'changements' => array_map(static fn ($c) => array_intersect_key($c, array_flip(['cle', 'g', 'ou', 'quoi', 'sorte', 'avant', 'apres', 'pourquoi', 'note', 'nouveau'])), $r['changements']),
        ];
    }
}
