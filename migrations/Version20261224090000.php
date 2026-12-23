<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Itération 3, lot 1 : formations (type, codes), archivage, rattachement des années passées, journal des modifications. */
final class Version20261224090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Formations : type et codes ; archivage ; rattachement des années passées ; journal des modifications';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE modification (id INT AUTO_INCREMENT NOT NULL, date DATETIME NOT NULL, objet VARCHAR(40) NOT NULL, nom_objet VARCHAR(150) NOT NULL, champ VARCHAR(60) NOT NULL, avant LONGTEXT DEFAULT NULL, apres LONGTEXT DEFAULT NULL, auteur_id INT DEFAULT NULL, annee_id INT DEFAULT NULL, INDEX IDX_EF6425D246CD4C382F61E0AD (objet, champ), INDEX IDX_EF6425D260BB6FE6 (auteur_id), INDEX IDX_EF6425D2543EC5F0 (annee_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE rattachement_passe (id INT AUTO_INCREMENT NOT NULL, formation_id INT NOT NULL, annee_id INT NOT NULL, composante_id INT NOT NULL, departement_id INT DEFAULT NULL, UNIQUE INDEX UNIQ_72E3BA235200282E543EC5F0 (formation_id, annee_id), INDEX IDX_72E3BA235200282E (formation_id), INDEX IDX_72E3BA23543EC5F0 (annee_id), INDEX IDX_72E3BA23AC12F1AD (composante_id), INDEX IDX_72E3BA23CCF9E01E (departement_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE modification ADD CONSTRAINT FK_EF6425D260BB6FE6 FOREIGN KEY (auteur_id) REFERENCES personne (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE modification ADD CONSTRAINT FK_EF6425D2543EC5F0 FOREIGN KEY (annee_id) REFERENCES annee (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE rattachement_passe ADD CONSTRAINT FK_72E3BA235200282E FOREIGN KEY (formation_id) REFERENCES formation (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE rattachement_passe ADD CONSTRAINT FK_72E3BA23543EC5F0 FOREIGN KEY (annee_id) REFERENCES annee (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE rattachement_passe ADD CONSTRAINT FK_72E3BA23AC12F1AD FOREIGN KEY (composante_id) REFERENCES composante (id)');
        $this->addSql('ALTER TABLE rattachement_passe ADD CONSTRAINT FK_72E3BA23CCF9E01E FOREIGN KEY (departement_id) REFERENCES departement (id)');
        $this->addSql('ALTER TABLE departement ADD archive TINYINT(1) DEFAULT 0 NOT NULL');
        $this->addSql('ALTER TABLE departement CHANGE archive archive TINYINT(1) NOT NULL');
        $this->addSql('ALTER TABLE composante ADD archive TINYINT(1) DEFAULT 0 NOT NULL');
        $this->addSql('ALTER TABLE composante CHANGE archive archive TINYINT(1) NOT NULL');
        // formations déjà en base : type déduit du nom, à vérifier sur l'écran
        $this->addSql("ALTER TABLE formation ADD type VARCHAR(30) DEFAULT 'Autre' NOT NULL, ADD code_diplome VARCHAR(20) DEFAULT NULL, ADD code_hyperplanning VARCHAR(30) DEFAULT NULL");
        $this->addSql("UPDATE formation SET type = 'BUT' WHERE nom LIKE 'BUT %'");
        $this->addSql("UPDATE formation SET type = 'Licence professionnelle' WHERE nom LIKE 'LP %' OR nom LIKE 'Licence pro%'");
        $this->addSql("UPDATE formation SET type = 'DU' WHERE nom LIKE 'DU %'");
        $this->addSql('ALTER TABLE formation CHANGE type type VARCHAR(30) NOT NULL');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_404021BFD3EB09D2 ON formation (code_diplome)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE modification');
        $this->addSql('DROP TABLE rattachement_passe');
        $this->addSql('ALTER TABLE departement DROP archive');
        $this->addSql('ALTER TABLE composante DROP archive');
        $this->addSql('DROP INDEX UNIQ_404021BFD3EB09D2 ON formation');
        $this->addSql('ALTER TABLE formation DROP type, DROP code_diplome, DROP code_hyperplanning');
    }
}
