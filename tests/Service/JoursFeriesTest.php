<?php

namespace App\Tests\Service;

use App\Service\JoursFeries;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Jours fériés français calculés (1.3.2). */
final class JoursFeriesTest extends TestCase
{
    public static function annees(): array
    {
        // Pâques, Ascension, lundi de Pentecôte ; 2008 et 2035 à 2038 : dates extrêmes ou rares
        return [
            [2000, '2000-04-23', '2000-06-01', '2000-06-12'],
            [2008, '2008-03-23', '2008-05-01', '2008-05-12'],
            [2024, '2024-03-31', '2024-05-09', '2024-05-20'],
            [2025, '2025-04-20', '2025-05-29', '2025-06-09'],
            [2026, '2026-04-05', '2026-05-14', '2026-05-25'],
            [2027, '2027-03-28', '2027-05-06', '2027-05-17'],
            [2028, '2028-04-16', '2028-05-25', '2028-06-05'],
            [2035, '2035-03-25', '2035-05-03', '2035-05-14'],
            [2038, '2038-04-25', '2038-06-03', '2038-06-14'],
        ];
    }

    #[DataProvider('annees')]
    public function testPaquesEtCeQuiEnDepend(int $annee, string $paques, string $ascension, string $pentecote): void
    {
        self::assertSame($paques, JoursFeries::paques($annee)->format('Y-m-d'));
        $f = JoursFeries::deLAnneeCivile($annee);
        self::assertStringContainsString('Ascension', $f[$ascension]);
        self::assertSame('Lundi de Pentecôte', $f[$pentecote]);
        self::assertSame('Lundi de Pâques', $f[(new \DateTimeImmutable($paques))->modify('+1 day')->format('Y-m-d')]);
    }

    public function testOnzeFeriesEtDeuxLeMemeJour(): void
    {
        self::assertCount(11, JoursFeries::deLAnneeCivile(2027));
        self::assertSame('Fête du Travail et Ascension', JoursFeries::deLAnneeCivile(2008)['2008-05-01']);
    }

    public function testEntreDeuxDatesComprises(): void
    {
        self::assertSame(['2026-11-01', '2026-11-11', '2026-12-25', '2027-01-01'], array_keys(JoursFeries::entre(new \DateTimeImmutable('2026-11-01'), new \DateTimeImmutable('2027-01-01'))));
    }
}
