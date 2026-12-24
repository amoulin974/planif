<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Plusieurs partages pour un même élément de maquette : un pour l'initial et un pour l'alternance, par exemple. */
final class Version20261224210000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Maquettes : plusieurs partages entre étapes pour un même numéro';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE partage (id INT AUTO_INCREMENT NOT NULL, types_communs JSON NOT NULL, code_commun VARCHAR(20) DEFAULT NULL, element_id INT NOT NULL, etape_porteuse_id INT NOT NULL, INDEX IDX_8B929E6E1F1F2A24 (element_id), INDEX IDX_8B929E6E880033D4 (etape_porteuse_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE element_etape ADD partage_id INT DEFAULT NULL, ADD partage_ecarte TINYINT(1) DEFAULT 0 NOT NULL');
        $this->addSql('ALTER TABLE element_etape CHANGE partage_ecarte partage_ecarte TINYINT(1) NOT NULL');
        // un partage par élément qui en avait un : ses types communs, son étape porteuse et son code
        $this->addSql('INSERT INTO partage (element_id, etape_porteuse_id, types_communs, code_commun) SELECT e.id, e.etape_porteuse_id, e.types_communs, e.code_commun FROM element_maquette e JOIN element_etape x ON x.element_id = e.id AND x.etape_id = e.etape_porteuse_id WHERE JSON_LENGTH(e.types_communs) > 0');
        $this->addSql('UPDATE element_etape x JOIN partage p ON p.element_id = x.element_id SET x.partage_id = p.id WHERE x.partage = 1 OR x.etape_id = p.etape_porteuse_id');
        // un code commun seul : un partage sans type commun, dans la première étape de l'élément
        $this->addSql('INSERT INTO partage (element_id, etape_porteuse_id, types_communs, code_commun) SELECT e.id, x.etape_id, \'[]\', e.code_commun FROM element_maquette e JOIN element_etape x ON x.id = (SELECT MIN(y.id) FROM element_etape y WHERE y.element_id = e.id) WHERE e.code_commun IS NOT NULL AND NOT EXISTS (SELECT 1 FROM partage p WHERE p.element_id = e.id)');
        $this->addSql('UPDATE element_etape x JOIN partage p ON p.element_id = x.element_id AND p.etape_porteuse_id = x.etape_id SET x.partage_id = p.id WHERE x.partage_id IS NULL');
        // « gardé séparé » : pour les étapes qui ne partagent pas
        $this->addSql('UPDATE element_etape x JOIN element_maquette e ON e.id = x.element_id LEFT JOIN partage p ON p.id = x.partage_id SET x.partage_ecarte = 1 WHERE e.partage_ecarte = 1 AND (p.id IS NULL OR JSON_LENGTH(p.types_communs) = 0)');
        $this->addSql('ALTER TABLE element_maquette DROP FOREIGN KEY FK_B73B0CBC880033D4');
        $this->addSql('DROP INDEX IDX_B73B0CBC880033D4 ON element_maquette');
        $this->addSql('ALTER TABLE element_maquette DROP types_communs, DROP etape_porteuse_id, DROP code_commun, DROP partage_ecarte');
        $this->addSql('ALTER TABLE element_etape DROP partage');
        $this->addSql('ALTER TABLE partage ADD CONSTRAINT FK_8B929E6E1F1F2A24 FOREIGN KEY (element_id) REFERENCES element_maquette (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE partage ADD CONSTRAINT FK_8B929E6E880033D4 FOREIGN KEY (etape_porteuse_id) REFERENCES etape (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE element_etape ADD CONSTRAINT FK_EC7D0144D5CB766D FOREIGN KEY (partage_id) REFERENCES partage (id) ON DELETE SET NULL');
        $this->addSql('CREATE INDEX IDX_EC7D0144D5CB766D ON element_etape (partage_id)');
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Un élément peut avoir plusieurs partages : l\'ancien modèle n\'en garde qu\'un.');
    }
}
