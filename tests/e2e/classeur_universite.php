<?php

// Classeur fictif de l'université pour les tests de l'écran : php tests/e2e/classeur_universite.php fichier.xlsx
require dirname(__DIR__, 2) . '/vendor/autoload.php';
require_once dirname(__DIR__) . '/ClasseurUniversite.php';

file_put_contents($argv[1], App\Tests\ClasseurUniversite::contenu());
