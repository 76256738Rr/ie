-- Catálogo oficial SEPOMEX (CPdescarga.xls exportado a CSV UTF-8).
-- d_estado = nombre de entidad federativa → alinea con gis.escuela.nom_ent
-- d_mnpio  = nombre de municipio → alinea con gis.escuela.nom_mun
CREATE SCHEMA IF NOT EXISTS gis;

CREATE TABLE IF NOT EXISTS gis.sepomex_municipio (
    c_estado SMALLINT NOT NULL,
    c_mnpio SMALLINT NOT NULL,
    d_estado TEXT NOT NULL,
    d_mnpio TEXT NOT NULL,
    PRIMARY KEY (c_estado, c_mnpio)
);

CREATE INDEX IF NOT EXISTS idx_sepomex_municipio_d_estado ON gis.sepomex_municipio (d_estado);

-- Opcional: si gis.escuela tiene claves INEGI (ej. c_estado/c_mnpio), puedes homologar textos:
-- UPDATE gis.escuela AS e
-- SET nom_ent = m.d_estado, nom_mun = m.d_mnpio
-- FROM gis.sepomex_municipio AS m
-- WHERE e.c_estado = m.c_estado AND e.c_mnpio = m.c_mnpio;
