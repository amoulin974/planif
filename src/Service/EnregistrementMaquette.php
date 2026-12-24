<?php

namespace App\Service;

use App\Entity\Annee;
use App\Entity\Coefficient;
use App\Entity\ElementEtape;
use App\Entity\ElementMaquette;
use App\Entity\Etape;
use App\Entity\Maquette;
use App\Entity\Module;
use App\Entity\ModuleElement;
use App\Entity\Partage;
use App\Entity\Personne;
use App\Entity\Promotion;
use App\Entity\Ue;
use App\Enum\Modalite;
use App\Enum\ModeSuivi;
use App\Enum\NatureElement;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Enregistre le contenu d'une maquette (UC-20 ; 2.1.3 à 2.1.5, 2.2.1) : étapes, UE, modules, coefficients, heures, groupes et partage.
 * Chaque case s'enregistre seule, avec la valeur que l'écran montrait (T1) ; chaque changement va au journal.
 * Clés : etp-5 (étape), ue-7, ele-12 (un module dans une étape), elm-8 (le module lui-même, le même dans toutes ses étapes).
 *
 * À appeler dans JournalMaquette::transaction(), qui vérifie les droits et verrouille la maquette.
 */
class EnregistrementMaquette
{
    /** champs d'un module qui sont les mêmes dans toutes ses étapes */
    private const COMMUNS = ['libelle' => 'Libellé', 'nature' => 'Nature', 'teds' => 'TEDS'];

    public function __construct(private readonly EntityManagerInterface $em, private readonly EtatMaquette $etat, private readonly JournalMaquette $journal, private readonly CodesModules $codes)
    {
    }

    // ---------- une case ----------

    /**
     * @param string $portee pour le numéro d'un module suivi par d'autres étapes : « partout » ou « ici », sinon la question est posée
     *
     * @return array{message?: string}
     */
    public function champ(Personne $moi, Maquette $m, string $cle, string $champ, string $avant, string $valeur, string $portee = ''): array
    {
        $o = $this->objet($m, $cle);
        if ($o instanceof ElementEtape && 'numero' === $champ) {
            return $this->renumeroter($moi, $o, trim($avant), $valeur, $portee);
        }
        $c = $this->case($o, $champ);
        $valeur = $this->normaliser($c, $valeur, $champ);
        if ($c['actuel'] === $valeur) {
            return [];
        }
        $this->journal->sansEcraser($c['objet'] ?? $cle, $champ, $this->normaliser($c, $avant, $champ, false), $c['actuel']);
        $c['poser']($valeur);
        $this->journal->noter($moi, $c['objet'] ?? $cle, $this->nom($o), $champ, $c['actuel'], $valeur);
        if (isset(self::COMMUNS[$champ]) && $o instanceof ElementEtape && $autres = $this->autresEtapes($o)) {
            return ['message' => self::COMMUNS[$champ] . ' de ' . $this->nomModule($o) . ' changé aussi dans : ' . implode(', ', $autres) . '.'];
        }

        return [];
    }

    /**
     * Une case : sorte de valeur, valeur enregistrée (en texte), façon de la changer ; « objet » : clé au journal si ce n'est pas celle de la ligne.
     *
     * @return array{sorte: string, actuel: string, poser: callable(string): mixed, max?: int, liste?: list<string>, objet?: string}
     */
    private function case(Etape|Ue|ElementEtape $o, string $champ): array
    {
        [$quoi, $detail] = explode('.', $champ, 2) + ['', ''];
        $texte = static fn (?string $v, int $max, callable $poser, bool $vide = true) => ['sorte' => 'texte', 'actuel' => $v ?? '', 'max' => $max, 'poser' => $poser, 'vide' => $vide];
        $liste = static fn (string $v, array $l, callable $poser) => ['sorte' => 'liste', 'actuel' => $v, 'liste' => $l, 'poser' => $poser];
        $ouiNon = static fn (bool $v, callable $poser) => ['sorte' => 'liste', 'actuel' => $v ? 'oui' : 'non', 'liste' => ['oui', 'non'], 'poser' => static fn (string $x) => $poser('oui' === $x)];
        $nul = static fn (string $x) => '' === $x ? null : $x;
        $type = \in_array($detail, EtatMaquette::TYPES, true);
        if ($o instanceof Etape) {
            return match (true) {
                'prevision' === $champ => ['sorte' => 'entier', 'actuel' => (string) $o->getPrevision(), 'max' => 9999, 'poser' => static fn (string $x) => $o->setPrevision('' === $x ? null : (int) $x)],
                'groupes' === $quoi && $type => ['sorte' => 'entier', 'actuel' => (string) ($o->getGroupes()[$detail] ?? ''), 'max' => 99, 'min' => 1, 'poser' => static fn (string $x) => $o->setGroupes([$detail => (int) $x] + $o->getGroupes())],
                default => throw new Refus('Champ inconnu.', 400),
            };
        }
        if ($o instanceof Ue) {
            return match ($champ) {
                'libelle' => $texte($o->getLibelle(), 120, $o->setLibelle(...)),
                'code' => $texte($o->getCode(), 20, static fn (string $x) => $o->setCode($nul($x))),
                'opt' => $ouiNon($o->isOptionnelle(), $o->setOptionnelle(...)),
                'ects' => ['sorte' => 'nombre', 'actuel' => self::txt($o->getEcts()), 'max' => 99, 'decimales' => 1, 'poser' => static fn (string $x) => $o->setEcts((float) $x)],
                default => throw new Refus('Champ inconnu.', 400),
            };
        }
        $el = $o->getElement();
        $commun = ['objet' => 'elm-' . $el->getId()];
        if ($el->isHorsUe()) {
            return match ($champ) {
                'libelle' => $commun + $texte($el->getLibelle(), 120, $el->setLibelle(...)),
                'mode' => $commun + $liste(($el->getModeSuivi() ?? ModeSuivi::Forfait)->value, array_column(ModeSuivi::cases(), 'value'), static fn (string $x) => $el->setModeSuivi(ModeSuivi::from($x))),
                'heures.suivi' => $this->caseHeures($o, 'suivi'),
                default => throw new Refus('Champ inconnu.', 400),
            };
        }

        return match (true) {
            'libelle' === $champ => $commun + $texte($el->getLibelle(), 120, $el->setLibelle(...)),
            'nature' === $champ => $commun + $liste($el->getNature()->value, array_column(NatureElement::cases(), 'value'), static fn (string $x) => $el->setNature(NatureElement::from($x))),
            'teds' === $champ => $commun + $ouiNon($el->isTeds(), $el->setTeds(...)),
            'codeApogee' === $champ => $texte($o->getCodeApogee(), 20, fn (string $x) => $this->changerCodeApogee($o, $nul($x))),
            'opt' === $champ => $ouiNon($o->isOptionnel(), $o->setOptionnel(...)),
            'sectionCnu' === $champ => $liste($o->getSectionCnu() ?? '', ['', ...array_column(EtatMaquette::listes()['cnu'], 0)], static fn (string $x) => $o->setSectionCnu($nul($x))),
            'evaluation' === $champ => $liste($o->getEvaluation(), EtatMaquette::EVALUATIONS, $o->setEvaluation(...)),
            'typeEnseignement' === $champ => $liste($o->getTypeEnseignement(), EtatMaquette::ENSEIGNEMENTS, $o->setTypeEnseignement(...)),
            'commentaire' === $champ => $texte($o->getCommentaire(), 255, static fn (string $x) => $o->setCommentaire($nul($x))),
            'heures' === $quoi && ($type || 'perso' === $detail) => $this->caseHeures($o, $detail),
            'groupes' === $quoi && $type => ['sorte' => 'entier', 'actuel' => (string) ($o->getGroupes()[$detail] ?? ''), 'max' => 99, 'poser' => static fn (string $x) => $o->setGroupes('' === $x ? array_diff_key($o->getGroupes(), [$detail => 0]) : [$detail => (int) $x] + $o->getGroupes())],
            'coef' === $quoi && ctype_digit($detail) => $this->caseCoefficient($o, (int) $detail),
            default => throw new Refus('Champ inconnu.', 400),
        };
    }

    private function caseHeures(ElementEtape $x, string $type): array
    {
        if ($p = $x->portePar($type)) {
            throw new Refus("Les heures de $type de " . $this->nomModule($x) . ' sont portées par ' . $p->getEtape()->getLibelle() . ' : elles se saisissent là-bas.');
        }

        return ['sorte' => 'nombre', 'actuel' => self::txt((float) ($x->getHeures()[$type] ?? 0)), 'max' => 999, 'decimales' => 2, 'poser' => static fn (string $v) => self::poserHeure($x, $type, (float) $v)];
    }

    private static function poserHeure(ElementEtape $x, string $type, float $h): void
    {
        $x->setHeures($h ? [$type => $h] + $x->getHeures() : array_diff_key($x->getHeures(), [$type => 0]));
    }

    private function caseCoefficient(ElementEtape $x, int $ue): array
    {
        $u = $x->getEtape()->getUes()->findFirst(static fn ($i, Ue $u) => $u->getId() === $ue && $u->getSemestre() === $x->getSemestre()) ?? throw new Refus('Cette UE n\'existe plus : rechargez la page.', 404);
        $c = $x->getCoefficients()->findFirst(static fn ($i, Coefficient $c) => $c->getUe() === $u);

        return ['sorte' => 'nombre', 'actuel' => self::txt($c?->getValeur() ?? 0.0), 'max' => 999, 'decimales' => 2, 'poser' => static function (string $v) use ($x, $u, $c): void {
            if ('' === $v) {
                $x->retirerCoefficient($c);
            } elseif ($c) {
                $c->setValeur((float) $v);
            } else {
                $x->ajouterCoefficient(new Coefficient($u, $x, $v));
            }
        }];
    }

    /** Valeur comparable : nombre sans zéro inutile, texte sans espaces autour ; refuse ce qui n'est pas permis si $verifier. */
    private function normaliser(array $c, string $v, string $champ, bool $verifier = true): string
    {
        $v = trim($v);
        $refus = static fn (string $t) => $verifier ? throw new Refus($t, 422, ['champ' => $champ]) : $v;
        if ('texte' === $c['sorte']) {
            return mb_strlen($v) > $c['max'] ? $refus("{$c['max']} caractères au plus.") : $v;
        }
        if ('liste' === $c['sorte']) {
            return \in_array($v, $c['liste'], true) ? $v : $refus('Valeur inconnue.');
        }
        $entier = 'entier' === $c['sorte'];
        $n = str_replace(',', '.', $v);
        if (!preg_match($entier ? '/^\d*$/' : '/^(\d+(\.\d+)?)?$/', $n)) {
            return $refus("« $v » refusé : il faut un nombre" . ($entier ? ' entier' : '') . '.');
        }
        if ((float) $n > $c['max']) {
            return $refus("« $v » refusé : {$c['max']} au plus.");
        }
        if (isset($c['min']) && (int) $n < $c['min']) {
            return $refus('Il faut au moins ' . $c['min'] . ' groupe.');
        }

        return $entier ? ('' === $n ? '' : (string) (int) $n) : self::txt(round((float) $n, $c['decimales']));
    }

    /** « 4.5 », « 9 » ; vide pour zéro : rien n'est saisi. */
    private static function txt(float $x): string
    {
        return $x ? (string) round($x, 2) : '';
    }

    // ---------- numéro et code Apogée d'un module ----------

    /**
     * Le numéro est unique dans la maquette : deux étapes qui ont le même suivent le même module.
     * - un numéro déjà pris dans une autre étape : la ligne rejoint ce module ;
     * - un nouveau numéro, alors que d'autres étapes suivent le module : à la personne de dire si elles suivent aussi ; les étapes partagées restent ensemble.
     */
    private function renumeroter(Personne $moi, ElementEtape $x, string $avant, string $valeur, string $portee): array
    {
        $el = $x->getElement();
        $m = $el->getMaquette();
        $actuel = $el->getCode() ?? '';
        $numero = $this->numero($valeur);
        if ($el->isHorsUe()) {
            throw new Refus('Champ inconnu.', 400);
        }
        if ($numero === $actuel) {
            return [];
        }
        $this->journal->sansEcraser('elm-' . $el->getId(), 'numero', $avant, $actuel);
        if ('' === $numero) {
            throw new Refus('Un module garde un numéro : corrigez-le, ou retirez le module.', 422, ['champ' => 'numero']);
        }
        $autre = $this->parNumero($m, $numero);
        if ($autre && $autre !== $el) {
            return $this->rejoindre($moi, $x, $autre);
        }
        $groupe = $x->isPartage() ? $x->getPartage()->getLignes() : [$x];
        $restent = array_values(array_filter($el->getEtapes()->getValues(), static fn (ElementEtape $y) => !\in_array($y, $groupe, true)));
        if ($restent && !\in_array($portee, ['ici', 'partout'], true)) {
            throw new Refus("$actuel est aussi suivi par : " . implode(', ', array_map(static fn (ElementEtape $y) => $y->getEtape()->getLibelle(), $restent)) . '.', 422, ['champ' => 'numero', 'choix' => 'portee', 'groupe' => \count($groupe) > 1]);
        }
        if (!$restent || 'partout' === $portee) {
            $this->changerNumero($el, $numero);
            $this->journal->noter($moi, 'elm-' . $el->getId(), $el->getLibelle() ?: $numero, 'numero', $actuel, $numero);

            return $restent ? ['message' => "$actuel devient $numero dans toutes ses étapes."] : [];
        }
        foreach ($groupe as $y) {
            $this->exigerSansModule($y, 'Lui donner un autre numéro ici');
        }
        $n = (new ElementMaquette($m, $numero, $el->getLibelle(), $el->getNature()))->setTeds($el->isTeds())->setRang($el->getRang())->setCopieDe($el->getCopieDe());
        $n->setNature($this->natureDe($numero, $actuel, $el->getNature()));
        $this->em->persist($n);
        $this->em->flush();
        $this->deplacer($groupe, $n);
        $this->journal->noter($moi, 'elm-' . $n->getId(), $numero, 'numero', $actuel, $numero);

        return ['message' => "$numero est à part ; $actuel reste dans : " . implode(', ', array_map(static fn (ElementEtape $y) => $y->getEtape()->getLibelle(), $restent)) . '.'];
    }

    /** La ligne suit désormais le module qui a déjà ce numéro ; son libellé et ce qui est commun aux étapes en viennent. */
    private function rejoindre(Personne $moi, ElementEtape $x, ElementMaquette $vers): array
    {
        $el = $x->getElement();
        if ($deja = $vers->dans($x->getEtape())) {
            throw new Refus($vers->getCode() . ' est déjà dans cette étape, au semestre ' . $deja->getSemestre() . '.', 422, ['champ' => 'numero']);
        }
        if ($vers->isHorsUe()) {
            throw new Refus($vers->getCode() . ' est déjà pris.', 422, ['champ' => 'numero']);
        }
        if ($x->isPartage()) {
            throw new Refus($vers->getCode() . ' existe déjà : cessez d\'abord de partager ' . $el->getCode() . '.', 422, ['champ' => 'numero']);
        }
        $this->exigerSansModule($x, 'Lui donner le numéro d\'un autre module');
        $avant = $el->getCode();
        $etapes = implode(', ', $vers->getEtapes()->map(static fn (ElementEtape $y) => $y->getEtape()->getLibelle())->getValues());
        $this->em->flush();
        $this->deplacer([$x], $vers);
        if (1 === $el->getEtapes()->count()) {
            $this->em->createQuery('DELETE FROM App\Entity\ElementMaquette e WHERE e.id = :id')->execute(['id' => $el->getId()]);
        }
        $this->journal->noter($moi, 'elm-' . $vers->getId(), $x->getEtape()->getLibelle(), 'numero', $avant, $vers->getCode());

        return ['message' => $vers->getCode() . ' est le module déjà suivi par : ' . $etapes . '. Son libellé est repris.'];
    }

    /**
     * Change le module de plusieurs lignes en gardant leurs identifiants, avec leur partage si toutes ses étapes suivent ;
     * sans passer par les collections, dont le retrait supprimerait les lignes.
     *
     * @param list<ElementEtape> $lignes
     */
    private function deplacer(array $lignes, ElementMaquette $vers): void
    {
        foreach ($lignes as $x) {
            $p = $x->getPartage();
            if ($p && array_filter($p->getLignes(), static fn (ElementEtape $y) => !\in_array($y, $lignes, true))) {
                $x->setPartage(null);
                $this->apresDepart($p, $x->getEtape());
            } elseif ($p) {
                $this->em->createQuery('UPDATE App\Entity\Partage p SET p.element = :e WHERE p.id = :id')->execute(['e' => $vers, 'id' => $p->getId()]);
            }
        }
        $this->em->flush();
        $this->em->createQuery('UPDATE App\Entity\ElementEtape x SET x.element = :e WHERE x.id IN (:ids)')
            ->execute(['e' => $vers, 'ids' => array_map(static fn (ElementEtape $x) => $x->getId(), $lignes)]);
    }

    private function changerNumero(ElementMaquette $el, string $numero): void
    {
        $el->setNature($this->natureDe($numero, $el->getCode() ?? '', $el->getNature()));
        $el->setCode($numero);
    }

    /** « R3.01 » : ressource ; « S3.01 », « SAÉ3.01 » : SAÉ. La nature suit le numéro tant qu'elle n'a pas été choisie autrement. */
    private function natureDe(string $numero, string $avant, NatureElement $actuelle): NatureElement
    {
        $d = static fn (string $n) => str_starts_with(strtoupper($n), 'S') ? NatureElement::Sae : NatureElement::Ressource;

        return $actuelle === $d($avant) ? $d($numero) : $actuelle;
    }

    private function numero(string $v): string
    {
        $v = trim((string) preg_replace(['/\s*=\s*/u', '/\s+/u'], [' = ', ' '], $v));
        if (mb_strlen($v) > 40) {
            throw new Refus('40 caractères au plus.', 422, ['champ' => 'numero']);
        }

        return $v;
    }

    private function parNumero(Maquette $m, string $numero): ?ElementMaquette
    {
        return $m->getElements()->findFirst(static fn ($i, ElementMaquette $e) => null !== $e->getCode() && JournalMaquette::plat($e->getCode()) === JournalMaquette::plat($numero));
    }

    private function changerCodeApogee(ElementEtape $x, ?string $code): void
    {
        $ancien = $x->getCodeApogee();
        $x->setCodeApogee($code);
        $this->codes->suivre($x->getElement(), [[$ancien, $code, $x->getEtape()]]);
    }

    private function codeUtilise(ElementMaquette $el, ?string $code): bool
    {
        return null !== $code && $this->em->getRepository(ModuleElement::class)->count(['element' => $el, 'codeApogee' => $code]) > 0;
    }

    // ---------- étapes ----------

    /** Ajoute une étape avec une UE par compétence et la ligne d'encadrement pédagogique de chaque semestre. @param array<string, mixed> $v */
    public function ajouterEtape(Personne $moi, Maquette $m, array $v): array
    {
        $semestres = array_values(array_filter(array_map('intval', (array) ($v['semestres'] ?? [])), static fn (int $s) => $s >= 1 && $s <= 12));
        if (!$semestres || \count($semestres) !== \count(array_unique($semestres))) {
            throw new Refus('Choisissez les semestres de l\'étape.');
        }
        sort($semestres);
        $x = $this->lireEtape($m, $v, null, $semestres);
        $effectif = trim((string) ($v['effectif'] ?? ''));
        if (!preg_match('/^\d{0,4}$/', $effectif)) {
            throw new Refus('L\'effectif est un nombre entier.');
        }
        $e = (new Etape($m, EtatMaquette::libelle($x['nom'], $x['parcours'], $x['modalite']), $semestres))->setParcours($x['parcours'])->setModalite($x['modalite'])->setCode($x['code'])->setVoies($x['voies'])
            ->setPrevision('' === $effectif ? null : (int) $effectif)->setGroupes(['CM' => 1, 'TD' => 1, 'TP' => 2])
            ->setRang(1 + max([-1, ...$m->getEtapes()->map(static fn (Etape $y) => $y->getRang())->getValues()]));
        $m->ajouterEtape($e);
        $n = \count($m->getCompetences());
        foreach ($semestres as $s) {
            foreach ($m->getCompetences() as $i => $c) {
                $e->ajouterUe((new Ue($e, $s, mb_substr("$s." . ($i + 1) . " $c", 0, 120)))->setCompetence($c)->setEcts(round(30 / $n, 1))->setRang($i));
            }
            $this->nouveauSuivi($e, $s, EtatMaquette::ENCADREMENT);
        }
        $this->em->flush();
        $this->journal->noter($moi, 'etp-' . $e->getId(), $e->getLibelle(), 'création', null, $e->getLibelle());

        return ['etape' => $e->getId()];
    }

    /** @param array<string, mixed> $v valeurs ; « avant » : celles que montrait le formulaire */
    public function modifierEtape(Personne $moi, Maquette $m, string $cle, array $v): array
    {
        $e = $this->objet($m, $cle);
        if (!$e instanceof Etape) {
            throw new Refus('Étape introuvable.', 404);
        }
        $actuel = ['nom' => EtatMaquette::base($e), 'parcours' => $e->getParcours() ?? '', 'modalite' => $e->getModalite()->value, 'code' => $e->getCode() ?? '', 'voies' => implode(',', $e->getVoies())];
        $x = $this->lireEtape($m, $v, $e, $e->getSemestres());
        $nouveau = ['nom' => $x['nom'], 'parcours' => $x['parcours'] ?? '', 'modalite' => $x['modalite']->value, 'code' => $x['code'] ?? '', 'voies' => implode(',', $x['voies'])];
        $change = array_diff_assoc($nouveau, $actuel);
        $lu = array_map('strval', array_filter((array) ($v['avant'] ?? []), 'is_scalar'));
        foreach ($change as $k => $t) {
            $lu[$k] ??= '';
            if ($nouveau[$k] !== $lu[$k]) { // changé ici : la valeur d'avant doit être celle que l'écran montrait
                $this->journal->sansEcraser($cle, $k, $lu[$k], $actuel[$k]);
            } else { // changé par quelqu'un d'autre depuis l'ouverture du formulaire : on garde sa valeur
                unset($change[$k]);
            }
        }
        foreach ($change as $k => $t) {
            match ($k) {
                'nom' => null,
                'parcours' => $e->setParcours($t ?: null),
                'modalite' => $e->setModalite(Modalite::from($t)),
                'code' => $e->setCode($t ?: null),
                'voies' => $e->setVoies($x['voies']),
            };
            $this->journal->noter($moi, $cle, $e->getLibelle(), $k, $actuel[$k], $t);
        }
        if (array_intersect_key($change, ['nom' => 0, 'parcours' => 0, 'modalite' => 0])) {
            $e->setLibelle(EtatMaquette::libelle($change['nom'] ?? $actuel['nom'], $e->getParcours(), $e->getModalite()));
        }

        // promotions qui ne correspondent plus : on prévient, avec leurs modules (2.1.4)
        $l = [];
        foreach (isset($change['parcours']) || isset($change['modalite']) ? $this->em->getRepository(Promotion::class)->findBy(['etape' => $e]) : [] as $p) {
            if ($p->getParcours() !== $e->getParcours() || $p->getModalite() !== $e->getModalite()) {
                $modules = $this->em->createQuery('SELECT m FROM App\Entity\Module m JOIN m.promotions p WHERE p = :p ORDER BY m.nomUsuel')->setParameter('p', $p)->getResult();
                $l[] = $p->getNomCourt() . ' (' . $p->getAnnee()->getCode() . ')' . ($modules ? ' : ' . implode(', ', array_map(static fn (Module $x) => $x->getNomUsuel(), $modules)) : '');
            }
        }

        return $l ? ['message' => '⚠ Promotions et modules qui ne correspondent plus à l\'étape : ' . implode(' ; ', $l) . '.'] : [];
    }

    /** @return array{nom: string, parcours: ?string, modalite: Modalite, code: ?string, voies: list<string>} */
    private function lireEtape(Maquette $m, array $v, ?Etape $sauf, array $semestres): array
    {
        $t = static fn (string $k) => \is_scalar($v[$k] ?? null) ? trim((string) $v[$k]) : '';
        $nom = $t('nom');
        $modalite = Modalite::tryFrom($t('modalite')) ?? throw new Refus('Modalité inconnue.');
        $parcours = $t('parcours') ?: null;
        $code = $t('code') ?: null;
        $voies = array_values(array_intersect(array_keys(EtatMaquette::VOIES), (array) ($v['voies'] ?? [])));
        if ('' === $nom) {
            throw new Refus('Donnez un nom à l\'étape.');
        }
        if (null !== $parcours && !\in_array($parcours, $m->getParcours(), true)) {
            throw new Refus("Le parcours $parcours n'est pas déclaré par la maquette.");
        }
        if (!$voies) {
            throw new Refus('Cochez au moins une voie d\'accès.');
        }
        if (mb_strlen(EtatMaquette::libelle($nom, $parcours, $modalite)) > 80 || mb_strlen($code ?? '') > 20) {
            throw new Refus('Nom ou code trop long.');
        }
        foreach ($m->getEtapes() as $e) {
            if ($e === $sauf) {
                continue;
            }
            if ($e->getSemestres() === $semestres && $e->getParcours() === $parcours && $e->getModalite() === $modalite && JournalMaquette::plat(EtatMaquette::base($e)) === JournalMaquette::plat($nom)) {
                throw new Refus('Cette étape existe déjà.');
            }
            if (null !== $code && null !== $e->getCode() && 0 === strcasecmp($e->getCode(), $code) && $e->getModalite() === $modalite) {
                throw new Refus("Le code $code est déjà celui de " . $e->getLibelle() . '.');
            }
        }

        return ['nom' => $nom, 'parcours' => $parcours, 'modalite' => $modalite, 'code' => $code, 'voies' => $voies];
    }

    /** Copie UE, modules et suivis d'une étape dans une autre qui n'a pas encore de module : les mêmes modules, avec les heures qu'ils ont là-bas, sans partage. */
    public function copierEtape(Personne $moi, Maquette $m, string $cle, string $source): array
    {
        [$e, $o] = [$this->objet($m, $cle), $this->objet($m, $source)];
        if (!$e instanceof Etape || !$o instanceof Etape || $e === $o || $e->getSemestres() !== $o->getSemestres()) {
            throw new Refus('Étape introuvable.', 404);
        }
        if ($this->etat->modules($e)) {
            throw new Refus($e->getLibelle() . ' a déjà des modules : rien n\'a été copié.', 409);
        }
        foreach ($e->getUes()->getValues() as $u) {
            $e->retirerUe($u);
        }
        foreach ($this->etat->suivis($e) as $x) {
            $this->oterLigne($x);
        }
        $this->em->flush();
        $ues = [];
        foreach ($o->getUes() as $u) {
            $e->ajouterUe($ues[$u->getId()] = (new Ue($e, $u->getSemestre(), $u->getLibelle()))->setCode($u->getCode())->setEcts($u->getEcts())->setCompetence($u->getCompetence())->setOptionnelle($u->isOptionnelle())->setRang($u->getRang()));
        }
        foreach ($o->getElements()->getValues() as $x) {
            $el = $x->getElement();
            if ($el->isHorsUe()) {
                $m->ajouterElement($el = (new ElementMaquette($m, null, $el->getLibelle(), $el->getNature()))->setHorsUe(true)->setModeSuivi($el->getModeSuivi())->setRang($el->getRang()));
            }
            $this->copierLigne($x, $el, $e, $ues);
        }
        $this->journal->noter($moi, $cle, $e->getLibelle(), 'copie', null, $o->getLibelle());

        return ['message' => $o->getLibelle() . ' : copié dans ' . $e->getLibelle() . '.'];
    }

    /**
     * @param array<int, Ue>           $ues      UE d'origine → UE de l'étape d'arrivée
     * @param array<int, Partage>|null $partages partage d'origine → sa copie ; null : la copie n'est pas partagée et reçoit les heures lues chez l'étape qui porte
     */
    public function copierLigne(ElementEtape $x, ElementMaquette $el, Etape $e, array $ues, ?array $partages = null): ElementEtape
    {
        $n = (new ElementEtape($el, $e, $x->getSemestre()))->setCodeApogee($x->getCodeApogee())->setHeures(null !== $partages ? $x->getHeures() : $this->heuresPropres($x))->setGroupes($x->getGroupes())
            ->setPartage($x->getPartage() ? $partages[$x->getPartage()->getId()] ?? null : null)->setPartageEcarte(null !== $partages && $x->isPartageEcarte())->setSectionCnu($x->getSectionCnu())->setSectionCnu2($x->getSectionCnu2())->setEvaluation($x->getEvaluation())
            ->setTypeEnseignement($x->getTypeEnseignement())->setCommentaire($x->getCommentaire())->setOptionnel($x->isOptionnel())->setRang($x->getRang());
        foreach ($x->getCoefficients() as $c) {
            if ($u = $ues[$c->getUe()->getId()] ?? null) {
                $n->ajouterCoefficient(new Coefficient($u, $n, (string) $c->getValeur()));
            }
        }
        $el->ajouterEtape($n);
        $e->ajouterElement($n);

        return $n;
    }

    // ---------- lignes : UE, modules, suivis ----------

    public function ajouterUe(Personne $moi, Maquette $m, string $cle, int $semestre): array
    {
        $e = $this->etapeEtSemestre($m, $cle, $semestre);
        $u = (new Ue($e, $semestre))->setRang(1 + max([-1, ...array_map(static fn (Ue $x) => $x->getRang(), $this->etat->ues($e, $semestre))]));
        $e->ajouterUe($u);
        $this->em->flush();
        $this->journal->noter($moi, 'ue-' . $u->getId(), $e->getLibelle(), 'création', null, "UE du semestre $semestre");

        return ['focus' => 'ue-' . $u->getId() . ':libelle'];
    }

    /** Un module vide : son numéro se saisit ensuite, et le relie au module qui l'a déjà dans une autre étape. */
    public function ajouterModule(Personne $moi, Maquette $m, string $cle, int $semestre): array
    {
        $e = $this->etapeEtSemestre($m, $cle, $semestre);
        $el = (new ElementMaquette($m, null, '', NatureElement::Ressource))->setRang(\count($m->getElements()));
        $m->ajouterElement($el);
        $x = (new ElementEtape($el, $e, $semestre))->setRang(1 + max([-1, ...array_map(static fn (ElementEtape $y) => $y->getRang(), $this->etat->modules($e, $semestre))]));
        $el->ajouterEtape($x);
        $e->ajouterElement($x);
        $this->em->flush();
        $this->journal->noter($moi, 'ele-' . $x->getId(), $e->getLibelle(), 'création', null, "module du semestre $semestre");

        return ['focus' => 'ele-' . $x->getId() . ':numero'];
    }

    public function ajouterSuivi(Personne $moi, Maquette $m, string $cle, int $semestre): array
    {
        $e = $this->etapeEtSemestre($m, $cle, $semestre);
        $x = $this->nouveauSuivi($e, $semestre, '');
        $this->em->flush();
        $this->journal->noter($moi, 'ele-' . $x->getId(), $e->getLibelle(), 'création', null, "suivi du semestre $semestre");

        return ['focus' => 'ele-' . $x->getId() . ':libelle'];
    }

    private function nouveauSuivi(Etape $e, int $semestre, string $libelle): ElementEtape
    {
        $m = $e->getMaquette();
        $el = (new ElementMaquette($m, null, $libelle, NatureElement::Projet))->setHorsUe(true)->setModeSuivi(ModeSuivi::Forfait)->setRang(99);
        $x = (new ElementEtape($el, $e, $semestre))->setRang(99 + \count($this->etat->suivis($e, $semestre)));
        $el->ajouterEtape($x);
        $e->ajouterElement($x);
        $m->ajouterElement($el);

        return $x;
    }

    private function etapeEtSemestre(Maquette $m, string $cle, int $semestre): Etape
    {
        $e = $this->objet($m, $cle);
        if (!$e instanceof Etape || !\in_array($semestre, $e->getSemestres(), true)) {
            throw new Refus('Étape introuvable : rechargez la page.', 404);
        }

        return $e;
    }

    // ---------- retirer, puis annuler ----------

    /**
     * Retire une étape, une UE, un module d'une étape ou un suivi. Si des données seraient perdues, la première demande rend « confirmer » sans rien changer.
     *
     * @return array{confirmer?: string, message?: string, copie?: array<string, mixed>} copie : de quoi annuler (restaurer())
     */
    public function retirer(Personne $moi, Maquette $m, string $cle, bool $confirme): array
    {
        $o = $this->objet($m, $cle);
        $nom = $this->nom($o);
        $perte = match (true) {
            $o instanceof Etape => $this->perteEtape($o),
            $o instanceof Ue => ($n = $this->nombreCoefficients($o)) ? self::pl($n, 'coefficient perdu', 'coefficients perdus') . '.' : '',
            default => $this->perteLigne($o),
        };
        if ($perte && !$confirme) {
            return ['confirmer' => $perte];
        }
        if ($o instanceof Etape) {
            $copie = $this->copieEtape($o);
            foreach ($o->getElements()->getValues() as $x) {
                $this->oterLigne($x);
            }
            $m->retirerEtape($o);
            $court = $nom;
        } elseif ($o instanceof Ue) {
            $copie = $this->copieUe($o);
            foreach ($this->etat->modules($o->getEtape(), $o->getSemestre()) as $x) {
                if ($c = $x->getCoefficients()->findFirst(static fn ($i, Coefficient $c) => $c->getUe() === $o)) {
                    $x->retirerCoefficient($c);
                }
            }
            $o->getEtape()->retirerUe($o);
            $court = 'UE ' . (explode(' ', $o->getLibelle())[0] ?: 'sans nom');
        } else {
            $copie = $this->copieLigne($o);
            $court = $o->getElement()->getCode() ?: ($o->getElement()->getLibelle() ?: 'Ligne');
            $this->oterLigne($o);
        }
        $this->journal->noter($moi, $cle, $nom, 'retrait', $nom, null);

        return ['message' => "$court : retrait fait.", 'copie' => $copie];
    }

    private function perteEtape(Etape $e): string
    {
        if ($p = $this->em->getRepository(Promotion::class)->findBy(['etape' => $e])) {
            throw new Refus($e->getLibelle() . ' est suivie par : ' . implode(', ', array_map(static fn (Promotion $x) => $x->getNomCourt() . ' (' . $x->getAnnee()->getCode() . ')', $p)) . '.');
        }
        $modules = $this->etat->modules($e);
        foreach ($modules as $x) {
            $this->exigerPasPorteuse($x, $e->getLibelle());
            $this->exigerSansModule($x, 'Retirer cette étape');
        }

        return $modules ? self::pl(\count($modules), 'module perdu', 'modules perdus') . '.' : '';
    }

    private function perteLigne(ElementEtape $x): string
    {
        $this->exigerSansModule($x, 'Le retirer');
        if ($x->getElement()->isHorsUe()) {
            return empty($x->getHeures()['suivi']) ? '' : 'Heures perdues.';
        }
        $this->exigerPasPorteuse($x, $x->getElement()->getCode() ?? '');

        return array_filter($this->heuresPropres($x)) || !$x->getCoefficients()->isEmpty() ? 'Heures et coefficients perdus.' : '';
    }

    private function exigerPasPorteuse(ElementEtape $x, string $nom): void
    {
        if ($x->isPartage() && $x->getPartage()->getEtapePorteuse() === $x->getEtape()) {
            throw new Refus("$nom porte des heures communes : changez d'abord l'étape qui porte.");
        }
    }

    /** Un module de l'année est rattaché à cette ligne : dernière étape de l'élément, promotion de cette étape, ou code Apogée qui n'existe plus ailleurs (2.1.5). */
    private function exigerSansModule(ElementEtape $x, string $quoi): void
    {
        $el = $x->getElement();
        $autres = array_filter($el->getEtapes()->getValues(), static fn (ElementEtape $y) => $y !== $x);
        $codes = array_filter(array_merge([], ...array_map(static fn (ElementEtape $y) => [$y->getCodeApogee(), $y->getPartage()?->getCodeCommun()], array_values($autres))));
        $l = array_filter($this->em->getRepository(ModuleElement::class)->findBy(['element' => $el]), static fn (ModuleElement $me) => !$autres
            || !\in_array($me->getCodeApogee(), $codes, true) || $me->getModule()->getPromotions()->exists(static fn ($i, Promotion $p) => $p->getEtape() === $x->getEtape()));
        if ($l) {
            throw new Refus("$quoi est impossible : " . $this->nomModule($x) . ' a des modules rattachés, ' . implode(', ', array_map(static fn (ModuleElement $me) => self::nomPlanif($me->getModule()), $l)) . '.');
        }
    }

    /** « Dév web (S3 A FI, 2026-2027) » */
    public static function nomPlanif(Module $m): string
    {
        return $m->getNomUsuel() . ' (' . implode(', ', [...$m->getPromotions()->map(static fn (Promotion $p) => $p->getNomCourt())->getValues(), $m->getAnnee()->getCode()]) . ')';
    }

    /** Retire la ligne, son module si plus aucune étape ne le suit, et le partage s'il ne reste qu'une étape. */
    private function oterLigne(ElementEtape $x): void
    {
        $el = $x->getElement();
        $x->getEtape()->retirerElement($x);
        if (1 === $el->getEtapes()->count()) {
            foreach ($this->copies($el) as $c) { // la base le ferait aussi
                $c->setCopieDe(null);
            }
            $el->getMaquette()->retirerElement($el);

            return;
        }
        $el->retirerEtape($x);
        if ($p = $x->getPartage()) {
            $x->setPartage(null);
            $this->apresDepart($p, $x->getEtape());
        }
    }

    /** Éléments d'autres maquettes copiés de celui-ci. @return list<ElementMaquette> */
    private function copies(ElementMaquette $el): array
    {
        return $el->getId() ? $this->em->getRepository(ElementMaquette::class)->findBy(['copieDe' => $el]) : [];
    }

    /** Une étape vient de quitter ce partage : il s'arrête s'il n'en reste qu'une ; s'il ne garde qu'un code, une autre étape en répond. */
    private function apresDepart(Partage $p, Etape $partie): void
    {
        $l = $p->getLignes();
        if ($p->isActif() && \count($l) < 2) {
            $this->dissoudre($p);
        }
        if (!$l) {
            $p->getElement()->retirerPartage($p);
        } elseif ($p->getEtapePorteuse() === $partie) {
            $p->setEtapePorteuse($l[0]->getEtape());
        }
    }

    private function nombreCoefficients(Ue $u): int
    {
        return \count(array_filter($this->etat->modules($u->getEtape(), $u->getSemestre()), static fn (ElementEtape $x) => $x->getCoefficients()->exists(static fn ($i, Coefficient $c) => $c->getUe() === $u)));
    }

    private function copieUe(Ue $u): array
    {
        $coefs = [];
        foreach ($this->etat->modules($u->getEtape(), $u->getSemestre()) as $x) {
            foreach ($x->getCoefficients() as $c) {
                if ($c->getUe() === $u) {
                    $coefs[$x->getId()] = $c->getValeur();
                }
            }
        }

        return ['genre' => 'ue', 'id' => $u->getId(), 'etape' => $u->getEtape()->getId(), 'semestre' => $u->getSemestre(), 'libelle' => $u->getLibelle(), 'code' => $u->getCode(),
            'ects' => $u->getEcts(), 'competence' => $u->getCompetence(), 'opt' => $u->isOptionnelle(), 'rang' => $u->getRang(), 'coefs' => $coefs];
    }

    private function copieLigne(ElementEtape $x): array
    {
        $el = $x->getElement();
        $coefs = [];
        foreach ($x->getCoefficients() as $c) {
            $coefs[$c->getUe()->getId()] = $c->getValeur();
        }

        return ['genre' => 'ele', 'etape' => $x->getEtape()->getId(), 'semestre' => $x->getSemestre(), 'code' => $x->getCodeApogee(), 'heures' => $this->heuresPropres($x), 'groupes' => $x->getGroupes(),
            'cnu' => $x->getSectionCnu(), 'cnu2' => $x->getSectionCnu2(), 'evaluation' => $x->getEvaluation(), 'type' => $x->getTypeEnseignement(), 'commentaire' => $x->getCommentaire(), 'opt' => $x->isOptionnel(), 'rang' => $x->getRang(), 'coefs' => $coefs,
            'element' => ['id' => $el->getId(), 'code' => $el->getCode(), 'libelle' => $el->getLibelle(), 'nature' => $el->getNature()->value, 'horsUe' => $el->isHorsUe(), 'mode' => $el->getModeSuivi()?->value, 'teds' => $el->isTeds(),
                'parcours' => $el->getParcours(), 'modalites' => $el->getModalites(), 'copieDe' => $el->getCopieDe()?->getId(), 'rang' => $el->getRang(), 'copies' => array_map(static fn (ElementMaquette $c) => $c->getId(), $this->copies($el))],
            'ecarte' => $x->isPartageEcarte(), 'partage' => $x->getPartage() ? $this->etat->partage($x->getPartage()) : null];
    }

    private function copieEtape(Etape $e): array
    {
        return ['genre' => 'etp', 'libelle' => $e->getLibelle(), 'semestres' => $e->getSemestres(), 'code' => $e->getCode(), 'parcours' => $e->getParcours(), 'modalite' => $e->getModalite()->value, 'voies' => $e->getVoies(),
            'inscrits' => $e->getInscrits(), 'prevision' => $e->getPrevision(), 'groupes' => $e->getGroupes(), 'rang' => $e->getRang(),
            'ues' => array_map($this->copieUe(...), $e->getUes()->getValues()), 'elements' => array_map($this->copieLigne(...), [...$this->etat->modules($e), ...$this->etat->suivis($e)])];
    }

    /** Remet ce qui vient d'être retiré, sans toucher à ce qui a changé depuis. @param array<string, mixed> $c copie rendue par retirer() */
    public function restaurer(Personne $moi, Maquette $m, array $c): array
    {
        if ('etp' === $c['genre']) {
            $e = (new Etape($m, $c['libelle'], $c['semestres']))->setCode($c['code'])->setParcours($c['parcours'])->setModalite(Modalite::from($c['modalite']))->setVoies($c['voies'])
                ->setInscrits($c['inscrits'])->setPrevision($c['prevision'])->setGroupes($c['groupes'])->setRang($c['rang']);
            foreach ($m->getEtapes() as $x) {
                if ($x->getLibelle() === $e->getLibelle()) {
                    throw new Refus($e->getLibelle() . ' a été ajoutée de nouveau : rien n\'a été remis.', 409);
                }
            }
            $m->ajouterEtape($e);
            $ues = [];
            foreach ($c['ues'] as $u) {
                $ues[$u['id']] = $this->remettreUe($e, $u);
            }
            foreach ($c['elements'] as $x) {
                $this->remettreLigne($m, $e, $x, $ues);
            }
            $this->em->flush();
            [$cle, $nom, $r] = ['etp-' . $e->getId(), $e->getLibelle(), ['etape' => $e->getId()]];
        } else {
            $e = $m->getEtapes()->findFirst(static fn ($i, Etape $x) => $x->getId() === $c['etape']) ?? throw new Refus('L\'étape a été retirée depuis : rien n\'a été remis.', 409);
            if ('ue' === $c['genre']) {
                $u = $this->remettreUe($e, $c);
                foreach ($this->etat->modules($e, $c['semestre']) as $x) {
                    if (isset($c['coefs'][$x->getId()])) {
                        $x->ajouterCoefficient(new Coefficient($u, $x, (string) $c['coefs'][$x->getId()]));
                    }
                }
                $this->em->flush();
                [$cle, $nom, $r] = ['ue-' . $u->getId(), $u->getLibelle(), ['focus' => 'ue-' . $u->getId() . ':libelle']];
            } else {
                $ues = [];
                foreach ($e->getUes() as $u) {
                    $ues[$u->getId()] = $u;
                }
                $x = $this->remettreLigne($m, $e, $c, $ues);
                $this->em->flush();
                [$cle, $nom, $r] = ['ele-' . $x->getId(), $this->nom($x), ['focus' => 'ele-' . $x->getId() . ':libelle']];
            }
        }
        $this->journal->noter($moi, $cle, $nom, 'retrait annulé', null, $nom);

        return $r + ['message' => 'Annulé.'];
    }

    private function remettreUe(Etape $e, array $c): Ue
    {
        $u = (new Ue($e, $c['semestre'], $c['libelle']))->setCode($c['code'])->setEcts($c['ects'])->setCompetence($c['competence'])->setOptionnelle($c['opt'])->setRang($c['rang']);
        $e->ajouterUe($u);

        return $u;
    }

    /** @param array<int, Ue> $ues */
    private function remettreLigne(Maquette $m, Etape $e, array $c, array $ues): ElementEtape
    {
        $d = $c['element'];
        $el = $m->getElements()->findFirst(static fn ($i, ElementMaquette $x) => $x->getId() === $d['id']) ?? (null !== $d['code'] ? $this->parNumero($m, $d['code']) : null);
        if ($el?->dans($e)) {
            throw new Refus(($d['code'] ?? $d['libelle']) . ' est de nouveau dans cette étape : rien n\'a été remis.', 409);
        }
        if (!$el) {
            $el = (new ElementMaquette($m, $d['code'], $d['libelle'], NatureElement::from($d['nature'])))->setHorsUe($d['horsUe'])->setModeSuivi(ModeSuivi::tryFrom($d['mode'] ?? ''))->setTeds($d['teds'])
                ->setParcours($d['parcours'])->setModalites($d['modalites'])->setRang($d['rang'])
                ->setCopieDe($d['copieDe'] ? $this->em->find(ElementMaquette::class, $d['copieDe']) : null);
            $m->ajouterElement($el);
        }
        foreach ($d['copies'] ?? [] as $id) { // les maquettes copiées retrouvent leur lien, sauf s'il a changé depuis
            $copie = $this->em->find(ElementMaquette::class, $id);
            if ($copie && !$copie->getCopieDe()) {
                $copie->setCopieDe($el);
            }
        }
        $x = (new ElementEtape($el, $e, $c['semestre']))->setCodeApogee($c['code'])->setHeures($c['heures'])->setGroupes($c['groupes'])->setSectionCnu($c['cnu'])->setSectionCnu2($c['cnu2'])
            ->setEvaluation($c['evaluation'])->setTypeEnseignement($c['type'])->setCommentaire($c['commentaire'])->setOptionnel($c['opt'])->setRang($c['rang'])->setPartageEcarte($c['ecarte']);
        foreach ($c['coefs'] as $u => $v) {
            if (isset($ues[$u])) {
                $x->ajouterCoefficient(new Coefficient($ues[$u], $x, (string) $v));
            }
        }
        if ($c['partage']) {
            $x->setPartage($this->partageRemis($el, $e, $c['partage']));
        }
        $el->ajouterEtape($x);
        $e->ajouterElement($x);

        return $x;
    }

    /** Le partage que suivait une ligne retirée : celui de ses anciennes étapes s'il existe encore, ou de nouveau s'il s'est arrêté avec elle. @param array<string, mixed> $c */
    private function partageRemis(ElementMaquette $el, Etape $e, array $c): ?Partage
    {
        if (!$c['types']) { // il ne gardait qu'un code
            $p = $el->getPartages()->findFirst(static fn ($i, Partage $p) => !$p->isActif() && $p->getCodeCommun() === $c['code']) ?? (new Partage($el, $e))->setCodeCommun($c['code']);
            $el->ajouterPartage($p);

            return $p;
        }
        $anciennes = $el->getEtapes()->filter(static fn (ElementEtape $y) => \in_array($y->getEtape()->getId(), $c['avec'], true));
        if ($y = $anciennes->findFirst(static fn ($i, ElementEtape $y) => $y->isPartage())) {
            return $y->getPartage();
        }
        if (!$porte = $anciennes->findFirst(static fn ($i, ElementEtape $y) => $y->getEtape()->getId() === $c['porte'])) {
            return null;
        }
        $p = $porte->getPartage() ?? (new Partage($el, $porte->getEtape()))->setCodeCommun($c['code'] ?: null);
        $p->setTypesCommuns($c['types'])->setEtapePorteuse($porte->getEtape());
        $el->ajouterPartage($p);
        $porte->setPartage($p);

        return $p;
    }

    // ---------- partage entre étapes (2.2.1) ----------

    /**
     * Partage d'un module : étapes qui le suivent, types d'heures communs, étape qui porte. Remplace celui que l'étape suivait ;
     * les autres partages du même numéro (celui des alternants, par exemple) ne changent pas, sauf s'ils perdent une étape cochée ici.
     * Une étape qui quitte un partage garde les heures qu'elle lisait ; si le porteur change, les heures communes passent au nouveau.
     *
     * @param list<int>    $avec  étapes
     * @param list<string> $types CM, TD, TP
     */
    public function partager(Personne $moi, Maquette $m, string $cle, array $avec, array $types, int $porte, ?string $code, string $empreinte): array
    {
        $x = $this->ligneDeModule($m, $cle);
        $el = $x->getElement();
        $this->exigerMemePartage($el, $empreinte);
        $types = array_values(array_intersect(EtatMaquette::TYPES, $types));
        $avec = array_values(array_unique([$x->getEtape()->getId(), ...$avec]));
        if (!$types) {
            throw new Refus('Cochez au moins un type commun.');
        }
        if (\count($avec) < 2) {
            throw new Refus('Cochez au moins une autre étape.');
        }
        if (!\in_array($porte, $avec, true)) {
            throw new Refus('L\'étape qui porte doit suivre le module.');
        }
        if (null !== $code && mb_strlen($code = trim($code)) > 20) {
            throw new Refus('Le code Apogée commun ne peut pas dépasser 20 caractères.');
        }
        $lignes = [];
        foreach ([$x, ...$this->etat->voisines($x)] as $y) {
            $lignes[$y->getEtape()->getId()] = $y;
        }
        if (array_diff($avec, array_keys($lignes))) {
            throw new Refus('Une étape choisie ne suit plus ' . $this->nomModule($x) . ' : rechargez la page.', 409);
        }
        $avant = $this->decrirePartages($el);
        $suivent = static fn (Partage $q) => !array_filter($q->getLignes(), static fn (ElementEtape $y) => !\in_array($y->getEtape()->getId(), $avec, true));
        $partage = $x->getPartage();
        if (!$partage && ($q = $lignes[$porte]->getPartage()) && $suivent($q)) {
            $partage = $q; // l'étape s'ajoute à un partage qui garde toutes les siennes
        }
        foreach ($avec as $id) { // une étape n'est que dans un partage
            $y = $lignes[$id];
            if (!($q = $y->getPartage()) || $q === $partage) {
                continue;
            }
            if ($q->isActif() && $q->getEtapePorteuse() === $y->getEtape() && !$suivent($q)) {
                throw new Refus($y->getEtape()->getLibelle() . ' porte déjà les heures de ' . $this->nomModule($x) . ' pour d\'autres étapes : changez d\'abord l\'étape qui porte.');
            }
            $y->setHeures($this->heuresPropres($y))->setPartage(null);
            $this->apresDepart($q, $y->getEtape());
        }
        if (!$partage) {
            $el->ajouterPartage($partage = new Partage($el, $lignes[$porte]->getEtape()));
        }
        $communes = $this->heuresCommunes($partage);
        $this->rendreLesHeures($partage);
        $p = $lignes[$porte];
        foreach ($communes as $t => $h) {
            if (\in_array($t, $types, true)) {
                self::poserHeure($p, $t, $h);
            }
        }
        $remplacees = [];
        foreach ($partage->getLignes() as $y) {
            $y->setPartage(null);
        }
        $partage->setTypesCommuns($types)->setEtapePorteuse($p->getEtape());
        foreach ($avec as $id) {
            $y = $lignes[$id]->setPartage($partage)->setPartageEcarte(false);
            if ($y === $p) {
                continue;
            }
            foreach ($types as $t) { // elles se lisent désormais chez l'étape qui porte
                [$h, $commune] = [(float) ($y->getHeures()[$t] ?? 0), (float) ($p->getHeures()[$t] ?? 0)];
                self::poserHeure($y, $t, 0);
                if ($h && $h !== $commune) {
                    $remplacees[] = "$t de " . $y->getEtape()->getLibelle() . ', ' . EtatMaquette::nbr($h) . ' h → ' . EtatMaquette::nbr($commune) . ' h';
                    $this->journal->noter($moi, 'ele-' . $y->getId(), $this->nom($y), "heures.$t", self::txt($h), self::txt($commune));
                }
            }
        }
        if (null !== $code) {
            $ancien = $partage->getCodeCommun();
            $partage->setCodeCommun($code ?: null);
            $this->codes->suivre($el, [[$ancien, $code ?: null, null]]);
        }
        $this->journal->noter($moi, 'elm-' . $el->getId(), $this->nomModule($x), 'partage', $avant, $this->decrirePartages($el));

        return $remplacees ? ['message' => $this->nomModule($x) . ' : heures remplacées par celles de l\'étape qui porte (' . implode(' ; ', $remplacees) . ').'] : [];
    }

    /** Partage d'après les numéros : chaque module coché, avec les étapes du même semestre et de la même modalité qui l'ont. @param list<string> $cles @param list<string> $types */
    public function partagerNumeros(Personne $moi, Maquette $m, array $cles, array $types, int $porte): array
    {
        if (!$cles) {
            throw new Refus('Cochez au moins un module.');
        }
        $messages = [self::pl(\count($cles), 'module partagé', 'modules partagés') . '.'];
        foreach ($cles as $cle) {
            $x = $this->ligneDeModule($m, $cle);
            $soeurs = $this->etat->aPartager($x);
            $avec = array_map(static fn (ElementEtape $y) => $y->getEtape()->getId(), $soeurs);
            if (!$soeurs || array_filter($soeurs, static fn (ElementEtape $y) => $y->isPartage())) {
                throw new Refus($this->nomModule($x) . ' est déjà partagé, ou gardé séparé : rechargez la page.', 409);
            }
            if (!\in_array($porte, [$x->getEtape()->getId(), ...$avec], true)) {
                throw new Refus('L\'étape choisie pour porter ne suit pas ' . $this->nomModule($x) . '.');
            }
            $messages[] = $this->partager($moi, $m, $cle, $avec, $types, $porte, null, $this->etat->empreinte($x->getElement()))['message'] ?? '';
        }

        return ['message' => implode(' ', array_filter($messages))];
    }

    /** « Ne plus partager » : chaque étape de ce partage garde les heures qu'elle lisait. */
    public function separer(Personne $moi, Maquette $m, string $cle, string $empreinte): array
    {
        $x = $this->ligneDeModule($m, $cle);
        $el = $x->getElement();
        $this->exigerMemePartage($el, $empreinte);
        if ($x->isPartage()) {
            $avant = $this->decrirePartages($el);
            $this->dissoudre($x->getPartage());
            $this->journal->noter($moi, 'elm-' . $el->getId(), $this->nomModule($x), 'partage', $avant, $this->decrirePartages($el));
        }

        return [];
    }

    /** « Garder séparé » : commun d'après son numéro, mais la question ne sera plus posée, ni ici ni dans les étapes proposées. */
    public function garderSepare(Personne $moi, Maquette $m, string $cle, string $empreinte): array
    {
        $x = $this->ligneDeModule($m, $cle);
        $el = $x->getElement();
        $this->exigerMemePartage($el, $empreinte);
        $lignes = [$x, ...array_filter($this->etat->aPartager($x), static fn (ElementEtape $y) => !$y->isPartage())];
        foreach ($lignes as $y) {
            $y->setPartageEcarte(true);
        }
        $this->journal->noter($moi, 'elm-' . $el->getId(), $this->nomModule($x), 'partage', $this->decrirePartages($el), 'gardé séparé : ' . implode(', ', array_map(static fn (ElementEtape $y) => $y->getEtape()->getLibelle(), $lignes)));

        return [];
    }

    private function exigerMemePartage(ElementMaquette $el, string $empreinte): void
    {
        if ($empreinte !== $this->etat->empreinte($el)) {
            $this->journal->sansEcraser('elm-' . $el->getId(), 'partage', '', $this->decrirePartages($el));
        }
    }

    /** Un code commun dont des modules se servent est gardé, sans heures communes. */
    private function dissoudre(Partage $p): void
    {
        $this->rendreLesHeures($p);
        $p->setTypesCommuns([]);
        if (!$this->codeUtilise($p->getElement(), $p->getCodeCommun())) {
            foreach ($p->getLignes() as $y) {
                $y->setPartage(null);
            }
            $p->getElement()->retirerPartage($p);
        }
    }

    /** Heures des types communs, chez l'étape qui porte. @return array<string, float> */
    private function heuresCommunes(Partage $p): array
    {
        $x = $p->getLignePorteuse();

        return $x ? array_combine($p->getTypesCommuns(), array_map($x->getHeure(...), $p->getTypesCommuns())) : [];
    }

    /** Écrit chez chaque étape les heures qu'elle lisait chez celle qui porte, avant de changer le partage. */
    private function rendreLesHeures(Partage $p): void
    {
        foreach (array_map(fn (ElementEtape $y) => [$y, $this->heuresPropres($y)], $p->getLignes()) as [$y, $h]) {
            $y->setHeures($h);
        }
    }

    /** Toutes les heures de la ligne, celles qu'elle lit chez l'étape qui porte comprises. @return array<string, float> */
    private function heuresPropres(ElementEtape $x): array
    {
        $h = $x->getHeures();
        foreach (EtatMaquette::TYPES as $t) {
            if ($x->portePar($t)) {
                $h[$t] = $x->getHeure($t);
            }
        }

        return array_filter($h);
    }

    private function decrirePartages(ElementMaquette $el): string
    {
        $r = [];
        foreach ($el->getPartages() as $p) {
            if ($p->isActif()) {
                $h = $this->heuresCommunes($p);
                $types = implode(', ', array_map(static fn (string $t) => $t . ' ' . EtatMaquette::nbr($h[$t]) . ' h', array_keys($h)));
                $r[] = "$types, porté par " . $p->getEtapePorteuse()->getLibelle() . ' ; suivi par ' . implode(', ', array_map(static fn (ElementEtape $x) => $x->getEtape()->getLibelle(), $p->getLignes())) . ($p->getCodeCommun() ? ' ; code ' . $p->getCodeCommun() : '');
            }
        }

        return implode(' — ', $r) ?: 'pas de partage';
    }

    // ---------- outils ----------

    /** L'objet d'une clé, s'il est bien dans cette maquette. */
    private function objet(Maquette $m, string $cle): Etape|Ue|ElementEtape
    {
        [$genre, $id] = explode('-', $cle, 2) + ['', ''];
        $classe = ['etp' => Etape::class, 'ue' => Ue::class, 'ele' => ElementEtape::class][$genre] ?? null;
        $o = $classe && ctype_digit($id) ? $this->em->find($classe, (int) $id) : null;
        $de = $o instanceof Etape ? $o->getMaquette() : $o?->getEtape()->getMaquette();

        return $o && $de === $m ? $o : throw new Refus('Cette ligne vient d\'être retirée par quelqu\'un d\'autre.', 404);
    }

    private function ligneDeModule(Maquette $m, string $cle): ElementEtape
    {
        $x = $this->objet($m, $cle);

        return $x instanceof ElementEtape && !$x->getElement()->isHorsUe() ? $x : throw new Refus('Module introuvable.', 404);
    }

    private function nomModule(ElementEtape $x): string
    {
        return $x->getElement()->getCode() ?: ($x->getElement()->getLibelle() ?: 'ce module');
    }

    private function nom(Etape|Ue|ElementEtape $o): string
    {
        return $o instanceof Etape ? $o->getLibelle() : ($o instanceof Ue ? ($o->getLibelle() ?: 'UE') : $this->nomModule($o)) . ' (' . $o->getEtape()->getLibelle() . ')';
    }

    /** @return list<string> */
    private function autresEtapes(ElementEtape $x): array
    {
        return array_values($x->getElement()->getEtapes()->filter(static fn (ElementEtape $y) => $y !== $x)->map(static fn (ElementEtape $y) => $y->getEtape()->getLibelle())->toArray());
    }

    private static function pl(int $n, string $un, string $des): string
    {
        return $n . ' ' . ($n > 1 ? $des : $un);
    }
}
