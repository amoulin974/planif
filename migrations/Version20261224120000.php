<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Itération 3 : modèle commun aux lots 2 à 7 (maquettes par étape, années, promotions, statuts, enseignants, référentiels). */
final class Version20261224120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Itération 3 : maquettes par étape, années, promotions, statuts, enseignants, référentiels';
    }

    public function up(Schema $schema): void
    {
        // tables nouvelles
        $this->addSql('CREATE TABLE import_maquette (id INT AUTO_INCREMENT NOT NULL, date DATETIME NOT NULL, annule TINYINT(1) NOT NULL, source VARCHAR(20) NOT NULL, fichier VARCHAR(255) NOT NULL, etat_avant JSON NOT NULL, maquette_id INT NOT NULL, auteur_id INT DEFAULT NULL, INDEX IDX_7265CCEB1D1D3C76 (maquette_id), INDEX IDX_7265CCEB60BB6FE6 (auteur_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE statut (id INT AUTO_INCREMENT NOT NULL, permanent TINYINT(1) NOT NULL, budget TINYINT(1) NOT NULL, facture TINYINT(1) NOT NULL, desactive TINYINT(1) NOT NULL, rang INT NOT NULL, nom VARCHAR(60) NOT NULL, UNIQUE INDEX UNIQ_E564F0BF6C6E55B5 (nom), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE personne_annee (id INT AUTO_INCREMENT NOT NULL, decharge NUMERIC(6, 2) DEFAULT NULL, motif_decharge VARCHAR(120) DEFAULT NULL, rattachement VARCHAR(20) DEFAULT NULL, statut_id INT DEFAULT NULL, composante_id INT DEFAULT NULL, departement_id INT DEFAULT NULL, personne_id INT NOT NULL, annee_id INT NOT NULL, UNIQUE INDEX UNIQ_CA73D4A6A21BD112543EC5F0 (personne_id, annee_id), INDEX IDX_CA73D4A6F6203804 (statut_id), INDEX IDX_CA73D4A6AC12F1AD (composante_id), INDEX IDX_CA73D4A6CCF9E01E (departement_id), INDEX IDX_CA73D4A6A21BD112 (personne_id), INDEX IDX_CA73D4A6543EC5F0 (annee_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE avis_departement (id INT AUTO_INCREMENT NOT NULL, date DATETIME NOT NULL, lu TINYINT(1) NOT NULL, champ VARCHAR(60) NOT NULL, avant VARCHAR(150) DEFAULT NULL, apres VARCHAR(150) DEFAULT NULL, departement_id INT NOT NULL, personne_id INT NOT NULL, annee_id INT NOT NULL, auteur_id INT DEFAULT NULL, INDEX IDX_9E9F16CCCCF9E01E (departement_id), INDEX IDX_9E9F16CCA21BD112 (personne_id), INDEX IDX_9E9F16CC543EC5F0 (annee_id), INDEX IDX_9E9F16CC60BB6FE6 (auteur_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE export_etape (id INT AUTO_INCREMENT NOT NULL, date DATETIME NOT NULL, copie JSON NOT NULL, etape_id INT NOT NULL, auteur_id INT DEFAULT NULL, INDEX IDX_1FA1FF1B4A8CA2AD (etape_id), INDEX IDX_1FA1FF1B60BB6FE6 (auteur_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE ue (id INT AUTO_INCREMENT NOT NULL, code VARCHAR(20) DEFAULT NULL, ects NUMERIC(4, 1) NOT NULL, competence VARCHAR(120) DEFAULT NULL, optionnelle TINYINT(1) NOT NULL, rang INT NOT NULL, semestre INT NOT NULL, libelle VARCHAR(120) NOT NULL, etape_id INT NOT NULL, INDEX IDX_2E490A9B4A8CA2AD (etape_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE jour_ferie (id INT AUTO_INCREMENT NOT NULL, date DATE NOT NULL, nom VARCHAR(60) NOT NULL, correction VARCHAR(20) NOT NULL, annee_id INT NOT NULL, UNIQUE INDEX UNIQ_122AB5543EC5F0AA9E377A (annee_id, date), INDEX IDX_122AB5543EC5F0 (annee_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE etape (id INT AUTO_INCREMENT NOT NULL, code VARCHAR(20) DEFAULT NULL, parcours VARCHAR(20) DEFAULT NULL, modalite VARCHAR(20) NOT NULL, voies JSON NOT NULL, inscrits INT DEFAULT NULL, prevision INT DEFAULT NULL, groupes JSON NOT NULL, rang INT NOT NULL, libelle VARCHAR(80) NOT NULL, semestres JSON NOT NULL, maquette_id INT NOT NULL, INDEX IDX_285F75DD1D1D3C76 (maquette_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE type_enseignement (id INT AUTO_INCREMENT NOT NULL, durees JSON NOT NULL, desactive TINYINT(1) NOT NULL, nature VARCHAR(20) NOT NULL, regroupe_avec_id INT DEFAULT NULL, UNIQUE INDEX UNIQ_8C90AAC9B1D882A7 (nature), INDEX IDX_8C90AAC95E8F72CF (regroupe_avec_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE maquette (id INT AUTO_INCREMENT NOT NULL, premiere_annee VARCHAR(9) DEFAULT NULL, lien_document VARCHAR(255) DEFAULT NULL, etat VARCHAR(20) NOT NULL, parcours JSON NOT NULL, competences JSON NOT NULL, nom VARCHAR(80) NOT NULL, version INT NOT NULL, formation_id INT NOT NULL, UNIQUE INDEX UNIQ_DBCA72115200282E6C6E55B5 (formation_id, nom), INDEX IDX_DBCA72115200282E (formation_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE nombre_salles (id INT AUTO_INCREMENT NOT NULL, noeud VARCHAR(40) NOT NULL, nombre INT NOT NULL, type_salle_id INT NOT NULL, annee_id INT NOT NULL, UNIQUE INDEX UNIQ_B46954BC11CF67C9543EC5F0D5EEF85D (type_salle_id, annee_id, noeud), INDEX IDX_B46954BC11CF67C9 (type_salle_id), INDEX IDX_B46954BC543EC5F0 (annee_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE choix_maquette (id INT AUTO_INCREMENT NOT NULL, semestre INT NOT NULL, formation_id INT NOT NULL, annee_id INT NOT NULL, maquette_id INT NOT NULL, UNIQUE INDEX UNIQ_F23567715200282E543EC5F071688FBC (formation_id, annee_id, semestre), INDEX IDX_F23567715200282E (formation_id), INDEX IDX_F2356771543EC5F0 (annee_id), INDEX IDX_F23567711D1D3C76 (maquette_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE element_etape (id INT AUTO_INCREMENT NOT NULL, code_apogee VARCHAR(20) DEFAULT NULL, heures JSON NOT NULL, groupes JSON NOT NULL, partage TINYINT(1) NOT NULL, section_cnu VARCHAR(2) DEFAULT NULL, section_cnu2 VARCHAR(2) DEFAULT NULL, evaluation VARCHAR(40) NOT NULL, type_enseignement VARCHAR(20) NOT NULL, commentaire VARCHAR(255) DEFAULT NULL, optionnel TINYINT(1) NOT NULL, rang INT NOT NULL, semestre INT NOT NULL, element_id INT NOT NULL, etape_id INT NOT NULL, UNIQUE INDEX UNIQ_EC7D01441F1F2A244A8CA2AD (element_id, etape_id), INDEX IDX_EC7D01441F1F2A24 (element_id), INDEX IDX_EC7D01444A8CA2AD (etape_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE intervention (id INT AUTO_INCREMENT NOT NULL, personne_id INT NOT NULL, formation_id INT NOT NULL, annee_id INT NOT NULL, UNIQUE INDEX UNIQ_D11814ABA21BD1125200282E543EC5F0 (personne_id, formation_id, annee_id), INDEX IDX_D11814ABA21BD112 (personne_id), INDEX IDX_D11814AB5200282E (formation_id), INDEX IDX_D11814AB543EC5F0 (annee_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE statut_annee (id INT AUTO_INCREMENT NOT NULL, plafond NUMERIC(6, 2) DEFAULT NULL, obligation NUMERIC(6, 2) NOT NULL, statut_id INT NOT NULL, annee_id INT NOT NULL, UNIQUE INDEX UNIQ_EC6FAAB1F6203804543EC5F0 (statut_id, annee_id), INDEX IDX_EC6FAAB1F6203804 (statut_id), INDEX IDX_EC6FAAB1543EC5F0 (annee_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE volume_maximal (id INT AUTO_INCREMENT NOT NULL, noeud VARCHAR(40) NOT NULL, valeur NUMERIC(5, 1) NOT NULL, annee_id INT NOT NULL, UNIQUE INDEX UNIQ_28FB369D543EC5F0D5EEF85D (annee_id, noeud), INDEX IDX_28FB369D543EC5F0 (annee_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE commentaire_semaine (id INT AUTO_INCREMENT NOT NULL, lundi DATE NOT NULL, texte VARCHAR(255) NOT NULL, annee_id INT NOT NULL, composante_id INT NOT NULL, UNIQUE INDEX UNIQ_88519B9543EC5F0AC12F1ADB1B7AC8A (annee_id, composante_id, lundi), INDEX IDX_88519B9543EC5F0 (annee_id), INDEX IDX_88519B9AC12F1AD (composante_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE coefficient (id INT AUTO_INCREMENT NOT NULL, valeur NUMERIC(6, 2) NOT NULL, ue_id INT NOT NULL, element_id INT NOT NULL, UNIQUE INDEX UNIQ_3F061B6162E883B11F1F2A24 (ue_id, element_id), INDEX IDX_3F061B6162E883B1 (ue_id), INDEX IDX_3F061B611F1F2A24 (element_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        // colonnes ajoutées aux tables existantes ; les lignes déjà en base reçoivent une valeur
        $this->addSql('ALTER TABLE module ADD jumeau_de_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE pole ADD couleur VARCHAR(7) DEFAULT NULL, ADD groupe VARCHAR(60) DEFAULT NULL');
        $this->addSql('ALTER TABLE pole ADD desactive TINYINT(1) DEFAULT 0 NOT NULL');
        $this->addSql('ALTER TABLE pole CHANGE desactive desactive TINYINT(1) NOT NULL');
        $this->addSql('ALTER TABLE type_salle ADD desactive TINYINT(1) DEFAULT 0 NOT NULL');
        $this->addSql('ALTER TABLE type_salle CHANGE desactive desactive TINYINT(1) NOT NULL');
        $this->addSql('ALTER TABLE personne ADD identifiant_rh VARCHAR(30) DEFAULT NULL, ADD telephone VARCHAR(20) DEFAULT NULL, ADD code_hyperplanning VARCHAR(30) DEFAULT NULL, CHANGE login_cas login_cas VARCHAR(50) DEFAULT NULL');
        $this->addSql('ALTER TABLE semaine_promotion CHANGE note note VARCHAR(255) DEFAULT NULL');
        $this->addSql('ALTER TABLE promotion ADD semestre INT DEFAULT NULL, ADD modalite VARCHAR(20) DEFAULT NULL, ADD etat_depuis DATE DEFAULT NULL, ADD etape_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE promotion ADD maquette_par_exception TINYINT(1) DEFAULT 0 NOT NULL');
        $this->addSql('ALTER TABLE promotion CHANGE maquette_par_exception maquette_par_exception TINYINT(1) NOT NULL');
        // semestre et modalité d'après le nom court (« S3 A FI ») ; l'étape reste à choisir dans la page de la promotion
        $this->addSql("UPDATE promotion SET semestre = SUBSTRING(nom_court, 2, 1) WHERE nom_court REGEXP '^S[1-6] '");
        $this->addSql("UPDATE promotion SET modalite = CASE WHEN nom_court LIKE '% FA' THEN 'alternance' WHEN nom_court LIKE '% FI' THEN 'initial' END");
        // années : premier lundi = lundi de la semaine du 1er septembre, 52 semaines ; les années d'avant l'année par défaut sont closes
        $this->addSql('ALTER TABLE annee ADD semaines_ajoutees INT DEFAULT 0 NOT NULL, ADD premier_lundi DATE DEFAULT NULL, ADD nombre_semaines INT DEFAULT 52 NOT NULL, ADD etat VARCHAR(20) DEFAULT \'active\' NOT NULL');
        $this->addSql('UPDATE annee SET premier_lundi = DATE_SUB(CONCAT(LEFT(code, 4), \'-09-01\'), INTERVAL WEEKDAY(CONCAT(LEFT(code, 4), \'-09-01\')) DAY)');
        $this->addSql('UPDATE annee SET etat = \'close\' WHERE code < (SELECT d.code FROM (SELECT code FROM annee WHERE par_defaut = 1) d)');
        $this->addSql('UPDATE annee SET etat = \'en préparation\' WHERE code > (SELECT d.code FROM (SELECT code FROM annee WHERE par_defaut = 1) d)');
        $this->addSql('ALTER TABLE annee CHANGE semaines_ajoutees semaines_ajoutees INT NOT NULL, CHANGE premier_lundi premier_lundi DATE NOT NULL, CHANGE nombre_semaines nombre_semaines INT NOT NULL, CHANGE etat etat VARCHAR(20) NOT NULL');
        // maquettes : une par nom et par formation, avec une seule étape « à préciser » qui reprend les heures et les codes de chaque élément
        $this->addSql('INSERT INTO maquette (formation_id, nom, version, etat, parcours, competences) SELECT DISTINCT COALESCE(formation_id, (SELECT MIN(id) FROM formation)), LEFT(maquette, 80), 1, \'votée\', \'[]\', \'[]\' FROM element_maquette');
        $this->addSql('INSERT INTO etape (maquette_id, libelle, semestres, modalite, voies, groupes, rang) SELECT id, \'Étape à préciser\', \'[1,2,3,4,5,6]\', \'commune\', \'[]\', \'{"CM":1,"TD":1,"TP":1}\', 0 FROM maquette');
        $this->addSql('ALTER TABLE element_maquette DROP FOREIGN KEY FK_B73B0CBC5200282E');
        $this->addSql('DROP INDEX IDX_B73B0CBC5200282E ON element_maquette');
        $this->addSql('ALTER TABLE element_maquette ADD mode_suivi VARCHAR(20) DEFAULT NULL, ADD types_communs JSON DEFAULT NULL, ADD code_commun VARCHAR(20) DEFAULT NULL, ADD parcours JSON DEFAULT NULL, ADD modalites JSON DEFAULT NULL, ADD copie_de_id INT DEFAULT NULL, ADD maquette_id INT DEFAULT NULL, ADD etape_porteuse_id INT DEFAULT NULL, CHANGE code code VARCHAR(40) DEFAULT NULL');
        $this->addSql('UPDATE element_maquette e JOIN maquette m ON m.nom = LEFT(e.maquette, 80) AND m.formation_id = COALESCE(e.formation_id, (SELECT MIN(id) FROM formation)) SET e.maquette_id = m.id, e.types_communs = \'[]\', e.code_commun = JSON_VALUE(e.codes_apogee, \'$[1]\')');
        $this->addSql('INSERT INTO element_etape (element_id, etape_id, semestre, code_apogee, heures, groupes, partage, evaluation, type_enseignement, optionnel, rang) SELECT e.id, t.id, COALESCE(NULLIF(REGEXP_SUBSTR(e.code, \'[1-6]\'), \'\'), 1), JSON_VALUE(e.codes_apogee, \'$[0]\'), e.heures, \'[]\', 0, \'CC intégral\', \'présentiel\', 0, 0 FROM element_maquette e JOIN etape t ON t.maquette_id = e.maquette_id');
        $this->addSql('ALTER TABLE element_maquette DROP heures, DROP codes_apogee, DROP maquette, DROP formation_id, CHANGE types_communs types_communs JSON NOT NULL, CHANGE maquette_id maquette_id INT NOT NULL');
        $this->addSql('ALTER TABLE element_maquette ADD hors_ue TINYINT(1) DEFAULT 0 NOT NULL');
        $this->addSql('ALTER TABLE element_maquette CHANGE hors_ue hors_ue TINYINT(1) NOT NULL');
        $this->addSql('ALTER TABLE element_maquette ADD teds TINYINT(1) DEFAULT 0 NOT NULL');
        $this->addSql('ALTER TABLE element_maquette CHANGE teds teds TINYINT(1) NOT NULL');
        $this->addSql('ALTER TABLE element_maquette ADD partage_ecarte TINYINT(1) DEFAULT 0 NOT NULL');
        $this->addSql('ALTER TABLE element_maquette CHANGE partage_ecarte partage_ecarte TINYINT(1) NOT NULL');
        $this->addSql('ALTER TABLE element_maquette ADD rang INT DEFAULT 0 NOT NULL');
        $this->addSql('ALTER TABLE element_maquette CHANGE rang rang INT NOT NULL');
        // clés étrangères et index
        $this->addSql('ALTER TABLE import_maquette ADD CONSTRAINT FK_7265CCEB1D1D3C76 FOREIGN KEY (maquette_id) REFERENCES maquette (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE import_maquette ADD CONSTRAINT FK_7265CCEB60BB6FE6 FOREIGN KEY (auteur_id) REFERENCES personne (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE personne_annee ADD CONSTRAINT FK_CA73D4A6F6203804 FOREIGN KEY (statut_id) REFERENCES statut (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE personne_annee ADD CONSTRAINT FK_CA73D4A6AC12F1AD FOREIGN KEY (composante_id) REFERENCES composante (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE personne_annee ADD CONSTRAINT FK_CA73D4A6CCF9E01E FOREIGN KEY (departement_id) REFERENCES departement (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE personne_annee ADD CONSTRAINT FK_CA73D4A6A21BD112 FOREIGN KEY (personne_id) REFERENCES personne (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE personne_annee ADD CONSTRAINT FK_CA73D4A6543EC5F0 FOREIGN KEY (annee_id) REFERENCES annee (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE avis_departement ADD CONSTRAINT FK_9E9F16CCCCF9E01E FOREIGN KEY (departement_id) REFERENCES departement (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE avis_departement ADD CONSTRAINT FK_9E9F16CCA21BD112 FOREIGN KEY (personne_id) REFERENCES personne (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE avis_departement ADD CONSTRAINT FK_9E9F16CC543EC5F0 FOREIGN KEY (annee_id) REFERENCES annee (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE avis_departement ADD CONSTRAINT FK_9E9F16CC60BB6FE6 FOREIGN KEY (auteur_id) REFERENCES personne (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE export_etape ADD CONSTRAINT FK_1FA1FF1B4A8CA2AD FOREIGN KEY (etape_id) REFERENCES etape (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE export_etape ADD CONSTRAINT FK_1FA1FF1B60BB6FE6 FOREIGN KEY (auteur_id) REFERENCES personne (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE ue ADD CONSTRAINT FK_2E490A9B4A8CA2AD FOREIGN KEY (etape_id) REFERENCES etape (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE jour_ferie ADD CONSTRAINT FK_122AB5543EC5F0 FOREIGN KEY (annee_id) REFERENCES annee (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE etape ADD CONSTRAINT FK_285F75DD1D1D3C76 FOREIGN KEY (maquette_id) REFERENCES maquette (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE type_enseignement ADD CONSTRAINT FK_8C90AAC95E8F72CF FOREIGN KEY (regroupe_avec_id) REFERENCES type_enseignement (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE maquette ADD CONSTRAINT FK_DBCA72115200282E FOREIGN KEY (formation_id) REFERENCES formation (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE nombre_salles ADD CONSTRAINT FK_B46954BC11CF67C9 FOREIGN KEY (type_salle_id) REFERENCES type_salle (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE nombre_salles ADD CONSTRAINT FK_B46954BC543EC5F0 FOREIGN KEY (annee_id) REFERENCES annee (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE choix_maquette ADD CONSTRAINT FK_F23567715200282E FOREIGN KEY (formation_id) REFERENCES formation (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE choix_maquette ADD CONSTRAINT FK_F2356771543EC5F0 FOREIGN KEY (annee_id) REFERENCES annee (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE choix_maquette ADD CONSTRAINT FK_F23567711D1D3C76 FOREIGN KEY (maquette_id) REFERENCES maquette (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE element_etape ADD CONSTRAINT FK_EC7D01441F1F2A24 FOREIGN KEY (element_id) REFERENCES element_maquette (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE element_etape ADD CONSTRAINT FK_EC7D01444A8CA2AD FOREIGN KEY (etape_id) REFERENCES etape (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE intervention ADD CONSTRAINT FK_D11814ABA21BD112 FOREIGN KEY (personne_id) REFERENCES personne (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE intervention ADD CONSTRAINT FK_D11814AB5200282E FOREIGN KEY (formation_id) REFERENCES formation (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE intervention ADD CONSTRAINT FK_D11814AB543EC5F0 FOREIGN KEY (annee_id) REFERENCES annee (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE statut_annee ADD CONSTRAINT FK_EC6FAAB1F6203804 FOREIGN KEY (statut_id) REFERENCES statut (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE statut_annee ADD CONSTRAINT FK_EC6FAAB1543EC5F0 FOREIGN KEY (annee_id) REFERENCES annee (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE volume_maximal ADD CONSTRAINT FK_28FB369D543EC5F0 FOREIGN KEY (annee_id) REFERENCES annee (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE commentaire_semaine ADD CONSTRAINT FK_88519B9543EC5F0 FOREIGN KEY (annee_id) REFERENCES annee (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE commentaire_semaine ADD CONSTRAINT FK_88519B9AC12F1AD FOREIGN KEY (composante_id) REFERENCES composante (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE coefficient ADD CONSTRAINT FK_3F061B6162E883B1 FOREIGN KEY (ue_id) REFERENCES ue (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE coefficient ADD CONSTRAINT FK_3F061B611F1F2A24 FOREIGN KEY (element_id) REFERENCES element_etape (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE module ADD CONSTRAINT FK_C242628A2ABD889 FOREIGN KEY (jumeau_de_id) REFERENCES module (id) ON DELETE SET NULL');
        $this->addSql('CREATE INDEX IDX_C242628A2ABD889 ON module (jumeau_de_id)');
        $this->addSql('ALTER TABLE promotion ADD CONSTRAINT FK_C11D7DD14A8CA2AD FOREIGN KEY (etape_id) REFERENCES etape (id) ON DELETE RESTRICT');
        $this->addSql('CREATE INDEX IDX_C11D7DD14A8CA2AD ON promotion (etape_id)');
        $this->addSql('ALTER TABLE element_maquette ADD CONSTRAINT FK_B73B0CBC880033D4 FOREIGN KEY (etape_porteuse_id) REFERENCES etape (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE element_maquette ADD CONSTRAINT FK_B73B0CBC60467593 FOREIGN KEY (copie_de_id) REFERENCES element_maquette (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE element_maquette ADD CONSTRAINT FK_B73B0CBC1D1D3C76 FOREIGN KEY (maquette_id) REFERENCES maquette (id) ON DELETE CASCADE');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_B73B0CBC1D1D3C7677153098 ON element_maquette (maquette_id, code)');
        $this->addSql('CREATE INDEX IDX_B73B0CBC880033D4 ON element_maquette (etape_porteuse_id)');
        $this->addSql('CREATE INDEX IDX_B73B0CBC60467593 ON element_maquette (copie_de_id)');
        $this->addSql('CREATE INDEX IDX_B73B0CBC1D1D3C76 ON element_maquette (maquette_id)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_FCEC9EFB09614DC ON personne (identifiant_rh)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_FCEC9EF79765FFA ON personne (code_hyperplanning)');
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Les heures par étape ne se ramènent pas à une seule série par élément : restaurer une sauvegarde.');
    }
}
