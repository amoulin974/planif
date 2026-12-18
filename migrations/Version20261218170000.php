<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Promotion qui porte un type de séance aux promotions réunies (3.4.6, à trancher). */
final class Version20261218170000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Type de séance : promotion qui porte';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE type_seance ADD promotion_porteuse_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE type_seance ADD CONSTRAINT FK_FCAA96363B137F3D FOREIGN KEY (promotion_porteuse_id) REFERENCES promotion (id)');
        $this->addSql('CREATE INDEX IDX_FCAA96363B137F3D ON type_seance (promotion_porteuse_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE type_seance DROP FOREIGN KEY FK_FCAA96363B137F3D');
        $this->addSql('DROP INDEX IDX_FCAA96363B137F3D ON type_seance');
        $this->addSql('ALTER TABLE type_seance DROP promotion_porteuse_id');
    }
}
