<?php

namespace App\Tests\Controller;

use App\Entity\Composante;
use App\Entity\Departement;
use App\Entity\Formation;
use App\Entity\Pole;
use App\Service\FicheDroits;
use App\Entity\Affectation;
use App\Entity\Modification;
use App\Enum\DomaineDroit;
use App\Tests\AvecDonneesDeDemo;

/** Fiche des droits d'une personne (UC-1) : chaque changement est vérifié dans le périmètre de qui enregistre. */
final class FicheDroitsTest extends AvecDonneesDeDemo
{
    private function cle(string $classe, string $nom): string
    {
        return FicheDroits::cle($this->em()->getRepository($classe)->findOneBy(['nom' => $nom]));
    }

    /** @return array{0: int, 1: mixed} */
    private function enregistrer(string $login, array $lecture, array $modif, ?bool $admin = null): array
    {
        $id = $this->personne($login)->getId();

        return $this->json("/personnes/$id/droits", ['lecture' => $lecture, 'modif' => $modif, 'admin' => $admin]);
    }

    public function testSeulQuiAUnPerimetreGereLesDroits(): void
    {
        $this->connecter('bmartin');
        $this->client->request('GET', '/personnes');
        self::assertResponseStatusCodeSame(403);
        $this->client->request('GET', '/personnes/' . $this->personne('bmartin')->getId() . '/droits');
        self::assertResponseIsSuccessful('sa propre fiche, en lecture seule');
        self::assertStringContainsString('propre fiche', (string) $this->client->getResponse()->getContent());

        $this->connecter('dleroy');
        $this->client->request('GET', '/personnes');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('table', 'pas encore');
        self::assertSelectorTextContains('#mp a[aria-current="page"]', 'Gérer les droits');
    }

    public function testDonnerPuisRetirerDesDroits(): void
    {
        $this->connecter('dleroy');
        $but = $this->cle(Formation::class, 'BUT Informatique');
        $donnees = $this->cle(Pole::class, 'Données');
        [$statut, $r] = $this->enregistrer('jnoel', [$but], [$donnees]);
        self::assertSame(200, $statut, json_encode($r));
        self::assertEqualsCanonicalizing([$but, $donnees], $r['etat']['lecture']);
        self::assertSame([$donnees], $r['etat']['modif']);
        self::assertSame('+ Modification sur pôle Données', $r['etat']['histo'][0][2] === '+ Modification sur pôle Données' ? $r['etat']['histo'][0][2] : $r['etat']['histo'][1][2]);

        // la personne a maintenant accès
        $this->client->request('GET', '/modules');
        $this->connecter('jnoel');
        $this->client->request('GET', '/modules');
        self::assertResponseIsSuccessful();

        // retrait : le droit est clos, il reste dans l'historique avec qui l'a retiré
        $this->connecter('dleroy');
        [$statut, $r] = $this->enregistrer('jnoel', [$but], []);
        self::assertSame(200, $statut);
        self::assertSame([], $r['etat']['modif']);
        self::assertContains(['Modification sur pôle Données', 'Damien Leroy'], array_map(static fn ($h) => [mb_substr($h[2], 2), $h[1]], array_filter($r['etat']['histo'], static fn ($h) => str_starts_with($h[2], '−'))));
    }

    public function testHorsDeSesDroitsRefuse(): void
    {
        $this->connecter('dleroy'); // modification sur le département Informatique seulement
        [$statut, $r] = $this->enregistrer('jnoel', [$this->cle(Composante::class, 'IUT de Bayonne Pays Basque')], []);
        self::assertSame(403, $statut);
        self::assertStringContainsString('hors de vos droits', $r['erreur']);

        // Élise Moreau a la lecture sur toute la composante : le responsable du département ne peut pas la lui retirer
        [$statut, $r] = $this->enregistrer('emoreau', [], []);
        self::assertSame(403, $statut);
        self::assertStringContainsString('au-dessus de vos droits', $r['erreur']);

        // pas d'auto-attribution
        [$statut, $r] = $this->enregistrer('dleroy', [], []);
        self::assertSame(403, $statut);
        self::assertStringContainsString('propre fiche', $r['erreur']);

        // l'administration est réservée à qui a la modification sur la composante
        [$statut] = $this->enregistrer('jnoel', [], [], true);
        self::assertSame(403, $statut);
    }

    public function testLAdministratriceDonneTout(): void
    {
        $this->connecter('ilambert');
        $info = $this->cle(Departement::class, 'Département Informatique');
        [$statut, $r] = $this->enregistrer('jnoel', [$info], [$info], true);
        self::assertSame(200, $statut, json_encode($r));
        self::assertTrue($r['etat']['admin']);
        self::assertSame(['non', 'oui'], [($x = $this->em()->getRepository(Modification::class)->findOneBy(['champ' => 'administrateur']))->getAvant(), $x->getApres()]);

        // il reste toujours une personne pour administrer la planif
        $this->connecter('jnoel');
        self::assertSame(200, $this->enregistrer('ilambert', [], [], false)[0]);
        $iut = $this->em()->getRepository(Composante::class)->findOneBy([]);
        $this->em()->persist(new Affectation($this->personne('dleroy'), $this->module('SQL')->getAnnee(), DomaineDroit::Planification, $iut, true, $this->personne('ilambert'), new \DateTimeImmutable('2026-08-01')));
        $this->em()->flush();
        $this->connecter('dleroy');
        [$statut, $r] = $this->enregistrer('jnoel', [$info], [$info], false);
        self::assertSame(403, $statut);
        self::assertStringContainsString('dernière personne', $r['erreur']);
    }

    public function testJetonObligatoire(): void
    {
        $this->connecter('dleroy');
        [$statut] = $this->json('/personnes/' . $this->personne('jnoel')->getId() . '/droits', ['lecture' => [], 'modif' => []], 'faux');
        self::assertSame(403, $statut);
    }

    /** Un nom de module ne peut pas casser la page (seul gabarit qui n'échappait pas « < »). */
    public function testUnNomDeModulePiegeNeCassePasLaPage(): void
    {
        $this->module('Dév web')->setNomUsuel('<!--<script>');
        $this->em()->flush();
        $this->connecter('dleroy');
        $c = $this->client->request('GET', '/personnes/' . $this->personne('adurand')->getId() . '/droits');
        self::assertStringNotContainsString('<!--<script>', (string) $this->client->getResponse()->getContent());
        self::assertIsArray(json_decode($c->filter('#donnees')->text(null, false), true));
    }
}
