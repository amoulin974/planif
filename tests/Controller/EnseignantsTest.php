<?php

namespace App\Tests\Controller;

use App\Entity\Affectation;
use App\Entity\Annee;
use App\Entity\AvisDepartement;
use App\Entity\Departement;
use App\Entity\Formation;
use App\Entity\Intervention;
use App\Entity\Modification;
use App\Entity\Personne;
use App\Entity\PersonneAnnee;
use App\Entity\Statut;
use App\Enum\DomaineDroit;
use App\Enum\EtatAnnee;
use App\Enum\GenreRattachement;
use App\Service\Droits;
use App\Service\Enseignants;
use App\Tests\AvecDonneesDeDemo;

/** Services › Enseignants (UC-17) : droits, refus, conflits, reprise, création contrôlée, avis au département, entête d'un module. */
class EnseignantsTest extends AvecDonneesDeDemo
{
    /** Comme le navigateur : l'année affichée part avec chaque demande */
    protected function json(string $url, array $corps, string $jeton = 'csrf-token'): array
    {
        return parent::json($url, preg_match('~^/(enseignants|referentiels)/~', $url) ? $corps + ['annee' => $this->em()->getRepository(Annee::class)->findOneBy(['parDefaut' => true])->getCode()] : $corps, $jeton);
    }

    private function annee(string $code = '2026-2027'): Annee
    {
        return $this->em()->getRepository(Annee::class)->findOneBy(['code' => $code]);
    }

    private function id(string $classe, string $nom): string
    {
        return (string) $this->em()->getRepository($classe)->findOneBy(['nom' => $nom])->getId();
    }

    private function fiche(string $login, string $annee = '2026-2027'): ?PersonneAnnee
    {
        return $this->em()->getRepository(PersonneAnnee::class)->findOneBy(['personne' => $this->personne($login), 'annee' => $this->annee($annee)]);
    }

    /** @return array{0: int, 1: mixed} */
    private function appel(string $quoi, array $corps, string $formation = 'BUT Informatique'): array
    {
        return $this->json("/enseignants/$quoi", $corps + ['formation' => $this->id(Formation::class, $formation)]);
    }

    private function champ(string $login, string $champ, string $avant, string $valeur, string $formation = 'BUT Informatique'): array
    {
        return $this->appel('champ', ['personne' => (string) $this->personne($login)->getId(), 'champ' => $champ, 'avant' => $avant, 'valeur' => $valeur], $formation);
    }

    private function donnerDroit(string $login, Formation|Departement $n, bool $modif = true, string $annee = '2026-2027'): void
    {
        $this->em()->persist(new Affectation($this->personne($login), $this->annee($annee), DomaineDroit::Planification, $n, $modif, $this->personne('ilambert'), new \DateTimeImmutable('2026-08-01')));
        $this->em()->flush();
    }

    private function anneeParDefaut(string $code): void
    {
        foreach ($this->em()->getRepository(Annee::class)->findAll() as $a) {
            $a->setParDefaut($a->getCode() === $code);
        }
        $this->em()->flush();
    }

    public function testLaPageSelonLesDroits(): void
    {
        $this->connecter('dleroy');
        $this->client->request('GET', '/enseignants');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('#mp a[aria-current="page"]', 'Enseignants');
        $s = static::getContainer()->get(Enseignants::class);
        $e = $s->etat($this->personne('dleroy'), $this->annee());
        self::assertSame([['BUT Informatique', true], ['LP Développement web', true]], array_map(static fn ($f) => [$f['nom'], $f['modif']], $e['formations']));
        self::assertCount(8, $e['personnes']);
        self::assertArrayHasKey('mail', $e['personnes'][0]);
        $l = $s->etat($this->personne('adurand'), $this->annee());
        self::assertFalse($l['formations'][0]['modif'], 'lecture sur le département');
        self::assertArrayNotHasKey('mail', $l['personnes'][0], 'les coordonnées ne partent que vers qui ouvre la fiche');
        $this->connecter('fgarnier'); // un pôle seulement
        $this->client->request('GET', '/enseignants');
        self::assertResponseStatusCodeSame(403);
    }

    public function testLectureSeuleEtAnneeCloseRefusees(): void
    {
        $this->connecter('adurand');
        self::assertSame(403, $this->champ('cpetit', 'hp', '', 'PETIT C')[0]);
        self::assertSame(403, $this->appel('chercher', ['q' => 'petit'])[0]);
        self::assertSame(403, $this->appel('ajouter', ['personne' => (string) $this->personne('jnoel')->getId()])[0]);
        $this->connecter('dleroy');
        self::assertSame(403, $this->champ('hfournier', 'hp', '', 'X', 'BUT GEA')[0], 'formation d\'un autre département');
        self::assertSame(403, $this->champ('hfournier', 'hp', '', 'X', 'LP Développement web')[0], 'personne hors de la formation');
        $this->annee()->setEtat(EtatAnnee::Close);
        $this->em()->flush();
        [$statut, $r] = $this->champ('cpetit', 'hp', '', 'PETIT C');
        self::assertSame(403, $statut);
        self::assertStringContainsString('close', $r['erreur']);
    }

    public function testChaqueCaseSEnregistreSeuleSansRienEcraser(): void
    {
        $this->connecter('dleroy');
        self::assertSame(200, $this->champ('cpetit', 'dech', '0', '12,5')[0]);
        [$statut, $r] = $this->champ('cpetit', 'dech', '0', '20');
        self::assertSame([409, '12.5', '12,5 h'], [$statut, $r['actuel'], $r['actuelNom']]);
        self::assertStringContainsString('par Damien Leroy', $r['erreur']);
        self::assertSame(200, $this->champ('cpetit', 'motif', '', 'projet')[0]);
        self::assertSame(200, $this->champ('cpetit', 'dech', '12.5', '0')[0]);
        $this->em()->clear();
        self::assertSame([0.0, null], [$this->fiche('cpetit')->getDecharge(), $this->fiche('cpetit')->getMotifDecharge()], 'sans décharge, plus de motif');
        foreach ([['dech', '0', 'douze'], ['dech', '0', '-3'], ['motif', '', 'sans décharge'], ['statut', (string) $this->fiche('cpetit')->getStatut()->getId(), '999'], ['ratt', 'dep-' . $this->fiche('cpetit')->getDepartement()->getId(), 'dep-999'], ['ratt', 'dep-' . $this->fiche('cpetit')->getDepartement()->getId(), 'gere']] as [$c, $avant, $v]) {
            self::assertSame(422, $this->champ('cpetit', $c, $avant, $v)[0], "$c : $v");
        }
        $j = $this->em()->getRepository(Modification::class)->findBy(['objet' => 'per-' . $this->personne('cpetit')->getId()], ['id' => 'ASC']);
        self::assertSame(['décharge', 'motif de la décharge', 'décharge', 'motif de la décharge'], array_map(static fn ($m) => $m->getChamp(), $j));
        self::assertSame('2026-2027', $j[0]->getAnnee()->getCode());
    }

    public function testCodeHyperplanningUnique(): void
    {
        $this->connecter('dleroy');
        self::assertSame(200, $this->champ('cpetit', 'hp', '', 'PETIT C')[0]);
        [$statut, $r] = $this->champ('adurand', 'hp', '', 'petit c');
        self::assertSame(422, $statut);
        self::assertStringContainsString('Camille Petit', $r['erreur']);
        self::assertSame(200, $this->champ('cpetit', 'hp', 'PETIT C', 'Petit C')[0], 'le sien se réécrit');
    }

    public function testStatutDesactiveEtDepartementArchiveNeSontPlusPris(): void
    {
        $s = $this->em()->getRepository(Statut::class)->findOneBy(['nom' => 'Vacataire'])->setDesactive(true);
        $gim = $this->em()->getRepository(Departement::class)->findOneBy(['nom' => 'Département GIM'])->setArchive(true);
        $this->em()->flush();
        $this->connecter('dleroy');
        self::assertSame(422, $this->champ('cpetit', 'statut', (string) $this->fiche('cpetit')->getStatut()->getId(), (string) $s->getId())[0]);
        self::assertSame(422, $this->champ('cpetit', 'ratt', 'dep-' . $this->fiche('cpetit')->getDepartement()->getId(), 'dep-' . $gim->getId())[0]);
        self::assertSame(200, $this->champ('groux', 'dech', '0', '3')[0], 'qui a le statut le garde');
        self::assertSame('Vacataire', $this->fiche('groux')->getStatut()->getNom());
    }

    public function testLesDepartementsSontPrevenus(): void
    {
        $gea = $this->em()->getRepository(Departement::class)->findOneBy(['nom' => 'Département GEA']);
        $gim = $this->em()->getRepository(Departement::class)->findOneBy(['nom' => 'Département GIM']);
        $this->donnerDroit('jnoel', $gea);
        $this->connecter('dleroy');
        self::assertSame([], $this->champ('cpetit', 'dech', '0', '5')[1]['prevenus'], 'son propre département');
        self::assertSame(['Département GEA'], $this->champ('hfournier', 'dech', '0', '5')[1]['prevenus']);
        self::assertSame([], $this->champ('hfournier', 'hp', '', 'FOURNIER H')[1]['prevenus']);
        [$statut, $r] = $this->champ('hfournier', 'ratt', 'dep-' . $gea->getId(), 'dep-' . $gim->getId());
        self::assertSame([200, ['Département GEA', 'Département GIM']], [$statut, $r['prevenus']]);
        self::assertSame([], $r['etat']['avis'], 'les avis vont aux autres départements');
        self::assertSame(3, $this->em()->getRepository(AvisDepartement::class)->count([]));

        $s = static::getContainer()->get(Enseignants::class);
        self::assertSame([], $s->etat($this->personne('ilambert'), $this->annee())['avis'], 'l\'administration ne les lit pas à la place du département');
        $avis = $s->etat($this->personne('jnoel'), $this->annee())['avis'];
        self::assertSame([['rattachement', 'Département GEA', 'Département GIM'], ['décharge', '0 h', '5 h']], array_map(static fn ($a) => [$a['champ'], $a['avant'], $a['apres']], $avis));
        // un autre ne peut pas les marquer lus
        self::assertSame(200, $this->json('/enseignants/avis', ['avis' => implode(',', array_column($avis, 'id'))])[0]);
        self::assertSame(3, $this->em()->getRepository(AvisDepartement::class)->count(['lu' => false]));
        $this->connecter('jnoel');
        [, $r] = $this->json('/enseignants/avis', ['avis' => (string) $avis[0]['id']]);
        self::assertSame(['décharge'], array_column($r['etat']['avis'], 'champ'));
    }

    public function testChercherPuisAjouterSansDonnerDeDroit(): void
    {
        $this->connecter('dleroy');
        [, $r] = $this->appel('chercher', ['q' => 'noel']);
        self::assertSame([[], 1], [$r['personnes'], $r['anciennes']], 'jamais active : comptée, pas montrée');
        [, $r] = $this->appel('chercher', ['q' => 'NOËL', 'anciennes' => '1']);
        self::assertSame(['Noël'], array_column($r['personnes'], 'nom'));
        self::assertSame([], $this->appel('chercher', ['q' => 'n', 'anciennes' => '1'])[1]['personnes'], 'deux lettres au moins');
        [$statut, $r] = $this->appel('ajouter', ['personne' => (string) $r['personnes'][0]['id']]);
        self::assertSame(200, $statut);
        self::assertContains('Noël', array_column($r['etat']['personnes'], 'nom'));
        self::assertFalse(static::getContainer()->get(Droits::class)->aUnAcces($this->personne('jnoel'), $this->annee()), 'aucun droit');
        self::assertCount(1, $this->appel('chercher', ['q' => 'jnoel'])[1]['personnes'], 'active maintenant');
        // retrait : la personne n'a pas de module
        self::assertSame(200, $this->appel('retirer', ['personne' => (string) $this->personne('jnoel')->getId()])[0]);
        self::assertSame(0, $this->em()->getRepository(Intervention::class)->count(['personne' => $this->personne('jnoel')]));
    }

    public function testRetraitRefuseAvecLaListeDesModules(): void
    {
        $this->connecter('dleroy');
        $cpetit = (string) $this->personne('cpetit')->getId();
        [$statut, $r] = $this->appel('retirer', ['personne' => $cpetit]);
        self::assertSame(422, $statut);
        self::assertCount(4, $r['modules']);
        self::assertStringContainsString('4 modules de BUT Informatique', $r['erreur']);
        self::assertSame(['UE2 Programmation web (LP)'], array_column($this->appel('retirer', ['personne' => $cpetit], 'LP Développement web')[1]['modules'], 'nom'));
    }

    public function testCreerUnePersonne(): void
    {
        $this->connecter('dleroy');
        $v = ['nom' => 'Sallaberry', 'prenom' => 'Pierre', 'login' => '', 'rh' => 'RH-20417', 'mail' => 'p.sallaberry@exemple.fr', 'tel' => '', 'hp' => '', 'statut' => $this->id(Statut::class, 'Vacataire'), 'ratt' => 'exterieur'];
        foreach ([['nom' => ''], ['rh' => ''], ['mail' => 'pas une adresse'], ['mail' => 'CPETIT@exemple.fr'], ['login' => 'CPetit']] as $x) {
            self::assertSame(422, $this->appel('creer', $x + $v)[0], json_encode($x));
        }
        self::assertSame('Petit', $this->appel('creer', ['login' => 'CPetit'] + $v)[1]['personnes'][0]['nom'], 'la personne existante est montrée');
        [$statut, $r] = $this->appel('creer', ['nom' => 'Camile', 'prenom' => 'Petit'] + $v);
        self::assertSame([422, true, ['cpetit']], [$statut, $r['doute'], array_column($r['personnes'], 'ident')], 'nom proche, nom et prénom inversés');
        self::assertSame(200, $this->appel('creer', ['nom' => 'Camile', 'prenom' => 'Petit', 'forcer' => '1', 'rh' => 'RH-1', 'mail' => 'autre@exemple.fr'] + $v)[0]);
        [$statut, $r] = $this->appel('creer', $v);
        self::assertSame(200, $statut);
        $p = $this->em()->find(Personne::class, $r['cree']);
        self::assertSame([null, 'RH-20417'], [$p->getLoginCas(), $p->getIdentifiantRh()]);
        $x = $this->em()->getRepository(PersonneAnnee::class)->findOneBy(['personne' => $p]);
        self::assertSame(['Vacataire', GenreRattachement::Exterieur], [$x->getStatut()->getNom(), $x->getRattachement()]);
        self::assertSame(422, $this->appel('creer', ['nom' => 'Autre', 'prenom' => 'Nom', 'rh' => 'rh-20417', 'mail' => 'z@exemple.fr'] + $v)[0], 'identifiant RH sans tenir compte des majuscules');
    }

    public function testUnePersonneSansCompteNeCasseRien(): void
    {
        $this->em()->persist($p = (new Personne(null, 'Pierre', 'Sallaberry'))->setIdentifiantRh('RH-20417'));
        $this->em()->flush();
        $this->client->request('GET', '/connexion');
        self::assertResponseIsSuccessful();
        self::assertStringNotContainsString('Sallaberry', (string) $this->client->getResponse()->getContent());
        $this->connecter('dleroy');
        foreach (['/personnes', "/personnes/{$p->getId()}/droits", '/enseignants', '/modules', '/modules/' . $this->module('Dév web')->getId()] as $url) {
            $this->client->request('GET', $url);
            self::assertResponseIsSuccessful($url);
        }
    }

    public function testLaFiche(): void
    {
        $this->connecter('dleroy');
        $id = (string) $this->personne('cpetit')->getId();
        $avant = ['avant_nom' => 'Petit', 'avant_prenom' => 'Camille', 'avant_login' => 'cpetit', 'avant_rh' => '', 'avant_mail' => 'cpetit@exemple.fr', 'avant_tel' => ''];
        $v = ['personne' => $id, 'nom' => 'Petit', 'prenom' => 'Camille', 'login' => 'cpetit', 'rh' => '', 'mail' => 'cpetit@exemple.fr', 'tel' => '05 00 00 00 00'] + $avant;
        self::assertSame(200, $this->appel('fiche', $v)[0]);
        self::assertSame(422, $this->appel('fiche', ['login' => 'autre'] + $v)[0], 'l\'identifiant CAS ne se modifie pas');
        self::assertSame(422, $this->appel('fiche', ['mail' => 'ADURAND@exemple.fr', 'avant_tel' => '05 00 00 00 00'] + $v)[0]);
        self::assertSame(409, $this->appel('fiche', ['tel' => '06'] + $v)[0], 'téléphone changé entre-temps');
        self::assertSame(200, $this->appel('fiche', ['tel' => '', 'nom' => 'Petit-Roc'] + $v)[0], 'un champ pas touché garde la valeur enregistrée');
        $this->em()->clear();
        self::assertSame(['Petit-Roc', '05 00 00 00 00', 'cpetit'], [$this->personne('cpetit')->getNom(), $this->personne('cpetit')->getTelephone(), $this->personne('cpetit')->getLoginCas()]);
    }

    public function testReprendreLAnneePrecedente(): void
    {
        $this->anneeParDefaut('2027-2028');
        $suivante = $this->annee('2027-2028');
        $this->em()->persist((new PersonneAnnee($this->personne('dleroy'), $suivante))->setDecharge(0)); // déjà saisi : pas de décharge
        $this->em()->flush();
        $this->connecter('ilambert');
        $ids = array_map(fn ($l) => (string) $this->personne($l)->getId(), ['dleroy', 'cpetit']);
        $e = static::getContainer()->get(Enseignants::class)->etat($this->personne('ilambert'), $suivante);
        self::assertCount(8, ((array) $e['absents'])[(int) $this->id(Formation::class, 'BUT Informatique')]);
        self::assertSame(422, $this->appel('reprendre', ['personnes' => $ids[1] . ',' . $this->personne('jnoel')->getId()])[0]);
        self::assertSame(0, $this->em()->getRepository(Intervention::class)->count(['annee' => $this->annee('2027-2028')]), 'tout ou rien');
        [$statut, $r] = $this->appel('reprendre', ['personnes' => implode(',', $ids)]);
        self::assertSame([200, 2], [$statut, $r['repris']]);
        $this->em()->clear();
        $x = $this->fiche('dleroy', '2027-2028');
        self::assertSame([0.0, null, 'Enseignant du second degré', 'Département Informatique'], [$x->getDecharge(), $x->getMotifDecharge(), $x->getStatut()->getNom(), $x->getDepartement()->getNom()], 'ce qui est saisi reste, une décharge à 0 est saisie');
        self::assertSame(96.0, $this->fiche('dleroy')->getDecharge(), 'l\'année précédente ne change pas');
    }

    public function testLEnteteProposeDAbordLaFormation(): void
    {
        $this->connecter('dleroy');
        $m = $this->module('Dév web');
        $e = $this->etat($m);
        $f = array_column($e['autresEnseignants'], 'f', 'complet');
        self::assertTrue($f['Hugo Fournier']);
        self::assertFalse($f['Jeanne Noël'], 'gardée, mais après');
        // choisir quelqu'un d'extérieur l'ajoute à la formation porteuse pour l'année (3.4.4)
        $noel = $this->personne('jnoel')->getId();
        [$statut] = $this->json("/modules/{$m->getId()}/entete", ['version' => $e['versionEntete'], 'identite' => $e['identite'], 'promotions' => array_column($e['promotions'], 'id'), 'types' => $e['types'],
            'enseignants' => [...$e['enseignants'], ['id' => 2000000001, 'personne' => $noel, 't' => []]]]);
        self::assertSame(200, $statut);
        self::assertSame(1, $this->em()->getRepository(Intervention::class)->count(['personne' => $noel, 'annee' => $this->annee(), 'formation' => $m->getFormationPorteuse()]));
    }

    public function testAnneeChangeeDansUnAutreOnglet(): void
    {
        $this->connecter('ilambert');
        $noel = (string) $this->personne('jnoel')->getId();
        $avis = ['avis' => '1'];
        $this->anneeParDefaut('2027-2028'); // la page montre encore 2026-2027
        foreach (['ajouter' => ['personne' => $noel], 'champ' => ['personne' => $noel, 'champ' => 'hp', 'valeur' => 'X'], 'fiche' => ['personne' => $noel], 'retirer' => ['personne' => $noel], 'reprendre' => ['personnes' => $noel], 'creer' => ['nom' => 'X'], 'chercher' => ['q' => 'noel'], 'avis' => $avis] as $quoi => $corps) {
            [$statut, $r] = $this->appel($quoi, $corps + ['annee' => '2026-2027']);
            self::assertSame(409, $statut, $quoi);
            self::assertStringContainsString('2027-2028', $r['erreur']);
        }
        self::assertSame(0, $this->em()->getRepository(Intervention::class)->count(['personne' => $noel]));
        self::assertSame(200, $this->appel('ajouter', ['personne' => $noel, 'annee' => '2027-2028'])[0]);
    }

    public function testLIdentifiantRhResteAQuiOuvreLaFiche(): void
    {
        $but = $this->em()->getRepository(Formation::class)->findOneBy(['nom' => 'BUT Informatique']);
        $this->em()->persist($p = (new Personne(null, 'Pierre', 'Sallaberry'))->setIdentifiantRh('RH-20417'));
        $this->em()->persist(new Intervention($p, $but, $this->annee()));
        $this->em()->flush();
        $s = static::getContainer()->get(Enseignants::class);
        self::assertStringContainsString('RH-20417', json_encode($s->etat($this->personne('dleroy'), $this->annee())));
        self::assertStringNotContainsString('RH-20417', json_encode($s->etat($this->personne('adurand'), $this->annee())));
        $this->connecter('dleroy');
        foreach (['sallab' => 1, 'RH-204' => 0, 'rh-20417' => 1] as $q => $n) {
            $r = $this->appel('chercher', ['q' => $q, 'anciennes' => '1'], 'LP Développement web')[1]['personnes'];
            self::assertCount($n, $r, $q);
            self::assertStringNotContainsString('RH-20417', json_encode($r));
        }
    }

    public function testLeMotifDeDechargeNePartPasAuxLecteurs(): void
    {
        $s = static::getContainer()->get(Enseignants::class);
        $leroy = fn (string $login) => array_column($s->etat($this->personne($login), $this->annee())['personnes'], null, 'ident')['dleroy'];
        self::assertSame('responsabilité du département', $leroy('dleroy')['motif']);
        self::assertArrayNotHasKey('motif', $leroy('adurand'));
        self::assertSame('96', $leroy('adurand')['dech'], 'les heures restent');
        self::assertStringNotContainsString('responsabilité', json_encode($s->etat($this->personne('adurand'), $this->annee()), \JSON_UNESCAPED_UNICODE));
        // modification sur le département de rattachement seulement, la formation étant en lecture
        $gim = $this->em()->getRepository(Departement::class)->findOneBy(['nom' => 'Département GIM']);
        $this->fiche('dleroy')->setDepartement($gim);
        $this->donnerDroit('adurand', $gim);
        static::getContainer()->get(Droits::class)->oublier();
        self::assertSame('responsabilité du département', $leroy('adurand')['motif']);
        // responsable désigné, sans la modification : l'avis ne donne pas le motif
        $gim->setResponsable($this->personne('emoreau'));
        $this->em()->flush();
        $this->connecter('dleroy');
        // rattaché à GIM : qui n'a que la formation ne lit, ne change ni n'obtient le motif en prenant la personne dans son département
        [$statut, $r] = $this->champ('dleroy', 'motif', '', 'raison privée');
        self::assertSame(403, $statut);
        self::assertStringNotContainsString('responsabilité du département', json_encode($r, \JSON_UNESCAPED_UNICODE));
        $info = $this->em()->getRepository(Departement::class)->findOneBy(['nom' => 'Département Informatique']);
        self::assertSame(422, $this->champ('dleroy', 'ratt', 'dep-' . $gim->getId(), 'dep-' . $info->getId())[0]);
        self::assertSame(200, $this->champ('dleroy', 'dech', '96', '0')[0]);
        $s = static::getContainer()->get(Enseignants::class);
        $avis = fn (string $login) => array_map(static fn ($x) => [$x['avant'], $x['apres']], $s->etat($this->personne($login), $this->annee())['avis']);
        self::assertSame([['96 h', '0 h']], $avis('emoreau'));
        self::assertSame([['96 h, responsabilité du département', '0 h']], $avis('adurand'));
    }

    public function testLesEcransDesDroitsNEnvoientAucuneCoordonnee(): void
    {
        $p = $this->personne('cpetit')->setTelephone('05 11 22 33 44')->setIdentifiantRh('RH-777')->setCodeHyperplanning('HP-PETIT');
        $this->em()->flush();
        $id = $p->getId();
        $this->connecter('dleroy');
        foreach (['/personnes', "/personnes/$id/droits"] as $url) {
            $this->client->request('GET', $url);
            self::assertResponseIsSuccessful();
            $html = (string) $this->client->getResponse()->getContent();
            self::assertStringContainsString('Petit', $html);
            foreach (['05 11 22 33 44', 'RH-777', 'HP-PETIT', '@exemple.fr', 'responsabilité du département'] as $x) {
                self::assertStringNotContainsString($x, $html, $url);
            }
        }
    }

    /** Prendre dans sa formation quelqu'un d'un autre département ne donne pas ses données RH, et ce département le sait. */
    public function testAjouterNeDonnePasLesDonneesRh(): void
    {
        $gea = $this->em()->getRepository(Departement::class)->findOneBy(['nom' => 'Département GEA']);
        $lp = 'LP Développement web';
        $this->personne('hfournier')->setIdentifiantRh('RH-555');
        $this->fiche('hfournier')->setDecharge(12)->setMotifDecharge('raison privée');
        $this->em()->flush();
        $this->donnerDroit('jnoel', $gea);
        $this->connecter('dleroy');
        $id = (string) $this->personne('hfournier')->getId();
        [$statut, $r] = $this->appel('ajouter', ['personne' => $id], $lp);
        self::assertSame(200, $statut);
        self::assertStringNotContainsString('RH-555', json_encode($r));
        self::assertStringNotContainsString('raison privée', json_encode($r, \JSON_UNESCAPED_UNICODE));
        [$statut] = $this->appel('fiche', ['personne' => $id, 'nom' => 'Fournier', 'avant_nom' => 'Fournier', 'tel' => '05 00 00 00 00', 'avant_tel' => '', 'rh' => 'RH-1', 'avant_rh' => ''], $lp);
        self::assertSame(200, $statut);
        $this->em()->clear();
        self::assertSame(['05 00 00 00 00', 'RH-555'], [$this->personne('hfournier')->getTelephone(), $this->personne('hfournier')->getIdentifiantRh()]);
        $etat = static::getContainer()->get(Enseignants::class)->etat($this->personne('jnoel'), $this->annee());
        self::assertSame(['téléphone', 'formations'], array_column($etat['avis'], 'champ'));
    }
}
