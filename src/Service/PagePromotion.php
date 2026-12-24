<?php

namespace App\Service;

use App\Entity\CommentaireSemaine;
use App\Entity\Module;
use App\Entity\Personne;
use App\Entity\Promotion;
use App\Entity\SemainePromotion;
use App\Entity\TypeSeance;
use App\Enum\Modalite;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Page d'une promotion (UC-15 ; 1.2.2 à 1.2.5) : identité, découpages en groupes (DecoupagesPromotion), calendrier, modules.
 * Retirer une semaine qui contient des séances montre d'abord lesquelles. Elles ne sont pas effacées : la semaine se grise dans la
 * grille des modules, où ces séances sont à replacer (3.4.5) ; remettre la semaine les rend telles quelles.
 */
class PagePromotion
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly AccesPromotion $acces,
        private readonly ChangementMaquette $changement,
        private readonly DecoupagesPromotion $decoupages,
        private readonly VolumePromotion $volumes,
        private readonly Calendrier $calendrier,
        private readonly Annulation $annulation,
        private readonly Promotions $promotions,
    ) {
    }

    /** @return array<string, mixed> */
    public function etat(Personne $moi, Promotion $p): array
    {
        [$herite, $de] = $this->volumes->herite($p);
        $modules = $this->changement->modules($p);

        return [
            'id' => $p->getId(), 'annee' => $p->getAnnee()->getCode(), 'libelle' => $p->getLibelle(), 'nomCourt' => $p->getNomCourt(),
            'formation' => $p->getFormation()->getNom(), 'maquette' => $p->getMaquette()?->getNom(), 'exception' => $p->isMaquetteParException(),
            'semestre' => $p->getSemestre(), 'parcours' => $p->getParcours(), 'etape' => $p->getEtape()?->getLibelle(),
            'modalite' => match ($p->getModalite()) { Modalite::Initial => 'Formation initiale', Modalite::Alternance => 'Alternance', Modalite::Commune => 'Initial et alternance ensemble', null => null },
            // promotion reprise d'avant les étapes : semestre et étape à choisir (1.2.1)
            'etapes' => $p->getEtape() ? null : $this->promotions->etapesPossibles($p),
            'effectif' => $p->getEffectif() ? (string) $p->getEffectif() : '', 'codeHyperplanning' => $p->getCodeHyperplanning() ?? '',
            'etat' => $p->getEtat()->value, 'depuis' => $p->getEtatDepuis()?->format('d/m/Y'),
            'volume' => ['propre' => AccesPromotion::nombre($this->volumes->propre($p)), 'valeur' => AccesPromotion::nombre($p->getVolumeMaximal()), 'herite' => AccesPromotion::nombre($herite), 'de' => $de],
            'lecture' => $this->acces->lectureSeule($moi, $p),
            'decoupages' => $this->decoupages->etat($p),
            'semaines' => $this->semaines($p),
            'modules' => array_map(static fn (Module $m) => [
                'id' => $m->getId(), 'nom' => DecoupagesPromotion::nomModule($m),
                'types' => array_map(static fn (TypeSeance $t) => [DecoupagesPromotion::libType($t), $t->decoupagePour($p)?->getNom()], $m->getTypesSeance()->getValues()),
                'autres' => implode(', ', array_map(static fn (Promotion $x) => $x->getNomCourt(), array_filter($m->getPromotions()->getValues(), static fn (Promotion $x) => $x !== $p))),
            ], $modules),
        ];
    }

    /** Toutes les semaines de l'année ; une semaine ajoutée à l'année après la création de la promotion n'est pas cochée. */
    private function semaines(Promotion $p): array
    {
        $l = [];
        foreach ($p->getAnnee()->getLundis() as $d) {
            $l[$d->format('Y-m-d')] = null;
        }
        foreach ($p->getSemaines() as $s) {
            $l[$s->getLundi()->format('Y-m-d')] = $s;
        }
        ksort($l);
        $communs = [];
        foreach ($this->em->getRepository(CommentaireSemaine::class)->findBy(['annee' => $p->getAnnee(), 'composante' => $p->getFormation()->getComposanteEn($p->getAnnee())]) as $c) {
            $communs[$c->getLundi()->format('Y-m-d')] = $c->getTexte();
        }
        // les fériés de la semaine sont signalés, sans changer son plafond (1.2.5, 1.3.2)
        foreach ($this->calendrier->feries($p->getAnnee()) as $f) {
            if ($f['oui']) {
                $d = new \DateTimeImmutable($f['d']);
                $k = $d->modify('monday this week')->format('Y-m-d');
                $communs[$k] = trim(($communs[$k] ?? '') . ' ; ' . $d->format('d/m') . ' férié (' . $f['nom'] . ')', ' ;');
            }
        }
        $seances = array_map(static fn (array $x) => array_sum($x), $this->seances($p));

        return array_map(static function (string $lundi, ?SemainePromotion $s) use ($communs, $seances) {
            $d = new \DateTimeImmutable($lundi);

            return ['lundi' => $lundi, 'num' => 'S' . (int) $d->format('W'), 'jour' => $d->format('d/m'), 'cours' => $s?->aCours() ?? false,
                'plafond' => AccesPromotion::nombre($s?->getPlafondPropre()), 'note' => $s?->getNote() ?? '', 'commun' => $communs[$lundi] ?? '', 'seances' => $seances[$lundi] ?? 0];
        }, array_keys($l), $l);
    }

    /** Séances des modules de la promotion, par lundi puis par module. @return array<string, array<string, float>> */
    private function seances(Promotion $p, ?\DateTimeImmutable $lundi = null): array
    {
        $qb = $this->em->createQueryBuilder()->select('c.lundi AS lundi', 'm.nomUsuel AS nom', 'SUM(c.nombre) AS n')->from(\App\Entity\CaseSeance::class, 'c')
            ->join('c.enseignant', 'e')->join('e.module', 'm')->join('m.promotions', 'p')->where('p = :p')->andWhere('c.nombre > 0')
            ->setParameter('p', $p)->groupBy('c.lundi', 'm.id', 'm.nomUsuel')->orderBy('m.nomUsuel');
        if ($lundi) {
            $qb->andWhere('c.lundi = :l')->setParameter('l', $lundi, 'date_immutable');
        }
        $r = [];
        foreach ($qb->getQuery()->getResult() as $x) {
            $r[$x['lundi']->format('Y-m-d')][$x['nom']] = (float) $x['n'] + ($r[$x['lundi']->format('Y-m-d')][$x['nom']] ?? 0);
        }

        return $r;
    }

    /**
     * Une semaine : cours ou non (1.2.4), plafond propre (1.2.5), note.
     *
     * @param array<string, string> $c lundi, champ, avant, valeur, confirme
     */
    public function semaine(Personne $moi, Promotion $p, array $c): array
    {
        $this->acces->exiger($moi, $p);
        $lundi = $c['lundi'] ?? '';
        $champ = $c['champ'] ?? '';
        $s = $p->getSemaines()->findFirst(static fn ($i, SemainePromotion $x) => $x->getLundi()->format('Y-m-d') === $lundi);
        $deLAnnee = array_filter($p->getAnnee()->getLundis(), static fn (\DateTimeImmutable $d) => $d->format('Y-m-d') === $lundi);
        if (!$s && !$deLAnnee) {
            throw new Refus('Cette semaine n\'est pas dans l\'année.', 422);
        }
        $actuel = match ($champ) {
            'cours' => $s?->aCours() ? '1' : '0',
            'plafond' => AccesPromotion::nombre($s?->getPlafondPropre()),
            'note' => $s?->getNote() ?? '',
            default => throw new Refus('Champ inconnu.', 400),
        };
        $v = $c['valeur'] ?? '';
        $v = match ($champ) {
            'cours' => '1' === $v ? '1' : '0',
            'plafond' => AccesPromotion::nombre(AccesPromotion::heures($v, $champ)),
            'note' => AccesPromotion::texte($v, 255, 'Le commentaire', $champ, false),
        };
        if ($v === $actuel) {
            return ['message' => ''];
        }
        $num = 'S' . (int) (new \DateTimeImmutable($lundi))->format('W');
        $this->acces->sansEcraser(AccesPromotion::cle($p), "$champ $lundi", $c['avant'] ?? '', $actuel, 'cours' === $champ ? ('1' === $actuel ? 'cours' : 'pas de cours') : null);
        $touches = 'cours' === $champ && '0' === $v ? ($this->seances($p, new \DateTimeImmutable($lundi))[$lundi] ?? []) : [];
        if ($touches) { // la semaine se griserait dans leur grille, sans qu'on puisse y replacer les séances d'un module figé
            $this->acces->exigerModules(array_filter($this->changement->modules($p), static fn (Module $m) => isset($touches[$m->getNomUsuel()])));
        }
        if ($touches && '1' !== ($c['confirme'] ?? '')) {
            throw new Refus('À confirmer.', 422, ['confirmer' => ['num' => $num, 'modules' => array_map(static fn (string $nom, float $n) => ['nom' => $nom, 'n' => $n], array_keys($touches), $touches)]]);
        }
        if (!$s) {
            $p->ajouterSemaine($s = new SemainePromotion($p, new \DateTimeImmutable($lundi), false));
            $this->em->persist($s);
        }
        match ($champ) {
            'cours' => $s->setCours('1' === $v),
            'plafond' => $s->setPlafond(AccesPromotion::heures($v, $champ)),
            'note' => $s->setNote('' === $v ? null : $v),
        };
        $this->acces->noterPromo($moi, $p, "$champ $lundi", $actuel, $v);
        $this->em->flush();

        return $touches ? ['message' => "$num retirée du calendrier : ses séances sont à replacer dans les modules concernés.", 'annuler' => $this->annulation->garder($moi, 'semaine', ['promotion' => $p->getId(), 'lundi' => $lundi])] : ['message' => ''];
    }

    /** @param array<string, mixed> $x */
    public function annulerSemaine(Personne $moi, array $x): string
    {
        $this->semaine($moi, $this->acces->promotion((string) $x['promotion']), ['lundi' => $x['lundi'], 'champ' => 'cours', 'avant' => '0', 'valeur' => '1']);

        return 'Annulé : la semaine est remise, avec ses séances.';
    }
}
