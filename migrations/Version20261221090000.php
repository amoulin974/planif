<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Parcours d'une promotion, pour le filtre de la liste des modules (3.1.1). */
final class Version20261221090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Promotion : parcours';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE promotion ADD parcours VARCHAR(10) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE promotion DROP parcours');
    }
}
