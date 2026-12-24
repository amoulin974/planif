<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Journal des connexions ; avis à un département pour un module, et plus seulement pour une personne. */
final class Version20261224230000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Journal des connexions ; avis de rattachement d\'une promotion à un module';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE journal_connexion (id INT AUTO_INCREMENT NOT NULL, date DATETIME NOT NULL, identifiant VARCHAR(50) NOT NULL, moyen VARCHAR(20) NOT NULL, reussie TINYINT(1) NOT NULL, personne_id INT DEFAULT NULL, INDEX IDX_21064219AA9E377A (date), INDEX IDX_21064219A21BD112 (personne_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE journal_connexion ADD CONSTRAINT FK_21064219A21BD112 FOREIGN KEY (personne_id) REFERENCES personne (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE avis_departement ADD module_id INT DEFAULT NULL, CHANGE personne_id personne_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE avis_departement ADD CONSTRAINT FK_9E9F16CCAFC2B591 FOREIGN KEY (module_id) REFERENCES module (id) ON DELETE CASCADE');
        $this->addSql('CREATE INDEX IDX_9E9F16CCAFC2B591 ON avis_departement (module_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE journal_connexion');
        $this->addSql('DELETE FROM avis_departement WHERE personne_id IS NULL');
        $this->addSql('ALTER TABLE avis_departement DROP FOREIGN KEY FK_9E9F16CCAFC2B591');
        $this->addSql('DROP INDEX IDX_9E9F16CCAFC2B591 ON avis_departement');
        $this->addSql('ALTER TABLE avis_departement DROP module_id, CHANGE personne_id personne_id INT NOT NULL');
    }
}
