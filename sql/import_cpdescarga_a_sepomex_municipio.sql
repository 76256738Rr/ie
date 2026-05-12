-- ============================================================================
-- Importar CPdescarga.txt (SEPOMEX) → gis.sepomex_municipio
--
-- Formato oficial: texto separado por | (pipe). Primera línea = leyenda;
-- segunda = encabezados; desde la tercera = datos.
--
-- Posiciones usadas (1-based en split_part):
--   4  = D_mnpio  (nombre del municipio)
--   5  = d_estado (nombre de la entidad federativa)
--   8  = c_estado (clave INEGI entidad)
--   12 = c_mnpio  (clave INEGI municipio)
--
-- Ejecución recomendada con psql (cliente), desde la carpeta del proyecto:
--   psql -h HOST -U USUARIO -d BASE_DE_DATOS -f sql/import_cpdescarga_a_sepomex_municipio.sql
--
-- Antes debes editar la ruta en el \copy de abajo (Windows: barras / o \\).
-- Si los acentros salen mal, prueba tras definir la cliente en Latin1:
--   psql ... -c "SET client_encoding TO WIN1252;" -f ...
-- ============================================================================

BEGIN;

CREATE SCHEMA IF NOT EXISTS gis;

CREATE TABLE IF NOT EXISTS gis.sepomex_municipio (
    c_estado SMALLINT NOT NULL,
    c_mnpio SMALLINT NOT NULL,
    d_estado TEXT NOT NULL,
    d_mnpio TEXT NOT NULL,
    PRIMARY KEY (c_estado, c_mnpio)
);

CREATE INDEX IF NOT EXISTS idx_sepomex_municipio_d_estado ON gis.sepomex_municipio (d_estado);

CREATE TEMP TABLE stg_sepomex_cpdescarga (raw_line TEXT);

-- Carga línea a línea (evita columnas duplicadas en el encabezado SEPOMEX).
--
-- Opción A — psql (recomendado): \copy lee desde TU disco (no requiere permisos en el servidor).
-- Cambia la ruta; en Windows puedes usar / o \\:
\copy stg_sepomex_cpdescarga FROM 'C:/xampp/htdocs/escuela/CPdescarga.txt' WITH (FORMAT text, ENCODING 'WIN1252')
--
-- Opción B — pgAdmin / servidor con COPY y archivo visible para PostgreSQL:
-- COPY stg_sepomex_cpdescarga FROM 'C:/ruta/que/el/servidor/PG/pueda/leer/CPdescarga.txt' WITH (FORMAT text, ENCODING 'WIN1252');
-- (Suele exigir rol superusuario o pg_read_server_files; la ruta es la del equipo donde corre postgres.)

DELETE FROM stg_sepomex_cpdescarga
WHERE raw_line IS NULL
   OR trim(raw_line) = ''
   OR raw_line NOT LIKE '%|%|%|%|%|%|%|%|%|%|%|%|%|%|%';  -- mínimo 15 campos

DELETE FROM stg_sepomex_cpdescarga
WHERE raw_line LIKE 'El Cat%'   -- leyenda inicial
   OR raw_line LIKE 'd_codigo|%';  -- fila de encabezados

TRUNCATE gis.sepomex_municipio;

INSERT INTO gis.sepomex_municipio (c_estado, c_mnpio, d_estado, d_mnpio)
SELECT DISTINCT ON (
    NULLIF(trim(split_part(raw_line, '|', 8)), '')::smallint,
    NULLIF(trim(split_part(raw_line, '|', 12)), '')::smallint
)
    NULLIF(trim(split_part(raw_line, '|', 8)), '')::smallint,
    NULLIF(trim(split_part(raw_line, '|', 12)), '')::smallint,
    NULLIF(trim(split_part(raw_line, '|', 5)), ''),
    NULLIF(trim(split_part(raw_line, '|', 4)), '')
FROM stg_sepomex_cpdescarga
WHERE trim(split_part(raw_line, '|', 8)) ~ '^[0-9]+$'
  AND trim(split_part(raw_line, '|', 12)) ~ '^[0-9]+$'
  AND trim(split_part(raw_line, '|', 5)) <> ''
  AND trim(split_part(raw_line, '|', 4)) <> ''
ORDER BY
    NULLIF(trim(split_part(raw_line, '|', 8)), '')::smallint,
    NULLIF(trim(split_part(raw_line, '|', 12)), '')::smallint;

COMMIT;

-- Comprobación esperada: del orden de ~2 400 a ~2 500 municipios únicos.
-- SELECT COUNT(*) FROM gis.sepomex_municipio;
