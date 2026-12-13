-- Migración incremental de mejoras. Ejecutar después de poststick_pg.sql.
BEGIN;

CREATE TABLE IF NOT EXISTS api_tokens (
    id SERIAL PRIMARY KEY,
    usuario_id INT NOT NULL REFERENCES usuarios(id) ON DELETE CASCADE,
    token_hash CHAR(64) NOT NULL UNIQUE,
    expira_en TIMESTAMP NOT NULL,
    creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS api_tokens_usuario_idx ON api_tokens(usuario_id);

ALTER TABLE productos
    ADD COLUMN IF NOT EXISTS es_edicion_limitada SMALLINT NOT NULL DEFAULT 0,
    ADD COLUMN IF NOT EXISTS disponible_desde DATE DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS disponible_hasta DATE DEFAULT NULL;

ALTER TABLE usuarios ADD COLUMN IF NOT EXISTS google_sub VARCHAR(255) DEFAULT NULL;
CREATE UNIQUE INDEX IF NOT EXISTS usuarios_google_sub_unique ON usuarios(google_sub) WHERE google_sub IS NOT NULL;

CREATE TABLE IF NOT EXISTS mesas (
    id SERIAL PRIMARY KEY,
    numero INT NOT NULL UNIQUE,
    sucursal_id INT NOT NULL DEFAULT 1 REFERENCES sucursales(id) ON DELETE CASCADE,
    capacidad INT NOT NULL DEFAULT 4,
    estado VARCHAR(20) NOT NULL DEFAULT 'libre',
    activo SMALLINT NOT NULL DEFAULT 1,
    fecha_creacion TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT mesas_estado_chk CHECK (estado IN ('libre', 'ocupada'))
);

ALTER TABLE mesas ADD COLUMN IF NOT EXISTS sucursal_id INT REFERENCES sucursales(id) ON DELETE CASCADE;
UPDATE mesas SET sucursal_id = 1 WHERE sucursal_id IS NULL;
ALTER TABLE mesas ALTER COLUMN sucursal_id SET DEFAULT 1;
ALTER TABLE mesas ALTER COLUMN sucursal_id SET NOT NULL;
ALTER TABLE mesas DROP CONSTRAINT IF EXISTS mesas_numero_key;
CREATE UNIQUE INDEX IF NOT EXISTS mesas_sucursal_numero_unique ON mesas(sucursal_id, numero);

CREATE TABLE IF NOT EXISTS tarjetas_fidelidad (
    id SERIAL PRIMARY KEY,
    codigo VARCHAR(40) NOT NULL UNIQUE,
    usuario_id INT NOT NULL REFERENCES usuarios(id) ON DELETE CASCADE,
    sellos INT NOT NULL DEFAULT 0 CHECK (sellos >= 0 AND sellos <= 10),
    premios_entregados INT NOT NULL DEFAULT 0,
    activa SMALLINT NOT NULL DEFAULT 1,
    fecha_creacion TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Asigna una tarjeta numérica basada en el ID a clientes existentes que todavía no tienen una.
INSERT INTO tarjetas_fidelidad (codigo, usuario_id)
SELECT LPAD(u.id::text, 4, '0'), u.id
FROM usuarios u
LEFT JOIN tarjetas_fidelidad t ON t.usuario_id = u.id
WHERE u.rol_id = 2 AND t.id IS NULL
ON CONFLICT (codigo) DO NOTHING;

-- Una tarjeta por cliente: evita duplicados aunque alguien intente crearla desde el panel.
CREATE UNIQUE INDEX IF NOT EXISTS tarjetas_fidelidad_usuario_unique
    ON tarjetas_fidelidad(usuario_id);

ALTER TABLE tarjetas_fidelidad DROP CONSTRAINT IF EXISTS tarjetas_fidelidad_sellos_check;
ALTER TABLE tarjetas_fidelidad ADD CONSTRAINT tarjetas_fidelidad_sellos_check CHECK (sellos >= 0 AND sellos <= 10);

-- Premios desbloqueados en posiciones fijas de la tarjeta digital.
CREATE TABLE IF NOT EXISTS tarjeta_premios (
    id SERIAL PRIMARY KEY,
    tarjeta_id INT NOT NULL REFERENCES tarjetas_fidelidad(id) ON DELETE CASCADE,
    posicion INT NOT NULL CHECK (posicion BETWEEN 1 AND 10),
    tipo VARCHAR(20) NOT NULL CHECK (tipo IN ('descuento', 'gratis')),
    porcentaje INT NOT NULL DEFAULT 0 CHECK (porcentaje BETWEEN 0 AND 100),
    codigo VARCHAR(40) NOT NULL UNIQUE,
    usado SMALLINT NOT NULL DEFAULT 0,
    fecha_creacion TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (tarjeta_id, posicion)
);
ALTER TABLE tarjeta_premios DROP CONSTRAINT IF EXISTS tarjeta_premios_posicion_check;
ALTER TABLE tarjeta_premios ADD CONSTRAINT tarjeta_premios_posicion_check CHECK (posicion BETWEEN 1 AND 10);

CREATE TABLE IF NOT EXISTS sellos_fidelidad (
    id SERIAL PRIMARY KEY,
    tarjeta_id INT NOT NULL REFERENCES tarjetas_fidelidad(id) ON DELETE CASCADE,
    pedido_id INT NOT NULL REFERENCES pedidos(id) ON DELETE CASCADE,
    usuario_id INT NOT NULL REFERENCES usuarios(id) ON DELETE CASCADE,
    creado_por INT DEFAULT NULL REFERENCES usuarios(id) ON DELETE SET NULL,
    fecha_creacion TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (tarjeta_id, pedido_id)
);

-- Auditoría de fidelidad: identifica quién agregó o redimió una tarjeta.
CREATE TABLE IF NOT EXISTS historial_sellos (
    id SERIAL PRIMARY KEY,
    tarjeta_id INT NOT NULL REFERENCES tarjetas_fidelidad(id) ON DELETE CASCADE,
    cliente_id INT NOT NULL REFERENCES usuarios(id) ON DELETE CASCADE,
    empleado_id INT REFERENCES usuarios(id) ON DELETE SET NULL,
    accion VARCHAR(30) NOT NULL CHECK (accion IN ('agregar_sello', 'redimir')),
    sellos_antes INT NOT NULL CHECK (sellos_antes BETWEEN 0 AND 10),
    sellos_despues INT NOT NULL CHECK (sellos_despues BETWEEN 0 AND 10),
    fecha_creacion TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS historial_sellos_fecha_idx ON historial_sellos(fecha_creacion DESC);
CREATE INDEX IF NOT EXISTS historial_sellos_tarjeta_idx ON historial_sellos(tarjeta_id);

CREATE TABLE IF NOT EXISTS notificaciones (
    id SERIAL PRIMARY KEY,
    usuario_id INT NOT NULL REFERENCES usuarios(id) ON DELETE CASCADE,
    pedido_id INT DEFAULT NULL REFERENCES pedidos(id) ON DELETE CASCADE,
    titulo VARCHAR(160) NOT NULL,
    mensaje TEXT NOT NULL,
    leida SMALLINT NOT NULL DEFAULT 0,
    fecha_creacion TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

ALTER TABLE pedidos
    ADD COLUMN IF NOT EXISTS mesa_id INT DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS tarjeta_fidelidad_id INT DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS cliente_anonimo SMALLINT NOT NULL DEFAULT 0;

DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'pedidos_mesa_id_fkey') THEN
        ALTER TABLE pedidos ADD CONSTRAINT pedidos_mesa_id_fkey FOREIGN KEY (mesa_id) REFERENCES mesas(id) ON DELETE SET NULL;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'pedidos_tarjeta_fidelidad_id_fkey') THEN
        ALTER TABLE pedidos ADD CONSTRAINT pedidos_tarjeta_fidelidad_id_fkey FOREIGN KEY (tarjeta_fidelidad_id) REFERENCES tarjetas_fidelidad(id) ON DELETE SET NULL;
    END IF;
END $$;

INSERT INTO mesas (numero, capacidad)
SELECT numero, 4 FROM generate_series(1, 12) AS series(numero)
ON CONFLICT (sucursal_id, numero) DO NOTHING;

-- El local trabaja únicamente con cuatro mesas.
UPDATE mesas SET activo = CASE WHEN numero BETWEEN 1 AND 4 THEN 1 ELSE 0 END;

-- Rol operativo para caja y atención. Se asocia inicialmente a la sede principal.
INSERT INTO roles (nombre, tipo, sucursal_id, puede_gestionar_roles, puede_ver_panel_master)
VALUES ('Empleado', 'tienda', 1, 0, 0)
ON CONFLICT (nombre) DO NOTHING;

INSERT INTO rol_permisos (rol_id, permiso_id)
SELECT r.id, p.id
FROM roles r
JOIN permisos p ON p.clave IN ('dashboard.ver', 'pedidos.gestionar', 'clientes.ver')
WHERE r.nombre = 'Empleado'
ON CONFLICT DO NOTHING;

-- Un correo y un teléfono no pueden pertenecer a dos usuarios distintos.
-- Los teléfonos vacíos se permiten para cuentas antiguas sin teléfono.
CREATE UNIQUE INDEX IF NOT EXISTS usuarios_email_lower_unique
    ON usuarios (LOWER(email));
CREATE UNIQUE INDEX IF NOT EXISTS usuarios_telefono_unique
    ON usuarios (telefono)
    WHERE telefono IS NOT NULL AND BTRIM(telefono) <> '';

-- Cada punto físico pertenece a una sucursal para enrutar y limitar pedidos.
ALTER TABLE puntos_recogida ADD COLUMN IF NOT EXISTS sucursal_id INT REFERENCES sucursales(id) ON DELETE RESTRICT;
UPDATE puntos_recogida SET sucursal_id = 1 WHERE sucursal_id IS NULL;
ALTER TABLE puntos_recogida ALTER COLUMN sucursal_id SET DEFAULT 1;
ALTER TABLE puntos_recogida ALTER COLUMN sucursal_id SET NOT NULL;

CREATE TABLE IF NOT EXISTS notificaciones (
    id SERIAL PRIMARY KEY,
    usuario_id INT NOT NULL REFERENCES usuarios(id) ON DELETE CASCADE,
    pedido_id INT REFERENCES pedidos(id) ON DELETE CASCADE,
    titulo VARCHAR(150) NOT NULL,
    mensaje TEXT NOT NULL,
    leida SMALLINT NOT NULL DEFAULT 0,
    fecha_creacion TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS notificaciones_usuario_idx ON notificaciones(usuario_id, leida, id DESC);

COMMIT;
