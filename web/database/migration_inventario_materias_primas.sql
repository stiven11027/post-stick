-- Inventario de materias primas, recetas y alertas por sucursal.
-- Ejecutar después de poststick_pg.sql y migration_mejoras.sql.
BEGIN;

CREATE TABLE IF NOT EXISTS materias_primas (
    id SERIAL PRIMARY KEY,
    nombre VARCHAR(120) NOT NULL UNIQUE,
    unidad VARCHAR(12) NOT NULL DEFAULT 'gramos',
    activo SMALLINT NOT NULL DEFAULT 1,
    fecha_creacion TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT materias_primas_unidad_chk CHECK (unidad IN ('gramos'))
);

CREATE TABLE IF NOT EXISTS inventario_materias_primas (
    materia_prima_id INT NOT NULL REFERENCES materias_primas(id) ON DELETE CASCADE,
    sucursal_id INT NOT NULL REFERENCES sucursales(id) ON DELETE CASCADE,
    stock_gramos NUMERIC(12,3) NOT NULL DEFAULT 0 CHECK (stock_gramos >= 0),
    minimo_gramos NUMERIC(12,3) NOT NULL DEFAULT 0 CHECK (minimo_gramos >= 0),
    PRIMARY KEY (materia_prima_id, sucursal_id)
);

ALTER TABLE inventario_sucursal
    ADD COLUMN IF NOT EXISTS revisar_disponibilidad SMALLINT NOT NULL DEFAULT 0;

ALTER TABLE pedidos
    ADD COLUMN IF NOT EXISTS inventario_descontado SMALLINT NOT NULL DEFAULT 0;

ALTER TABLE pedidos
    ADD COLUMN IF NOT EXISTS motivo_cancelacion VARCHAR(255) DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS cancelado_por INT DEFAULT NULL REFERENCES usuarios(id) ON DELETE SET NULL,
    ADD COLUMN IF NOT EXISTS cancelado_en TIMESTAMP DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS pago_confirmado SMALLINT NOT NULL DEFAULT 0,
    ADD COLUMN IF NOT EXISTS pago_confirmado_por INT DEFAULT NULL REFERENCES usuarios(id) ON DELETE SET NULL,
    ADD COLUMN IF NOT EXISTS pago_confirmado_en TIMESTAMP DEFAULT NULL;

-- Distingue las ventas locales rápidas de los pedidos locales para llevar.
ALTER TABLE pedidos
    ADD COLUMN IF NOT EXISTS modo_local VARCHAR(20) NOT NULL DEFAULT 'online';

DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'pedidos_modo_local_chk') THEN
        ALTER TABLE pedidos ADD CONSTRAINT pedidos_modo_local_chk CHECK (modo_local IN ('online', 'venta_rapida', 'para_llevar'));
    END IF;
END $$;

-- Historial único de estados para web, app y panel. Permite auditar quién
-- confirmó, preparó, entregó o canceló cada pedido.
CREATE TABLE IF NOT EXISTS pedido_historial (
    id SERIAL PRIMARY KEY,
    pedido_id INT NOT NULL REFERENCES pedidos(id) ON DELETE CASCADE,
    estado_anterior VARCHAR(30) DEFAULT NULL,
    estado_nuevo VARCHAR(30) NOT NULL,
    motivo VARCHAR(255) DEFAULT NULL,
    usuario_id INT DEFAULT NULL REFERENCES usuarios(id) ON DELETE SET NULL,
    fecha_creacion TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS pedido_historial_pedido_idx ON pedido_historial(pedido_id, fecha_creacion DESC);

CREATE TABLE IF NOT EXISTS recetas_materias_primas (
    id SERIAL PRIMARY KEY,
    producto_id INT NOT NULL REFERENCES productos(id) ON DELETE CASCADE,
    materia_prima_id INT NOT NULL REFERENCES materias_primas(id) ON DELETE CASCADE,
    gramos_por_unidad NUMERIC(12,3) NOT NULL CHECK (gramos_por_unidad > 0),
    UNIQUE (producto_id, materia_prima_id)
);

-- Permite asociar fresa, salsas, toppings y adiciones sin duplicar tablas.
CREATE TABLE IF NOT EXISTS recetas_componentes (
    id SERIAL PRIMARY KEY,
    componente_tipo VARCHAR(20) NOT NULL,
    componente_id INT NOT NULL,
    materia_prima_id INT NOT NULL REFERENCES materias_primas(id) ON DELETE CASCADE,
    gramos_por_unidad NUMERIC(12,3) NOT NULL CHECK (gramos_por_unidad > 0),
    UNIQUE (componente_tipo, componente_id, materia_prima_id),
    CONSTRAINT recetas_componentes_tipo_chk CHECK (componente_tipo IN ('salsa', 'topping', 'adicion'))
);

CREATE TABLE IF NOT EXISTS inventario_materia_movimientos (
    id SERIAL PRIMARY KEY,
    materia_prima_id INT NOT NULL REFERENCES materias_primas(id) ON DELETE CASCADE,
    sucursal_id INT NOT NULL REFERENCES sucursales(id) ON DELETE CASCADE,
    tipo VARCHAR(20) NOT NULL,
    cantidad_gramos NUMERIC(12,3) NOT NULL CHECK (cantidad_gramos > 0),
    stock_anterior NUMERIC(12,3) NOT NULL CHECK (stock_anterior >= 0),
    stock_nuevo NUMERIC(12,3) NOT NULL CHECK (stock_nuevo >= 0),
    proveedor_id INT REFERENCES proveedores(id) ON DELETE SET NULL,
    costo NUMERIC(12,2) DEFAULT NULL CHECK (costo IS NULL OR costo >= 0),
    pedido_id INT DEFAULT NULL REFERENCES pedidos(id) ON DELETE SET NULL,
    usuario_id INT DEFAULT NULL REFERENCES usuarios(id) ON DELETE SET NULL,
    motivo VARCHAR(255) DEFAULT NULL,
    fecha_creacion TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT inventario_materia_mov_tipo_chk CHECK (tipo IN ('entrada', 'salida', 'desperdicio', 'ajuste'))
);
CREATE INDEX IF NOT EXISTS inventario_materia_mov_fecha_idx
    ON inventario_materia_movimientos(fecha_creacion DESC);
CREATE INDEX IF NOT EXISTS inventario_materia_mov_sucursal_idx
    ON inventario_materia_movimientos(sucursal_id, materia_prima_id);

CREATE TABLE IF NOT EXISTS inventario_alertas (
    id SERIAL PRIMARY KEY,
    materia_prima_id INT NOT NULL REFERENCES materias_primas(id) ON DELETE CASCADE,
    sucursal_id INT NOT NULL REFERENCES sucursales(id) ON DELETE CASCADE,
    estado VARCHAR(12) NOT NULL DEFAULT 'abierta',
    correo_enviado SMALLINT NOT NULL DEFAULT 0,
    abierta_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    cerrada_en TIMESTAMP DEFAULT NULL,
    cerrada_por INT DEFAULT NULL REFERENCES usuarios(id) ON DELETE SET NULL,
    reabierta_en TIMESTAMP DEFAULT NULL,
    reabierta_por INT DEFAULT NULL REFERENCES usuarios(id) ON DELETE SET NULL,
    CONSTRAINT inventario_alertas_estado_chk CHECK (estado IN ('abierta', 'cerrada'))
);
CREATE UNIQUE INDEX IF NOT EXISTS inventario_alerta_abierta_unique
    ON inventario_alertas(materia_prima_id, sucursal_id) WHERE estado = 'abierta';

INSERT INTO materias_primas (nombre, unidad)
VALUES ('Fresa', 'gramos')
ON CONFLICT (nombre) DO NOTHING;

INSERT INTO permisos (clave, nombre)
VALUES ('inventario.materias.gestionar', 'Gestionar materias primas')
ON CONFLICT (clave) DO NOTHING;

INSERT INTO permisos (clave, nombre)
VALUES ('recetas.gestionar', 'Gestionar recetas de inventario')
ON CONFLICT (clave) DO NOTHING;

INSERT INTO rol_permisos (rol_id, permiso_id)
SELECT r.id, p.id
FROM roles r
JOIN permisos p ON p.clave = 'inventario.materias.gestionar'
WHERE r.tipo = 'master' OR r.nombre IN ('Admin de Tienda', 'Empleado')
ON CONFLICT DO NOTHING;

INSERT INTO rol_permisos (rol_id, permiso_id)
SELECT r.id, p.id
FROM roles r
JOIN permisos p ON p.clave = 'recetas.gestionar'
WHERE r.tipo = 'master' OR (r.tipo = 'tienda' AND r.puede_gestionar_roles = 1)
ON CONFLICT DO NOTHING;

COMMIT;
