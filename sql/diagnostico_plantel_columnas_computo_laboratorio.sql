-- Columnas laboratorio / cómputo para alinear public.diagnostico_plantel con la entidad Symfony.
-- Ejecutar una sola vez contra la base PostgreSQL (psql, pgAdmin, etc.).

DO $$
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = 'public' AND table_name = 'diagnostico_plantel' AND column_name = 'descrip_num_equipo_computo'
    ) THEN
        ALTER TABLE public.diagnostico_plantel ADD COLUMN descrip_num_equipo_computo TEXT NULL;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = 'public' AND table_name = 'diagnostico_plantel' AND column_name = 'descrip_num_aulas_computo'
    ) THEN
        ALTER TABLE public.diagnostico_plantel ADD COLUMN descrip_num_aulas_computo TEXT NULL;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = 'public' AND table_name = 'diagnostico_plantel' AND column_name = 'numjequipocomputo'
    ) THEN
        ALTER TABLE public.diagnostico_plantel ADD COLUMN numjequipocomputo INT NULL;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = 'public' AND table_name = 'diagnostico_plantel' AND column_name = 'numaulascomputo'
    ) THEN
        ALTER TABLE public.diagnostico_plantel ADD COLUMN numaulascomputo INT NULL;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = 'public' AND table_name = 'diagnostico_plantel' AND column_name = 'numerolaboratorios'
    ) THEN
        ALTER TABLE public.diagnostico_plantel ADD COLUMN numerolaboratorios INT NULL;
    END IF;
END
$$;
