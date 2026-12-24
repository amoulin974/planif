<?php

namespace App\Service;

use App\Entity\Affectation;
use App\Entity\Annee;
use App\Entity\Composante;
use App\Entity\Departement;
use App\Entity\EnseignantModule;
use App\Entity\Formation;
use App\Entity\Modification;
use App\Entity\Module;
use App\Entity\Personne;
use App\Entity\Pole;
use App\Enum\DomaineDroit;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Fiche des droits d'une personne (UC-1 ; 0.3.1, 0.3.2, 0.3.6, 0.3.8), écran repris du wireframe /wireframes/personne.
 * Le navigateur coche des cases dans l'arborescence et envoie les lignes les plus hautes entièrement cochées ;
 * le serveur vérifie que chaque changement est dans le périmètre de modification de qui enregistre (NF1),
 * clôt les droits retirés (ils restent dans l'historique) et crée les nouveaux. La dernière enregistrée l'emporte.
 * Nœuds désignés par une clé : cmp-1, dep-2, for-3, pol-4, mod-5.
 */
class FicheDroits
{
    private const PREFIXES = [Composante::class => 'cmp', Departement::class => 'dep', Formation::class => 'for', Pole::class => 'pol', Module::class => 'mod'];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Droits $droits,
        private readonly UrlGeneratorInterface $urls,
    ) {
    }

    public static function cle(Composante|Departement|Formation|Pole|Module $n): string
    {
        // instanceof plutôt que ::class : Doctrine peut donner un objet mandataire (proxy)
        foreach (self::PREFIXES as $classe => $prefixe) {
            if ($n instanceof $classe) {
                return $prefixe . '-' . $n->getId();
            }
        }
        throw new \LogicException('Nœud inconnu');
    }

    public static function nom(Composante|Departement|Formation|Pole|Module $n): string
    {
        // « département Informatique », mais pas « département Département Informatique »
        $avec = static fn (string $genre, string $nom) => 0 === mb_stripos($nom, $genre) ? $nom : "$genre $nom";

        return match (true) {
            $n instanceof Composante => $n->getNom(),
            $n instanceof Departement => $avec('département', $n->getNom()),
            $n instanceof Formation => $avec('formation', $n->getNom()),
            $n instanceof Pole => $avec('pôle', $n->getNom()),
            $n instanceof Module => 'module ' . trim($n->getCode() . ' ' . $n->getNomUsuel()),
        };
    }

    /** Nœuds qui contiennent ce nœud, lui compris */
    public static function ascendants(Composante|Departement|Formation|Pole|Module $n): array
    {
        return match (true) {
            $n instanceof Module => Droits::noeuds($n),
            $n instanceof Pole => [...self::ascendants($n->getFormation()), $n],
            $n instanceof Formation => array_values(array_filter([$n->getComposante(), $n->getDepartement(), $n])),
            $n instanceof Departement => [$n->getComposante(), $n],
            $n instanceof Composante => [$n],
        };
    }

    /** Arborescence de l'année : composante › département › formation › pôle › module (modules sans pôle sous leur formation). */
    public function arbre(Annee $a): array
    {
        $modules = $this->em->getRepository(Module::class)->findBy(['annee' => $a]);
        usort($modules, static fn (Module $x, Module $y) => [$x->getCode(), $x->getNomUsuel()] <=> [$y->getCode(), $y->getNomUsuel()]);
        $poles = $this->em->getRepository(Pole::class)->findBy([], ['nom' => 'ASC']);
        $formations = $this->em->getRepository(Formation::class)->findBy([], ['nom' => 'ASC']);
        $mod = static fn (Module $m) => ['cle' => self::cle($m), 'l' => trim($m->getCode() . ' ' . $m->getNomUsuel()), 'k' => 'module'];
        $form = function (Formation $f) use ($modules, $poles, $mod) {
            $c = [];
            foreach ($poles as $p) {
                if ($p->getFormation() === $f) {
                    $c[] = ['cle' => self::cle($p), 'l' => $p->getNom(), 'k' => 'pôle', 'c' => array_map($mod, array_values(array_filter($modules, static fn (Module $m) => $m->getPole() === $p)))];
                }
            }
            foreach ($modules as $m) {
                if (!$m->getPole() && $m->getFormationPorteuse() === $f) {
                    $c[] = $mod($m);
                }
            }

            return ['cle' => self::cle($f), 'l' => $f->getNom(), 'k' => 'formation', 'c' => $c];
        };
        $arbre = [];
        foreach ($this->em->getRepository(Composante::class)->findBy([], ['nom' => 'ASC']) as $cmp) {
            $c = [];
            foreach ($this->em->getRepository(Departement::class)->findBy(['composante' => $cmp], ['nom' => 'ASC']) as $d) {
                $c[] = ['cle' => self::cle($d), 'l' => $d->getNom(), 'k' => 'département',
                    'c' => array_map($form, array_values(array_filter($formations, static fn (Formation $f) => $f->getDepartement() === $d)))];
            }
            foreach ($formations as $f) {
                if (!$f->getDepartement() && $f->getComposante() === $cmp) {
                    $c[] = $form($f);
                }
            }
            $arbre[] = ['cle' => self::cle($cmp), 'l' => $cmp->getNom(), 'k' => 'composante', 'c' => $c];
        }

        return $arbre;
    }

    /** Périmètre où l'acteur peut donner des droits : ses nœuds en modification de la planification (toutes les composantes pour l'administrateur). */
    public function perimetre(Personne $acteur, Annee $a): array
    {
        if ($acteur->isAdministrateur()) {
            return $this->em->getRepository(Composante::class)->findAll();
        }

        return array_values(array_map(static fn (Affectation $x) => $x->getNoeud(), array_filter($this->droits->affectations($acteur, $a), static fn (Affectation $x) => $x->isModification())));
    }

    /** Peut-il toucher à l'administrateur (0.3.6) : réservé à qui a la modification sur une composante. */
    public function peutAdmin(Personne $acteur, Annee $a): bool
    {
        return [] !== array_filter($this->perimetre($acteur, $a), static fn ($n) => $n instanceof Composante);
    }

    public function lectureSeule(Personne $p, Personne $acteur, Annee $a): string
    {
        return match (true) {
            $a->isClose() => "l'année " . $a->getCode() . ' est close',
            $p === $acteur => "c'est votre propre fiche : vos droits vous sont donnés par une autre personne (pas d'auto-attribution)",
            [] === $this->perimetre($acteur, $a) => "vous n'avez de droit de modification sur aucun périmètre : vous ne pouvez pas donner de droits",
            default => '',
        };
    }

    /** État de la fiche, tel que le navigateur le reçoit */
    public function etat(Personne $p, Personne $acteur, Annee $a): array
    {
        $actives = $this->droits->affectations($p, $a);
        $enseigne = $this->em->createQuery('SELECT e FROM App\Entity\EnseignantModule e JOIN e.module m WHERE e.personne = :p AND m.annee = :a')
            ->setParameters(['p' => $p, 'a' => $a])->getResult();

        return [
            'personne' => [
                'id' => $p->getId(), 'nom' => $p->getNomComplet(), 'ini' => mb_substr($p->getPrenom(), 0, 1) . mb_substr($p->getNom(), 0, 1),
                'statut' => $p->isAdministrateur() ? 'Administration de la planif' : ($enseigne ? 'Enseigne en ' . $a->getCode() : 'Aucun module en ' . $a->getCode()),
            ],
            'lecture' => array_map(static fn (Affectation $x) => self::cle($x->getNoeud()), $actives),
            'modif' => array_values(array_map(static fn (Affectation $x) => self::cle($x->getNoeud()), array_filter($actives, static fn (Affectation $x) => $x->isModification()))),
            'admin' => $p->isAdministrateur(),
            'modules' => array_map(fn (EnseignantModule $e) => ['nom' => trim($e->getModule()->getCode() . ' ' . $e->getModule()->getNomUsuel()), 'url' => $this->urls->generate('module', ['id' => $e->getModule()->getId()])], $enseigne),
            'roles' => array_map(static fn (Departement $d) => 'Responsable du département ' . $d->getNom(), $this->em->getRepository(Departement::class)->findBy(['responsable' => $p])),
            'histo' => $this->historique($p, $a),
            'acteur' => [
                'nom' => $acteur->getNomComplet(),
                'perimetre' => array_map(self::cle(...), $this->perimetre($acteur, $a)),
                'perimetre_txt' => implode(', ', array_map(self::nom(...), $this->perimetre($acteur, $a))),
                'admin' => $this->peutAdmin($acteur, $a),
            ],
            'lecture_seule' => $this->lectureSeule($p, $acteur, $a),
            'annee' => $a->getCode(),
        ];
    }

    /** @return list<array{0: string, 1: string, 2: string}> date, qui, quoi : du plus récent au plus ancien */
    private function historique(Personne $p, Annee $a): array
    {
        $ev = [];
        foreach ($this->em->getRepository(Affectation::class)->findBy(['personne' => $p, 'annee' => $a, 'domaine' => DomaineDroit::Planification], ['id' => 'ASC']) as $x) {
            $quoi = ($x->isModification() ? 'Modification' : 'Lecture') . ' sur ' . self::nom($x->getNoeud());
            $ev[] = [$x->getDebut(), $x->getId() * 2, $x->getAttribueePar()->getNomComplet(), '+ ' . $quoi];
            if ($x->getFin()) {
                $ev[] = [$x->getFin(), $x->getId() * 2 + 1, $x->getRetireePar()?->getNomComplet() ?? '', '− ' . $quoi];
            }
        }
        usort($ev, static fn ($u, $v) => [$v[0], $v[1]] <=> [$u[0], $u[1]]);

        return array_map(static fn ($e) => [$e[0]->format('d/m/Y'), $e[2], $e[3]], $ev);
    }

    /**
     * Enregistre les droits voulus (lignes les plus hautes entièrement cochées) ; seuls les changements dans le
     * périmètre de l'acteur sont permis.
     *
     * @param list<string> $lecture
     * @param list<string> $modif
     * @throws \DomainException refus expliqué
     */
    public function enregistrer(Personne $p, Personne $acteur, Annee $a, array $lecture, array $modif, ?bool $admin): void
    {
        if ($raison = $this->lectureSeule($p, $acteur, $a)) {
            throw new \DomainException(ucfirst($raison) . '.');
        }
        $voulus = [];
        foreach ($modif as $c) {
            $voulus[$c . '|1'] = [$this->noeud($c), true];
        }
        foreach ($lecture as $c) {
            if (!\in_array($c, $modif, true)) {
                $voulus[$c . '|0'] = [$this->noeud($c), false];
            }
        }
        $perimetre = $this->perimetre($acteur, $a);
        $dans = static fn ($n) => [] !== array_intersect(array_map(self::cle(...), self::ascendants($n)), array_map(self::cle(...), $perimetre));
        $existants = [];
        foreach ($this->droits->affectations($p, $a) as $x) {
            $existants[self::cle($x->getNoeud()) . '|' . (int) $x->isModification()] = $x;
        }
        $jour = new \DateTimeImmutable('today');
        foreach (array_diff_key($existants, $voulus) as $x) {
            if (!$dans($x->getNoeud())) {
                throw new \DomainException(sprintf('Le droit « %s sur %s » a été donné au-dessus de vos droits : seule une personne qui a la modification sur ce périmètre peut le retirer.', $x->isModification() ? 'Modification' : 'Lecture', self::nom($x->getNoeud())));
            }
            $x->clore($jour, $acteur);
        }
        foreach (array_diff_key($voulus, $existants) as [$n, $m]) {
            if (!$dans($n)) {
                throw new \DomainException(sprintf('Vous ne pouvez pas donner de droit sur %s : ce périmètre est hors de vos droits.', self::nom($n)));
            }
            $this->em->persist(new Affectation($p, $a, DomaineDroit::Planification, $n, $m, $acteur, $jour));
        }
        if (null !== $admin && $admin !== $p->isAdministrateur()) {
            if (!$this->peutAdmin($acteur, $a)) {
                throw new \DomainException('Seule une personne qui a la modification sur la composante peut désigner un administrateur.');
            }
            if (!$admin && 1 >= $this->em->getRepository(Personne::class)->count(['administrateur' => true])) {
                throw new \DomainException($p->getNomComplet() . ' est la dernière personne à administrer la planif : désignez-en une autre d\'abord.');
            }
            $p->setAdministrateur($admin);
            $this->em->persist(new Modification($acteur, 'per-' . $p->getId(), $p->getNomComplet(), 'administrateur', $admin ? 'non' : 'oui', $admin ? 'oui' : 'non'));
        }
        $this->em->flush();
    }

    private function noeud(string $cle): Composante|Departement|Formation|Pole|Module
    {
        if (!preg_match('/^(cmp|dep|for|pol|mod)-(\d+)$/', $cle, $x)) {
            throw new \DomainException("Périmètre inconnu : $cle.");
        }
        $n = $this->em->find(array_search($x[1], self::PREFIXES, true), (int) $x[2]);

        return $n ?? throw new \DomainException("Périmètre inconnu : $cle.");
    }
}
