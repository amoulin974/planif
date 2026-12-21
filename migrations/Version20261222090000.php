<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Colonne « À pourvoir » d'un module (3.5.11) : enseignant à trouver, distinct de « Autonomie » (3.5.3).
 */
final class Version20261222090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Enseignant du module : colonne à pourvoir';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE enseignant_module ADD a_pourvoir TINYINT(1) DEFAULT 0 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE enseignant_module DROP a_pourvoir');
    }
}
