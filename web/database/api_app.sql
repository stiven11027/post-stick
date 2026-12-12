-- Post Stick - Preparación independiente de la API móvil
-- Ejecutar conectado a la misma base de datos usada por Render.

BEGIN;

CREATE TABLE IF NOT EXISTS api_tokens (
    id SERIAL PRIMARY KEY,
    usuario_id INT NOT NULL REFERENCES usuarios(id) ON DELETE CASCADE,
    token_hash CHAR(64) NOT NULL UNIQUE,
    expira_en TIMESTAMP NOT NULL,
    creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS api_tokens_usuario_idx
    ON api_tokens(usuario_id);

COMMIT;

-- Verificación: debe devolver api_tokens.
SELECT to_regclass('public.api_tokens') AS tabla_api;
