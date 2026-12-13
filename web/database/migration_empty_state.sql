-- Estado inicial vacío para la interfaz y las APIs.
DO $$
DECLARE
    tabla record;
BEGIN
    FOR tabla IN
        SELECT tablename
        FROM pg_tables
        WHERE schemaname = 'public'
    LOOP
        EXECUTE format('TRUNCATE TABLE public.%I RESTART IDENTITY CASCADE', tabla.tablename);
    END LOOP;
END $$;
