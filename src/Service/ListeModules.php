<?php

namespace App\Service;

use App\Entity\Annee;
use App\Entity\Formation;
use App\Entity\Module;
use App\Entity\Personne;
use App\Entity\Pole;
use App\Entity\Promotion;
use App\Enum\EtatPromotion;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Données de la liste des modules (UC-34 ; 3.1.1, 3.1.3) : une ligne par module de l'année,
 * avec ce qu'il faut pour filtrer, trier et regrouper dans le navigateur.
 * Les droits (modules visibles, lecture seule et sa raison) sont calculés ici, côté serveur (NF1), par le service Droits.
 */
class ListeModules
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly UrlGeneratorInterface $urls,
        private readonly HeuresMaquette $heures,
        private readonly Droits $droits,
    ) {
    }

    /** @return list<array<string, mixed>> */
    public function lignes(Annee $annee, Personne $moi): array
    {
        /** @var list<Module> $modules */
        $modules = $this->em->getRepository(Module::class)->createQueryBuilder('m')
            ->leftJoin('m.promotions', 'p')->addSelect('p')
            ->leftJoin('m.enseignants', 'e')->addSelect('e')
            ->leftJoin('e.personne', 'pe')->addSelect('pe')
            ->leftJoin('m.elements', 'me')->addSelect('me')
            ->leftJoin('me.element', 'el')->addSelect('el')
            ->leftJoin('m.pole', 'po')->addSelect('po')
            ->leftJoin('m.formationPorteuse', 'f')->addSelect('f')
            ->where('m.annee = :annee')->setParameter('annee', $annee)
            ->getQuery()->getResult();

        $lignes = [];
        foreach ($modules as $m) {
            // seulement ce que la personne peut voir : ses droits et ses modules (0.2.2, NF1)
            if (!$this->droits->peutLire($moi, $m)) {
                continue;
            }
            $el = $m->getElementPrincipal();
            $parcours = array_values(array_unique(array_map(static fn (Promotion $p) => $p->getParcours() ?? 'commun', $m->getPromotions()->getValues())));
            $lignes[] = [
                'id' => $m->getId(),
                'url' => $this->urls->generate('module', ['id' => $m->getId()]),
                'code' => $m->getElements()->first() ? $m->getElements()->first()->getCodeApogee() : '',
                'nom' => $m->getNomUsuel(),
                'officiel' => $m->getNomOfficiel(),
                'promos' => array_map(static fn (Promotion $p) => ['nom' => $p->getNomCourt(), 'etat' => $p->getEtat()->value], $m->getPromotions()->getValues()),
                'parcours' => \count($parcours) > 1 ? ['commun', ...$parcours] : $parcours,
                'nature' => $el?->getNature()->value ?? '',
                'pole' => $m->getPole()?->getNom() ?? '',
                'formation' => $m->getFormationPorteuse()->getId(),
                'departement' => $m->getFormationPorteuse()->getDepartementEn($annee)?->getId(),
                'ens' => array_map(static fn ($e) => $e->getNomCourt(), $m->getEnseignants()->getValues()),
                'mes' => $m->estEnseignant($moi),
                // par élément et code Apogée, tous les modules de ce code confondus, comme l'écran du module (3.1.1, 3.6.1)
                'heures' => $this->heures->bilan($m),
                'lecture' => $this->lectureSeule($m, $moi),
            ];
        }

        return $lignes;
    }

    /**
     * Raison de la lecture seule, ou '' si la personne peut modifier la planification du module.
     * Verrouillée (1.2.9) : pour tout le monde ; fermée (1.2.8) : pour les enseignants seulement,
     * qui a la modification en planification sur le module ou au-dessus garde la main (0.1.1).
     */
    public function lectureSeule(Module $m, Personne $moi): string
    {
        if ($m->getAnnee()->isClose()) {
            return 'année ' . $m->getAnnee()->getCode() . ' close'; // pour tout le monde (11.1.4)
        }
        foreach ($m->getPromotions() as $p) {
            if (EtatPromotion::Verrouillee === $p->getEtat()) {
                return 'planification de ' . $p->getNomCourt() . ' verrouillée';
            }
        }
        if ($this->droits->modificationDonnee($moi, $m)) {
            return '';
        }
        foreach ($m->getPromotions() as $p) {
            if (EtatPromotion::Fermee === $p->getEtat()) {
                return 'promotion ' . $p->getNomCourt() . ' fermée';
            }
        }

        return $m->estEnseignant($moi) ? '' : "vous n'enseignez pas dans ce module";
    }

    /**
     * Raison pour laquelle l'entête ne se modifie pas, ou '' : l'enseignant choisi dans le module n'en modifie que la grille ;
     * l'entête demande un droit donné sur le module ou au-dessus (1.2.8, décidé le 24/12/2026).
     */
    public function lectureEntete(Module $m, Personne $moi): string
    {
        return $this->lectureSeule($m, $moi) ?: ($this->droits->modificationDonnee($moi, $m) ? '' : 'elle demande un droit de modification sur le module ou au-dessus ; vous modifiez la grille');
    }

    /**
     * Valeurs possibles de chaque filtre, pour l'année : sert à construire les listes
     * et à écarter une valeur enregistrée devenue invalide.
     *
     * @return array<string, list<array{valeur: string, libelle: string}>>
     */
    public function options(Annee $annee): array
    {
        $promos = $this->em->getRepository(Promotion::class)->findBy(['annee' => $annee], ['nomCourt' => 'ASC']);
        $perimetre = [];
        $vus = [];
        foreach ($this->em->getRepository(Formation::class)->findBy([], ['nom' => 'ASC']) as $f) {
            $d = $f->getDepartementEn($annee);
            if ($d && !isset($vus[$d->getId()])) {
                $vus[$d->getId()] = true;
                $perimetre[] = ['valeur' => 'dept:' . $d->getId(), 'libelle' => $d->getNom()];
            }
            $perimetre[] = ['valeur' => 'form:' . $f->getId(), 'libelle' => '— ' . $f->getNom()];
        }
        $poles = array_values(array_unique(array_map(static fn (Pole $p) => $p->getNom(), $this->em->getRepository(Pole::class)->findBy([], ['nom' => 'ASC']))));
        $parcours = array_values(array_unique(array_filter(array_map(static fn (Promotion $p) => $p->getParcours(), $promos))));
        sort($parcours);
        $liste = static fn (array $v) => array_map(static fn ($x) => ['valeur' => $x, 'libelle' => $x], $v);

        return [
            'perimetre' => $perimetre,
            'promo' => $liste(array_map(static fn (Promotion $p) => $p->getNomCourt(), $promos)),
            'parcours' => [...$liste($parcours), ['valeur' => 'commun', 'libelle' => 'commun']],
            'nature' => $liste(['Ressource', 'SAÉ', 'Stage', 'Projet']),
            'pole' => $liste($poles),
            'groupe' => [['valeur' => 'promo', 'libelle' => 'par promotion'], ['valeur' => 'pole', 'libelle' => 'par pôle']],
        ];
    }
}
