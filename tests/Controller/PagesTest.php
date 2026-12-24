<?php

namespace App\Tests\Controller;

use App\Tests\AvecDonneesDeDemo;

/** Les pages s'affichent pour une personne connectée. */
class PagesTest extends AvecDonneesDeDemo
{
    public function testListeDesModules(): void
    {
        $this->connecter('bmartin');
        $this->client->request('GET', '/modules');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('#donnees');
    }

    public function testEcranDUnModule(): void
    {
        $this->connecter('adurand');
        $crawler = $this->client->request('GET', '/modules/' . $this->module('Dév web')->getId());
        self::assertResponseIsSuccessful();
        $donnees = json_decode($crawler->filter('#donnees')->text(), true);
        self::assertSame('Dév web', $donnees['etat']['identite']['nomUsuel']);
        self::assertSame(['etat', 'cases', 'semaines', 'entete'], array_keys($donnees['urls']));
    }

    public function testEntetesDeSecurite(): void
    {
        $this->client->request('GET', '/connexion');
        $h = $this->client->getResponse()->headers;
        self::assertStringContainsString("script-src 'self';", $h->get('Content-Security-Policy'));
        self::assertSame(['DENY', 'nosniff'], [$h->get('X-Frame-Options'), $h->get('X-Content-Type-Options')]);
        self::assertFalse($h->has('Strict-Transport-Security'), 'en HTTPS seulement');
    }
}
