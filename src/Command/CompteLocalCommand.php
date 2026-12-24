<?php

namespace App\Command;

use App\Entity\Personne;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Compte local (connexion sans le CAS) : crée la personne si elle n'existe pas, puis lui donne un mot de passe.
 * Le mot de passe se tape sans s'afficher ; il n'est jamais écrit dans un fichier ni passé en argument.
 * --administrateur : pour créer la première administratrice ou le premier administrateur d'une installation (0.3.6).
 * --retirer : supprime le mot de passe (plus de connexion locale pour cette personne).
 */
#[AsCommand(name: 'app:compte-local', description: 'Crée ou modifie un compte local (identifiant et mot de passe)')]
class CompteLocalCommand extends Command
{
    private const LONGUEUR_MINIMALE = 12;

    public function __construct(private readonly EntityManagerInterface $em, private readonly UserPasswordHasherInterface $hasher)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('identifiant', InputArgument::REQUIRED, 'Identifiant de connexion (celui du CAS si la personne en a un)')
            ->addOption('administrateur', null, InputOption::VALUE_NONE, 'Donne aussi l\'administration de la planif')
            ->addOption('retirer', null, InputOption::VALUE_NONE, 'Retire le mot de passe : plus de connexion locale');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $id = strtolower(trim((string) $input->getArgument('identifiant')));
        if (!preg_match('/^[a-z0-9._-]{2,50}$/i', $id)) {
            $io->error('Identifiant : de 2 à 50 lettres sans accent, chiffres, points, tirets ou soulignés.');

            return Command::FAILURE;
        }
        $p = $this->em->getRepository(Personne::class)->findOneBy(['loginCas' => $id]);
        if ($input->getOption('retirer')) {
            if (!$p) {
                $io->error("Personne inconnue : $id.");

                return Command::FAILURE;
            }
            $p->setMotDePasse(null);
            $this->em->flush();
            $io->success("Le compte local de {$p->getNomComplet()} est fermé.");

            return Command::SUCCESS;
        }
        if (!$p) {
            $io->note("Nouvelle personne : $id.");
            $prenom = trim((string) $io->ask('Prénom', null, static fn ($v) => trim((string) $v) ?: throw new \RuntimeException('Prénom obligatoire.')));
            $nom = trim((string) $io->ask('Nom', null, static fn ($v) => trim((string) $v) ?: throw new \RuntimeException('Nom obligatoire.')));
            $p = new Personne($id, $prenom, $nom);
            $p->setCourriel(trim((string) $io->ask('Courriel (facultatif)')) ?: null);
            $this->em->persist($p);
        }
        $mdp = (string) $io->askHidden(sprintf('Mot de passe (%d caractères au moins)', self::LONGUEUR_MINIMALE), static function ($v) {
            if (mb_strlen((string) $v) < self::LONGUEUR_MINIMALE) {
                throw new \RuntimeException(sprintf('%d caractères au moins.', self::LONGUEUR_MINIMALE));
            }

            return (string) $v;
        });
        if ($mdp !== (string) $io->askHidden('Mot de passe, encore une fois')) {
            $io->error('Les deux mots de passe diffèrent : rien n\'est changé.');

            return Command::FAILURE;
        }
        $p->setMotDePasse($this->hasher->hashPassword($p, $mdp));
        if ($input->getOption('administrateur')) {
            $p->setAdministrateur(true);
        }
        $this->em->flush();
        $io->success(sprintf('Compte local de %s prêt : identifiant « %s »%s.', $p->getNomComplet(), $id, $p->isAdministrateur() ? ', administration de la planif' : ''));

        return Command::SUCCESS;
    }
}
