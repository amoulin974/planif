<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Historique des droits (UC-1) : qui a retiré un droit. */
final class Version20261222180000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Droits donnés : personne qui a retiré le droit';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE affectation ADD retiree_par_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE affectation ADD CONSTRAINT FK_F4DD61D39B2BF492 FOREIGN KEY (retiree_par_id) REFERENCES personne (id) ON DELETE SET NULL');
        $this->addSql('CREATE INDEX IDX_F4DD61D39B2BF492 ON affectation (retiree_par_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE affectation DROP FOREIGN KEY FK_F4DD61D39B2BF492');
        $this->addSql('DROP INDEX IDX_F4DD61D39B2BF492 ON affectation');
        $this->addSql('ALTER TABLE affectation DROP retiree_par_id');
    }
}
