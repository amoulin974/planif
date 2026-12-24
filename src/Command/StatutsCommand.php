<?php

namespace App\Command;

use App\Entity\Annee;
use App\Entity\Statut;
use App\Entity\StatutAnnee;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Crée les onze statuts de la v1 (1.5.2), avec leur obligation et leur plafond pour chaque année non close.
 * Peut se relancer : un statut du même nom et une valeur d'année déjà saisie ne changent jamais.
 */
#[AsCommand(name: 'app:statuts', description: 'Crée les statuts d\'enseignant de la v1, sans toucher à ceux qui existent')]
class StatutsCommand extends Command
{
    /** Nom, obligation, plafond sans dérogation (null : aucun), permanent, compté dans le budget, payé sur facture. */
    public const STATUTS = [
        ['MC ou Prof', 192, 320, true, true, false],
        ['PRAG ou PRCE', 384, 640, true, true, false],
        ['Enseignant Contractuel en CDD/CDI', 384, 640, false, true, false],
        ['ATER', 192, 192, true, true, false],
        ['Moniteur', 64, 64, true, true, false],
        ['Doctorant/Postdoc sous contrat UPPA', 0, null, true, true, false],
        ['Vacataire Professionnel', 0, null, false, true, false],
        ['Vacataire Fonctionnaire UPPA', 0, null, false, true, false],
        ['Vacataire Fonctionnaire hors UPPA', 0, null, false, true, false],
        ['Sur facture', 0, null, false, true, true],
        ['Gratuit', 0, null, false, false, false],
    ];

    public function __construct(private readonly EntityManagerInterface $em)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $annees = array_values(array_filter($this->em->getRepository(Annee::class)->findBy([], ['code' => 'ASC']), static fn (Annee $a) => !$a->isClose()));
        $existants = $this->em->getRepository(Statut::class)->findAll();
        $rang = array_reduce($existants, static fn (int $r, Statut $s) => max($r, $s->getRang() + 1), 0);
        $crees = 0;
        $lignes = [];
        foreach (self::STATUTS as [$nom, $obligation, $plafond, $permanent, $budget, $facture]) {
            $s = array_values(array_filter($existants, static fn (Statut $x) => mb_strtolower($x->getNom()) === mb_strtolower($nom)))[0] ?? null;
            $nouveau = !$s;
            if (!$s) {
                $this->em->persist($s = (new Statut($nom))->setPermanent($permanent)->setBudget($budget)->setFacture($facture)->setRang($rang++));
                ++$crees;
            }
            foreach ($annees as $a) {
                if ($nouveau || !$this->em->getRepository(StatutAnnee::class)->findOneBy(['statut' => $s, 'annee' => $a])) {
                    $this->em->persist((new StatutAnnee($s, $a, (string) $obligation))->setPlafond($plafond));
                }
            }
            $lignes[] = [$nom, $obligation, $plafond ?? 'aucun', $permanent ? 'oui' : 'non', $nouveau ? 'créé' : 'existait déjà, inchangé'];
        }
        $this->em->flush();
        $io->table(['Statut', 'Obligation (h)', 'Plafond (h)', 'Permanent', ''], $lignes);
        $io->success("$crees statuts créés" . ($annees ? ', pour ' . implode(' et ', array_map(static fn (Annee $a) => $a->getCode(), $annees)) : '') . '.');

        return Command::SUCCESS;
    }
}
