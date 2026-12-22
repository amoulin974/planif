<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Droits donnés (0.3.1, 0.3.2) : table des affectations, une colonne par niveau du nœud et une seule renseignée ;
 * responsable désigné d'un département (0.3.8, rôle de contact).
 */
final class Version20261222150000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Droits donnés (affectations) et responsable de département';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE affectation (id INT AUTO_INCREMENT NOT NULL, debut DATE NOT NULL, fin DATE DEFAULT NULL, domaine VARCHAR(20) NOT NULL, modification TINYINT NOT NULL, composante_id INT DEFAULT NULL, departement_id INT DEFAULT NULL, formation_id INT DEFAULT NULL, pole_id INT DEFAULT NULL, module_id INT DEFAULT NULL, personne_id INT NOT NULL, annee_id INT NOT NULL, attribuee_par_id INT NOT NULL, INDEX IDX_F4DD61D3A21BD112543EC5F078AF0ACC (personne_id, annee_id, domaine), INDEX IDX_F4DD61D3AC12F1AD (composante_id), INDEX IDX_F4DD61D3CCF9E01E (departement_id), INDEX IDX_F4DD61D35200282E (formation_id), INDEX IDX_F4DD61D3419C3385 (pole_id), INDEX IDX_F4DD61D3AFC2B591 (module_id), INDEX IDX_F4DD61D3A21BD112 (personne_id), INDEX IDX_F4DD61D3543EC5F0 (annee_id), INDEX IDX_F4DD61D3DFDEFEC2 (attribuee_par_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('ALTER TABLE affectation ADD CONSTRAINT FK_F4DD61D3AC12F1AD FOREIGN KEY (composante_id) REFERENCES composante (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE affectation ADD CONSTRAINT FK_F4DD61D3CCF9E01E FOREIGN KEY (departement_id) REFERENCES departement (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE affectation ADD CONSTRAINT FK_F4DD61D35200282E FOREIGN KEY (formation_id) REFERENCES formation (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE affectation ADD CONSTRAINT FK_F4DD61D3419C3385 FOREIGN KEY (pole_id) REFERENCES pole (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE affectation ADD CONSTRAINT FK_F4DD61D3AFC2B591 FOREIGN KEY (module_id) REFERENCES module (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE affectation ADD CONSTRAINT FK_F4DD61D3A21BD112 FOREIGN KEY (personne_id) REFERENCES personne (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE affectation ADD CONSTRAINT FK_F4DD61D3543EC5F0 FOREIGN KEY (annee_id) REFERENCES annee (id)');
        $this->addSql('ALTER TABLE affectation ADD CONSTRAINT FK_F4DD61D3DFDEFEC2 FOREIGN KEY (attribuee_par_id) REFERENCES personne (id)');
        $this->addSql('ALTER TABLE departement ADD responsable_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE departement ADD CONSTRAINT FK_C1765B6353C59D72 FOREIGN KEY (responsable_id) REFERENCES personne (id) ON DELETE SET NULL');
        $this->addSql('CREATE INDEX IDX_C1765B6353C59D72 ON departement (responsable_id)');
        // une seule des cinq colonnes du nœud est renseignée (décidé le 21/12/2026)
        $this->addSql('ALTER TABLE affectation ADD CONSTRAINT affectation_un_seul_noeud CHECK ((composante_id IS NOT NULL) + (departement_id IS NOT NULL) + (formation_id IS NOT NULL) + (pole_id IS NOT NULL) + (module_id IS NOT NULL) = 1)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE departement DROP FOREIGN KEY FK_C1765B6353C59D72');
        $this->addSql('DROP INDEX IDX_C1765B6353C59D72 ON departement');
        $this->addSql('ALTER TABLE departement DROP responsable_id');
        $this->addSql('DROP TABLE affectation');
    }
}
