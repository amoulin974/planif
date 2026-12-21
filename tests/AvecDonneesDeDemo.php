<?php

namespace App\Tests;

use App\Entity\Module;
use App\Entity\Personne;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Chaque test repart des données de démonstration (personnes et modules fictifs) et appelle l'application comme le navigateur :
 * connexion d'une personne, requêtes JSON avec le jeton dans l'en-tête X-Jeton.
 */
abstract class AvecDonneesDeDemo extends WebTestCase
{
    protected KernelBrowser $client;

    protected function setUp(): void
    {
        $racine = dirname(__DIR__);
        copy($racine . '/var/test-modele.sqlite', $racine . '/var/test.sqlite');
        $this->client = static::createClient();
    }

    protected function em(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }

    protected function personne(string $login): Personne
    {
        return $this->em()->getRepository(Personne::class)->findOneBy(['loginCas' => $login]);
    }

    protected function connecter(string $login): void
    {
        $this->client->loginUser($this->personne($login));
    }

    protected function module(string $nomUsuel): Module
    {
        return $this->em()->getRepository(Module::class)->findOneBy(['nomUsuel' => $nomUsuel]);
    }

    /** Jeton : la valeur que donne csrf_token('module'), jetons sans session (config/packages/csrf.yaml), vérifiés avec l'origine.
     * @return array{0: int, 1: mixed} statut et réponse décodée */
    protected function json(string $url, array $corps, string $jeton = 'csrf-token'): array
    {
        $this->client->request('POST', $url, server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_JETON' => $jeton,
            'HTTP_ORIGIN' => 'http://localhost',
        ], content: json_encode($corps, JSON_THROW_ON_ERROR));

        return [$this->client->getResponse()->getStatusCode(), json_decode((string) $this->client->getResponse()->getContent(), true)];
    }

    /** État de l'écran d'un module, tel que le navigateur le reçoit */
    protected function etat(Module $m): array
    {
        [$statut, $e] = $this->json("/modules/{$m->getId()}/etat", ['actif' => null]);
        self::assertSame(200, $statut);

        return $e;
    }

    /** Identifiants navigateur : « Autonomie » vaut 0, « À pourvoir » -1 */
    protected function idEnseignant(array $etat, string $nom): int
    {
        foreach ($etat['enseignants'] as $e) {
            if ($e['nom'] === $nom) {
                return $e['id'];
            }
        }
        self::fail("Enseignant $nom absent");
    }

    protected function idType(array $etat, string $type, float $duree, ?string $decoupage = null): int
    {
        foreach ($etat['types'] as $t) {
            if ($t['type'] === $type && (float) $t['duree'] === $duree && (!$decoupage || \in_array($decoupage, $t['dec'], true))) {
                return $t['id'];
            }
        }
        self::fail("Type $type $duree h absent");
    }
}
