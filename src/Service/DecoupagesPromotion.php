<?php

namespace App\Service;

use App\Entity\CaseSeance;
use App\Entity\Decoupage;
use App\Entity\Groupe;
use App\Entity\Module;
use App\Entity\Personne;
use App\Entity\Promotion;
use App\Entity\TypeSeance;
use App\Entity\TypeSeanceDecoupage;
use App\Enum\NatureSeance;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Découpages en groupes d'une promotion et leurs identifiants Hyperplanning (1.2.3). Changer le nombre de groupes d'un découpage utilisé,
 * ou le supprimer, montre d'abord les modules touchés et l'effet sur les heures étudiant, puis demande confirmation ; annulable.
 * Un module touché change de version d'entête : son écran, s'il est ouvert, se recharge au lieu d'enregistrer un ancien découpage.
 */
class DecoupagesPromotion
{
    private const MAX_GROUPES = 20;

    public function __construct(private readonly EntityManagerInterface $em, private readonly AccesPromotion $acces, private readonly Annulation $annulation)
    {
    }

    /** « Promo » pour un CM en un seul groupe, sinon « TD1 », « TD2 »… @return list<string> */
    public static function libelles(NatureSeance $n, int $nombre): array
    {
        return NatureSeance::CM === $n && 1 === $nombre ? ['Promo'] : array_map(static fn (int $i) => self::prefixe($n) . $i, range(1, $nombre));
    }

    private static function prefixe(NatureSeance $n): string
    {
        return NatureSeance::Controle === $n ? 'C' : $n->value;
    }

    // ---------- lire ----------

    /** @return list<array<string, mixed>> */
    public function etat(Promotion $p): array
    {
        return array_map(fn (Decoupage $d) => [
            'id' => $d->getId(), 'nom' => $d->getNom(), 'nature' => $d->getNature()->value,
            'groupes' => array_map(static fn (Groupe $g) => ['id' => $g->getId(), 'libelle' => $g->getLibelle(), 'effectif' => (string) ($g->getEffectif() ?? ''), 'ids' => $g->getIdentifiantsHyperplanning()], self::groupes($d)),
            'usages' => array_map(fn (TypeSeance $t) => ['module' => $t->getModule()->getId(), 'nom' => self::nomModule($t->getModule()), 'type' => self::libType($t), 'n' => $this->seances($t)], $this->types($d)),
        ], $this->ordonnes($p));
    }

    public static function nomModule(Module $m): string
    {
        return $m->getCode() ? $m->getCode() . ' — ' . $m->getNomUsuel() : $m->getNomUsuel();
    }

    public static function libType(TypeSeance $t): string
    {
        return $t->getNature()->value . ' ' . AccesPromotion::nombre($t->getDuree()) . ' h';
    }

    /** @return list<Decoupage> */
    private function ordonnes(Promotion $p): array
    {
        $l = $p->getDecoupages()->getValues();
        usort($l, static fn (Decoupage $a, Decoupage $b) => [$a->getRang(), $a->getId()] <=> [$b->getRang(), $b->getId()]);

        return $l;
    }

    /** Dans l'ordre des rangs, même après un ajout dans la même requête. @return list<Groupe> */
    private static function groupes(Decoupage $d): array
    {
        $l = $d->getGroupes()->getValues();
        usort($l, static fn (Groupe $a, Groupe $b) => $a->getRang() <=> $b->getRang());

        return $l;
    }

    /** Types de séance des modules qui ont choisi ce découpage. @return list<TypeSeance> */
    private function types(Decoupage $d): array
    {
        return $d->getId() ? array_map(static fn (TypeSeanceDecoupage $x) => $x->getTypeSeance(), $this->em->getRepository(TypeSeanceDecoupage::class)->findBy(['decoupage' => $d], ['id' => 'ASC'])) : [];
    }

    private function seances(TypeSeance $t): float
    {
        return (float) $this->em->createQuery('SELECT SUM(c.nombre) FROM App\Entity\CaseSeance c WHERE c.typeSeance = :t')->setParameter('t', $t)->getSingleScalarResult();
    }

    // ---------- modifier ----------

    /**
     * @param array<string, string> $c
     *
     * @return array{message: string, annuler?: string, cree?: int}
     */
    public function agir(Personne $moi, Promotion $p, array $c): array
    {
        $this->acces->exiger($moi, $p);

        return match ($c['action'] ?? '') {
            'creer' => $this->creer($moi, $p, $c),
            'nom' => $this->renommer($moi, $p, $this->decoupage($p, $c), $c),
            'nombre' => $this->nombre($moi, $p, $this->decoupage($p, $c), $c),
            'supprimer' => $this->em->wrapInTransaction(fn () => $this->supprimer($moi, $p, $this->decoupage($p, $c), '1' === ($c['confirme'] ?? ''))),
            'libelle', 'effectif' => $this->groupe($moi, $p, $this->groupeDe($p, $c), $c),
            'ajouter', 'retirer' => $this->identifiant($moi, $p, $this->groupeDe($p, $c), $c),
            default => throw new Refus('Demande inconnue.', 400),
        };
    }

    private function creer(Personne $moi, Promotion $p, array $c): array
    {
        $nom = AccesPromotion::texte($c['nom'] ?? '', 40, 'Le nom du découpage', 'nom');
        $nature = NatureSeance::tryFrom($c['nature'] ?? '') ?? throw new Refus('Choisissez une nature.', 422, ['champ' => 'nature']);
        $n = AccesPromotion::entier($c['nombre'] ?? '', 'nombre', 'Le nombre de groupes') ?? 0;
        if ($n < 1 || $n > self::MAX_GROUPES) {
            throw new Refus('De 1 à ' . self::MAX_GROUPES . ' groupes.', 422, ['champ' => 'nombre']);
        }
        $this->nomLibre($p, $nom, null);
        $rang = max([-1, ...$p->getDecoupages()->map(static fn (Decoupage $d) => $d->getRang())->getValues()]) + 1;
        $d = new Decoupage($p, $nom, $nature, $rang);
        foreach (self::libelles($nature, $n) as $i => $lib) {
            $d->ajouterGroupe(new Groupe($d, $lib, $i));
        }
        $p->ajouterDecoupage($d);
        $this->em->persist($d);
        $this->acces->noterPromo($moi, $p, 'découpage', null, self::resume($d));
        $this->em->flush();

        return ['message' => "Découpage « $nom » créé : donnez un identifiant Hyperplanning à chaque groupe.", 'cree' => $d->getId(), 'annuler' => $this->garder($moi, $p, null, $this->photo($d))];
    }

    private function renommer(Personne $moi, Promotion $p, Decoupage $d, array $c): array
    {
        $nom = AccesPromotion::texte($c['valeur'] ?? '', 40, 'Le nom du découpage', 'nom');
        if ($nom !== $d->getNom()) {
            $this->acces->sansEcraser(AccesPromotion::cle($p), "découpage {$d->getId()}", $c['avant'] ?? '', $d->getNom());
            $this->nomLibre($p, $nom, $d);
            $this->acces->noterPromo($moi, $p, "découpage {$d->getId()}", $d->getNom(), $nom);
            $d->setNom($nom);
            $this->prevenir($this->types($d));
            $this->em->flush();
        }

        return ['message' => ''];
    }

    /** Ajouter un groupe, ou retirer le dernier. */
    private function nombre(Personne $moi, Promotion $p, Decoupage $d, array $c): array
    {
        $actuel = $d->getGroupes()->count();
        $n = AccesPromotion::entier($c['valeur'] ?? '', 'nombre', 'Le nombre de groupes') ?? 0;
        $this->acces->sansEcraser(AccesPromotion::cle($p), "groupes {$d->getId()}", $c['avant'] ?? '', (string) $actuel, "$actuel groupes");
        if ($n < 1 || $n > self::MAX_GROUPES || 1 !== abs($n - $actuel)) {
            throw new Refus('De 1 à ' . self::MAX_GROUPES . ' groupes, un de plus ou un de moins à la fois.');
        }
        $types = $this->types($d);
        $this->exigerTypes($types);
        $effet = array_values(array_filter(array_map(fn (TypeSeance $t) => $this->effet($t, $p, $n), $types)));
        if ($effet && '1' !== ($c['confirme'] ?? '')) {
            throw new Refus('À confirmer.', 422, ['confirmer' => ['nombre' => $n, 'effet' => $effet]]);
        }
        $avant = $this->photo($d);
        $l = self::groupes($d);
        if ($n > $actuel) {
            $pris = array_map(static fn (Groupe $g) => $g->getLibelle(), $l);
            for ($k = $n; \in_array($lib = self::prefixe($d->getNature()) . $k, $pris, true); ++$k);
            $d->ajouterGroupe($g = new Groupe($d, $lib, end($l)->getRang() + 1));
            $this->em->persist($g);
        } else {
            $d->retirerGroupe(end($l));
        }
        $this->acces->noterPromo($moi, $p, "groupes {$d->getId()}", $d->getNom() . " : $actuel", $d->getNom() . " : $n");
        $this->prevenir($types);
        $this->em->flush();

        return ['message' => $d->getNom() . " : $n groupe" . ($n > 1 ? 's' : '') . '.' . ($effet ? ' Les écrans des modules concernés en tiennent compte.' : ''), 'annuler' => $this->garder($moi, $p, $avant, $this->photo($d))];
    }

    private function supprimer(Personne $moi, Promotion $p, Decoupage $d, bool $confirme): array
    {
        $types = $this->types($d);
        $this->exigerTypes($types);
        if ($types && !$confirme) {
            throw new Refus('À confirmer.', 422, ['confirmer' => ['nombre' => 0, 'effet' => array_map(fn (TypeSeance $t) => $this->effet($t, $p, 0, true), $types)]]);
        }
        $avant = $this->photo($d);
        $this->retirer($p, $d);
        $this->acces->noterPromo($moi, $p, 'découpage', self::resume($d), null);
        $this->em->flush();

        return ['message' => "Découpage « {$avant['nom']} » supprimé." . ($types ? ' Choisissez-en un autre dans les modules concernés.' : ''), 'annuler' => $this->garder($moi, $p, $avant, null)];
    }

    private function groupe(Personne $moi, Promotion $p, Groupe $g, array $c): array
    {
        $champ = $c['action'];
        $actuel = 'libelle' === $champ ? $g->getLibelle() : (string) ($g->getEffectif() ?? '');
        $v = 'libelle' === $champ ? AccesPromotion::texte($c['valeur'] ?? '', 30, 'Le libellé du groupe', $champ) : (string) (AccesPromotion::entier($c['valeur'] ?? '', $champ) ?? '');
        if ($v === $actuel) {
            return ['message' => ''];
        }
        $cle = "$champ du groupe {$g->getId()}";
        $this->acces->sansEcraser(AccesPromotion::cle($p), $cle, $c['avant'] ?? '', $actuel);
        if ('libelle' === $champ) {
            foreach ($g->getDecoupage()->getGroupes() as $x) {
                if ($x !== $g && AccesPromotion::plat($x->getLibelle()) === AccesPromotion::plat($v)) {
                    throw new Refus("« $v » existe déjà dans ce découpage.", 422, ['champ' => $champ]);
                }
            }
            $avant = self::nomEnGrille($g);
            $g->setLibelle($v);
            $this->suivre($g, $avant);
        } else {
            $g->setEffectif('' === $v ? null : (int) $v);
        }
        $this->acces->noterPromo($moi, $p, $cle, $actuel, $v);
        $this->em->flush();

        return ['message' => ''];
    }

    /** Ajouter ou retirer un identifiant de groupe Hyperplanning ; un identifiant ne sert qu'à un groupe du découpage. */
    private function identifiant(Personne $moi, Promotion $p, Groupe $g, array $c): array
    {
        $x = AccesPromotion::texte($c['valeur'] ?? '', 30, 'L\'identifiant', 'ids');
        $l = $g->getIdentifiantsHyperplanning();
        $avant = $this->photo($g->getDecoupage());
        $nom = self::nomEnGrille($g);
        if ('retirer' === $c['action']) {
            if (!\in_array($x, $l, true)) {
                return ['message' => ''];
            }
            $g->setIdentifiantsHyperplanning(array_values(array_diff($l, [$x])));
        } else {
            foreach ($g->getDecoupage()->getGroupes() as $h) {
                if (\in_array($x, $h->getIdentifiantsHyperplanning(), true)) {
                    throw new Refus("$x est déjà donné à {$h->getLibelle()} dans ce découpage : non ajouté.", 422, ['champ' => 'ids']);
                }
            }
            $g->setIdentifiantsHyperplanning([...$l, $x]);
        }
        $this->suivre($g, $nom);
        $this->acces->noterPromo($moi, $p, "identifiants du groupe {$g->getId()}", implode(' + ', $l), implode(' + ', $g->getIdentifiantsHyperplanning()));
        $this->em->flush();

        return 'retirer' === $c['action'] ? ['message' => "$x retiré de {$g->getLibelle()}.", 'annuler' => $this->garder($moi, $p, $avant, $this->photo($g->getDecoupage()))] : ['message' => ''];
    }

    // ---------- effet sur les modules ----------

    /** Heures étudiant d'un type avant et après, face à la maquette ; null si le type n'a pas encore de séance. */
    private function effet(TypeSeance $t, Promotion $p, int $nouveau, bool $toujours = false): ?array
    {
        $n = $this->seances($t);
        if (!$n && !$toujours) {
            return null;
        }
        $m = $t->getModule();
        $apres = [];
        foreach ($m->getPromotions() as $x) {
            $apres[] = $x === $p ? $nouveau : ($t->decoupagePour($x)?->getGroupes()->count() ?? 0);
        }
        $g = $t->getNombreGroupes();
        $g2 = $nouveau ? ($t->isReunirPromotions() && \count($apres) > 1 ? max($apres) : array_sum($apres)) : 0;
        $lien = $m->getElements()->findFirst(static fn ($i, $e) => $e->getElement()->getFormation() === $p->getFormation());

        return [
            'module' => self::nomModule($m), 'type' => self::libType($t), 'n' => $n, 'groupes' => $g2,
            'avant' => $g ? round($n * $t->getDuree() / $g, 1) : null, 'apres' => $g2 ? round($n * $t->getDuree() / $g2, 1) : null,
            'maquette' => $lien?->getElement()->getHeuresPour($lien->getCodeApogee())[$t->getNature()->value] ?? null,
            'inegal' => $g2 && fmod($n, $g2) > 0.001,
        ];
    }

    /** Nom d'un groupe dans la grille d'un module, qui sert aux groupes choisis des séances (EtatModule::decoupages). */
    private static function nomEnGrille(Groupe $g): string
    {
        return implode(' + ', $g->getIdentifiantsHyperplanning()) ?: $g->getLibelle();
    }

    /** Un groupe change de nom dans les grilles : les séances où il a été choisi à la main (« 1:S3A-TP1 ») le suivent. */
    private function suivre(Groupe $g, string $avant): void
    {
        $apres = self::nomEnGrille($g);
        $types = $this->types($g->getDecoupage());
        if ($avant === $apres || !$types) {
            return;
        }
        foreach ($this->em->getRepository(CaseSeance::class)->findBy(['typeSeance' => $types]) as $c) {
            $l = $c->getGroupes();
            $n = null === $l ? null : array_map(static fn (string $x) => preg_match('/^(\d+):(.*)$/su', $x, $z) && $z[2] === $avant ? "$z[1]:$apres" : $x, $l);
            if ($n !== $l) {
                $this->exigerTypes([$c->getTypeSeance()]);
                $c->setGroupes($n);
            }
        }
    }

    /** @param list<TypeSeance> $types */
    private function exigerTypes(array $types): void
    {
        $this->acces->exigerModules(array_map(static fn (TypeSeance $t) => $t->getModule(), $types));
    }

    /** Une séance a-t-elle été donnée à ce groupe, à la main, dans la grille d'un module ? */
    private function choisi(Groupe $g): bool
    {
        $types = $this->types($g->getDecoupage());
        foreach ($types ? $this->em->getRepository(CaseSeance::class)->findBy(['typeSeance' => $types]) : [] as $c) {
            foreach ($c->getGroupes() ?? [] as $x) {
                if (preg_replace('/^\d+:/', '', $x) === self::nomEnGrille($g)) {
                    return true;
                }
            }
        }

        return false;
    }

    /** @param list<TypeSeance> $types */
    private function prevenir(array $types): void
    {
        $modules = [];
        foreach ($types as $t) {
            $modules[$t->getModule()->getId()] = $t->getModule();
        }
        foreach ($modules as $m) {
            $m->incrementerVersionEntete();
        }
    }

    // ---------- photo d'un découpage, pour annuler ----------

    /** @return array<string, mixed> */
    public function photo(Decoupage $d): array
    {
        return [
            'id' => $d->getId(), 'nom' => $d->getNom(), 'nature' => $d->getNature()->value, 'rang' => $d->getRang(),
            'groupes' => array_map(static fn (Groupe $g) => [$g->getLibelle(), $g->getEffectif(), $g->getIdentifiantsHyperplanning(), $g->getRang()], self::groupes($d)),
            'types' => array_map(static fn (TypeSeance $t) => $t->getId(), $this->types($d)),
        ];
    }

    /** @param array<string, mixed> $x */
    public function recreer(Promotion $p, array $x): Decoupage
    {
        $d = new Decoupage($p, $x['nom'], NatureSeance::from($x['nature']), $x['rang']);
        foreach ($x['groupes'] as [$lib, $eff, $ids, $rang]) {
            $d->ajouterGroupe((new Groupe($d, $lib, $rang))->setEffectif($eff)->setIdentifiantsHyperplanning($ids));
        }
        $p->ajouterDecoupage($d);
        $this->em->persist($d);

        return $d;
    }

    private function garder(Personne $moi, Promotion $p, ?array $avant, ?array $apres): string
    {
        return $this->annulation->garder($moi, 'decoupage', ['promotion' => $p->getId(), 'avant' => $avant, 'apres' => $apres]);
    }

    /** Remet le découpage tel qu'il était, s'il n'a pas changé depuis. @param array<string, mixed> $x */
    public function annuler(Personne $moi, array $x): string
    {
        return $this->em->wrapInTransaction(fn () => $this->remettre($moi, $x));
    }

    /** @param array<string, mixed> $x */
    private function remettre(Personne $moi, array $x): string
    {
        $p = $this->acces->promotion((string) $x['promotion']);
        $this->acces->exiger($moi, $p);
        ['avant' => $avant, 'apres' => $apres] = $x;
        $d = $apres ? $p->getDecoupages()->findFirst(static fn ($i, Decoupage $y) => $y->getId() === $apres['id']) : null;
        if ($apres && (!$d || $this->photo($d) != $apres)) {
            throw new Refus('Ce découpage a changé depuis : rien n\'est annulé.', 409);
        }
        if (!$avant) {
            $this->retirer($p, $d);
        } elseif (!$d) {
            $this->nomLibre($p, $avant['nom'], null);
            $d = $this->recreer($p, $avant);
            foreach ($avant['types'] as $id) {
                $t = $this->em->find(TypeSeance::class, $id);
                if ($t && !$t->decoupagePour($p) && $t->getModule()->getPromotions()->contains($p) && $t->getNature() === $d->getNature()) {
                    $this->exigerTypes([$t]);
                    $t->choisirDecoupage($p, $d);
                    $this->prevenir([$t]);
                }
            }
        } else {
            $l = self::groupes($d);
            if (\count($l) !== \count($avant['groupes'])) {
                $this->exigerTypes($this->types($d));
            }
            foreach (\array_slice($l, \count($avant['groupes'])) as $g) {
                if ($this->choisi($g)) {
                    throw new Refus('Des séances ont été données au groupe ' . $g->getLibelle() . ' depuis : rien n\'est annulé.', 409);
                }
            }
            foreach ($avant['groupes'] as $i => [$lib, $eff, $ids, $rang]) {
                if ($g = $l[$i] ?? null) {
                    $nom = self::nomEnGrille($g);
                    $g->setLibelle($lib)->setEffectif($eff)->setIdentifiantsHyperplanning($ids);
                    $this->suivre($g, $nom);
                } else {
                    $d->ajouterGroupe($g = (new Groupe($d, $lib, $rang))->setEffectif($eff)->setIdentifiantsHyperplanning($ids));
                    $this->em->persist($g);
                }
            }
            foreach (\array_slice($l, \count($avant['groupes'])) as $g) {
                $d->retirerGroupe($g);
            }
            $this->prevenir($this->types($d));
        }
        $this->acces->noterPromo($moi, $p, 'découpage', $apres ? $apres['nom'] . ', ' . \count($apres['groupes']) . ' groupe(s)' : null, $avant ? $avant['nom'] . ', ' . \count($avant['groupes']) . ' groupe(s)' : null);
        $this->em->flush();

        return 'Annulé.';
    }

    /** Sans flush : les types de séance qui l'avaient choisi n'ont plus de découpage pour cette promotion (« à choisir »). */
    private function retirer(Promotion $p, Decoupage $d): void
    {
        $types = $this->types($d);
        foreach ($types as $t) {
            $t->retirerDecoupagePour($p);
        }
        $this->prevenir($types);
        $this->em->flush(); // la clé étrangère d'abord
        $p->retirerDecoupage($d);
    }

    // ---------- vérifications ----------

    private static function resume(Decoupage $d): string
    {
        return $d->getNom() . ', ' . $d->getGroupes()->count() . ' groupe(s)';
    }

    private function nomLibre(Promotion $p, string $nom, ?Decoupage $sauf): void
    {
        foreach ($p->getDecoupages() as $d) {
            if ($d !== $sauf && AccesPromotion::plat($d->getNom()) === AccesPromotion::plat($nom)) {
                throw new Refus("Le découpage « $nom » existe déjà dans la promotion.", 422, ['champ' => 'nom']);
            }
        }
    }

    private function decoupage(Promotion $p, array $c): Decoupage
    {
        return $p->getDecoupages()->findFirst(static fn ($i, Decoupage $d) => (string) $d->getId() === ($c['decoupage'] ?? '')) ?? throw new Refus('Ce découpage n\'existe plus : rechargez la page.', 404);
    }

    private function groupeDe(Promotion $p, array $c): Groupe
    {
        foreach ($p->getDecoupages() as $d) {
            foreach ($d->getGroupes() as $g) {
                if ((string) $g->getId() === ($c['groupe'] ?? '')) {
                    return $g;
                }
            }
        }

        throw new Refus('Ce groupe n\'existe plus : rechargez la page.', 404);
    }
}
