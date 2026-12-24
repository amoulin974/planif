<?php

namespace App\Tests\Controller;

use App\Entity\Annee;
use App\Entity\Composante;
use App\Entity\Departement;
use App\Entity\Formation;
use App\Entity\Modification;
use App\Entity\NombreSalles;
use App\Entity\PersonneAnnee;
use App\Entity\Pole;
use App\Entity\Statut;
use App\Entity\StatutAnnee;
use App\Entity\TypeEnseignement;
use App\Entity\TypeSalle;
use App\Enum\EtatAnnee;
use App\Enum\NatureSeance;
use App\Service\Referentiels;
use App\Tests\AvecDonneesDeDemo;

/** Administration › Référentiels (UC-18) : droits par onglet, désactiver ou supprimer, conflits, effets dans l'entête d'un module ; archivage d'un département. */
class ReferentielsTest extends AvecDonneesDeDemo
{
    /** Comme le navigateur : l'année affichée part avec chaque demande */
    protected function json(string $url, array $corps, string $jeton = 'csrf-token'): array
    {
        return parent::json($url, preg_match('~^/(enseignants|referentiels)/~', $url) ? $corps + ['annee' => $this->em()->getRepository(Annee::class)->findOneBy(['parDefaut' => true])->getCode()] : $corps, $jeton);
    }

    private const PREFIXES = [Statut::class => 'sta', TypeSalle::class => 'sal', Pole::class => 'pol', Departement::class => 'dep', Composante::class => 'cmp'];

    private function cle(string $classe, string $nom): string
    {
        return self::PREFIXES[$classe] . '-' . $this->em()->getRepository($classe)->findOneBy(['nom' => $nom])->getId();
    }

    private function champ(string $objet, string $champ, string $avant, string $valeur): array
    {
        return $this->json('/referentiels/champ', compact('objet', 'champ', 'avant', 'valeur'));
    }

    private function creer(string $genre, string $nom, string $formation = ''): array
    {
        return $this->json('/referentiels/creer', compact('genre', 'nom', 'formation'));
    }

    public function testDroitsParOnglet(): void
    {
        $but = (string) $this->em()->getRepository(Formation::class)->findOneBy(['nom' => 'BUT Informatique'])->getId();
        $gea = (string) $this->em()->getRepository(Formation::class)->findOneBy(['nom' => 'BUT GEA'])->getId();
        $vac = $this->cle(Statut::class, 'Vacataire');
        $td = $this->cle(TypeSalle::class, 'TD');
        $info = $this->cle(Departement::class, 'Département Informatique');
        $iut = 'cmp-' . $this->em()->getRepository(Composante::class)->findOneBy([])->getId();

        $this->connecter('dleroy'); // modification sur le département Informatique
        $this->client->request('GET', '/referentiels');
        self::assertResponseIsSuccessful();
        self::assertSame(200, $this->creer('pole', 'Projets', $but)[0]);
        self::assertSame(403, $this->creer('pole', 'Projets', $gea)[0]);
        self::assertSame(403, $this->creer('statut', 'ATER')[0]);
        self::assertSame(403, $this->champ($vac, 'obligation', '0', '10')[0]);
        self::assertSame(403, $this->champ('typ-CM', 'durees', '1.5', '1.5;2')[0]);
        self::assertSame(403, $this->json('/referentiels/desactiver', ['objet' => $td, 'desactive' => '1'])[0]);
        self::assertSame(200, $this->champ($td, "nombre-$info", '', '4')[0], 'nombre de salles de son département');
        self::assertSame(403, $this->champ($td, "nombre-$iut", '8', '9')[0], 'pas celui de la composante');
        self::assertSame(422, $this->champ($td, "nombre-$info", '4', '4,5')[0]);
        self::assertSame(200, $this->champ($td, "nombre-$info", '4', '')[0], 'vide : comme la composante');
        self::assertSame(1, $this->em()->getRepository(NombreSalles::class)->count(['typeSalle' => (int) substr($td, 4)]));

        $this->connecter('adurand'); // lecture
        self::assertSame(403, $this->creer('pole', 'Autre', $but)[0]);
        $this->connecter('fgarnier'); // un pôle
        $this->client->request('GET', '/referentiels');
        self::assertResponseStatusCodeSame(403);
    }

    public function testAnneeClose(): void
    {
        $this->em()->getRepository(Annee::class)->findOneBy(['parDefaut' => true])->setEtat(EtatAnnee::Close);
        $this->em()->flush();
        $this->connecter('ilambert');
        self::assertSame(403, $this->creer('statut', 'ATER')[0]);
        self::assertSame(403, $this->champ('typ-CM', 'durees', '1.5', '2')[0]);
    }

    public function testObligationEtPlafondDeLAnnee(): void
    {
        $this->connecter('ilambert');
        $s = $this->cle(Statut::class, 'Enseignant-chercheur');
        self::assertSame(200, $this->champ($s, 'obligation', '192', '200,5')[0]);
        self::assertSame(409, $this->champ($s, 'obligation', '192', '210')[0]);
        self::assertSame(422, $this->champ($s, 'obligation', '200.5', '')[0], 'obligatoire');
        self::assertSame(422, $this->champ($s, 'obligation', '200.5', '500')[0], 'plus que le plafond');
        self::assertSame(422, $this->champ($s, 'plafond', '384', '100')[0], 'moins que l\'obligation');
        self::assertSame(200, $this->champ($s, 'plafond', '384', '')[0]);
        $l = [];
        foreach ($this->em()->getRepository(StatutAnnee::class)->findBy(['statut' => (int) substr($s, 4)]) as $x) {
            $l[$x->getAnnee()->getCode()] = [$x->getObligation(), $x->getPlafond()];
        }
        self::assertSame(['2026-2027' => [200.5, null], '2027-2028' => [192.0, 384.0]], $l, 'les autres années ne changent pas');
        $j = $this->em()->getRepository(Modification::class)->findOneBy(['objet' => $s]);
        self::assertSame(['obligation', '192', '200,5', '2026-2027'], [$j->getChamp(), $j->getAvant(), $j->getApres(), $j->getAnnee()->getCode()]);
    }

    public function testUtiliseSeDesactiveJamaisUtiliseSeSupprime(): void
    {
        $this->connecter('ilambert');
        $vac = $this->cle(Statut::class, 'Vacataire');
        [$statut, $r] = $this->json('/referentiels/supprimer', ['objet' => $vac]);
        self::assertSame(422, $statut);
        self::assertStringContainsString('se désactive', $r['erreur']);
        self::assertSame(200, $this->json('/referentiels/desactiver', ['objet' => $vac, 'desactive' => '1'])[0]);
        self::assertSame(1, $this->em()->getRepository(PersonneAnnee::class)->count(['statut' => (int) substr($vac, 4)]), 'les personnes le gardent');
        [, $r] = $this->creer('statut', 'ATER');
        self::assertSame(422, $this->creer('statut', 'ater')[0], 'existe déjà');
        self::assertSame(422, $this->creer('statut', ' ')[0]);
        self::assertSame(422, $this->json('/referentiels/desactiver', ['objet' => $r['cree'], 'desactive' => '1'])[0], 'jamais utilisé');
        self::assertSame(200, $this->json('/referentiels/supprimer', ['objet' => $r['cree']])[0]);
        self::assertNull($this->em()->getRepository(Statut::class)->findOneBy(['nom' => 'ATER']));
        self::assertSame(422, $this->json('/referentiels/supprimer', ['objet' => $this->cle(TypeSalle::class, 'Amphi')])[0]);
        self::assertSame(200, $this->json('/referentiels/supprimer', ['objet' => $this->cle(TypeSalle::class, 'TP double')])[0]);
        self::assertSame(422, $this->json('/referentiels/supprimer', ['objet' => 'typ-Controle'])[0], 'les quatre types existants restent');
        self::assertSame(400, $this->creer('type', 'Projet')[0]);
        // un pôle sans module, mais sur lequel un droit est donné, est utilisé
        $donnees = $this->em()->getRepository(Pole::class)->findOneBy(['nom' => 'Données']);
        $this->module('SQL')->setPole(null);
        $this->em()->flush();
        self::assertSame(422, $this->json('/referentiels/supprimer', ['objet' => 'pol-' . $donnees->getId()])[0]);
    }

    public function testTypesDEnseignement(): void
    {
        $this->connecter('ilambert');
        self::assertSame(200, $this->champ('typ-TP', 'durees', '3;1.5', '3;1.5;4')[0]);
        self::assertSame(409, $this->champ('typ-TP', 'durees', '3;1.5', '3')[0]);
        self::assertSame(422, $this->champ('typ-TP', 'durees', '3;1.5;4', '')[0], 'au moins une');
        self::assertSame(422, $this->champ('typ-TP', 'durees', '3;1.5;4', '3;3')[0]);
        self::assertSame(422, $this->champ('typ-TP', 'durees', '3;1.5;4', '12')[0]);
        self::assertSame(422, $this->champ('typ-CM', 'avec', '', 'typ-Controle')[0], 'pas de regroupement en rond');
        self::assertSame(422, $this->champ('typ-CM', 'avec', '', 'typ-CM')[0]);
        self::assertSame(200, $this->champ('typ-Controle', 'avec', 'typ-CM', '')[0]);
    }

    public function testPole(): void
    {
        $this->connecter('dleroy');
        $p = $this->cle(Pole::class, 'Données');
        self::assertSame(200, $this->champ($p, 'couleur', '', '2')[0]);
        self::assertSame(200, $this->champ($p, 'groupe', '', 'Informatique')[0]);
        self::assertSame(422, $this->champ($p, 'nom', 'Données', 'réseaux et systemes')[0]);
        self::assertSame(422, $this->champ($p, 'couleur', '2', '12')[0]);
        $this->em()->clear();
        self::assertSame([Referentiels::COULEURS[1], 'Informatique'], [($x = $this->em()->find(Pole::class, (int) substr($p, 4)))->getCouleur(), $x->getGroupe()]);
    }

    public function testDesactiveNEstPlusProposeDansLEnteteSaufSIlSert(): void
    {
        foreach (['TD', 'Pas de salle'] as $nom) {
            $this->em()->getRepository(TypeSalle::class)->findOneBy(['nom' => $nom])->setDesactive(true);
        }
        foreach (['Développement', 'Données'] as $nom) {
            $this->em()->getRepository(Pole::class)->findOneBy(['nom' => $nom])->setDesactive(true);
        }
        $this->em()->getRepository(TypeEnseignement::class)->findOneBy(['nature' => NatureSeance::Controle])->setDesactive(true);
        $this->em()->flush();
        $this->connecter('ilambert');
        $e = $this->etat($this->module('Dév web'));
        self::assertSame(['Amphi', 'TD', 'TP', 'TP double'], $e['salles'], 'TD sert déjà dans ce module');
        self::assertSame(['Développement', 'Humanités et gestion', 'Réseaux et systèmes'], array_column($e['poles'], 'nom'));
        self::assertSame(['CM', 'TD', 'TP'], array_column($e['typesEnseignement'], 'type'));
        self::assertEquals([3, 1.5], $e['typesEnseignement'][2]['durees']);
        self::assertNotContains('TD', $this->etat($this->module('Atelier web'))['salles']);
    }

    public function testUnDepartementAvecDesPersonnesNeSArchivePas(): void
    {
        $gim = $this->em()->getRepository(Departement::class)->findOneBy(['nom' => 'Département GIM']);
        $this->em()->getRepository(PersonneAnnee::class)->findOneBy(['personne' => $this->personne('groux')])->setDepartement($gim);
        $this->em()->flush();
        $this->connecter('ilambert');
        [$statut, $r] = $this->json('/formations/archiver', ['annee' => '2026-2027', 'cle' => 'dep-' . $gim->getId(), 'archive' => '1']);
        self::assertSame(422, $statut);
        self::assertStringContainsString('1 personne en 2026-2027', $r['erreur']);
        // la même personne, rattachée l'année d'avant, close
        $em = $this->em();
        $em->getRepository(PersonneAnnee::class)->findOneBy(['personne' => $this->personne('groux')])->setAnnee($em->getRepository(Annee::class)->findOneBy(['code' => '2025-2026']));
        $this->em()->flush();
        self::assertSame(200, $this->json('/formations/archiver', ['annee' => '2026-2027', 'cle' => 'dep-' . $gim->getId(), 'archive' => '1'])[0], 'une année close ne retient pas');
    }

    public function testAnneeChangeeDansUnAutreOnglet(): void
    {
        $this->connecter('ilambert');
        $s = $this->cle(Statut::class, 'Enseignant-chercheur');
        foreach (['champ' => ['objet' => $s, 'champ' => 'obligation', 'avant' => '192', 'valeur' => '200'], 'creer' => ['genre' => 'statut', 'nom' => 'ATER'], 'desactiver' => ['objet' => $s, 'desactive' => '1'], 'supprimer' => ['objet' => $s]] as $quoi => $corps) {
            foreach (['2027-2028', ''] as $annee) {
                self::assertSame(409, $this->json("/referentiels/$quoi", $corps + ['annee' => $annee])[0], $quoi);
            }
        }
        self::assertNull($this->em()->getRepository(Statut::class)->findOneBy(['nom' => 'ATER']));
        self::assertSame(200, $this->champ($s, 'obligation', '192', '200')[0]);
    }
}
