<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Itération 1 : organisation, promotions et découpages en groupes, modules, types de séance, grille. */
final class Version20261218160000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Itération 1 : schéma initial';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE module (id INT AUTO_INCREMENT NOT NULL, couleur VARCHAR(7) DEFAULT NULL, hors_presence TINYINT NOT NULL, nom_usuel VARCHAR(60) NOT NULL, nom_emploi_du_temps VARCHAR(60) NOT NULL, pole_id INT DEFAULT NULL, annee_id INT NOT NULL, formation_porteuse_id INT NOT NULL, INDEX IDX_C242628419C3385 (pole_id), INDEX IDX_C242628543EC5F0 (annee_id), INDEX IDX_C242628B510963C (formation_porteuse_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE module_promotion (module_id INT NOT NULL, promotion_id INT NOT NULL, INDEX IDX_9B7C6219AFC2B591 (module_id), INDEX IDX_9B7C6219139DF194 (promotion_id), PRIMARY KEY (module_id, promotion_id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE semaine_module (id INT AUTO_INCREMENT NOT NULL, remarque_planification LONGTEXT DEFAULT NULL, remarque_pedagogique LONGTEXT DEFAULT NULL, cm_avant_td TINYINT NOT NULL, td_avant_tp TINYINT NOT NULL, lundi DATE NOT NULL, module_id INT NOT NULL, UNIQUE INDEX UNIQ_3AED678CAFC2B591B1B7AC8A (module_id, lundi), INDEX IDX_3AED678CAFC2B591 (module_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE module_element (id INT AUTO_INCREMENT NOT NULL, code_apogee VARCHAR(20) NOT NULL, module_id INT NOT NULL, element_id INT NOT NULL, UNIQUE INDEX UNIQ_EA3B6020AFC2B5911F1F2A24 (module_id, element_id), INDEX IDX_EA3B6020AFC2B591 (module_id), INDEX IDX_EA3B60201F1F2A24 (element_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE groupe (id INT AUTO_INCREMENT NOT NULL, effectif INT DEFAULT NULL, identifiants_hyperplanning JSON NOT NULL, libelle VARCHAR(30) NOT NULL, rang INT NOT NULL, decoupage_id INT NOT NULL, UNIQUE INDEX UNIQ_4B98C21BD92790AA4D60759 (decoupage_id, libelle), INDEX IDX_4B98C21BD92790A (decoupage_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE pole (id INT AUTO_INCREMENT NOT NULL, nom VARCHAR(80) NOT NULL, formation_id INT NOT NULL, INDEX IDX_FD6042E15200282E (formation_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE filtre_liste (id INT AUTO_INCREMENT NOT NULL, valeurs JSON NOT NULL, page VARCHAR(40) NOT NULL, personne_id INT NOT NULL, UNIQUE INDEX UNIQ_1444379A21BD112140AB620 (personne_id, page), INDEX IDX_1444379A21BD112 (personne_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE promotion (id INT AUTO_INCREMENT NOT NULL, code_hyperplanning VARCHAR(30) DEFAULT NULL, etat VARCHAR(255) NOT NULL, volume_maximal NUMERIC(5, 1) NOT NULL, effectif INT NOT NULL, nom_court VARCHAR(30) NOT NULL, libelle VARCHAR(120) NOT NULL, annee_id INT NOT NULL, formation_id INT NOT NULL, INDEX IDX_C11D7DD1543EC5F0 (annee_id), INDEX IDX_C11D7DD15200282E (formation_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE element_maquette (id INT AUTO_INCREMENT NOT NULL, heures JSON NOT NULL, codes_apogee JSON NOT NULL, maquette VARCHAR(120) NOT NULL, code VARCHAR(20) NOT NULL, libelle VARCHAR(150) NOT NULL, nature VARCHAR(255) NOT NULL, PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE enseignant_module (id INT AUTO_INCREMENT NOT NULL, rang INT NOT NULL, module_id INT NOT NULL, personne_id INT DEFAULT NULL, INDEX IDX_75D33C4AAFC2B591 (module_id), INDEX IDX_75D33C4AA21BD112 (personne_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE enseignant_module_type (enseignant_module_id INT NOT NULL, type_seance_id INT NOT NULL, INDEX IDX_A4C22619776537C2 (enseignant_module_id), INDEX IDX_A4C2261957BF3B84 (type_seance_id), PRIMARY KEY (enseignant_module_id, type_seance_id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE decoupage (id INT AUTO_INCREMENT NOT NULL, nom VARCHAR(40) NOT NULL, nature VARCHAR(255) NOT NULL, rang INT NOT NULL, promotion_id INT NOT NULL, UNIQUE INDEX UNIQ_380D87AD139DF1946C6E55B5 (promotion_id, nom), INDEX IDX_380D87AD139DF194 (promotion_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE type_seance_decoupage (id INT AUTO_INCREMENT NOT NULL, type_seance_id INT NOT NULL, promotion_id INT NOT NULL, decoupage_id INT NOT NULL, UNIQUE INDEX UNIQ_31A0449257BF3B84139DF194 (type_seance_id, promotion_id), INDEX IDX_31A0449257BF3B84 (type_seance_id), INDEX IDX_31A04492139DF194 (promotion_id), INDEX IDX_31A04492BD92790A (decoupage_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE personne (id INT AUTO_INCREMENT NOT NULL, courriel VARCHAR(120) DEFAULT NULL, administrateur TINYINT NOT NULL, derniere_connexion DATETIME DEFAULT NULL, login_cas VARCHAR(50) NOT NULL, prenom VARCHAR(80) NOT NULL, nom VARCHAR(80) NOT NULL, UNIQUE INDEX UNIQ_FCEC9EF7E682131 (login_cas), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE case_seance (id INT AUTO_INCREMENT NOT NULL, nombre NUMERIC(5, 1) NOT NULL, evaluation TINYINT NOT NULL, groupes JSON DEFAULT NULL, version INT DEFAULT 1 NOT NULL, modifiee_le DATETIME NOT NULL, lundi DATE NOT NULL, salle_id INT DEFAULT NULL, modifiee_par_id INT DEFAULT NULL, enseignant_id INT NOT NULL, type_seance_id INT NOT NULL, UNIQUE INDEX UNIQ_7693BAA7E455FCC057BF3B84B1B7AC8A (enseignant_id, type_seance_id, lundi), INDEX IDX_7693BAA7DC304035 (salle_id), INDEX IDX_7693BAA7F1AC4E24 (modifiee_par_id), INDEX IDX_7693BAA7E455FCC0 (enseignant_id), INDEX IDX_7693BAA757BF3B84 (type_seance_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE annee (id INT AUTO_INCREMENT NOT NULL, code VARCHAR(9) NOT NULL, par_defaut TINYINT NOT NULL, UNIQUE INDEX UNIQ_DE92C5CF77153098 (code), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE type_salle (id INT AUTO_INCREMENT NOT NULL, nom VARCHAR(40) NOT NULL, nom_court VARCHAR(10) NOT NULL, code_hyperplanning VARCHAR(30) DEFAULT NULL, rang INT NOT NULL, PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE departement (id INT AUTO_INCREMENT NOT NULL, nom VARCHAR(120) NOT NULL, composante_id INT NOT NULL, INDEX IDX_C1765B63AC12F1AD (composante_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE composante (id INT AUTO_INCREMENT NOT NULL, nom VARCHAR(120) NOT NULL, filtre_mes_modules_par_defaut TINYINT NOT NULL, afficher_salles_par_defaut TINYINT NOT NULL, afficher_remarques_pedagogiques_par_defaut TINYINT NOT NULL, PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE formation (id INT AUTO_INCREMENT NOT NULL, nom VARCHAR(120) NOT NULL, composante_id INT NOT NULL, departement_id INT DEFAULT NULL, INDEX IDX_404021BFAC12F1AD (composante_id), INDEX IDX_404021BFCCF9E01E (departement_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE type_seance (id INT AUTO_INCREMENT NOT NULL, reunir_promotions TINYINT NOT NULL, nature VARCHAR(255) NOT NULL, duree NUMERIC(4, 2) NOT NULL, rang INT NOT NULL, module_id INT NOT NULL, salle_par_defaut_id INT NOT NULL, INDEX IDX_FCAA9636AFC2B591 (module_id), INDEX IDX_FCAA963668C68047 (salle_par_defaut_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE semaine_promotion (id INT AUTO_INCREMENT NOT NULL, plafond NUMERIC(5, 1) DEFAULT NULL, lundi DATE NOT NULL, cours TINYINT NOT NULL, note VARCHAR(120) DEFAULT NULL, promotion_id INT NOT NULL, UNIQUE INDEX UNIQ_14B68C0B139DF194B1B7AC8A (promotion_id, lundi), INDEX IDX_14B68C0B139DF194 (promotion_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE module ADD CONSTRAINT FK_C242628419C3385 FOREIGN KEY (pole_id) REFERENCES pole (id)');
        $this->addSql('ALTER TABLE module ADD CONSTRAINT FK_C242628543EC5F0 FOREIGN KEY (annee_id) REFERENCES annee (id)');
        $this->addSql('ALTER TABLE module ADD CONSTRAINT FK_C242628B510963C FOREIGN KEY (formation_porteuse_id) REFERENCES formation (id)');
        $this->addSql('ALTER TABLE module_promotion ADD CONSTRAINT FK_9B7C6219AFC2B591 FOREIGN KEY (module_id) REFERENCES module (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE module_promotion ADD CONSTRAINT FK_9B7C6219139DF194 FOREIGN KEY (promotion_id) REFERENCES promotion (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE semaine_module ADD CONSTRAINT FK_3AED678CAFC2B591 FOREIGN KEY (module_id) REFERENCES module (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE module_element ADD CONSTRAINT FK_EA3B6020AFC2B591 FOREIGN KEY (module_id) REFERENCES module (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE module_element ADD CONSTRAINT FK_EA3B60201F1F2A24 FOREIGN KEY (element_id) REFERENCES element_maquette (id)');
        $this->addSql('ALTER TABLE groupe ADD CONSTRAINT FK_4B98C21BD92790A FOREIGN KEY (decoupage_id) REFERENCES decoupage (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE pole ADD CONSTRAINT FK_FD6042E15200282E FOREIGN KEY (formation_id) REFERENCES formation (id)');
        $this->addSql('ALTER TABLE filtre_liste ADD CONSTRAINT FK_1444379A21BD112 FOREIGN KEY (personne_id) REFERENCES personne (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE promotion ADD CONSTRAINT FK_C11D7DD1543EC5F0 FOREIGN KEY (annee_id) REFERENCES annee (id)');
        $this->addSql('ALTER TABLE promotion ADD CONSTRAINT FK_C11D7DD15200282E FOREIGN KEY (formation_id) REFERENCES formation (id)');
        $this->addSql('ALTER TABLE enseignant_module ADD CONSTRAINT FK_75D33C4AAFC2B591 FOREIGN KEY (module_id) REFERENCES module (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE enseignant_module ADD CONSTRAINT FK_75D33C4AA21BD112 FOREIGN KEY (personne_id) REFERENCES personne (id)');
        $this->addSql('ALTER TABLE enseignant_module_type ADD CONSTRAINT FK_A4C22619776537C2 FOREIGN KEY (enseignant_module_id) REFERENCES enseignant_module (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE enseignant_module_type ADD CONSTRAINT FK_A4C2261957BF3B84 FOREIGN KEY (type_seance_id) REFERENCES type_seance (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE decoupage ADD CONSTRAINT FK_380D87AD139DF194 FOREIGN KEY (promotion_id) REFERENCES promotion (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE type_seance_decoupage ADD CONSTRAINT FK_31A0449257BF3B84 FOREIGN KEY (type_seance_id) REFERENCES type_seance (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE type_seance_decoupage ADD CONSTRAINT FK_31A04492139DF194 FOREIGN KEY (promotion_id) REFERENCES promotion (id)');
        $this->addSql('ALTER TABLE type_seance_decoupage ADD CONSTRAINT FK_31A04492BD92790A FOREIGN KEY (decoupage_id) REFERENCES decoupage (id)');
        $this->addSql('ALTER TABLE case_seance ADD CONSTRAINT FK_7693BAA7DC304035 FOREIGN KEY (salle_id) REFERENCES type_salle (id)');
        $this->addSql('ALTER TABLE case_seance ADD CONSTRAINT FK_7693BAA7F1AC4E24 FOREIGN KEY (modifiee_par_id) REFERENCES personne (id)');
        $this->addSql('ALTER TABLE case_seance ADD CONSTRAINT FK_7693BAA7E455FCC0 FOREIGN KEY (enseignant_id) REFERENCES enseignant_module (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE case_seance ADD CONSTRAINT FK_7693BAA757BF3B84 FOREIGN KEY (type_seance_id) REFERENCES type_seance (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE departement ADD CONSTRAINT FK_C1765B63AC12F1AD FOREIGN KEY (composante_id) REFERENCES composante (id)');
        $this->addSql('ALTER TABLE formation ADD CONSTRAINT FK_404021BFAC12F1AD FOREIGN KEY (composante_id) REFERENCES composante (id)');
        $this->addSql('ALTER TABLE formation ADD CONSTRAINT FK_404021BFCCF9E01E FOREIGN KEY (departement_id) REFERENCES departement (id)');
        $this->addSql('ALTER TABLE type_seance ADD CONSTRAINT FK_FCAA9636AFC2B591 FOREIGN KEY (module_id) REFERENCES module (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE type_seance ADD CONSTRAINT FK_FCAA963668C68047 FOREIGN KEY (salle_par_defaut_id) REFERENCES type_salle (id)');
        $this->addSql('ALTER TABLE semaine_promotion ADD CONSTRAINT FK_14B68C0B139DF194 FOREIGN KEY (promotion_id) REFERENCES promotion (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE module DROP FOREIGN KEY FK_C242628419C3385');
        $this->addSql('ALTER TABLE module DROP FOREIGN KEY FK_C242628543EC5F0');
        $this->addSql('ALTER TABLE module DROP FOREIGN KEY FK_C242628B510963C');
        $this->addSql('ALTER TABLE module_promotion DROP FOREIGN KEY FK_9B7C6219AFC2B591');
        $this->addSql('ALTER TABLE module_promotion DROP FOREIGN KEY FK_9B7C6219139DF194');
        $this->addSql('ALTER TABLE semaine_module DROP FOREIGN KEY FK_3AED678CAFC2B591');
        $this->addSql('ALTER TABLE module_element DROP FOREIGN KEY FK_EA3B6020AFC2B591');
        $this->addSql('ALTER TABLE module_element DROP FOREIGN KEY FK_EA3B60201F1F2A24');
        $this->addSql('ALTER TABLE groupe DROP FOREIGN KEY FK_4B98C21BD92790A');
        $this->addSql('ALTER TABLE pole DROP FOREIGN KEY FK_FD6042E15200282E');
        $this->addSql('ALTER TABLE filtre_liste DROP FOREIGN KEY FK_1444379A21BD112');
        $this->addSql('ALTER TABLE promotion DROP FOREIGN KEY FK_C11D7DD1543EC5F0');
        $this->addSql('ALTER TABLE promotion DROP FOREIGN KEY FK_C11D7DD15200282E');
        $this->addSql('ALTER TABLE enseignant_module DROP FOREIGN KEY FK_75D33C4AAFC2B591');
        $this->addSql('ALTER TABLE enseignant_module DROP FOREIGN KEY FK_75D33C4AA21BD112');
        $this->addSql('ALTER TABLE enseignant_module_type DROP FOREIGN KEY FK_A4C22619776537C2');
        $this->addSql('ALTER TABLE enseignant_module_type DROP FOREIGN KEY FK_A4C2261957BF3B84');
        $this->addSql('ALTER TABLE decoupage DROP FOREIGN KEY FK_380D87AD139DF194');
        $this->addSql('ALTER TABLE type_seance_decoupage DROP FOREIGN KEY FK_31A0449257BF3B84');
        $this->addSql('ALTER TABLE type_seance_decoupage DROP FOREIGN KEY FK_31A04492139DF194');
        $this->addSql('ALTER TABLE type_seance_decoupage DROP FOREIGN KEY FK_31A04492BD92790A');
        $this->addSql('ALTER TABLE case_seance DROP FOREIGN KEY FK_7693BAA7DC304035');
        $this->addSql('ALTER TABLE case_seance DROP FOREIGN KEY FK_7693BAA7F1AC4E24');
        $this->addSql('ALTER TABLE case_seance DROP FOREIGN KEY FK_7693BAA7E455FCC0');
        $this->addSql('ALTER TABLE case_seance DROP FOREIGN KEY FK_7693BAA757BF3B84');
        $this->addSql('ALTER TABLE departement DROP FOREIGN KEY FK_C1765B63AC12F1AD');
        $this->addSql('ALTER TABLE formation DROP FOREIGN KEY FK_404021BFAC12F1AD');
        $this->addSql('ALTER TABLE formation DROP FOREIGN KEY FK_404021BFCCF9E01E');
        $this->addSql('ALTER TABLE type_seance DROP FOREIGN KEY FK_FCAA9636AFC2B591');
        $this->addSql('ALTER TABLE type_seance DROP FOREIGN KEY FK_FCAA963668C68047');
        $this->addSql('ALTER TABLE semaine_promotion DROP FOREIGN KEY FK_14B68C0B139DF194');
        $this->addSql('DROP TABLE module');
        $this->addSql('DROP TABLE module_promotion');
        $this->addSql('DROP TABLE semaine_module');
        $this->addSql('DROP TABLE module_element');
        $this->addSql('DROP TABLE groupe');
        $this->addSql('DROP TABLE pole');
        $this->addSql('DROP TABLE filtre_liste');
        $this->addSql('DROP TABLE promotion');
        $this->addSql('DROP TABLE element_maquette');
        $this->addSql('DROP TABLE enseignant_module');
        $this->addSql('DROP TABLE enseignant_module_type');
        $this->addSql('DROP TABLE decoupage');
        $this->addSql('DROP TABLE type_seance_decoupage');
        $this->addSql('DROP TABLE personne');
        $this->addSql('DROP TABLE case_seance');
        $this->addSql('DROP TABLE annee');
        $this->addSql('DROP TABLE type_salle');
        $this->addSql('DROP TABLE departement');
        $this->addSql('DROP TABLE composante');
        $this->addSql('DROP TABLE formation');
        $this->addSql('DROP TABLE type_seance');
        $this->addSql('DROP TABLE semaine_promotion');
    }
}
