<?php

namespace App\Tests\Controller;

use App\Entity\JournalConnexion;
use App\Tests\AvecDonneesDeDemo;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/** Connexion : CAS désactivé, compte local (identifiant et mot de passe), démonstration. */
final class ConnexionTest extends AvecDonneesDeDemo
{
    private const MDP = 'un mot de passe assez long';

    protected function setUp(): void
    {
        parent::setUp();
        static::getContainer()->get('cache.connexion')->clear(); // les essais comptés par un autre test
    }

    private function poster(array $champs): void
    {
        $this->client->request('POST', '/connexion', $champs + ['_csrf_token' => 'csrf-token'], server: ['HTTP_ORIGIN' => 'http://localhost']);
    }

    private function donnerMotDePasse(string $login): void
    {
        $p = $this->personne($login);
        $p->setMotDePasse(static::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($p, self::MDP));
        $this->em()->flush();
    }

    public function testLeCasEstDesactive(): void
    {
        $this->client->request('GET', '/connexion');
        self::assertSelectorExists('button[disabled]:contains("Se connecter avec le CAS")');
        self::assertSelectorTextContains('#cas-raison', 'Désactivée');
        $this->client->request('GET', '/connexion/cas');
        self::assertResponseRedirects('/connexion');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.message', 'désactivée sur ce serveur');
    }

    public function testCompteLocal(): void
    {
        $this->donnerMotDePasse('bmartin');
        $this->poster(['identifiant' => 'bmartin', 'mot_de_passe' => 'faux mot de passe']);
        self::assertResponseRedirects('/connexion');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.message', 'Identifiant ou mot de passe incorrect');

        $this->poster(['identifiant' => 'inconnu', 'mot_de_passe' => self::MDP]);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.message', 'Identifiant ou mot de passe incorrect', 'même message pour un identifiant inconnu');

        $this->poster(['identifiant' => 'bmartin', 'mot_de_passe' => self::MDP]);
        self::assertResponseRedirects('/');
        $this->client->request('GET', '/modules');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('#mp .mp-nom', 'Bertrand Martin');
    }

    public function testSansMotDePassePasDeConnexionLocale(): void
    {
        $this->poster(['identifiant' => 'cpetit', 'mot_de_passe' => '']);
        self::assertResponseRedirects('/connexion');
        $this->client->request('GET', '/modules');
        self::assertResponseRedirects('/connexion');
    }

    public function testTropDEssais(): void
    {
        $this->donnerMotDePasse('bmartin');
        for ($i = 0; $i < 5; ++$i) {
            $this->poster(['identifiant' => 'bmartin', 'mot_de_passe' => "essai $i"]);
        }
        $this->poster(['identifiant' => 'bmartin', 'mot_de_passe' => self::MDP]);
        $page = $this->client->followRedirect();
        self::assertContains("⛔ Trop d'essais : réessayez dans 15 minutes.", $page->filter('.message')->each(static fn ($m) => str_replace("\u{a0}", ' ', $m->text())), 'même avec le bon mot de passe');
        $this->client->request('GET', '/modules');
        self::assertResponseRedirects('/connexion');
    }

    public function testCommandeCompteLocal(): void
    {
        $commande = new CommandTester((new Application(static::$kernel))->find('app:compte-local'));
        $commande->setInputs(['Karine', 'Dubois', '', self::MDP, self::MDP]);
        self::assertSame(0, $commande->execute(['identifiant' => 'kdubois', '--administrateur' => true]));
        $p = $this->personne('kdubois');
        self::assertTrue($p->isAdministrateur());
        self::assertNotSame(self::MDP, $p->getPassword(), 'seule l\'empreinte est enregistrée');
        $this->poster(['identifiant' => 'kdubois', 'mot_de_passe' => self::MDP]);
        self::assertResponseRedirects('/');

    }

    /** Une variante de l'identifiant ne contourne pas le blocage, et chaque essai compté laisse une trace. */
    public function testUneVarianteNeContournePasLeBlocage(): void
    {
        $this->donnerMotDePasse('bmartin');
        for ($i = 0; $i < 5; ++$i) {
            $this->poster(['identifiant' => ['bmartin', ' bmartin', "bmartin\t", 'BMartin', 'BMARTIN '][$i], 'mot_de_passe' => 'faux']);
        }
        foreach (['bmartin', ' bmartin ', "bmartin\t", 'BMARTIN', 'bmärtin', 'bmartin ', "bmartin\0"] as $x) {
            $this->poster(['identifiant' => $x, 'mot_de_passe' => self::MDP]);
            $this->client->request('GET', '/modules');
            self::assertResponseRedirects('/connexion', null, json_encode($x));
        }
        $journal = $this->em()->getRepository(JournalConnexion::class);
        self::assertGreaterThanOrEqual(5, $journal->count(['identifiant' => 'bmartin', 'reussie' => false]));
    }

    public function testChaqueConnexionLaisseUneTrace(): void
    {
        $this->donnerMotDePasse('cpetit');
        $this->poster(['identifiant' => 'cpetit', 'mot_de_passe' => self::MDP]);
        self::assertResponseRedirects('/');
        $x = $this->em()->getRepository(JournalConnexion::class)->findOneBy(['identifiant' => 'cpetit']);
        self::assertSame(['compte local', true, 'Camille Petit'], [$x->getMoyen(), $x->isReussie(), $x->getPersonne()->getNomComplet()]);
    }
}
