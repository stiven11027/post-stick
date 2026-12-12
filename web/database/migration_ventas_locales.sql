-- Ejecutar una sola vez en la base de datos de producción.
-- Añade el modo del pedido para soportar venta rápida y pedidos para llevar.

ALTER TABLE pedidos
    ADD COLUMN IF NOT EXISTS modo_local VARCHAR(20) NOT NULL DEFAULT 'online';

DO $$
BEGIN
    IF NOT EXISTS (
        SELECT 1
        FROM pg_constraint
        WHERE conname = 'pedidos_modo_local_check'
    ) THEN
        ALTER TABLE pedidos
            ADD CONSTRAINT pedidos_modo_local_check
            CHECK (modo_local IN ('online', 'venta_rapida', 'para_llevar'));
    END IF;
END $$;

CREATE INDEX IF NOT EXISTS pedidos_modo_local_idx ON pedidos (modo_local);
