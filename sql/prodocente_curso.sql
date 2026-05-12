-- Tablas curso / curso_plantel (equivalente a la migración Doctrine Version20260512120000).
-- Opción A: php bin/console doctrine:migrations:migrate
-- Opción B: ejecutar este script en la base de DATABASE_PRODOCENTE_URL (p. ej. leen).

CREATE TABLE IF NOT EXISTS curso (
    id SERIAL PRIMARY KEY,
    nombre VARCHAR(255) NOT NULL,
    activo BOOLEAN NOT NULL DEFAULT TRUE
);

CREATE TABLE IF NOT EXISTS curso_plantel (
    id SERIAL PRIMARY KEY,
    curso_id INTEGER NOT NULL REFERENCES curso (id) ON DELETE CASCADE,
    plantel_id INTEGER NOT NULL,
    CONSTRAINT uniq_curso_plantel UNIQUE (curso_id, plantel_id)
);

CREATE INDEX IF NOT EXISTS idx_curso_plantel_plantel_id ON curso_plantel (plantel_id);
CREATE INDEX IF NOT EXISTS idx_curso_plantel_curso_id ON curso_plantel (curso_id);
