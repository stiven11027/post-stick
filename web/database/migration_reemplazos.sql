-- Reemplazos solicitados por falta de inventario.
CREATE TABLE IF NOT EXISTS pedido_reemplazos (
  id SERIAL PRIMARY KEY,
  pedido_id INT NOT NULL REFERENCES pedidos(id) ON DELETE CASCADE,
  detalle_id INT NOT NULL REFERENCES pedido_detalle(id) ON DELETE CASCADE,
  producto_original_id INT REFERENCES productos(id) ON DELETE SET NULL,
  producto_nuevo_id INT NOT NULL REFERENCES productos(id) ON DELETE RESTRICT,
  cantidad INT NOT NULL CHECK (cantidad > 0),
  precio_original NUMERIC(12,2) NOT NULL,
  precio_nuevo NUMERIC(12,2) NOT NULL,
  diferencia_total NUMERIC(12,2) NOT NULL,
  estado VARCHAR(15) NOT NULL DEFAULT 'pendiente' CHECK (estado IN ('pendiente','aceptado','rechazado','cancelado')),
  motivo TEXT NOT NULL,
  solicitado_por INT REFERENCES usuarios(id) ON DELETE SET NULL,
  respondido_por INT REFERENCES usuarios(id) ON DELETE SET NULL,
  solicitado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  respondido_en TIMESTAMP NULL
);
CREATE INDEX IF NOT EXISTS pedido_reemplazos_pedido_idx ON pedido_reemplazos(pedido_id, estado);
CREATE INDEX IF NOT EXISTS pedido_reemplazos_detalle_idx ON pedido_reemplazos(detalle_id);
