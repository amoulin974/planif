<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Connexion locale (tant que le CAS n'est pas joignable) : empreinte du mot de passe. */
final class Version20261222190000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Personne : mot de passe du compte local';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE personne ADD mot_de_passe VARCHAR(255) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE personne DROP mot_de_passe');
    }
}
