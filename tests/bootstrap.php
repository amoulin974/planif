<?php

use Symfony\Component\Dotenv\Dotenv;

require dirname(__DIR__) . '/vendor/autoload.php';

$_SERVER['APP_ENV'] = $_ENV['APP_ENV'] = 'test';
(new Dotenv())->bootEnv(dirname(__DIR__) . '/.env');

// Base de démonstration construite une fois ; chaque test repart d'une copie (AvecDonneesDeDemo::repartirDeLaDemo)
$racine = dirname(__DIR__);
@unlink($racine . '/var/test.sqlite');
foreach (['doctrine:schema:create', 'app:donnees-demo --oui'] as $commande) {
    passthru(sprintf('%s %s/bin/console %s --env=test --quiet', escapeshellarg(PHP_BINARY), escapeshellarg($racine), $commande), $code);
    if (0 !== $code) {
        fwrite(STDERR, "Échec de « $commande » : base de test non construite.\n");
        exit(1);
    }
}
copy($racine . '/var/test.sqlite', $racine . '/var/test-modele.sqlite');
// le conteneur est recompilé dans le processus des tests, avec les outils de test (client HTTP de test)
(new Symfony\Component\Filesystem\Filesystem())->remove($racine . '/var/cache/test');
