<?php

namespace App\Service;

use App\Entity\Annee;
use App\Entity\Composante;
use App\Entity\Departement;
use App\Entity\Formation;
use App\Entity\Modification;
use App\Entity\Module;
use App\Entity\Personne;
use App\Entity\Promotion;
use App\Enum\EtatAnnee;
use App\Enum\TypeFormation;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Organisation et formations (UC-13, UC-14 ; 1.1.1 à 1.1.3, 1.1.6), écran repris du wireframe /wireframes/formations.
 * Chaque champ s'enregistre seul : le navigateur envoie la valeur qu'il affichait et la nouvelle ; si la valeur a changé
 * entre-temps, rien n'est écrasé (T1). Tous les droits sont vérifiés ici (NF1), tout changement va au journal (Modification).
 * Nœuds désignés par une clé : cmp-1, dep-2, for-3 (FicheDroits::cle).
 */
class Organisation
{
    private const TAILLES = ['nom' => 80, 'codeDiplome' => 20, 'codeHyperplanning' => 30];
    private const LIBELLES = ['nom' => 'Le nom', 'codeDiplome' => 'Le code diplôme', 'codeHyperplanning' => 'Le code Hyperplanning'];

    public function __construct(private readonly EntityManagerInterface $em, private readonly Droits $droits)
    {
    }

    // ---------- lire ----------

    /** Ce que la personne voit : ses nœuds en lecture, et les formations où elle a un pôle, un module ou un enseignement (1.1.1). */
    public function etat(Personne $moi, Annee $a): array
    {
        $formations = array_values(array_filter($this->em->getRepository(Formation::class)->findBy([], ['nom' => 'ASC']), fn (Formation $f) => $this->visible($moi, $a, $f)));
        $modules = [];
        foreach ($this->em->createQuery('SELECT p.id AS id, COUNT(m.id) AS n FROM App\Entity\Module m JOIN m.promotions p WHERE m.annee = :a GROUP BY p.id')->setParameter('a', $a)->getArrayResult() as $l) {
            $modules[$l['id']] = (int) $l['n'];
        }
        $promos = [];
        foreach ($this->em->getRepository(Promotion::class)->findBy(['annee' => $a], ['nomCourt' => 'ASC']) as $p) {
            $promos[$p->getFormation()->getId()][] = [
                'nom' => $p->getNomCourt(), 'libelle' => $p->getLibelle(), 'parcours' => $p->getParcours(), 'effectif' => $p->getEffectif(),
                'hp' => $p->getCodeHyperplanning() ?? '', 'modules' => $modules[$p->getId()] ?? 0, 'etat' => $p->getEtat()->value,
            ];
        }
        $composantes = $this->em->getRepository(Composante::class)->findBy([], ['nom' => 'ASC']);
        $departements = $this->em->getRepository(Departement::class)->findBy([], ['nom' => 'ASC']);

        return [
            'annee' => $a->getCode(),
            'close' => $a->isClose(),
            'admin' => $moi->isAdministrateur() && !$a->isClose(),
            'types' => array_column(TypeFormation::cases(), 'value'),
            'composantes' => array_values(array_map(fn (Composante $c) => [
                'cle' => FicheDroits::cle($c), 'nom' => $c->getNom(), 'archive' => $c->isArchive(), 'personnes' => $this->personnesDe($c),
                'modif' => $moi->isAdministrateur() && !$a->isClose(),
                'creer' => $this->droits->surNoeud($moi, $a, $c, true),
            ], array_filter($composantes, fn (Composante $c) => $this->droits->surNoeud($moi, $a, $c, false)))),
            'departements' => array_values(array_map(fn (Departement $d) => [
                'cle' => FicheDroits::cle($d), 'cmp' => FicheDroits::cle($d->getComposante()), 'nom' => $d->getNom(), 'archive' => $d->isArchive(), 'personnes' => $this->personnesDe($d),
                'modif' => $this->droits->surNoeud($moi, $a, $d->getComposante(), true),
                'creer' => $this->droits->surNoeud($moi, $a, $d, true),
            ], array_filter($departements, fn (Departement $d) => $this->droits->surNoeud($moi, $a, $d, false)))),
            'formations' => array_map(function (Formation $f) use ($moi, $a, $promos) {
                $lieu = $f->getDepartement() ?? $f->getComposante();

                return [
                    'cle' => FicheDroits::cle($f), 'nom' => $f->getNom(), 'type' => $f->getType()->value,
                    'codeDiplome' => $f->getCodeDiplome() ?? '', 'codeHyperplanning' => $f->getCodeHyperplanning() ?? '',
                    'lieu' => FicheDroits::cle($lieu), 'lieuNom' => $lieu->getNom(),
                    'modif' => $this->droits->surNoeud($moi, $a, $f, true),
                    'rattacher' => $this->droits->surNoeud($moi, $a, $lieu, true),
                    'promotions' => $promos[$f->getId()] ?? [],
                ];
            }, $formations),
            // où l'on peut rattacher une formation : composantes et départements non archivés, en modification
            'lieux' => array_values(array_map(
                static fn ($n) => ['cle' => FicheDroits::cle($n), 'nom' => $n->getNom()],
                array_filter([...$composantes, ...$departements], fn ($n) => !$n->isArchive() && $this->droits->surNoeud($moi, $a, $n, true)),
            )),
        ];
    }

    private function visible(Personne $p, Annee $a, Formation $f): bool
    {
        if ($this->droits->surNoeud($p, $a, $f, false)) {
            return true;
        }
        foreach ($this->em->getRepository(Module::class)->findBy(['annee' => $a, 'formationPorteuse' => $f]) as $m) {
            if ($this->droits->peutLire($p, $m)) {
                return true;
            }
        }

        return false;
    }

    // ---------- enregistrer ----------

    /** Un champ d'une composante, d'un département ou d'une formation. Rend un message à afficher, ou ''. */
    public function modifier(Personne $moi, Annee $a, string $cle, string $champ, string $avant, string $valeur): string
    {
        $this->ouverte($a);
        $n = $this->noeud($cle);
        $valeur = trim($valeur);
        if ('lieu' === $champ && $n instanceof Formation) {
            return $this->rattacher($moi, $a, $n, $avant, $valeur);
        }
        $permis = $n instanceof Formation ? $this->droits->surNoeud($moi, $a, $n, true) : $this->peutRenommer($moi, $a, $n);
        $this->exiger($permis, 'Vous ne pouvez pas modifier ' . FicheDroits::nom($n) . '.');
        $this->exiger('nom' === $champ || ($n instanceof Formation && \in_array($champ, ['type', 'codeDiplome', 'codeHyperplanning'], true)), 'Champ inconnu.', 400);
        $actuel = match ($champ) {
            'nom' => $n->getNom(),
            'type' => $n->getType()->value,
            'codeDiplome' => $n->getCodeDiplome() ?? '',
            'codeHyperplanning' => $n->getCodeHyperplanning() ?? '',
        };
        if ($actuel === $valeur) {
            return '';
        }
        $this->sansEcraser($cle, $champ, $avant, $actuel);
        $nomAvant = $n->getNom();
        if ('type' === $champ) {
            $n->setType(TypeFormation::tryFrom($valeur) ?? throw new Refus('Type de formation inconnu.'));
        } else {
            $this->verifierTexte($champ, $valeur);
            match ($champ) {
                'nom' => $this->nomLibre($n, $valeur, $n instanceof Departement ? $n->getComposante() : null),
                'codeDiplome' => $this->codeLibre($moi, $a, $valeur, $n),
                default => null,
            };
            match ($champ) {
                'nom' => $n->setNom($valeur),
                'codeDiplome' => $n->setCodeDiplome($valeur),
                'codeHyperplanning' => $n->setCodeHyperplanning('' === $valeur ? null : $valeur),
            };
        }
        $this->noter($moi, $cle, $nomAvant, $champ, $actuel, $valeur);
        $this->ecrire();

        return '';
    }

    private function rattacher(Personne $moi, Annee $a, Formation $f, string $avant, string $vers): string
    {
        $ancien = $f->getDepartement() ?? $f->getComposante();
        $this->exiger($this->droits->surNoeud($moi, $a, $ancien, true), 'Le rattachement se change par qui a la modification sur ' . FicheDroits::nom($ancien) . '.');
        $lieu = $this->noeud($vers);
        if ($lieu === $ancien) {
            return '';
        }
        $this->sansEcraser(FicheDroits::cle($f), 'lieu', $avant, FicheDroits::cle($ancien), $ancien->getNom());
        $this->verifierLieu($moi, $a, $lieu);
        // les années d'avant l'année de travail gardent l'ancien rattachement (1.1.6)
        $passees = array_values(array_filter($this->em->getRepository(Annee::class)->findAll(), static fn (Annee $x) => $x->getCode() < $a->getCode()));
        $f->rattacher($lieu instanceof Departement ? $lieu->getComposante() : $lieu, $lieu instanceof Departement ? $lieu : null, $passees);
        $this->noter($moi, FicheDroits::cle($f), $f->getNom(), 'lieu', $ancien->getNom(), $lieu->getNom());
        $this->ecrire();
        $this->droits->oublier();

        return sprintf('%s : rattachée à %s. Les années passées restent à %s.', $f->getNom(), $lieu->getNom(), $ancien->getNom());
    }

    /** @param array<string, string> $v rend la clé du nœud créé */
    public function creer(Personne $moi, Annee $a, string $genre, array $v): string
    {
        $this->ouverte($a);
        $v = array_map('trim', $v);
        $nom = $v['nom'] ?? '';
        $this->verifierTexte('nom', $nom);
        if ('composante' === $genre) {
            $this->exiger($moi->isAdministrateur(), 'Seul un administrateur crée une composante.');
            $n = new Composante($nom);
            $this->nomLibre($n, $nom, null);
        } elseif ('departement' === $genre) {
            $c = $this->noeud($v['lieu'] ?? '');
            $this->exiger($c instanceof Composante, 'Composante inconnue.', 400);
            $this->verifierLieu($moi, $a, $c);
            $n = new Departement($c, $nom);
            $this->nomLibre($n, $nom, $c);
        } elseif ('formation' === $genre) {
            $lieu = $this->noeud($v['lieu'] ?? '');
            $this->verifierLieu($moi, $a, $lieu);
            $code = $v['codeDiplome'] ?? '';
            $this->verifierTexte('codeDiplome', $code);
            $this->verifierTexte('codeHyperplanning', $v['codeHyperplanning'] ?? '');
            $this->codeLibre($moi, $a, $code, null);
            $n = (new Formation($lieu instanceof Departement ? $lieu->getComposante() : $lieu, $nom, $lieu instanceof Departement ? $lieu : null))
                ->setType(TypeFormation::tryFrom($v['type'] ?? '') ?? throw new Refus('Choisissez un type.', 422, ['champ' => 'type']))
                ->setCodeDiplome($code)->setCodeHyperplanning(($v['codeHyperplanning'] ?? '') ?: null);
        } else {
            throw new Refus('Demande inconnue.', 400);
        }
        $this->em->persist($n);
        $this->ecrire();
        $this->noter($moi, FicheDroits::cle($n), $nom, 'création', null, $nom);
        $this->ecrire();

        return FicheDroits::cle($n);
    }

    /** Archiver ou désarchiver une composante ou un département (1.1.6) ; jamais de suppression. */
    public function archiver(Personne $moi, Annee $a, string $cle, bool $archive): string
    {
        $this->ouverte($a);
        $n = $this->noeud($cle);
        $this->exiger(!$n instanceof Formation, 'Une formation ne s\'archive pas encore.', 400);
        $this->exiger($archive ? $this->peutRenommer($moi, $a, $n) : $moi->isAdministrateur(), $archive ? 'Vous ne pouvez pas archiver ' . FicheDroits::nom($n) . '.' : 'Seul un administrateur peut désarchiver.');
        if ($n->isArchive() === $archive) {
            return '';
        }
        if ($archive && $reste = $this->rattaches($n)) {
            throw new Refus('Impossible d\'archiver tant qu\'il reste : ' . implode(', ', $reste) . '. Rattachez-les d\'abord ailleurs.');
        }
        if (!$archive && $n instanceof Departement && $n->getComposante()->isArchive()) {
            throw new Refus('Désarchivez d\'abord ' . $n->getComposante()->getNom() . '.');
        }
        $n->setArchive($archive);
        $this->noter($moi, $cle, $n->getNom(), 'archivage', $archive ? 'non' : 'oui', $archive ? 'oui' : 'non');
        $this->ecrire();

        return $n->getNom() . ($archive ? ' : archivé.' : ' : désarchivé.');
    }

    // ---------- vérifications ----------

    /** Départements et formations encore rattachés, et personnes rattachées pour une année non close (1.4.5). @return list<string> */
    private function rattaches(Composante|Departement $n): array
    {
        if ($n instanceof Departement) {
            return [...array_map(static fn (Formation $f) => $f->getNom(), $this->em->getRepository(Formation::class)->findBy(['departement' => $n], ['nom' => 'ASC'])), ...$this->personnesDe($n)];
        }

        return [
            ...array_map(static fn (Departement $d) => $d->getNom(), $this->em->getRepository(Departement::class)->findBy(['composante' => $n, 'archive' => false], ['nom' => 'ASC'])),
            ...array_map(static fn (Formation $f) => $f->getNom(), $this->em->getRepository(Formation::class)->findBy(['composante' => $n], ['nom' => 'ASC'])),
            ...$this->personnesDe($n),
        ];
    }

    /** « 3 personnes en 2026-2027 » par année non close ; à la composante, celles qui n'ont pas de département. @return list<string> */
    private function personnesDe(Composante|Departement $n): array
    {
        $l = $this->em->createQuery('SELECT a.code AS code, COUNT(x.id) AS n FROM App\Entity\PersonneAnnee x JOIN x.annee a WHERE a.etat != :close AND ' . ($n instanceof Departement ? 'x.departement = :n' : 'x.composante = :n AND x.departement IS NULL') . ' GROUP BY a.code ORDER BY a.code')
            ->setParameters(['n' => $n, 'close' => EtatAnnee::Close->value])->getArrayResult();

        return array_map(static fn (array $x) => $x['n'] . ($x['n'] > 1 ? ' personnes en ' : ' personne en ') . $x['code'], $l);
    }

    /** Une composante : l'administrateur ; un département : qui a la modification sur sa composante (UC-14). */
    private function peutRenommer(Personne $p, Annee $a, Composante|Departement $n): bool
    {
        return $n instanceof Composante ? $p->isAdministrateur() : $this->droits->surNoeud($p, $a, $n->getComposante(), true);
    }

    private function verifierLieu(Personne $moi, Annee $a, Composante|Departement|Formation $lieu): void
    {
        $this->exiger(!$lieu instanceof Formation, 'Choisissez un département ou une composante.', 400);
        $this->exiger($this->droits->surNoeud($moi, $a, $lieu, true), 'Vous n\'avez pas la modification sur ' . FicheDroits::nom($lieu) . '.');
        if ($lieu->isArchive()) {
            throw new Refus($lieu->getNom() . ' est archivé.', 422, ['champ' => 'lieu']);
        }
    }

    private function noeud(string $cle): Composante|Departement|Formation
    {
        [$genre, $id] = explode('-', $cle) + ['', ''];
        $classe = ['cmp' => Composante::class, 'dep' => Departement::class, 'for' => Formation::class][$genre] ?? null;

        return ($classe && ctype_digit($id) ? $this->em->find($classe, (int) $id) : null) ?? throw new Refus('Élément introuvable : rechargez la page.', 404);
    }

    /** Année close : tout est en lecture seule (T2), même pour l'administrateur. */
    private function ouverte(Annee $a): void
    {
        $this->exiger(!$a->isClose(), 'Année ' . $a->getCode() . ' close : lecture seule. Travaillez sur une autre année pour modifier.');
    }

    private function exiger(bool $vrai, string $sinon, int $statut = 403): void
    {
        if (!$vrai) {
            throw new Refus($sinon, $statut);
        }
    }

    private function verifierTexte(string $champ, string $v): void
    {
        if ('' === $v && 'codeHyperplanning' !== $champ) {
            throw new Refus(self::LIBELLES[$champ] . ' est obligatoire.', 422, ['champ' => $champ]);
        }
        if (mb_strlen($v) > self::TAILLES[$champ]) {
            throw new Refus(self::LIBELLES[$champ] . ' ne peut pas dépasser ' . self::TAILLES[$champ] . ' caractères.', 422, ['champ' => $champ]);
        }
    }

    /** Nom unique : une composante parmi les composantes, un département dans sa composante ; sans tenir compte des majuscules ni des accents. */
    private function nomLibre(Composante|Departement|Formation $n, string $nom, ?Composante $c): void
    {
        if ($n instanceof Formation) {
            return;
        }
        $autres = $c ? $this->em->getRepository(Departement::class)->findBy(['composante' => $c]) : $this->em->getRepository(Composante::class)->findAll();
        foreach ($autres as $x) {
            if ($x !== $n && self::plat($x->getNom()) === self::plat($nom)) {
                throw new Refus("« $nom » existe déjà" . ($x->isArchive() ? ', archivé.' : '.'), 422, ['champ' => 'nom']);
            }
        }
    }

    /** Code diplôme unique : refus, avec la formation qui l'a déjà si la personne peut la voir (UC-13). */
    private function codeLibre(Personne $moi, Annee $a, string $code, ?Formation $sauf): void
    {
        foreach ($this->em->getRepository(Formation::class)->findAll() as $f) {
            if ($f !== $sauf && null !== $f->getCodeDiplome() && self::plat($f->getCodeDiplome()) === self::plat($code)) {
                throw new Refus("Le code « $code » est déjà celui de " . $f->getNom() . '.', 422, ['champ' => 'codeDiplome'] + ($this->visible($moi, $a, $f) ? ['ouvrir' => FicheDroits::cle($f), 'ouvrirNom' => $f->getNom()] : []));
            }
        }
    }

    /** T1 : la valeur enregistrée n'est plus celle que l'écran montrait : on ne l'écrase pas en silence. */
    private function sansEcraser(string $cle, string $champ, string $avant, string $actuel, ?string $nom = null): void
    {
        if ($avant !== $actuel) {
            $qui = $this->em->getRepository(Modification::class)->findOneBy(['objet' => $cle, 'champ' => $champ], ['id' => 'DESC'])?->getAuteur()?->getNomComplet();
            throw new Refus('Modifié entre-temps' . ($qui ? " par $qui" : '') . '.', 409, ['champ' => $champ, 'actuel' => $actuel, 'actuelNom' => $nom ?? $actuel]);
        }
    }

    private function noter(Personne $moi, string $cle, string $nom, string $champ, ?string $avant, ?string $apres): void
    {
        $this->em->persist(new Modification($moi, $cle, $nom, $champ, $avant, $apres));
    }

    private function ecrire(): void
    {
        try {
            $this->em->flush();
        } catch (UniqueConstraintViolationException) {
            throw new Refus('Ce code diplôme vient d\'être pris par une autre formation : rechargez la page.', 409, ['champ' => 'codeDiplome']);
        }
    }

    private static function plat(string $t): string
    {
        return trim((string) transliterator_transliterate('Any-Latin; Latin-ASCII; Lower()', $t));
    }
}
