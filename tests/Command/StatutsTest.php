<?php

namespace App\Tests\Command;

use App\Command\StatutsCommand;
use App\Entity\Statut;
use App\Entity\StatutAnnee;
use App\Tests\AvecDonneesDeDemo;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

/** Les statuts de la v1 se créent d'un coup, sans jamais changer ceux qui existent. */
class StatutsTest extends AvecDonneesDeDemo
{
    public function testCreeSansRienEcraser(): void
    {
        $depot = $this->em()->getRepository(Statut::class);
        $avant = $depot->count([]);
        $this->em()->persist((new Statut('ater'))->setBudget(false));
        $this->em()->flush();
        $t = new CommandTester((new Application(static::$kernel))->find('app:statuts'));
        self::assertSame(0, $t->execute([]));
        self::assertSame($avant + \count(StatutsCommand::STATUTS), $depot->count([]), 'ATER existait déjà');
        $valeurs = $this->em()->getRepository(StatutAnnee::class);
        self::assertFalse($depot->findOneBy(['nom' => 'ater'])->isBudget());
        $prag = $valeurs->findBy(['statut' => $depot->findOneBy(['nom' => 'PRAG ou PRCE'])]);
        self::assertNotEmpty($prag);
        self::assertSame([384.0, 640.0], [$prag[0]->getObligation(), $prag[0]->getPlafond()]);
        self::assertTrue($depot->findOneBy(['nom' => 'Sur facture'])->isFacture());
        self::assertFalse($depot->findOneBy(['nom' => 'Gratuit'])->isBudget());
        // relancée : rien de plus, et une valeur modifiée reste
        $prag[0]->setPlafond(500);
        $this->em()->flush();
        $n = $valeurs->count([]);
        $t->execute([]);
        $this->em()->clear();
        self::assertSame($n, $valeurs->count([]));
        self::assertSame(500.0, $valeurs->find($prag[0]->getId())->getPlafond());
    }
}
