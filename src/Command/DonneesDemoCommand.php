<?php

namespace App\Command;

use App\Entity\Affectation;
use App\Entity\Annee;
use App\Entity\CaseSeance;
use App\Entity\ChoixMaquette;
use App\Entity\Coefficient;
use App\Entity\Composante;
use App\Entity\Decoupage;
use App\Entity\Departement;
use App\Entity\ElementEtape;
use App\Entity\ElementMaquette;
use App\Entity\EnseignantModule;
use App\Entity\Etape;
use App\Entity\Formation;
use App\Entity\Groupe;
use App\Entity\Intervention;
use App\Entity\Maquette;
use App\Entity\Modification;
use App\Entity\Module;
use App\Entity\ModuleElement;
use App\Entity\Partage;
use App\Entity\NombreSalles;
use App\Entity\Personne;
use App\Entity\PersonneAnnee;
use App\Entity\Pole;
use App\Entity\Promotion;
use App\Entity\SemaineModule;
use App\Entity\SemainePromotion;
use App\Entity\Statut;
use App\Entity\StatutAnnee;
use App\Entity\TypeEnseignement;
use App\Entity\TypeSalle;
use App\Entity\TypeSeance;
use App\Entity\Ue;
use App\Entity\VolumeMaximal;
use App\Enum\DomaineDroit;
use App\Enum\EtatAnnee;
use App\Enum\EtatPromotion;
use App\Enum\GenreRattachement;
use App\Enum\Modalite;
use App\Enum\ModeSuivi;
use App\Enum\NatureElement;
use App\Enum\NatureSeance;
use App\Enum\TypeFormation;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Données de démonstration de l'itération 1 : organisation, promotions et leurs découpages, personnes fictives,
 * modules du semestre impair 2026-2027 avec leurs séances. Noms fictifs, aucune donnée réelle.
 */
#[AsCommand(name: 'app:donnees-demo', description: 'Vide la base et charge les données de démonstration (noms fictifs)')]
class DonneesDemoCommand extends Command
{
    /** identifiant, prénom, nom : personnes fictives */
    private const PERSONNES = [
        ['adurand', 'Alexandra', 'Durand'], ['bmartin', 'Bertrand', 'Martin'], ['cpetit', 'Camille', 'Petit'],
        ['dleroy', 'Damien', 'Leroy'], ['emoreau', 'Élise', 'Moreau'], ['fgarnier', 'Fabien', 'Garnier'],
        ['groux', 'Gaëlle', 'Roux'], ['hfournier', 'Hugo', 'Fournier'], ['ilambert', 'Inès', 'Lambert'],
        ['jnoel', 'Jeanne', 'Noël'],
    ];

    public function __construct(
        private readonly EntityManagerInterface $em,
        #[Autowire('%env(bool:APP_DEMO)%')]
        private readonly bool $demo,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('oui', null, InputOption::VALUE_NONE, 'Ne pas demander de confirmation avant de vider la base');
        $this->addOption('effacer-les-vraies-donnees', null, InputOption::VALUE_NONE, 'Vider la base même si elle contient autre chose que la démonstration');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        if (!$this->demo) {
            $io->error('APP_DEMO n\'est pas activé : les données de démonstration ne se chargent pas ici.');

            return Command::FAILURE;
        }
        if (!$input->getOption('effacer-les-vraies-donnees') && $trouve = $this->vraiesDonnees()) {
            $io->error("Rien n'a été effacé : la base ne contient pas que la démonstration ($trouve). Si ces données peuvent vraiment disparaître, relancez avec --effacer-les-vraies-donnees.");

            return Command::FAILURE;
        }
        if (!$input->getOption('oui') && !$io->confirm('Toutes les données de la base seront remplacées. Continuer ?', false)) {
            return Command::SUCCESS;
        }

        $this->vider();
        $this->em->clear(); // rien de l'ancienne base ne reste en mémoire
        $this->charger();
        $io->success('Données de démonstration chargées. Connexion : choisir une personne sur /connexion.');

        return Command::SUCCESS;
    }

    /** Ce qui n'est pas de la démonstration : personnes ajoutées, modifications enregistrées dans l'outil. */
    private function vraiesDonnees(): string
    {
        $autres = array_filter($this->em->getRepository(Personne::class)->findAll(), static fn (Personne $p) => !\in_array($p->getLoginCas(), array_column(self::PERSONNES, 0), true));
        // essayer l'écran d'un module (séances, entête) ne compte pas : c'est à cela que sert la démonstration
        $modifs = (int) $this->em->createQuery('SELECT COUNT(m.id) FROM ' . Modification::class . " m WHERE m.champ NOT LIKE 'séances%' AND m.champ NOT LIKE 'entête%'")->getSingleScalarResult();

        return implode(', ', array_filter([
            $autres ? \count($autres) . ' personne(s) ajoutée(s)' : '',
            $modifs ? $modifs . ' modification(s) enregistrée(s)' : '',
        ]));
    }

    private function vider(): void
    {
        $cx = $this->em->getConnection();
        $plateforme = $cx->getDatabasePlatform();
        $tables = $cx->createSchemaManager()->listTableNames();
        $sqlite = str_contains($plateforme::class, 'SQLite');
        $cx->executeStatement($sqlite ? 'PRAGMA foreign_keys = OFF' : 'SET FOREIGN_KEY_CHECKS = 0');
        foreach ($tables as $t) {
            if ('doctrine_migration_versions' !== $t) {
                $cx->executeStatement($sqlite ? "DELETE FROM \"$t\"" : "TRUNCATE TABLE `$t`");
            }
        }
        $cx->executeStatement($sqlite ? 'PRAGMA foreign_keys = ON' : 'SET FOREIGN_KEY_CHECKS = 1');
    }

    private function charger(): void
    {
        $em = $this->em;

        // ---------- organisation ----------
        $iut = (new Composante('IUT de Bayonne Pays Basque'))->setFiltreMesModulesParDefaut(true);
        $info = new Departement($iut, 'Département Informatique');
        $gea = new Departement($iut, 'Département GEA');
        $but = (new Formation($iut, 'BUT Informatique', $info))->setType(TypeFormation::But)->setCodeDiplome('MXBINF')->setCodeHyperplanning('BUTINFO');
        $lp = (new Formation($iut, 'LP Développement web', $info))->setType(TypeFormation::LicencePro)->setCodeDiplome('MXLWEB');
        $em->persist($gea);
        $em->persist((new Formation($iut, 'BUT GEA', $gea))->setType(TypeFormation::But)->setCodeDiplome('MXBGEA')->setCodeHyperplanning('BUTGEA'));
        $em->persist(new Departement($iut, 'Département GIM')); // sans formation : peut être archivé
        $poles = [];
        foreach (['Développement', 'Réseaux et systèmes', 'Données', 'Humanités et gestion'] as $nom) {
            $poles[$nom] = new Pole($but, $nom);
        }
        $poleLp = new Pole($lp, 'Développement');
        $annee = new Annee('2026-2027', true, new \DateTimeImmutable('2026-08-31'));
        array_map($em->persist(...), [$iut, $info, $but, $lp, ...array_values($poles), $poleLp, $annee,
            new Annee('2025-2026', false, new \DateTimeImmutable('2025-09-01'), 52, EtatAnnee::Close),
            $suivante = new Annee('2027-2028', false, new \DateTimeImmutable('2027-08-30'), 52, EtatAnnee::EnPreparation)]);

        $salles = [];
        foreach ([['Amphi', 'Amphi', 'AMPHI'], ['TD', 'TD', 'TD'], ['TP', 'TP', 'TP'], ['TP double', 'TP dbl', 'TP2'], ['Pas de salle', '—', null]] as $i => [$nom, $court, $hp]) {
            $em->persist($salles[$nom] = new TypeSalle($nom, $court, $hp, $i));
        }

        // ---------- personnes fictives ----------
        $pers = [];
        foreach (self::PERSONNES as [$login, $prenom, $nom]) {
            $em->persist($pers[$login] = (new Personne($login, $prenom, $nom))->setCourriel("$login@exemple.fr"));
        }
        $pers['ilambert']->setAdministrateur(true);

        // ---------- droits donnés (0.3.1, 0.3.2) ----------
        // Damien Leroy, responsable du département (contact, 0.3.8) : modification de toute la planification du département ;
        // Fabien Garnier, responsable du pôle Données : modification du pôle ; Élise Moreau, de la direction : lecture de toute la composante ;
        // les autres enseignants du département consultent tout le département ; Jeanne Noël n'a encore rien (0.1.2).
        $info->setResponsable($pers['dleroy']);
        $planif = DomaineDroit::Planification;
        $debut = new \DateTimeImmutable('2026-08-01');
        $em->persist(new Affectation($pers['dleroy'], $annee, $planif, $info, true, $pers['ilambert'], $debut));
        $em->persist(new Affectation($pers['fgarnier'], $annee, $planif, $poles['Données'], true, $pers['dleroy'], $debut));
        $em->persist(new Affectation($pers['emoreau'], $annee, $planif, $iut, false, $pers['ilambert'], $debut));
        foreach (['adurand', 'bmartin', 'cpetit', 'groux', 'hfournier'] as $login) {
            $em->persist(new Affectation($pers[$login], $annee, $planif, $info, false, $pers['dleroy'], $debut));
        }

        // ---------- promotions : calendrier de septembre à janvier ----------
        $lundis = [];
        for ($d = new \DateTimeImmutable('2026-08-31'); $d <= new \DateTimeImmutable('2027-01-25'); $d = $d->modify('+7 days')) {
            $lundis[] = $d;
        }
        $vacances = ['44' => 'Vacances de la Toussaint', '52' => 'Vacances de Noël', '53' => 'Vacances de Noël', '01' => 'Vacances de Noël'];
        $notes = ['46' => '11/11 férié', '02' => 'Semaine de rattrapages'];
        $promos = [];
        $definir = function (string $court, string $libelle, Formation $f, string $hp, int $effectif, array $decoupages, array $sansCours = []) use (&$promos, $annee, $lundis, $vacances, $notes, $em) {
            $p = (new Promotion($annee, $f, $court, $libelle))->setCodeHyperplanning($hp)->setEffectif($effectif)
                ->setParcours(preg_match('/^S\d ([A-D]) /', $court, $m) ? $m[1] : null);
            foreach ($lundis as $l) {
                $w = $l->format('W');
                $cours = !isset($vacances[$w]) && !\in_array((int) $w, $sansCours, true);
                $p->ajouterSemaine(new SemainePromotion($p, $l, $cours, $vacances[$w] ?? (\in_array((int) $w, $sansCours, true) ? 'Période en entreprise' : ($notes[$w] ?? null))));
            }
            foreach ($decoupages as $rang => [$nom, $nature, $groupes]) {
                $d = new Decoupage($p, $nom, $nature, $rang);
                foreach ($groupes as $i => [$lib, $eff, $ids]) {
                    $d->ajouterGroupe((new Groupe($d, $lib, $i))->setEffectif($eff)->setIdentifiantsHyperplanning($ids));
                }
                $p->ajouterDecoupage($d);
            }
            $em->persist($p);

            return $promos[$court] = $p;
        };
        // découpages : CM (promo entière), TD, TP standard, TP dangereux (demi-groupes de TP), contrôle, option
        $decoupagesBut = static function (string $pre, int $nTd, int $eff, bool $option = false): array {
            $td = array_map(static fn ($i) => ["TD$i", intdiv($eff, $nTd), ["$pre-TD$i"]], range(1, $nTd));
            $tp = array_map(static fn ($i) => ["TP$i", intdiv($eff, $nTd), ["$pre-TP$i"]], range(1, $nTd));
            $tpd = [];
            foreach (range(1, $nTd) as $i) {
                foreach (['a', 'b'] as $x) {
                    $tpd[] = ["TP$i$x", intdiv($eff, 2 * $nTd), ["$pre-TP$i$x"]];
                }
            }
            $l = [
                ['CM', NatureSeance::CM, [['Promo', $eff, [$pre]]]],
                ['TD', NatureSeance::TD, $td],
                ['TP standard', NatureSeance::TP, $tp],
                ['TP dangereux', NatureSeance::TP, $tpd],
                ['Contrôle', NatureSeance::Controle, [['Promo', $eff, array_map(static fn ($i) => "$pre-TD$i", range(1, $nTd))]]],
            ];
            if ($option) {
                $l[] = ['Option cybersécurité', NatureSeance::TD, [['Cyber', 14, ["$pre-CYBER"]]]];
            }

            return $l;
        };
        $definir('S1 FI', 'BUT Info S1 initial', $but, 'S1-FI', 84, $decoupagesBut('S1', 3, 84))->setEtat(EtatPromotion::Fermee);
        $definir('S3 A FI', 'BUT Info S3 parcours A initial', $but, 'S3A-FI', 52, $decoupagesBut('S3A', 2, 52, true));
        $definir('S3 D FI', 'BUT Info S3 parcours D initial', $but, 'S3D-FI', 24, $decoupagesBut('S3D', 1, 24));
        $definir('S3 A FA', 'BUT Info S3 parcours A alternance', $but, 'S3A-FA', 20, $decoupagesBut('S3A-FA', 1, 20), [41, 42]);
        $definir('S3 D FA', 'BUT Info S3 parcours D alternance', $but, 'S3D-FA', 18, $decoupagesBut('S3D-FA', 1, 18), [41, 42])->setEtat(EtatPromotion::Verrouillee);
        $definir('S5 A FI', 'BUT Info S5 parcours A initial', $but, 'S5A-FI', 40, $decoupagesBut('S5A', 2, 40));
        $definir('LP DW FA', 'LP Développement web alternance', $lp, 'LPDW', 22, $decoupagesBut('LPDW', 1, 22), [45, 46, 47]);

        // ---------- maquettes : étapes, UE, éléments, heures et coefficients ----------
        $mBut = (new Maquette($but, 'BUT Informatique 2022'))->setPremiereAnnee('2022-2023')->setParcours(['A', 'D'])->setCompetences(['Réaliser', 'Optimiser', 'Administrer', 'Gérer', 'Conduire', 'Collaborer']);
        $mBut26 = (new Maquette($but, 'BUT Informatique 2026', 2))->setPremiereAnnee('2026-2027')->setParcours(['A', 'D'])->setCompetences($mBut->getCompetences());
        $mLp = (new Maquette($lp, 'LP Développement web 2024'))->setPremiereAnnee('2024-2025');
        $etape = static function (Maquette $m, string $lib, array $sem, ?string $parcours, Modalite $mod, string $code, int $effectif, array $groupes): Etape {
            $e = (new Etape($m, $lib, $sem))->setCode($code)->setParcours($parcours)->setModalite($mod)->setPrevision($effectif)->setInscrits($effectif)
                ->setVoies(match ($mod) { Modalite::Initial => ['etudiant', 'fc'], Modalite::Alternance => ['apprenti', 'pro'], default => ['etudiant', 'apprenti', 'pro', 'fc'] })
                ->setGroupes(['CM' => 1, 'TD' => $groupes[0], 'TP' => $groupes[1]])->setRang(\count($m->getEtapes()));
            foreach ($sem as $s) {
                foreach (['Réaliser', 'Conduire'] as $i => $c) {
                    $e->ajouterUe((new Ue($e, $s, "$s." . ($i + 1) . " $c"))->setCode('MXU' . $s . $i . $code)->setEcts(15)->setCompetence($c)->setRang($i));
                }
            }
            $m->ajouterEtape($e);

            return $e;
        };
        [$ini, $alt] = [Modalite::Initial, Modalite::Alternance];
        $etapes = [
            'S1' => $etape($mBut, 'BUT 1', [1, 2], null, $ini, 'MXV1', 84, [3, 6]),
            'S3 A FI' => $etape($mBut, 'BUT 2 parcours A initial', [3, 4], 'A', $ini, 'MXV2A', 52, [2, 4]),
            'S3 D FI' => $etape($mBut, 'BUT 2 parcours D initial', [3, 4], 'D', $ini, 'MXV2D', 24, [1, 2]),
            'S3 A FA' => $etape($mBut, 'BUT 2 parcours A alternance', [3, 4], 'A', $alt, 'MXV2A', 20, [1, 2]),
            'S3 D FA' => $etape($mBut, 'BUT 2 parcours D alternance', [3, 4], 'D', $alt, 'MXV2D', 18, [1, 2]),
            'S5 A FI' => $etape($mBut, 'BUT 3 parcours A initial', [5, 6], 'A', $ini, 'MXV3A', 40, [2, 4]),
            'LP' => $etape($mLp, 'LP Développement web', [5, 6], null, $alt, 'MXVLP', 22, [1, 2]),
        ];
        $etape($mBut26, 'BUT 1', [1, 2], null, $ini, 'MXW1', 84, [3, 6]);
        foreach ($promos as $court => $p) {
            $e = $etapes[$court] ?? $etapes[str_starts_with($court, 'LP') ? 'LP' : 'S1'];
            $p->setEtape($e)->setSemestre($e->getSemestres()[0])->setModalite($e->getModalite());
        }
        foreach ([1, 2, 3, 4, 5, 6] as $n) {
            $em->persist(new ChoixMaquette($but, $annee, $n, $mBut));
        }
        foreach ([5, 6] as $n) {
            $em->persist(new ChoixMaquette($lp, $annee, $n, $mLp));
        }

        $elements = [];
        $s3 = ['S3 A FI', 'S3 D FI', 'S3 A FA', 'S3 D FA'];
        // code, nom, nature, étapes, semestre, heures, code Apogée (ou codes : initial, alternance, commun)
        foreach ([
            [$mBut, 'R1.01', 'Initiation au développement', NatureElement::Ressource, ['S1'], 1, ['CM' => 12, 'TD' => 30, 'TP' => 42], ['R101']],
            [$mBut, 'R1.03', "Introduction à l'architecture des ordinateurs", NatureElement::Ressource, ['S1'], 1, ['CM' => 6, 'TD' => 12, 'TP' => 12], ['R103']],
            [$mBut, 'R1.08', 'Introduction à la gestion des organisations', NatureElement::Ressource, ['S1'], 1, ['CM' => 9, 'TD' => 18], ['R108']],
            [$mBut, 'R3.01', 'Développement web', NatureElement::Ressource, $s3, 3, ['CM' => 9, 'TD' => 18, 'TP' => 24], ['R301-FI', 'R301-FA', 'R301']],
            [$mBut, 'R3.04', 'Qualité de développement', NatureElement::Ressource, $s3, 3, ['CM' => 6, 'TP' => 20], ['R304']],
            [$mBut, 'R3.07', 'SQL dans un langage de programmation', NatureElement::Ressource, $s3, 3, ['TD' => 12, 'TP' => 12], ['R307']],
            [$mBut, 'R3.10', "Management des systèmes d'information", NatureElement::Ressource, $s3, 3, ['CM' => 6, 'TD' => 15], ['R310']],
            [$mBut, 'R3.12', 'Cybersécurité', NatureElement::Ressource, ['S3 A FI', 'S3 A FA'], 3, ['TD' => 16], ['R312']],
            [$mBut, 'SAÉ3.01', "Développement d'une application", NatureElement::Sae, $s3, 3, ['TD' => 20], ['SAE301']],
            [$mBut, 'R5.A.13', 'Économie durable et numérique', NatureElement::Ressource, ['S5 A FI'], 5, ['CM' => 6, 'TD' => 12], ['R5A13']],
            [$mLp, 'UE2', 'Programmation web', NatureElement::Ressource, ['LP'], 5, ['TD' => 20, 'TP' => 22], ['LPDW-UE2', null, 'LPDW-UE2-ALT']],
        ] as [$maq, $code, $lib, $nat, $dans, $semestre, $h, $codes]) {
            $el = (new ElementMaquette($maq, $code, $lib, $nat))->setTeds('R5.A.13' === $code)->setRang(\count($maq->getElements()));
            foreach ($dans as $k) {
                $e = $etapes[$k];
                $x = (new ElementEtape($el, $e, $semestre))->setHeures($h)->setSectionCnu('27')->setRang($el->getRang())
                    ->setCodeApogee($maq === $mBut && $e->getModalite() === $alt ? ($codes[1] ?? $codes[0]) : $codes[0]);
                $el->ajouterEtape($x);
                $e->ajouterElement($x);
            }
            // le CM est commun aux deux parcours de l'initial, porté par le parcours A
            if (isset($h['CM']) && \in_array('S3 D FI', $dans, true)) {
                $el->ajouterPartage($partage = (new Partage($el, $etapes['S3 A FI']))->setTypesCommuns(['CM'])->setCodeCommun($codes[2] ?? null));
                foreach (['S3 A FI', 'S3 D FI'] as $k) {
                    $el->dans($etapes[$k])->setPartage($partage);
                }
            } elseif (isset($codes[2])) { // un code commun seul, sans heures communes
                $el->ajouterPartage($partage = (new Partage($el, $etapes[$dans[0]]))->setCodeCommun($codes[2]));
                $el->dans($etapes[$dans[0]])->setPartage($partage);
            }
            $maq->ajouterElement($el);
            $elements[$code] = $el;
        }
        foreach ($etapes as $k => $e) {
            foreach ($e->getSemestres() as $semestre) {
                $el = (new ElementMaquette($e->getMaquette(), null, 'Encadrement pédagogique (projet)', NatureElement::Projet))->setHorsUe(true)->setModeSuivi(ModeSuivi::Forfait)->setRang(99);
                $el->ajouterEtape($x = (new ElementEtape($el, $e, $semestre))->setHeures(['suivi' => 40]));
                $e->ajouterElement($x);
                $e->getMaquette()->ajouterElement($el);
                // coefficients : chaque UE fait 100
                $l = $e->getElements()->filter(static fn (ElementEtape $x) => !$x->getElement()->isHorsUe() && $x->getSemestre() === $semestre)->getValues();
                foreach ($e->getUes() as $ue) {
                    foreach ($ue->getSemestre() === $semestre ? $l : [] as $i => $x) {
                        $c = new Coefficient($ue, $x, (string) (intdiv(100, \count($l)) + (0 === $i ? 100 % \count($l) : 0)));
                        $ue->ajouterCoefficient($c);
                        $x->ajouterCoefficient($c);
                    }
                }
            }
        }
        array_map($em->persist(...), [$mBut, $mBut26, $mLp]);

        // ---------- référentiels, statuts et enseignants de l'année ----------
        $statuts = [];
        foreach ([['Enseignant du second degré', true, 384, 768], ['Enseignant-chercheur', true, 192, 384], ['Contractuel', true, 384, null], ['Vacataire', false, 0, 187]] as $i => [$nom, $permanent, $obligation, $plafond]) {
            $em->persist($statuts[$i] = (new Statut($nom))->setPermanent($permanent)->setRang($i));
            foreach ([$annee, $suivante] as $a) {
                $em->persist((new StatutAnnee($statuts[$i], $a, (string) $obligation))->setPlafond($plafond));
            }
        }
        $te = [];
        foreach ([[NatureSeance::CM, [1.5]], [NatureSeance::TD, [1.5, 2]], [NatureSeance::TP, [3, 1.5]], [NatureSeance::Controle, [1.5, 1]]] as [$n, $durees]) {
            $em->persist($te[$n->value] = (new TypeEnseignement($n))->setDurees($durees));
        }
        $te[NatureSeance::Controle->value]->setRegroupeAvec($te[NatureSeance::CM->value]);
        $em->flush(); // les clés des nœuds demandent des identifiants
        foreach (['Amphi' => 2, 'TD' => 8, 'TP' => 6] as $nom => $n) {
            $em->persist(new NombreSalles($salles[$nom], $annee, 'cmp-' . $iut->getId(), $n));
        }
        $em->persist(new VolumeMaximal($annee, 'cmp-' . $iut->getId(), '33'));
        foreach (['adurand' => 0, 'bmartin' => 1, 'cpetit' => 0, 'dleroy' => 0, 'emoreau' => 2, 'fgarnier' => 1, 'groux' => 3, 'hfournier' => 0] as $login => $i) {
            $em->persist((new PersonneAnnee($pers[$login], $annee))->setStatut($statuts[$i])->setDecharge('dleroy' === $login ? 96 : 0)->setMotifDecharge('dleroy' === $login ? 'responsabilité du département' : null)
                ->setRattachement(GenreRattachement::Gere)->setComposante($iut)->setDepartement('hfournier' === $login ? $gea : $info));
            $em->persist(new Intervention($pers[$login], $but, $annee));
        }
        $em->persist(new Intervention($pers['cpetit'], $lp, $annee));

        // ---------- modules ----------
        $module = function (string $code, string $usuel, string $edt, string $pole, array $promotions, array $types, array $enseignants, Formation $porteuse = null, array $autres = []) use ($annee, $but, $poles, $promos, $elements, $pers, $salles, $em): Module {
            $m = (new Module($annee, $porteuse ?? $but, $usuel, $edt))->setPole($poles[$pole] ?? null);
            $m->ajouterElement(new ModuleElement($m, $elements[$code], $elements[$code]->getCodesApogee()[0]));
            foreach ($autres as $c) {
                $m->ajouterElement(new ModuleElement($m, $elements[$c], $elements[$c]->getCodesApogee()[0]));
            }
            foreach ($promotions as $p) {
                $m->ajouterPromotion($promos[$p]);
            }
            $t = [];
            foreach ($types as $cle => [$nature, $duree, $decoupage, $salle]) {
                $ts = (new TypeSeance($m, $nature, (string) $duree, $salles[$salle], \count($t)));
                foreach ($m->getPromotions() as $p) {
                    $d = $p->getDecoupages()->findFirst(static fn ($i, Decoupage $x) => $x->getNom() === $decoupage);
                    if ($d) {
                        $ts->choisirDecoupage($p, $d);
                    }
                }
                $m->ajouterTypeSeance($t[$cle] = $ts);
            }
            foreach ($enseignants as $rang => [$login, $assures]) {
                $e = new EnseignantModule($m, $login ? $pers[$login] : null, $rang);
                foreach ($assures as $cle) {
                    $e->assurer($t[$cle]);
                }
                $m->ajouterEnseignant($e);
            }
            $em->persist($m);

            return $m;
        };

        $r301 = $module('R3.01', 'Dév web', 'R3.01 Dev Web', 'Développement', ['S3 A FI', 'S3 D FI'], [
            'cm' => [NatureSeance::CM, 1.5, 'CM', 'Amphi'],
            'td' => [NatureSeance::TD, 1.5, 'TD', 'TD'],
            'tp3d' => [NatureSeance::TP, 3, 'TP dangereux', 'TP'],
            'tp3s' => [NatureSeance::TP, 3, 'TP standard', 'TP'],
            'tp15' => [NatureSeance::TP, 1.5, 'TP standard', 'TP'],
        ], [['adurand', ['cm', 'td']], ['bmartin', ['td', 'tp3d']], ['cpetit', ['tp3d', 'tp3s', 'tp15']], [null, ['tp15']]], null, ['UE2']);
        $r301fa = $module('R3.01', 'Dév web alternants', 'R3.01 Dev Web FA', 'Développement', ['S3 A FA'], [
            'td' => [NatureSeance::TD, 1.5, 'TD', 'TD'], 'tp' => [NatureSeance::TP, 3, 'TP standard', 'TP'],
        ], [['emoreau', ['td', 'tp']]]);
        // les alternants ont leur propre code Apogée : leurs heures ne s'additionnent pas à celles des initiaux (3.6.1)
        $r301fa->getElements()->first()->setCodeApogee('R301-FA');
        // même élément, même code Apogée : ses heures s'additionnent à celles de « Dév web »
        $atelier = $module('R3.01', 'Atelier web', 'R3.01 Atelier', 'Développement', ['S3 A FI', 'S3 D FI'], [
            'tp' => [NatureSeance::TP, 1.5, 'TP standard', 'TP'],
        ], [['cpetit', ['tp']]]);
        $module('R3.04', 'Qualité de dév.', 'R3.04 Qualite', 'Développement', ['S3 A FI'], [
            'cm' => [NatureSeance::CM, 1.5, 'CM', 'Amphi'], 'tp' => [NatureSeance::TP, 3, 'TP dangereux', 'TP'],
        ], [['bmartin', ['cm', 'tp']], ['emoreau', ['tp']]]);
        $module('R3.07', 'SQL', 'R3.07 SQL', 'Données', ['S3 A FI', 'S3 A FA'], [
            'td' => [NatureSeance::TD, 1.5, 'TD', 'TD'], 'tp' => [NatureSeance::TP, 1.5, 'TP standard', 'TP'],
        ], [['fgarnier', ['td', 'tp']]]);
        $r310 = $module('R3.10', 'Management des SI', 'R3.10 Management SI', 'Humanités et gestion', ['S3 A FI', 'S3 D FI'], [
            'cm' => [NatureSeance::CM, 1.5, 'CM', 'Amphi'], 'td' => [NatureSeance::TD, 1.5, 'TD', 'TD'],
        ], [['hfournier', ['cm', 'td']], ['groux', ['td']]]);
        $module('R3.12', 'Cybersécurité (option)', 'R3.12 Cyber', 'Réseaux et systèmes', ['S3 A FI'], [
            'td' => [NatureSeance::TD, 2, 'Option cybersécurité', 'TD'],
        ], [['dleroy', ['td']]]);
        $module('SAÉ3.01', "Développement d'une appli", 'SAE3.01 Appli', 'Développement', ['S3 A FI', 'S3 D FI'], [
            'td' => [NatureSeance::TD, 2, 'TD', 'TD'],
        ], [['bmartin', ['td']], ['cpetit', ['td']]]);
        $module('R1.01', 'Initiation au dév.', 'R1.01 Init dev', 'Développement', ['S1 FI'], [
            'cm' => [NatureSeance::CM, 1.5, 'CM', 'Amphi'], 'td' => [NatureSeance::TD, 1.5, 'TD', 'TD'], 'tp' => [NatureSeance::TP, 3, 'TP standard', 'TP'],
        ], [['adurand', ['cm', 'td', 'tp']], ['cpetit', ['tp']], ['groux', ['td', 'tp']]]);
        $module('R1.08', 'Gestion des organisations', 'R1.08 Gestion orga', 'Humanités et gestion', ['S1 FI'], [
            'cm' => [NatureSeance::CM, 1.5, 'CM', 'Amphi'], 'td' => [NatureSeance::TD, 1.5, 'TD', 'TD'],
        ], [['hfournier', ['cm', 'td']]]);
        $module('R5.A.13', 'Économie durable', 'R5.A.13 Eco durable', 'Humanités et gestion', ['S5 A FI'], [
            'cm' => [NatureSeance::CM, 1.5, 'CM', 'Amphi'], 'td' => [NatureSeance::TD, 1.5, 'TD', 'TD'],
        ], [['hfournier', ['cm', 'td']]]);
        $module('UE2', 'Programmation web (LP)', 'LP DW Prog web', 'Développement', ['LP DW FA'], [
            'td' => [NatureSeance::TD, 2, 'TD', 'TD'], 'tp' => [NatureSeance::TP, 3, 'TP standard', 'TP'],
        ], [['cpetit', ['td', 'tp']]], $lp);

        // ---------- séances du module R3.01 (comme le wireframe) ----------
        $sem = array_values(array_filter($promos['S3 A FI']->getSemaines()->toArray(), static fn (SemainePromotion $s) => $s->aCours()));
        [$durand, $martin, $petit, $sans] = $r301->getEnseignants()->toArray();
        [$cm, $td, $tp3d, $tp3s, $tp15] = $r301->getTypesSeance()->toArray();
        $case = function (EnseignantModule $e, TypeSeance $t, int $i, float $n) use ($sem, $em) {
            $em->persist((new CaseSeance($e, $t, $sem[$i]->getLundi()))->setNombre($n));
        };
        foreach (range(0, 5) as $i) { $case($durand, $cm, $i, 1); }
        foreach (range(1, 11) as $i) { $case($durand, $td, $i, 2); $case($martin, $td, $i, 1); }
        foreach (range(2, 9) as $i) { $case($martin, $tp3d, $i, 3); $case($petit, $tp3d, $i, 3); }
        foreach (range(10, 11) as $i) { $case($petit, $tp15, $i, 3); }
        // autres modules : la charge de la promotion et la maquette de R3.01 en tiennent compte
        [$fa] = $r301fa->getEnseignants()->toArray();
        [$faTd, $faTp] = $r301fa->getTypesSeance()->toArray();
        foreach ([0, 1, 2, 3, 6, 7] as $i) { $case($fa, $faTd, $i, 1); }
        foreach ([2, 3] as $i) { $case($fa, $faTp, $i, 1); }
        [$at] = $atelier->getEnseignants()->toArray();
        [$atTp] = $atelier->getTypesSeance()->toArray();
        foreach ([8, 9] as $i) { $case($at, $atTp, $i, 3); }
        [$hf, $gr] = $r310->getEnseignants()->toArray();
        [$c310, $t310] = $r310->getTypesSeance()->toArray();
        foreach (range(0, 3) as $i) { $case($hf, $c310, $i, 1); }
        foreach (range(1, 9) as $i) { $case($hf, $t310, $i, 2); $case($gr, $t310, $i, 1); }
        $em->persist((new SemaineModule($r301, $sem[0]->getLundi()))->setRemarquePlanification('Rentrée : CM en premier'));
        $em->persist((new SemaineModule($r301, $sem[2]->getLundi()))->setRemarquePedagogique('Début du projet')->setCmAvantTd(true));

        $em->flush();
    }
}
