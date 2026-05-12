<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Tablas usadas por el entity manager "prodocente" (misma BD que leen o dedicada).
 */
final class Version20260512120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Prodocente: tablas curso y curso_plantel para el filtro de cursos en el mapa.';
    }

    public function up(Schema $schema): void
    {
        $platform = $this->connection->getDatabasePlatform()->getName();
        $this->abortIf(
            'postgresql' !== $platform && 'pgsql' !== $platform,
            'Esta migración solo está pensada para PostgreSQL.'
        );

        $this->addSql('CREATE TABLE IF NOT EXISTS curso (
            id SERIAL NOT NULL,
            nombre VARCHAR(255) NOT NULL,
            activo BOOLEAN NOT NULL DEFAULT true,
            PRIMARY KEY(id)
        )');
        $this->addSql('CREATE TABLE IF NOT EXISTS curso_plantel (
            id SERIAL NOT NULL,
            curso_id INT NOT NULL,
            plantel_id INT NOT NULL,
            PRIMARY KEY(id),
            CONSTRAINT FK_curso_plantel_curso FOREIGN KEY (curso_id) REFERENCES curso (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE,
            CONSTRAINT uniq_curso_plantel UNIQUE (curso_id, plantel_id)
        )');
        $this->addSql('CREATE INDEX IF NOT EXISTS idx_curso_plantel_plantel_id ON curso_plantel (plantel_id)');
        $this->addSql('CREATE INDEX IF NOT EXISTS idx_curso_plantel_curso_id ON curso_plantel (curso_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE IF EXISTS curso_plantel CASCADE');
        $this->addSql('DROP TABLE IF EXISTS curso CASCADE');
    }
}
