<?php

namespace App\Service;

use App\Entity\Annee;
use App\Entity\AvisDepartement;
use App\Entity\CaseSeance;
use App\Entity\Composante;
use App\Entity\Departement;
use App\Entity\EnseignantModule;
use App\Entity\Formation;
use App\Entity\Intervention;
use App\Entity\Modification;
use App\Entity\Personne;
use App\Entity\PersonneAnnee;
use App\Entity\Statut;
use App\Enum\GenreRattachement;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Enseignants d'une formation pour une année (UC-17 ; 1.4.1 à 1.4.5), écran repris du wireframe /wireframes/enseignants.
 * Figurer dans une formation (Intervention) ne donne aucun droit. Statut, décharge et rattachement (PersonneAnnee) valent pour l'année,
 * dans toutes les formations ; un changement fait par une formation d'un autre département prévient les départements concernés (AvisDepartement).
 * Droits, refus et conflits (T1) sont vérifiés ici ; tout changement va au journal (objet per-7).
 */
class Enseignants
{
    private const CHAMPS = ['statut' => 'statut', 'dech' => 'décharge', 'motif' => 'motif de la décharge', 'ratt' => 'rattachement', 'hp' => 'code Hyperplanning'];
    /** fiche : champ => [libellé, taille] (dictionnaire des données) */
    private const FICHE = ['nom' => ['Le nom', 60], 'prenom' => ['Le prénom', 60], 'login' => ['L\'identifiant CAS', 50], 'rh' => ['L\'identifiant RH', 30], 'mail' => ['Le mail', 120], 'tel' => ['Le téléphone', 20], 'hp' => ['Le code Hyperplanning', 30]];
    /** résultats de recherche montrés au plus */
    private const MAXIMUM = 50;

    public function __construct(private readonly EntityManagerInterface $em, private readonly Droits $droits, private readonly UrlGeneratorInterface $urls)
    {
    }

    // ---------- lire ----------

    /** @return array<string, mixed> */
    public function etat(Personne $moi, Annee $a): array
    {
        $formations = array_values(array_filter($this->em->getRepository(Formation::class)->findBy([], ['nom' => 'ASC']), fn (Formation $f) => $this->droits->surNoeud($moi, $a, $f, false)));
        $modifiables = array_filter($formations, fn (Formation $f) => !$a->isClose() && $this->droits->surNoeud($moi, $a, $f, true));
        $vues = array_map(static fn (Formation $f) => $f->getId(), $formations);
        $presences = $this->presences($a);
        $fiches = $this->fiches($a);
        $prec = $this->precedente($a);
        $avant = $prec && $modifiables ? $this->presences($prec) : [];
        $fichesPrec = $prec && $modifiables ? $this->fiches($prec) : [];
        $personnes = [];
        $absents = [];
        foreach ($this->em->getRepository(Personne::class)->findBy([], ['nom' => 'ASC', 'prenom' => 'ASC']) as $p) {
            $id = $p->getId();
            $dans = array_intersect_key($presences[$id] ?? [], array_flip($vues));
            if ($dans) {
                // mail et téléphone : à qui peut ouvrir la fiche ; identifiant RH et motif de décharge : au département de rattachement
                $ouvre = (bool) array_filter($modifiables, static fn (Formation $f) => isset($dans[$f->getId()]));
                $rh = $this->voitDonneesRh($moi, $a, $formations, $dans, $fiches[$id] ?? null);
                $personnes[] = $this->personne($p, $fiches[$id] ?? null, $rh) + ['f' => $dans]
                    + ($ouvre ? ['mail' => $p->getCourriel() ?? '', 'tel' => $p->getTelephone() ?? ''] + ($rh ? ['rh' => $p->getIdentifiantRh() ?? ''] : []) : []);
            }
            foreach ($modifiables as $f) {
                if (isset($avant[$id][$f->getId()]) && !isset($presences[$id][$f->getId()])) {
                    $x = $this->completee($fiches[$id] ?? null, $fichesPrec[$id] ?? null);
                    $absents[$f->getId()][] = $this->personne($p, $x, $this->voitDonneesRh($moi, $a, [$f], [$f->getId() => true], $x));
                }
            }
        }

        return [
            'annee' => $a->getCode(),
            'precedente' => $prec?->getCode(),
            'close' => $a->isClose(),
            'formations' => array_map(static fn (Formation $f) => [
                'id' => $f->getId(), 'nom' => $f->getNom(), 'departement' => ($d = $f->getDepartementEn($a)) ? FicheDroits::cle($d) : null,
                'modif' => \in_array($f, $modifiables, true),
            ], $formations),
            'statuts' => array_map(static fn (Statut $s) => ['id' => $s->getId(), 'nom' => $s->getNom(), 'desactive' => $s->isDesactive()], $this->em->getRepository(Statut::class)->findBy([], ['rang' => 'ASC', 'nom' => 'ASC'])),
            'rattachements' => $this->rattachements(),
            'personnes' => $personnes,
            'absents' => (object) $absents,
            'avis' => array_map(fn (AvisDepartement $x) => $this->avis($moi, $a, $x), $this->avisNonLus($moi, $a)),
        ];
    }

    /** @return array<string, mixed> */
    private function personne(Personne $p, ?PersonneAnnee $x, bool $rh): array
    {
        return [
            'id' => $p->getId(), 'ident' => $p->getLoginCas() ?? ($rh ? $p->getIdentifiantRh() : null) ?? '', 'login' => $p->getLoginCas() ?? '', 'nom' => $p->getNom(), 'prenom' => $p->getPrenom(),
            'statut' => self::valeur($x, 'statut'), 'dech' => self::valeur($x, 'dech'), 'ratt' => self::valeur($x, 'ratt'), 'hp' => $p->getCodeHyperplanning() ?? '',
        ] + ($rh ? ['motif' => self::valeur($x, 'motif')] : []);
    }

    /**
     * Motif de décharge et identifiant RH : seulement pour qui a la modification sur le département (ou la composante) de rattachement,
     * même une année close ; les autres voient les heures de décharge (1.4.4, décidé le 24/12/2026).
     * Sans rattachement géré dans l'outil (extérieur, autre formation, pas encore choisi) : qui a la modification sur une de ses formations.
     *
     * @param list<Formation>   $formations
     * @param array<int, mixed> $dans       par formation
     */
    private function voitDonneesRh(Personne $moi, Annee $a, array $formations, array $dans, ?PersonneAnnee $x): bool
    {
        $peut = fn ($n): bool => $moi->isAdministrateur() || $this->droits->surNoeud($moi, $a, $n, true);
        if ($n = $x?->getDepartement() ?? $x?->getComposante()) {
            return $peut($n);
        }
        foreach ($formations as $f) {
            if (isset($dans[$f->getId()]) && $peut($f)) {
                return true;
            }
        }

        return false;
    }

    /** Un avis, sans le motif de la décharge pour qui n'a pas la modification sur le département. @return array<string, mixed> */
    private function avis(Personne $moi, Annee $a, AvisDepartement $x): array
    {
        $valeurs = [$x->getAvant() ?? '', $x->getApres() ?? ''];
        if (!$this->droits->surNoeud($moi, $a, $x->getDepartement(), true)) {
            $valeurs = array_map(static fn (string $v) => match ($x->getChamp()) {
                self::CHAMPS['motif'], 'identifiant RH' => '' === $v ? '' : 'non affiché',
                self::CHAMPS['dech'] => (string) preg_replace('/ h,.*$/su', ' h', $v),
                default => $v,
            }, $valeurs);
        }

        return [
            'id' => $x->getId(), 'departement' => $x->getDepartement()->getNom(),
            'personne' => $x->getPersonne()?->getNomComplet() ?? 'Module ' . trim($x->getModule()?->getCode() . ' ' . $x->getModule()?->getNomUsuel()), 'champ' => $x->getChamp(),
            'avant' => $valeurs[0], 'apres' => $valeurs[1], 'auteur' => $x->getAuteur()?->getNomComplet() ?? '', 'date' => $x->getDate()->format('d/m/Y'),
        ];
    }

    /** Recherche parmi toutes les personnes connues (1.4.1) ; les anciennes personnes sont comptées, montrées sur demande. */
    public function chercher(Personne $moi, Annee $a, string $formation, string $q, bool $anciennes): array
    {
        $this->formationModifiable($moi, $a, $formation);
        $q = self::plat($q);
        if (mb_strlen($q) < 2) {
            return ['personnes' => [], 'anciennes' => 0, 'encore' => 0];
        }
        $trouvees = array_values(array_filter($this->em->getRepository(Personne::class)->findBy([], ['nom' => 'ASC', 'prenom' => 'ASC']), static fn (Personne $p) => str_contains(self::plat(implode(' ', [$p->getPrenom(), $p->getNom(), $p->getPrenom(), $p->getLoginCas()])), $q)
            || (null !== $p->getIdentifiantRh() && self::plat($p->getIdentifiantRh()) === $q))); // l'identifiant RH, seulement en entier : il ne se devine pas
        $l = $this->resumes($trouvees, $a);
        $actives = array_values(array_filter($l, static fn (array $x) => $anciennes || !$x['ancienne']));

        return ['personnes' => \array_slice($actives, 0, self::MAXIMUM), 'anciennes' => \count($l) - \count($actives), 'encore' => max(0, \count($actives) - self::MAXIMUM)];
    }

    /**
     * De quoi reconnaître une personne dans une liste : nom, identifiant, statut, rattachement, formations de l'année.
     * Active (1.4.1) : un statut, un rattachement, une intervention ou un droit l'année choisie ou la précédente.
     *
     * @param list<Personne> $l
     *
     * @return list<array<string, mixed>>
     */
    private function resumes(array $l, Annee $a): array
    {
        if (!$l) {
            return [];
        }
        $prec = $this->precedente($a);
        $presences = $this->presences($a);
        $noms = [];
        foreach ($this->em->getRepository(Formation::class)->findAll() as $f) {
            $noms[$f->getId()] = $f->getNom();
        }
        $fiches = $this->fiches($a);
        $ratt = array_column($this->rattachements(), 'nom', 'cle');
        $actives = [];
        $derniere = [];
        foreach ($this->annees() as $x) {
            foreach ([
                'SELECT IDENTITY(z.personne) AS p FROM App\Entity\PersonneAnnee z WHERE z.annee = :a AND (z.statut IS NOT NULL OR z.rattachement IS NOT NULL)',
                'SELECT IDENTITY(z.personne) AS p FROM App\Entity\Intervention z WHERE z.annee = :a',
                'SELECT IDENTITY(z.personne) AS p FROM App\Entity\Affectation z WHERE z.annee = :a',
                'SELECT IDENTITY(z.personne) AS p FROM App\Entity\EnseignantModule z JOIN z.module m WHERE m.annee = :a AND z.personne IS NOT NULL',
            ] as $dql) {
                foreach ($this->em->createQuery($dql)->setParameter('a', $x)->getSingleColumnResult() as $id) {
                    $derniere[(int) $id] = $x->getCode();
                    if ($x === $a || $x === $prec) {
                        $actives[(int) $id] = true;
                    }
                }
            }
        }

        return array_map(function (Personne $p) use ($presences, $noms, $fiches, $ratt, $actives, $derniere) {
            $x = $fiches[$p->getId()] ?? null;

            return [
                'id' => $p->getId(), 'nom' => $p->getNom(), 'prenom' => $p->getPrenom(), 'ident' => $p->getLoginCas() ?? '',
                'statut' => $x?->getStatut()?->getNom() ?? '', 'ratt' => $ratt[self::valeur($x, 'ratt')] ?? '',
                'formations' => array_values(array_map(static fn (int $f) => $noms[$f], array_keys($presences[$p->getId()] ?? []))),
                'dans' => array_keys($presences[$p->getId()] ?? []),
                'ancienne' => !$p->isAdministrateur() && !isset($actives[$p->getId()]), 'derniere' => $derniere[$p->getId()] ?? '',
            ];
        }, $l);
    }

    /**
     * Où chacun est l'année donnée : personne => formation => modules et heures prévues. Une personne choisie dans un module
     * de la formation y est, même si son intervention manque (reprise, copie d'un module).
     *
     * @return array<int, array<int, array{modules: list<array{id: int, nom: string, url: string}>, heures: float}>>
     */
    private function presences(Annee $a): array
    {
        $r = [];
        foreach ($this->em->createQuery('SELECT IDENTITY(i.personne) AS p, IDENTITY(i.formation) AS f FROM App\Entity\Intervention i WHERE i.annee = :a')->setParameter('a', $a)->getArrayResult() as $l) {
            $r[(int) $l['p']][(int) $l['f']] = ['modules' => [], 'heures' => 0.0];
        }
        $heures = [];
        foreach ($this->em->createQuery('SELECT IDENTITY(c.enseignant) AS e, SUM(c.nombre * t.duree) AS h FROM ' . CaseSeance::class . ' c JOIN c.typeSeance t JOIN t.module m WHERE m.annee = :a GROUP BY c.enseignant')->setParameter('a', $a)->getArrayResult() as $l) {
            $heures[(int) $l['e']] = (float) $l['h'];
        }
        $modules = $this->em->createQuery('SELECT e, m, me, el FROM App\Entity\EnseignantModule e JOIN e.module m LEFT JOIN m.elements me LEFT JOIN me.element el WHERE m.annee = :a AND e.personne IS NOT NULL ORDER BY m.nomUsuel')->setParameter('a', $a)->getResult();
        foreach ($modules as $e) {
            /** @var EnseignantModule $e */
            $m = $e->getModule();
            [$p, $f] = [$e->getPersonne()->getId(), $m->getFormationPorteuse()->getId()];
            $r[$p][$f] ??= ['modules' => [], 'heures' => 0.0];
            $r[$p][$f]['modules'][] = ['id' => $m->getId(), 'nom' => trim($m->getCode() . ' ' . $m->getNomUsuel()), 'url' => $this->urls->generate('module', ['id' => $m->getId()])];
            $r[$p][$f]['heures'] = round($r[$p][$f]['heures'] + ($heures[$e->getId()] ?? 0), 2);
        }

        return $r;
    }

    /** @return array<int, PersonneAnnee> par personne */
    private function fiches(Annee $a): array
    {
        $r = [];
        foreach ($this->em->getRepository(PersonneAnnee::class)->findBy(['annee' => $a]) as $x) {
            $r[$x->getPersonne()->getId()] = $x;
        }

        return $r;
    }

    /** Liste fermée (1.4.5). @return list<array{cle: string, nom: string, archive: bool}> */
    private function rattachements(): array
    {
        $l = [];
        foreach ([Departement::class, Composante::class] as $classe) {
            foreach ($this->em->getRepository($classe)->findBy([], ['nom' => 'ASC']) as $n) {
                $l[] = ['cle' => FicheDroits::cle($n), 'nom' => $n->getNom(), 'archive' => $n->isArchive()];
            }
        }

        return [...$l, ['cle' => GenreRattachement::AutreFormation->value, 'nom' => 'Autre formation de l\'établissement', 'archive' => false], ['cle' => GenreRattachement::Exterieur->value, 'nom' => 'Extérieur à l\'établissement', 'archive' => false]];
    }

    /** @return list<Annee> de la plus ancienne à la plus récente */
    private function annees(): array
    {
        return $this->em->getRepository(Annee::class)->findBy([], ['code' => 'ASC']);
    }

    private function precedente(Annee $a): ?Annee
    {
        $l = array_filter($this->annees(), static fn (Annee $x) => $x->getCode() < $a->getCode());

        return $l ? end($l) : null;
    }

    // ---------- enregistrer une case ----------

    /** Une case de la ligne : statut, dech, motif, ratt, hp. Rend les noms des départements prévenus. @return list<string> */
    public function modifier(Personne $moi, Annee $a, string $formation, string $personne, string $champ, string $avant, string $valeur): array
    {
        $f = $this->formationModifiable($moi, $a, $formation);
        $p = $this->personneDe($f, $a, $personne);
        $this->exiger(isset(self::CHAMPS[$champ]), 'Champ inconnu.', 400);
        [$avant, $valeur] = [trim($avant), trim($valeur)];
        if ('hp' === $champ) {
            $actuel = $p->getCodeHyperplanning() ?? '';
            if ($actuel === $valeur) {
                return [];
            }
            $this->sansEcraser($p, $champ, $avant, $actuel, $actuel);
            $this->verifierTexte('hp', $valeur);
            $this->libres(['hp' => $valeur], $p);
            $p->setCodeHyperplanning($valeur ?: null);
            $this->noter($moi, $p, self::CHAMPS[$champ], $actuel, $valeur);
            $this->ecrire();

            return [];
        }
        $x = $this->em->getRepository(PersonneAnnee::class)->findOneBy(['personne' => $p, 'annee' => $a]);
        $rh = $this->voitDonneesRh($moi, $a, [$f], [$f->getId() => true], $x);
        $this->exiger($rh || 'motif' !== $champ, 'Le motif d\'une décharge n\'est visible et modifiable que par le département de rattachement.');
        $this->exiger($rh || 'ratt' !== $champ || !$x?->getMotifDecharge(), 'Cette personne a une décharge dont le motif n\'est connu que de son département : demandez-lui de changer le rattachement.', 422);
        if ('dech' === $champ) {
            [$avant, $valeur] = [self::nombre($avant), self::nombre($valeur)];
        }
        $actuel = self::valeur($x, $champ);
        if ($actuel === $valeur) {
            return [];
        }
        $this->sansEcraser($p, $champ, $avant, $actuel, $this->lisible($x, $champ));
        if (!$x) {
            $this->em->persist($x = new PersonneAnnee($p, $a));
        }
        $dept = $x->getDepartement();
        $lisible = $this->lisible($x, $champ);
        $motif = $x->getMotifDecharge();
        $this->poser($x, $champ, $valeur);
        $nouveau = $this->lisible($x, $champ);
        $this->noter($moi, $p, self::CHAMPS[$champ], $lisible, $nouveau, $a);
        if ('dech' === $champ && $motif && !$x->getMotifDecharge()) {
            $this->noter($moi, $p, self::CHAMPS['motif'], $motif, '', $a);
            $lisible .= ", $motif";
        }
        $prevenus = $this->prevenir($moi, $f, $a, $p, 'ratt' === $champ ? [$dept, $x->getDepartement()] : [$dept], self::CHAMPS[$champ], $lisible, $nouveau);
        $this->ecrire();

        return $prevenus;
    }

    private function poser(PersonneAnnee $x, string $champ, string $v): void
    {
        switch ($champ) {
            case 'statut':
                $s = '' === $v ? null : ($this->em->find(Statut::class, (int) $v) ?? throw new Refus('Statut inconnu : rechargez la page.', 422, ['champ' => 'statut']));
                if ($s?->isDesactive()) {
                    throw new Refus('Le statut « ' . $s->getNom() . ' » est désactivé : il n\'est plus proposé.', 422, ['champ' => 'statut']);
                }
                $x->setStatut($s);
                break;
            case 'dech':
                $x->setDecharge('' === $v ? null : (float) $v);
                if (!$x->getDecharge()) {
                    $x->setMotifDecharge(null);
                }
                break;
            case 'motif':
                $this->exiger('' === $v || $x->getDecharge() > 0, 'Le motif va avec une décharge : saisissez d\'abord les heures.', 422);
                $this->exiger(mb_strlen($v) <= 120, 'Le motif ne peut pas dépasser 120 caractères.', 422);
                $x->setMotifDecharge($v ?: null);
                break;
            case 'ratt':
                [$genre, $id] = explode('-', $v) + ['', ''];
                $classe = ['dep' => Departement::class, 'cmp' => Composante::class][$genre] ?? null;
                $n = $classe && ctype_digit($id) ? $this->em->find($classe, (int) $id) : null;
                $g = $n ? GenreRattachement::Gere : ('' === $v ? null : (GenreRattachement::tryFrom($v) ?? throw new Refus('Rattachement inconnu : rechargez la page.', 422, ['champ' => 'ratt'])));
                $this->exiger($n || GenreRattachement::Gere !== $g, 'Choisissez un département ou une composante.', 422);
                $this->exiger(!$n?->isArchive(), $n?->getNom() . ' est archivé.', 422);
                $x->setRattachement($g)->setDepartement($n instanceof Departement ? $n : null)->setComposante($n instanceof Departement ? $n->getComposante() : $n);
                break;
        }
    }

    /** Valeur d'une case, en texte, comme le navigateur l'envoie. */
    private static function valeur(?PersonneAnnee $x, string $champ): string
    {
        return !$x ? '' : match ($champ) {
            'statut' => (string) $x->getStatut()?->getId(),
            'dech' => null === $x->getDecharge() ? '' : (string) $x->getDecharge(),
            'motif' => $x->getMotifDecharge() ?? '',
            'ratt' => match (true) {
                null !== $x->getDepartement() => FicheDroits::cle($x->getDepartement()),
                null !== $x->getComposante() => FicheDroits::cle($x->getComposante()),
                default => $x->getRattachement()?->value ?? '',
            },
        };
    }

    /** La même, en clair, pour le journal, les avis et les conflits. */
    private function lisible(?PersonneAnnee $x, string $champ): string
    {
        $v = self::valeur($x, $champ);

        return match ($champ) {
            'statut' => $x?->getStatut()?->getNom() ?? '',
            'dech' => '' === $v ? '' : str_replace('.', ',', $v) . ' h',
            'ratt' => '' === $v ? '' : array_column($this->rattachements(), 'nom', 'cle')[$v] ?? '',
            default => $v,
        };
    }

    /**
     * Les départements de rattachement, avant et après, sauf celui de la formation qui fait le changement (1.4.4).
     *
     * @param list<?Departement> $departements
     *
     * @return list<string>
     */
    private function prevenir(Personne $moi, Formation $f, Annee $a, Personne $p, array $departements, string $champ, string $avant, string $apres): array
    {
        $r = [];
        foreach ($departements as $d) {
            if ($d && $d !== $f->getDepartementEn($a) && !isset($r[$d->getId()])) {
                $r[$d->getId()] = $d->getNom();
                $this->em->persist(new AvisDepartement($d, $p, $a, $moi, $champ, mb_substr($avant, 0, 150) ?: null, mb_substr($apres, 0, 150) ?: null));
            }
        }

        return array_values($r);
    }

    // ---------- avis au département ----------

    /**
     * Avis non lus de l'année, pour le responsable désigné du département et qui y a reçu la modification (ou au-dessus).
     * L'administration seule ne suffit pas : marquer lu un avis le retire pour tout le département.
     *
     * @return list<AvisDepartement>
     */
    private function avisNonLus(Personne $moi, Annee $a): array
    {
        $noeuds = [];
        foreach ($this->droits->affectations($moi, $a) as $x) {
            if ($x->isModification()) {
                $noeuds[] = $x->getNoeud();
            }
        }

        return array_values(array_filter(
            $this->em->getRepository(AvisDepartement::class)->findBy(['annee' => $a, 'lu' => false], ['id' => 'DESC']),
            static fn (AvisDepartement $x) => $x->getDepartement()->getResponsable() === $moi || \in_array($x->getDepartement(), $noeuds, true) || \in_array($x->getDepartement()->getComposante(), $noeuds, true),
        ));
    }

    /** @param list<string> $ids */
    public function marquerLus(Personne $moi, Annee $a, array $ids): void
    {
        $this->anneeOuverte($a);
        foreach ($this->avisNonLus($moi, $a) as $x) {
            if (\in_array((string) $x->getId(), $ids, true)) {
                $x->setLu(true);
            }
        }
        $this->em->flush();
    }

    // ---------- ajouter, reprendre, retirer ----------

    public function ajouter(Personne $moi, Annee $a, string $formation, string $personne): void
    {
        $f = $this->formationModifiable($moi, $a, $formation);
        $this->rendreDisponible($moi, $this->trouver($personne), $f, $a);
        $this->ecrire();
    }

    /** Reprend en une fois les personnes cochées parmi celles de l'année précédente (1.4.2). @param list<string> $ids */
    public function reprendre(Personne $moi, Annee $a, string $formation, array $ids): int
    {
        $f = $this->formationModifiable($moi, $a, $formation);
        $prec = $this->precedente($a);
        $avant = $prec ? $this->presences($prec) : [];
        $this->exiger((bool) $ids, 'Cochez au moins une personne.', 422);
        $n = 0;
        foreach (array_unique($ids) as $id) {
            $p = $this->trouver($id);
            $this->exiger(isset($avant[$p->getId()][$f->getId()]), $p->getNomComplet() . ' n\'était pas dans ' . $f->getNom() . ' l\'année précédente.', 422);
            $n += (int) $this->rendreDisponible($moi, $p, $f, $a);
        }
        $this->ecrire(); // une seule écriture : tout ou rien

        return $n;
    }

    /**
     * Crée l'intervention (1.4.2), sans enregistrer : la personne est proposée dans l'entête des modules, sans aucun droit.
     * Ce qui n'est pas saisi pour l'année vient de l'année précédente. Sert aussi quand une personne extérieure est choisie dans un module (3.4.4).
     */
    public function rendreDisponible(Personne $moi, Personne $p, Formation $f, Annee $a): bool
    {
        if ($this->em->getRepository(Intervention::class)->count(['personne' => $p, 'formation' => $f, 'annee' => $a])) {
            return false;
        }
        $this->em->persist(new Intervention($p, $f, $a));
        $this->noter($moi, $p, 'formations', null, $f->getNom(), $a);
        $this->prevenir($moi, $f, $a, $p, [$this->em->getRepository(PersonneAnnee::class)->findOneBy(['personne' => $p, 'annee' => $a])?->getDepartement()], 'formations', '', $f->getNom());
        $prec = $this->precedente($a);
        $source = $prec ? $this->em->getRepository(PersonneAnnee::class)->findOneBy(['personne' => $p, 'annee' => $prec]) : null;
        if ($source) {
            $x = $this->em->getRepository(PersonneAnnee::class)->findOneBy(['personne' => $p, 'annee' => $a]);
            $reprise = $this->completee($x, $source);
            if (!$x) {
                $this->em->persist($x = new PersonneAnnee($p, $a));
            }
            foreach (['statut', 'dech', 'motif', 'ratt'] as $c) {
                if (self::valeur($x, $c) !== self::valeur($reprise, $c)) {
                    $this->noter($moi, $p, self::CHAMPS[$c], $this->lisible($x, $c), $this->lisible($reprise, $c), $a);
                }
            }
            self::copier($reprise, $x);
        }

        return true;
    }

    /** Ce qui n'est pas saisi vient de l'année précédente ; une décharge à 0 est saisie ; un département archivé ne se reprend pas. Objet jamais enregistré. */
    private function completee(?PersonneAnnee $x, ?PersonneAnnee $source): ?PersonneAnnee
    {
        if (!$source) {
            return $x;
        }
        $r = new PersonneAnnee($source->getPersonne(), $source->getAnnee());
        if ($x) {
            self::copier($x, $r);
        }
        $r->setStatut($r->getStatut() ?? $source->getStatut());
        if (null === $r->getDecharge()) {
            $r->setDecharge($source->getDecharge())->setMotifDecharge($source->getMotifDecharge());
        }
        if (null === $r->getRattachement() && !$source->getDepartement()?->isArchive() && !$source->getComposante()?->isArchive()) {
            $r->setRattachement($source->getRattachement())->setDepartement($source->getDepartement())->setComposante($source->getComposante());
        }

        return $r;
    }

    private static function copier(PersonneAnnee $de, PersonneAnnee $vers): void
    {
        $vers->setStatut($de->getStatut())->setDecharge($de->getDecharge())->setMotifDecharge($de->getMotifDecharge())
            ->setRattachement($de->getRattachement())->setDepartement($de->getDepartement())->setComposante($de->getComposante());
    }

    /** Refusé si la personne est choisie dans un module de la formation cette année ; sa fiche est gardée. */
    public function retirer(Personne $moi, Annee $a, string $formation, string $personne): void
    {
        $f = $this->formationModifiable($moi, $a, $formation);
        $p = $this->personneDe($f, $a, $personne);
        if ($l = $this->presences($a)[$p->getId()][$f->getId()]['modules'] ?? []) {
            throw new Refus($p->getNomComplet() . ' enseigne dans ' . \count($l) . (\count($l) > 1 ? ' modules' : ' module') . ' de ' . $f->getNom() . '. Il faut d\'abord y choisir quelqu\'un d\'autre.', 422, ['modules' => $l]);
        }
        foreach ($this->em->getRepository(Intervention::class)->findBy(['personne' => $p, 'formation' => $f, 'annee' => $a]) as $i) {
            $this->em->remove($i);
        }
        $this->noter($moi, $p, 'formations', $f->getNom(), null, $a);
        $this->ecrire();
    }

    // ---------- créer une personne, modifier sa fiche ----------

    /** @param array<string, string> $v rend l'identifiant de la personne créée et ajoutée à la formation */
    public function creer(Personne $moi, Annee $a, string $formation, array $v): int
    {
        $f = $this->formationModifiable($moi, $a, $formation);
        $v = array_map('trim', $v) + ['login' => '', 'rh' => '', 'tel' => '', 'hp' => '', 'statut' => '', 'ratt' => ''];
        $this->verifierFiche($v);
        $this->libres($v, null, $a);
        $proches = array_values(array_filter($this->em->getRepository(Personne::class)->findBy([], ['nom' => 'ASC']), static fn (Personne $p) => self::proche($p, $v['nom'], $v['prenom'])));
        if ($proches && '1' !== ($v['forcer'] ?? '')) {
            throw new Refus(\count($proches) > 1 ? 'Des personnes ont un nom proche. Est-ce l\'une d\'elles ?' : 'Une personne a un nom proche. Est-ce elle ?', 422, ['doute' => true, 'personnes' => $this->resumes($proches, $a)]);
        }
        $p = (new Personne($v['login'] ?: null, $v['prenom'], $v['nom']))->setIdentifiantRh($v['rh'] ?: null)->setCourriel($v['mail'])->setTelephone($v['tel'] ?: null)->setCodeHyperplanning($v['hp'] ?: null);
        $x = new PersonneAnnee($p, $a);
        foreach (['statut', 'ratt'] as $c) {
            if ('' !== $v[$c]) {
                $this->poser($x, $c, $v[$c]);
            }
        }
        $this->em->wrapInTransaction(function () use ($moi, $a, $f, $p, $x) {
            $this->em->persist($p);
            $this->em->persist($x);
            $this->em->persist(new Intervention($p, $f, $a));
            $this->prevenir($moi, $f, $a, $p, [$x->getDepartement()], self::CHAMPS['ratt'], '', $this->lisible($x, 'ratt'));
            $this->ecrire(); // l'identifiant de la personne est connu : le journal peut le nommer
            $this->noter($moi, $p, 'création', null, $p->getNomComplet());
            $this->noter($moi, $p, 'formations', null, $f->getNom(), $a);
            foreach (['statut', 'ratt'] as $c) {
                if ('' !== self::valeur($x, $c)) {
                    $this->noter($moi, $p, self::CHAMPS[$c], null, $this->lisible($x, $c), $a);
                }
            }
            $this->ecrire();
        });

        return (int) $p->getId();
    }

    /** Fiche (1.4.4), pour toutes les années : seuls les champs changés sont comparés et enregistrés. @param array<string, string> $v */
    public function modifierFiche(Personne $moi, Annee $a, string $formation, string $personne, array $v): void
    {
        $f = $this->formationModifiable($moi, $a, $formation);
        $p = $this->personneDe($f, $a, $personne);
        $x = $this->em->getRepository(PersonneAnnee::class)->findOneBy(['personne' => $p, 'annee' => $a]);
        if (!$this->voitDonneesRh($moi, $a, [$f], [$f->getId() => true], $x)) {
            unset($v['rh'], $v['avant_rh']); // l'écran ne le montre pas : il reste comme il est
        }
        $actuels = ['nom' => $p->getNom(), 'prenom' => $p->getPrenom(), 'login' => $p->getLoginCas() ?? '', 'rh' => $p->getIdentifiantRh() ?? '', 'mail' => $p->getCourriel() ?? '', 'tel' => $p->getTelephone() ?? ''];
        $v = array_intersect_key(array_map('trim', $v), $actuels + array_flip(array_map(static fn ($k) => "avant_$k", array_keys($actuels))));
        $change = array_filter($actuels, static fn (string $x, string $k) => isset($v[$k]) && $v[$k] !== $x, \ARRAY_FILTER_USE_BOTH);
        if (!$change) {
            return;
        }
        $this->exiger(!isset($change['login']) || '' === $actuels['login'], 'L\'identifiant CAS ne se modifie pas.', 422);
        foreach ($change as $k => $actuel) {
            if (($v["avant_$k"] ?? '') === $v[$k]) {
                $v[$k] = $actuel; // pas touché ici, changé entre-temps ailleurs : on garde la valeur enregistrée
                unset($change[$k]);
            } else {
                $this->sansEcraser($p, $k, $v["avant_$k"] ?? '', $actuel, $actuel);
            }
        }
        $apres = array_intersect_key($v, $actuels) + $actuels;
        $this->verifierFiche($apres);
        $this->libres(array_intersect_key($apres, $change), $p, $a);
        $p->setNom($apres['nom'])->setPrenom($apres['prenom'])->setIdentifiantRh($apres['rh'] ?: null)->setCourriel($apres['mail'])->setTelephone($apres['tel'] ?: null);
        if (isset($change['login'])) {
            $p->setLoginCas($apres['login']);
        }
        foreach ($change as $k => $actuel) {
            $this->noter($moi, $p, $k, $actuel, $apres[$k]);
            $lib = ['nom' => 'nom', 'prenom' => 'prénom', 'login' => 'identifiant CAS', 'rh' => 'identifiant RH', 'mail' => 'mail', 'tel' => 'téléphone'][$k];
            $this->prevenir($moi, $f, $a, $p, [$x?->getDepartement()], $lib, $actuel, $apres[$k]);
        }
        $this->ecrire();
    }

    // ---------- vérifications ----------

    private function formationModifiable(Personne $moi, Annee $a, string $id): Formation
    {
        $f = ctype_digit($id) ? $this->em->find(Formation::class, (int) $id) : null;
        $this->exiger(null !== $f, 'Formation introuvable : rechargez la page.', 404);
        $this->anneeOuverte($a);
        $this->exiger($this->droits->surNoeud($moi, $a, $f, true), 'Vous n\'avez pas la modification sur ' . $f->getNom() . '.');

        return $f;
    }

    private function anneeOuverte(Annee $a): void
    {
        $this->exiger(!$a->isClose(), 'Année close : lecture seule.');
    }

    private function trouver(string $id): Personne
    {
        return (ctype_digit($id) ? $this->em->find(Personne::class, (int) $id) : null) ?? throw new Refus('Personne introuvable : rechargez la page.', 404);
    }

    /** On ne modifie que les personnes de la formation. */
    private function personneDe(Formation $f, Annee $a, string $id): Personne
    {
        $p = $this->trouver($id);
        $dedans = $this->em->getRepository(Intervention::class)->count(['personne' => $p, 'formation' => $f, 'annee' => $a])
            || $this->em->createQuery('SELECT COUNT(e.id) FROM App\Entity\EnseignantModule e JOIN e.module m WHERE e.personne = :p AND m.annee = :a AND m.formationPorteuse = :f')->setParameters(['p' => $p, 'a' => $a, 'f' => $f])->getSingleScalarResult();
        $this->exiger($dedans, $p->getNomComplet() . ' n\'est pas dans ' . $f->getNom() . ' en ' . $a->getCode() . '.');

        return $p;
    }

    private function exiger(bool $vrai, string $sinon, int $statut = 403): void
    {
        if (!$vrai) {
            throw new Refus($sinon, $statut);
        }
    }

    private function verifierTexte(string $k, string $v): void
    {
        [$lib, $max] = self::FICHE[$k];
        if (mb_strlen($v) > $max) {
            throw new Refus("$lib ne peut pas dépasser $max caractères.", 422, ['champ' => $k]);
        }
    }

    /** @param array<string, string> $v */
    private function verifierFiche(array $v): void
    {
        $manque = array_filter(['nom' => 'le nom', 'prenom' => 'le prénom', 'mail' => 'le mail', 'login' => 'un identifiant, CAS ou RH'],
            static fn (string $k) => '' === ($v[$k] ?? '') && ('login' !== $k || '' === ($v['rh'] ?? '')), \ARRAY_FILTER_USE_KEY);
        if ($manque) {
            throw new Refus('Il manque ' . implode(', ', $manque) . '.', 422, ['champ' => array_key_first($manque)]);
        }
        foreach (array_keys(self::FICHE) as $k) {
            $this->verifierTexte($k, $v[$k] ?? '');
        }
        if (!preg_match('/^\S+@\S+\.\S+$/', $v['mail'])) {
            throw new Refus('Le mail n\'est pas une adresse valide.', 422, ['champ' => 'mail']);
        }
        if (preg_match('/\s/', $v['login'] ?? '')) {
            throw new Refus('L\'identifiant CAS ne contient pas d\'espace.', 422, ['champ' => 'login']);
        }
    }

    /** Identifiant, mail ou code Hyperplanning déjà pris par quelqu'un d'autre : refus, sans tenir compte des majuscules. @param array<string, string> $v */
    private function libres(array $v, ?Personne $sauf, ?Annee $a = null): void
    {
        $autres = array_filter($this->em->getRepository(Personne::class)->findAll(), static fn (Personne $p) => $p !== $sauf);
        $egal = static fn (string $k, ?string $x) => '' !== ($v[$k] ?? '') && null !== $x && mb_strtolower($x) === mb_strtolower($v[$k]);
        foreach (['login' => 'Identifiant CAS', 'rh' => 'Identifiant RH', 'mail' => 'Mail'] as $k => $lib) {
            $pris = array_values(array_filter($autres, static fn (Personne $p) => $egal($k, match ($k) { 'login' => $p->getLoginCas(), 'rh' => $p->getIdentifiantRh(), 'mail' => $p->getCourriel() })));
            if ($pris) {
                throw new Refus("$lib déjà utilisé par cette personne.", 422, ['champ' => $k, 'personnes' => $a ? $this->resumes($pris, $a) : []]);
            }
        }
        foreach ($autres as $p) {
            if ($egal('hp', $p->getCodeHyperplanning())) {
                throw new Refus('Code Hyperplanning « ' . $v['hp'] . ' » déjà pris par ' . $p->getNomComplet() . '.', 422, ['champ' => 'hp']);
            }
        }
    }

    /** Au plus deux lettres d'écart, nom et prénom dans un ordre ou dans l'autre. */
    private static function proche(Personne $p, string $nom, string $prenom): bool
    {
        $cible = substr(self::plat("$nom $prenom"), 0, 255);
        foreach (["{$p->getNom()} {$p->getPrenom()}", "{$p->getPrenom()} {$p->getNom()}"] as $x) {
            if (levenshtein(substr(self::plat($x), 0, 255), $cible) <= 2) {
                return true;
            }
        }

        return false;
    }

    /** T1 : la valeur enregistrée n'est plus celle que l'écran montrait. */
    private function sansEcraser(Personne $p, string $champ, string $avant, string $actuel, string $lisible): void
    {
        if ($avant !== $actuel) {
            $qui = $this->em->getRepository(Modification::class)->findOneBy(['objet' => 'per-' . $p->getId(), 'champ' => self::CHAMPS[$champ] ?? $champ], ['id' => 'DESC'])?->getAuteur()?->getNomComplet();
            throw new Refus('Modifié entre-temps' . ($qui ? " par $qui" : '') . '.', 409, ['champ' => $champ, 'actuel' => $actuel, 'actuelNom' => $lisible]);
        }
    }

    private static function nombre(string $v): string
    {
        if ('' === $v) {
            return '';
        }
        if (!preg_match('/^\d{1,4}([.,]\d{1,2})?$/', $v)) {
            throw new Refus("« $v » n'est pas un nombre d'heures.", 422, ['champ' => 'dech']);
        }

        return (string) (float) str_replace(',', '.', $v);
    }

    private function noter(Personne $moi, Personne $p, string $champ, ?string $avant, ?string $apres, ?Annee $a = null): void
    {
        $this->em->persist(new Modification($moi, 'per-' . $p->getId(), $p->getNomComplet(), $champ, $avant, $apres, $a));
    }

    private function ecrire(): void
    {
        try {
            $this->em->flush();
        } catch (UniqueConstraintViolationException) {
            throw new Refus('Quelqu\'un vient d\'enregistrer la même chose : rechargez la page.', 409);
        }
    }

    private static function plat(string $t): string
    {
        return trim((string) preg_replace('/[-\' ]+/', ' ', (string) transliterator_transliterate('Any-Latin; Latin-ASCII; Lower()', $t)));
    }
}
