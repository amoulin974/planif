<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Saisie d'un module : version de l'entête (T1), formation de chaque élément de maquette (heures comptées par élément, 3.6.1)
 * et présence des personnes sur l'écran d'un module.
 */
final class Version20261221120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return "Module : version de l'entête ; élément : formation ; présence";
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE module ADD version_entete INT DEFAULT 1 NOT NULL');
        $this->addSql('ALTER TABLE element_maquette ADD formation_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE element_maquette ADD CONSTRAINT FK_B73B0CBC5200282E FOREIGN KEY (formation_id) REFERENCES formation (id)');
        $this->addSql('CREATE INDEX IDX_B73B0CBC5200282E ON element_maquette (formation_id)');
        $this->addSql('CREATE TABLE presence (id INT AUTO_INCREMENT NOT NULL, vu_le DATETIME NOT NULL, cle VARCHAR(40) DEFAULT NULL, module_id INT NOT NULL, personne_id INT NOT NULL, UNIQUE INDEX UNIQ_6977C7A5AFC2B591A21BD112 (module_id, personne_id), INDEX IDX_6977C7A5AFC2B591 (module_id), INDEX IDX_6977C7A5A21BD112 (personne_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE presence ADD CONSTRAINT FK_6977C7A5AFC2B591 FOREIGN KEY (module_id) REFERENCES module (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE presence ADD CONSTRAINT FK_6977C7A5A21BD112 FOREIGN KEY (personne_id) REFERENCES personne (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE presence');
        $this->addSql('ALTER TABLE element_maquette DROP FOREIGN KEY FK_B73B0CBC5200282E');
        $this->addSql('DROP INDEX IDX_B73B0CBC5200282E ON element_maquette');
        $this->addSql('ALTER TABLE element_maquette DROP formation_id');
        $this->addSql('ALTER TABLE module DROP version_entete');
    }
}
