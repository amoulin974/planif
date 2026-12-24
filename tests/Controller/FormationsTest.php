<?php

namespace App\Tests\Controller;

use App\Entity\Affectation;
use App\Entity\Annee;
use App\Entity\Composante;
use App\Entity\Departement;
use App\Entity\Formation;
use App\Entity\Modification;
use App\Enum\DomaineDroit;
use App\Service\Droits;
use App\Service\FicheDroits;
use App\Tests\AvecDonneesDeDemo;

/** Administration › Formations (UC-13, UC-14) : droits, refus du serveur, conflits, rattachement des années passées, journal. */
class FormationsTest extends AvecDonneesDeDemo
{
    /** L'écran envoie l'année qu'il affiche. */
    protected function json(string $url, array $corps, string $jeton = 'csrf-token'): array
    {
        return parent::json($url, $corps + ['annee' => '2026-2027'], $jeton);
    }

    private function cle(string $classe, string $nom): string
    {
        return FicheDroits::cle($this->em()->getRepository($classe)->findOneBy(['nom' => $nom]));
    }

    private function champ(string $cle, string $champ, string $avant, string $valeur): array
    {
        return $this->json('/formations/champ', ['cle' => $cle, 'champ' => $champ, 'avant' => $avant, 'valeur' => $valeur]);
    }

    public function testChacunVoitSonPerimetre(): void
    {
        $service = static::getContainer()->get(\App\Service\Organisation::class);
        $a = $this->em()->getRepository(Annee::class)->findOneBy(['parDefaut' => true]);
        $vu = fn (string $login) => array_map(static fn ($l) => array_column($l, 'nom'), array_intersect_key($service->etat($this->personne($login), $a), ['composantes' => 1, 'departements' => 1, 'formations' => 1]));

        self::assertSame(['BUT GEA', 'BUT Informatique', 'LP Développement web'], $vu('ilambert')['formations'], 'administratrice');
        self::assertSame(['composantes' => [], 'departements' => ['Département Informatique'], 'formations' => ['BUT Informatique', 'LP Développement web']], $vu('dleroy'));
        self::assertSame(['composantes' => [], 'departements' => [], 'formations' => ['BUT Informatique']], $vu('fgarnier'), 'un droit sur un pôle montre sa formation');
        $etat = $service->etat($this->personne('fgarnier'), $a);
        self::assertFalse($etat['formations'][0]['modif']);
        self::assertSame([], $etat['lieux']);
    }

    public function testLaPageEtLeMenu(): void
    {
        $this->connecter('dleroy');
        $this->client->request('GET', '/formations');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('#mp a[aria-current="page"]', 'Liste des formations');
        self::assertResponseIsSuccessful();
        $this->connecter('jnoel'); // aucun droit
        $this->client->request('GET', '/formations');
        self::assertResponseRedirects('/pas-encore-acces');
    }

    public function testModifierUneFormationEtLeJournal(): void
    {
        $this->connecter('dleroy');
        $but = $this->cle(Formation::class, 'BUT Informatique');
        [$statut, $r] = $this->champ($but, 'nom', 'BUT Informatique', ' BUT Info ');
        self::assertSame(200, $statut);
        self::assertContains('BUT Info', array_column($r['etat']['formations'], 'nom'));
        $j = $this->em()->getRepository(Modification::class)->findOneBy(['objet' => $but]);
        self::assertSame(['BUT Informatique', 'nom', 'BUT Informatique', 'BUT Info', 'dleroy'], [$j->getNomObjet(), $j->getChamp(), $j->getAvant(), $j->getApres(), $j->getAuteur()->getLoginCas()]);
    }

    public function testRienNEstEcraseEnSilence(): void
    {
        $but = $this->cle(Formation::class, 'BUT Informatique');
        $this->connecter('dleroy');
        self::assertSame(200, $this->champ($but, 'codeHyperplanning', 'BUTINFO', 'BUT-A')[0]);
        $this->connecter('ilambert'); // son écran montre encore l'ancienne valeur
        [$statut, $r] = $this->champ($but, 'codeHyperplanning', 'BUTINFO', 'BUT-B');
        self::assertSame(409, $statut);
        self::assertSame('BUT-A', $r['actuel']);
        self::assertStringContainsString('par Damien Leroy', $r['erreur']);
        self::assertSame(200, $this->champ($but, 'codeHyperplanning', 'BUT-A', 'BUT-B')[0], 'en connaissance de cause');
    }

    /** Année de travail changée dans un autre onglet : on n'écrit pas dans une année que l'écran ne montre pas. */
    public function testAnneeChangeeDansUnAutreOnglet(): void
    {
        $this->connecter('dleroy');
        $but = $this->cle(Formation::class, 'BUT Informatique');
        foreach (['2027-2028', ''] as $annee) {
            [$statut, $r] = $this->json('/formations/champ', ['annee' => $annee, 'cle' => $but, 'champ' => 'nom', 'avant' => 'BUT Informatique', 'valeur' => 'x']);
            self::assertSame(409, $statut);
            self::assertStringContainsString('Vous travaillez maintenant sur 2026-2027', $r['erreur']);
        }
        self::assertSame(409, $this->json('/formations/creer', ['annee' => '2027-2028', 'genre' => 'departement', 'nom' => 'x'])[0]);
    }

    public function testValeursRefusees(): void
    {
        $this->connecter('dleroy');
        $but = $this->cle(Formation::class, 'BUT Informatique');
        foreach ([['nom', 'BUT Informatique', '  '], ['codeDiplome', 'MXBINF', ''], ['nom', 'BUT Informatique', str_repeat('x', 81)], ['type', 'BUT', 'Master']] as [$c, $avant, $v]) {
            self::assertSame(422, $this->champ($but, $c, $avant, $v)[0], "$c : « $v »");
        }
        self::assertSame(400, $this->champ($but, 'id', '', '5')[0]);
        self::assertSame(404, $this->champ('for-9999', 'nom', '', 'x')[0]);
        // code déjà pris : la formation qui l'a est proposée si on peut la voir, majuscules ignorées
        [$statut, $r] = $this->champ($but, 'codeDiplome', 'MXBINF', 'mxlweb');
        self::assertSame(422, $statut);
        self::assertSame('LP Développement web', $r['ouvrirNom']);
        [, $r] = $this->champ($but, 'codeDiplome', 'MXBINF', 'MXBGEA');
        self::assertArrayNotHasKey('ouvrir', $r);
        self::assertSame(403, $this->json('/formations/champ', ['cle' => $but, 'champ' => 'nom', 'avant' => 'BUT Informatique', 'valeur' => 'x'], 'faux')[0], 'sans jeton');
    }

    public function testSansDroitToutEstRefuse(): void
    {
        $but = $this->cle(Formation::class, 'BUT Informatique');
        $gea = $this->cle(Departement::class, 'Département GEA');
        $info = $this->cle(Departement::class, 'Département Informatique');
        $iut = $this->cle(Composante::class, 'IUT de Bayonne Pays Basque');
        $this->connecter('bmartin'); // lecture sur le département
        self::assertSame(403, $this->champ($but, 'nom', 'BUT Informatique', 'x')[0]);
        self::assertSame(403, $this->json('/formations/creer', ['genre' => 'formation', 'lieu' => $info, 'nom' => 'x', 'type' => 'DU', 'codeDiplome' => 'X1'])[0]);
        $this->connecter('dleroy'); // modification sur le département Informatique seulement
        self::assertSame(403, $this->champ($but, 'lieu', $info, $gea)[0], 'pas de modification à l\'arrivée');
        self::assertSame(403, $this->champ($info, 'nom', 'Département Informatique', 'x')[0], 'renommer un département : la composante');
        self::assertSame(403, $this->champ($this->cle(Formation::class, 'BUT GEA'), 'nom', 'BUT GEA', 'x')[0]);
        self::assertSame(403, $this->json('/formations/creer', ['genre' => 'departement', 'lieu' => $iut, 'nom' => 'x'])[0]);
        self::assertSame(403, $this->json('/formations/creer', ['genre' => 'composante', 'nom' => 'x'])[0]);
        self::assertSame(403, $this->json('/formations/archiver', ['cle' => $info, 'archive' => '1'])[0]);
        self::assertSame(0, $this->em()->getRepository(Modification::class)->count([]));
    }

    public function testCreer(): void
    {
        $this->connecter('dleroy');
        $info = $this->cle(Departement::class, 'Département Informatique');
        [$statut, $r] = $this->json('/formations/creer', ['genre' => 'formation', 'lieu' => $info, 'nom' => 'DU Cybersécurité', 'type' => 'DU', 'codeDiplome' => 'MXDCYB', 'codeHyperplanning' => '']);
        self::assertSame(200, $statut);
        $f = array_values(array_filter($r['etat']['formations'], static fn ($x) => $x['cle'] === $r['cree']))[0];
        self::assertSame(['DU Cybersécurité', 'DU', $info, []], [$f['nom'], $f['type'], $f['lieu'], $f['promotions']]);
        self::assertSame(422, $this->json('/formations/creer', ['genre' => 'formation', 'lieu' => $info, 'nom' => 'Autre', 'type' => 'DU', 'codeDiplome' => 'MXDCYB'])[0]);

        $this->connecter('ilambert');
        $iut = $this->cle(Composante::class, 'IUT de Bayonne Pays Basque');
        self::assertSame(422, $this->json('/formations/creer', ['genre' => 'departement', 'lieu' => $iut, 'nom' => 'departement gea'])[0], 'accents et majuscules ignorés');
        self::assertSame(200, $this->json('/formations/creer', ['genre' => 'departement', 'lieu' => $iut, 'nom' => 'Département TC'])[0]);
    }

    /** Le responsable de la composante gère ses départements (UC-14), sans être administrateur. */
    public function testArchiverUnDepartement(): void
    {
        $em = $this->em();
        $a = $em->getRepository(Annee::class)->findOneBy(['parDefaut' => true]);
        $em->persist(new Affectation($this->personne('emoreau'), $a, DomaineDroit::Planification, $em->getRepository(Composante::class)->findOneBy([]), true, $this->personne('ilambert'), new \DateTimeImmutable('2026-08-01')));
        $em->flush();
        $this->connecter('emoreau');
        $info = $this->cle(Departement::class, 'Département Informatique');
        $gim = $this->cle(Departement::class, 'Département GIM');
        [$statut, $r] = $this->json('/formations/archiver', ['cle' => $info, 'archive' => '1']);
        self::assertSame(422, $statut);
        self::assertStringContainsString('BUT Informatique, LP Développement web', $r['erreur']);
        [$statut, $r] = $this->json('/formations/archiver', ['cle' => $gim, 'archive' => '1']);
        self::assertSame(200, $statut);
        self::assertNotContains($gim, array_column($r['etat']['lieux'], 'cle'), 'on n\'y rattache plus rien');
        self::assertSame(422, $this->json('/formations/creer', ['genre' => 'formation', 'lieu' => $gim, 'nom' => 'x', 'type' => 'DU', 'codeDiplome' => 'X1'])[0]);
        self::assertSame(403, $this->json('/formations/archiver', ['cle' => $gim, 'archive' => '0'])[0], 'désarchiver : administrateur');
        $this->connecter('ilambert');
        self::assertSame(200, $this->json('/formations/archiver', ['cle' => $gim, 'archive' => '0'])[0]);
    }

    /** Changer de rattachement ne réécrit pas les années passées (1.1.6) : les droits de l'année en cours suivent, pas les anciens. */
    public function testLesAnneesPasseesGardentLAncienRattachement(): void
    {
        $but = $this->cle(Formation::class, 'BUT Informatique');
        $info = $this->cle(Departement::class, 'Département Informatique');
        $gea = $this->cle(Departement::class, 'Département GEA');
        $this->connecter('ilambert');
        [$statut, $r] = $this->champ($but, 'lieu', $info, $gea);
        self::assertSame(200, $statut);
        self::assertStringContainsString('restent à Département Informatique', $r['message']);

        $em = $this->em();
        $em->clear();
        $f = $em->getRepository(Formation::class)->findOneBy(['nom' => 'BUT Informatique']);
        $avant = $em->getRepository(Annee::class)->findOneBy(['code' => '2025-2026']);
        $cours = $em->getRepository(Annee::class)->findOneBy(['code' => '2026-2027']);
        self::assertSame('Département Informatique', $f->getDepartementEn($avant)->getNom());
        self::assertSame('Département GEA', $f->getDepartementEn($cours)->getNom());

        $droits = static::getContainer()->get(Droits::class);
        $droits->oublier();
        self::assertFalse($droits->modificationDonnee($this->personne('dleroy'), $this->module('Dév web')), 'le BUT n\'est plus dans son département');
        // un second changement ne touche pas à ce qui est déjà gardé
        self::assertSame(200, $this->champ($but, 'lieu', $gea, $this->cle(Composante::class, 'IUT de Bayonne Pays Basque'))[0]);
        $em->clear();
        $f = $em->getRepository(Formation::class)->findOneBy(['nom' => 'BUT Informatique']);
        self::assertSame('Département Informatique', $f->getDepartementEn($em->getRepository(Annee::class)->findOneBy(['code' => '2025-2026']))->getNom());
        self::assertNull($f->getDepartement());
    }
}
