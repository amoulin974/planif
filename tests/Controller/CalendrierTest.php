<?php

namespace App\Tests\Controller;

use App\Entity\Annee;
use App\Entity\Composante;
use App\Entity\Departement;
use App\Entity\Formation;
use App\Entity\Modification;
use App\Entity\Promotion;
use App\Service\Calendrier;
use App\Service\FicheDroits;
use App\Tests\AvecDonneesDeDemo;

/** Administration › Calendrier (UC-16) : fériés corrigés, commentaires, volume maximal en cascade ; droits, refus, conflits. */
class CalendrierTest extends AvecDonneesDeDemo
{
    private function cle(string $classe, string $nom): string
    {
        return FicheDroits::cle($this->em()->getRepository($classe)->findOneBy(['nom' => $nom]));
    }

    private function promo(string $court): Promotion
    {
        $this->em()->clear();

        return $this->em()->getRepository(Promotion::class)->findOneBy(['nomCourt' => $court]);
    }

    private function appel(string $quoi, array $corps): array
    {
        return $this->json("/calendrier/$quoi", $corps + ['annee' => '2026-2027']);
    }

    private function iut(): string
    {
        return $this->cle(Composante::class, 'IUT de Bayonne Pays Basque');
    }

    public function testVolumeEnCascade(): void
    {
        [$iut, $dep, $but] = [$this->iut(), $this->cle(Departement::class, 'Département Informatique'), $this->cle(Formation::class, 'BUT Informatique')];
        $s5 = 'pro-' . $this->promo('S5 A FI')->getId();
        $volume = fn (string $l, string $avant, string $v) => $this->appel('volume', ['lieu' => $l, 'avant' => $avant, 'valeur' => $v]);
        $vus = fn () => array_map(fn ($c) => $this->promo($c)->getVolumeMaximal(), ['S1 FI', 'S5 A FI', 'LP DW FA']);

        $this->connecter('dleroy'); // le département, pas la composante
        self::assertSame(403, $volume($iut, '33', '30')[0]);
        self::assertSame(200, $volume($s5, '', '35,5')[0]);
        self::assertSame(200, $volume($dep, '', '34')[0]);
        self::assertSame([34.0, 35.5, 34.0], $vus());
        self::assertSame(200, $volume($but, '', '32')[0]);
        self::assertSame([32.0, 35.5, 34.0], $vus());
        self::assertSame(200, $volume($but, '32', '')[0], 'vide : hérite');
        self::assertSame(200, $volume($s5, '35.5', '')[0]);
        self::assertSame([34.0, 34.0, 34.0], $vus());
        self::assertSame(409, $volume($dep, '', '31')[0]);
        foreach (['0', '-3', 'x', '200'] as $v) {
            self::assertSame(422, $volume($dep, '34', $v)[0], $v);
        }
        $this->connecter('ilambert');
        self::assertSame(422, $volume($iut, '33', '')[0], 'la composante a besoin d\'une valeur');
        self::assertSame(200, $volume($iut, '33', '30')[0]);
        self::assertSame([34.0, 34.0, 34.0], $vus(), 'le département garde la sienne');
        self::assertSame(200, $volume($dep, '34', '')[0]);
        self::assertSame([30.0, 30.0, 30.0], $vus());
        self::assertSame(30.0, static::getContainer()->get(Calendrier::class)->volumePour($this->promo('S1 FI')));
        $this->connecter('bmartin'); // lecture
        self::assertSame(403, $volume($dep, '', '20')[0]);
    }

    public function testPromotionVerrouilleeFigeeMaisSuitLaCascade(): void
    {
        $this->connecter('ilambert');
        $p = $this->promo('S3 D FA'); // verrouillée
        $cle = 'pro-' . $p->getId();
        $avant = $p->getSemaines()->first()->getNote();
        foreach (['volume' => ['lieu' => $cle, 'avant' => '', 'valeur' => '20'], 'commentaire' => ['lieu' => $cle, 'lundi' => '2026-08-31', 'avant' => (string) $avant, 'valeur' => 'x']] as $quoi => $corps) {
            [$statut, $r] = $this->appel($quoi, $corps);
            self::assertSame(403, $statut, $quoi);
            self::assertStringContainsString('verrouillée', $r['erreur']);
        }
        self::assertSame($avant, $this->promo('S3 D FA')->getSemaines()->first()->getNote());
        [$statut, $r] = $this->appel('volume', ['lieu' => $this->iut(), 'avant' => '33', 'valeur' => '30']);
        self::assertSame(200, $statut);
        self::assertSame(30.0, $this->promo('S3 D FA')->getVolumeMaximal());
        self::assertFalse(array_column($r['etat']['lieux'], 'modif', 'cle')[$cle]);
    }

    public function testFeriesCorriges(): void
    {
        $this->connecter('dleroy');
        self::assertSame(403, $this->appel('ferie', ['date' => '2027-05-17', 'avant' => '1', 'valeur' => '0'])[0], 'pour toute la composante seulement');
        $this->connecter('ilambert');
        $jour = static fn (array $r, string $d) => array_column($r['etat']['feries'], null, 'd')[$d] ?? null;
        [$statut, $r] = $this->appel('ferie', ['date' => '2027-05-17', 'avant' => '1', 'valeur' => '0']);
        self::assertSame(200, $statut);
        self::assertSame(['d' => '2027-05-17', 'nom' => 'Lundi de Pentecôte', 'oui' => false, 'calc' => true], $jour($r, '2027-05-17'));
        self::assertCount(11, $r['etat']['feries']);
        self::assertSame(409, $this->appel('ferie', ['date' => '2027-05-06', 'avant' => '0', 'valeur' => '0'])[0]);
        [, $r] = $this->appel('ferie', ['date' => '2027-05-17', 'avant' => '0', 'valeur' => '1']);
        self::assertTrue($jour($r, '2027-05-17')['oui']);

        self::assertSame(422, $this->appel('ferie/ajouter', ['date' => '2026-11-11', 'nom' => 'x'])[0], 'déjà dans la liste');
        self::assertSame(422, $this->appel('ferie/ajouter', ['date' => '2028-01-01', 'nom' => 'x'])[0], 'hors de l\'année');
        self::assertSame(422, $this->appel('ferie/ajouter', ['date' => '2027-01-05', 'nom' => ' '])[0]);
        [$statut, $r] = $this->appel('ferie/ajouter', ['date' => '2027-01-05', 'nom' => 'Fête locale']);
        self::assertSame(200, $statut);
        self::assertFalse($jour($r, '2027-01-05')['calc']);
        self::assertSame(404, $this->appel('ferie/retirer', ['date' => '2026-11-11'])[0]);
        [, $r] = $this->appel('ferie/retirer', ['date' => '2027-01-05']);
        self::assertNull($jour($r, '2027-01-05'));
        self::assertSame('2026-2027', $this->em()->getRepository(Modification::class)->findOneBy(['champ' => 'ferie 2027-01-05'])->getAnnee()->getCode());
    }

    public function testCommentaires(): void
    {
        $iut = $this->iut();
        $s3 = 'pro-' . $this->promo('S3 A FI')->getId();
        $com = fn (string $l, string $lundi, string $avant, string $v) => $this->appel('commentaire', ['lieu' => $l, 'lundi' => $lundi, 'avant' => $avant, 'valeur' => $v]);
        $this->connecter('ilambert');
        self::assertSame(200, $com($iut, '2026-08-31', '', 'Rentrée')[0]);
        $this->connecter('dleroy');
        self::assertSame(403, $com($iut, '2026-08-31', 'Rentrée', 'x')[0]);
        self::assertSame(422, $com($this->cle(Formation::class, 'BUT Informatique'), '2026-08-31', '', 'x')[0]);
        self::assertSame(404, $com($s3, '2026-08-24', '', 'x')[0], 'hors de l\'année');
        [$statut, $r] = $com($s3, '2026-10-26', '', 'x');
        self::assertSame([409, 'Vacances de la Toussaint'], [$statut, $r['actuel']]);
        [$statut, $r] = $com($s3, '2026-09-07', '', 'Accueil');
        self::assertSame(200, $statut);
        self::assertSame(['2026-08-31' => 'Rentrée'], $r['etat']['com'][$iut]);
        self::assertSame('Accueil', $r['etat']['com'][$s3]['2026-09-07']);
        // une semaine absente du calendrier de la promotion reste sans cours
        self::assertSame(200, $com($s3, '2027-06-07', '', 'Soutenances')[0]);
        $s = $this->promo('S3 A FI')->getSemaines()->last();
        self::assertSame(['2027-06-07', false, 'Soutenances'], [$s->getCle(), $s->aCours(), $s->getNote()]);
        $e = $this->etat($this->module('Dév web'));
        self::assertSame(['2027-06-07', '07/06', null, 'Soutenances'], end($e['calendrier']));
        self::assertSame(200, $com($s3, '2026-09-07', 'Accueil', '')[0]);
    }

    public function testChacunVoitSesLieuxEtLAnneeAffichee(): void
    {
        $service = static::getContainer()->get(Calendrier::class);
        $a = $this->em()->getRepository(Annee::class)->findOneBy(['parDefaut' => true]);
        $vus = fn (string $login) => array_column($service->etat($this->personne($login), $a)['lieux'], 'modif', 'nom');
        self::assertSame(['IUT de Bayonne Pays Basque' => false], $vus('jnoel'), 'le calendrier de la composante est commun');
        self::assertFalse($vus('dleroy')['IUT de Bayonne Pays Basque']);
        self::assertTrue($vus('dleroy')['BUT Info S1 initial']);
        self::assertArrayNotHasKey('BUT GEA', $vus('dleroy'));
        self::assertArrayHasKey('BUT GEA', $vus('ilambert'));

        $this->connecter('dleroy');
        $this->client->request('GET', '/calendrier');
        self::assertResponseIsSuccessful();
        [$statut, $r] = $this->json('/calendrier/volume', ['annee' => '2027-2028', 'lieu' => 'x', 'avant' => '', 'valeur' => '30']);
        self::assertSame(409, $statut, 'année changée dans un autre onglet');
        self::assertStringContainsString('2026-2027', $r['erreur']);
        self::assertSame(403, $this->json('/calendrier/volume', ['annee' => '2026-2027'], 'faux')[0]);
    }
}
