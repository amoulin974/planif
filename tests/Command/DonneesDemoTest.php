<?php

namespace App\Tests\Command;

use App\Entity\Personne;
use App\Tests\AvecDonneesDeDemo;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

/** La commande des données de démonstration n'efface jamais une base où l'on a commencé à travailler. */
class DonneesDemoTest extends AvecDonneesDeDemo
{
    private function lancer(array $options): CommandTester
    {
        $t = new CommandTester((new Application(static::$kernel))->find('app:donnees-demo'));
        $t->execute($options);

        return $t;
    }

    public function testRefusSiLaBaseContientDeVraiesDonnees(): void
    {
        self::assertSame(0, $this->lancer(['--oui' => true])->getStatusCode(), 'la démonstration se recharge');
        $this->em()->persist(new Personne('vraie', 'Une', 'Personne'));
        $this->em()->flush();
        $t = $this->lancer(['--oui' => true]);
        self::assertSame(1, $t->getStatusCode());
        self::assertStringContainsString('1 personne(s) ajoutée(s)', preg_replace('/\s+/', ' ', $t->getDisplay()));
        self::assertNotNull($this->em()->getRepository(Personne::class)->findOneBy(['loginCas' => 'vraie']));
        self::assertSame(0, $this->lancer(['--oui' => true, '--effacer-les-vraies-donnees' => true])->getStatusCode());
    }
}
