-- ========================================================
-- FRESLOVE Database Schema & Initial Data (Versión PostgreSQL / Render)
-- ========================================================

-- Eliminar tablas existentes si ya fueron creadas (en orden inverso por las llaves foráneas)
DROP TABLE IF EXISTS pagos CASCADE;
DROP TABLE IF EXISTS pedido_adiciones CASCADE;
DROP TABLE IF EXISTS pedido_toppings CASCADE;
DROP TABLE IF EXISTS pedido_salsas CASCADE;
DROP TABLE IF EXISTS pedido_detalle CASCADE;
DROP TABLE IF EXISTS pedidos CASCADE;
DROP TABLE IF EXISTS horarios_recogida CASCADE;
DROP TABLE IF EXISTS puntos_recogida CASCADE;
DROP TABLE IF EXISTS carrito_adiciones CASCADE;
DROP TABLE IF EXISTS carrito_toppings CASCADE;
DROP TABLE IF EXISTS carrito_salsas CASCADE;
DROP TABLE IF EXISTS carrito_detalle CASCADE;
DROP TABLE IF EXISTS producto_variantes CASCADE;
DROP TABLE IF EXISTS carrito CASCADE;
DROP TABLE IF EXISTS producto_adiciones CASCADE;
DROP TABLE IF EXISTS producto_toppings CASCADE;
DROP TABLE IF EXISTS producto_salsas CASCADE;
DROP TABLE IF EXISTS adiciones CASCADE;
DROP TABLE IF EXISTS toppings CASCADE;
DROP TABLE IF EXISTS salsas CASCADE;
DROP TABLE IF EXISTS inventario_sucursal CASCADE;
DROP TABLE IF EXISTS inventario_movimientos CASCADE;
DROP TABLE IF EXISTS productos CASCADE;
DROP TABLE IF EXISTS proveedores CASCADE;
DROP TABLE IF EXISTS sucursales CASCADE;
DROP TABLE IF EXISTS categorias CASCADE;
DROP TABLE IF EXISTS usuarios CASCADE;
DROP TABLE IF EXISTS rol_permisos CASCADE;
DROP TABLE IF EXISTS permisos CASCADE;
DROP TABLE IF EXISTS roles CASCADE;
DROP TABLE IF EXISTS configuracion CASCADE;

-- Eliminar y crear tipos ENUM globales en PostgreSQL
DROP TYPE IF EXISTS rol_tipo CASCADE;
DROP TYPE IF EXISTS topping_tipo CASCADE;
DROP TYPE IF EXISTS movimiento_tipo CASCADE;
DROP TYPE IF EXISTS entrega_tipo CASCADE;
DROP TYPE IF EXISTS pedido_estado CASCADE;

CREATE TYPE rol_tipo AS ENUM ('master', 'tienda', 'cliente');
CREATE TYPE topping_tipo AS ENUM ('clasico', 'especial');
CREATE TYPE movimiento_tipo AS ENUM ('entrada', 'salida', 'ajuste');
CREATE TYPE entrega_tipo AS ENUM ('domicilio', 'recogida');
CREATE TYPE pedido_estado AS ENUM ('Pendiente', 'Confirmado', 'Preparando', 'Listo para recoger', 'Entregado', 'Cancelado');

-- 1. ROLES
CREATE TABLE sucursales (
  id SERIAL PRIMARY KEY,
  nombre VARCHAR(120) NOT NULL,
  direccion VARCHAR(255) DEFAULT NULL,
  telefono VARCHAR(30) DEFAULT NULL,
  activo SMALLINT NOT NULL DEFAULT 1,
  fecha_creacion TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE roles (
  id SERIAL PRIMARY KEY,
  nombre VARCHAR(50) NOT NULL UNIQUE,
  tipo rol_tipo NOT NULL DEFAULT 'cliente',
  sucursal_id INT DEFAULT NULL REFERENCES sucursales(id) ON DELETE RESTRICT,
  puede_gestionar_roles SMALLINT NOT NULL DEFAULT 0,
  puede_ver_panel_master SMALLINT NOT NULL DEFAULT 0
);

INSERT INTO roles (id, nombre, tipo, puede_gestionar_roles, puede_ver_panel_master) VALUES
(1, 'Admin Master', 'master', 1, 1),
(2, 'Cliente', 'cliente', 0, 0),
(3, 'Admin de Tienda', 'tienda', 1, 0);

-- Ajustar secuencia de roles si es necesario
SELECT setval('roles_id_seq', (SELECT MAX(id) FROM roles));

-- 1.1 PERMISOS DEL PANEL
CREATE TABLE permisos (
  id SERIAL PRIMARY KEY,
  clave VARCHAR(80) NOT NULL UNIQUE,
  nombre VARCHAR(120) NOT NULL
);

INSERT INTO permisos (clave, nombre) VALUES
('dashboard.ver', 'Ver dashboard'),
('pedidos.gestionar', 'Gestionar pedidos'),
('productos.gestionar', 'Gestionar productos'),
('catalogo.gestionar', 'Gestionar salsas, toppings y adiciones'),
('clientes.ver', 'Ver clientes'),
('ventas.ver', 'Ver ventas'),
('configuracion.gestionar', 'Gestionar configuración'),
('roles.gestionar', 'Crear y administrar roles de tienda'),
('usuarios.gestionar', 'Crear y administrar usuarios de tienda');

CREATE TABLE rol_permisos (
  rol_id INT NOT NULL,
  permiso_id INT NOT NULL,
  PRIMARY KEY (rol_id, permiso_id),
  FOREIGN KEY (rol_id) REFERENCES roles(id) ON DELETE CASCADE,
  FOREIGN KEY (permiso_id) REFERENCES permisos(id) ON DELETE CASCADE
);

INSERT INTO rol_permisos (rol_id, permiso_id)
SELECT 1, id FROM permisos;
INSERT INTO rol_permisos (rol_id, permiso_id)
SELECT 3, id FROM permisos WHERE clave IN ('dashboard.ver','pedidos.gestionar','productos.gestionar','catalogo.gestionar','clientes.ver','ventas.ver','roles.gestionar','usuarios.gestionar');

-- 2. USUARIOS
CREATE TABLE usuarios (
  id SERIAL PRIMARY KEY,
  rol_id INT NOT NULL DEFAULT 2,
  nombre VARCHAR(100) NOT NULL,
  email VARCHAR(100) NOT NULL UNIQUE,
  password VARCHAR(255) NOT NULL,
  telefono VARCHAR(20) DEFAULT NULL,
  direccion VARCHAR(255) DEFAULT NULL,
  google_sub VARCHAR(255) DEFAULT NULL UNIQUE,
  debe_cambiar_password SMALLINT NOT NULL DEFAULT 0,
  fecha_registro TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (rol_id) REFERENCES roles(id) ON DELETE CASCADE
);

INSERT INTO usuarios (id, rol_id, nombre, email, password, telefono, direccion, debe_cambiar_password) VALUES
(1, 1, 'Usuario Demo', 'demo@poststick.local', '$2y$10$7EqJtq98hPqEX7fNZaFWoO9Jz8Qv9wTn3g7nR2s8F6yK1mV5xQpLe', '', 'Sede Demo', 0),
(2, 2, 'Cliente Demo', 'cliente@poststick.local', '$2y$10$7EqJtq98hPqEX7fNZaFWoO9Jz8Qv9wTn3g7nR2s8F6yK1mV5xQpLe', '', 'Sede Demo', 0),
(3, 3, 'Operador Demo', 'operador@poststick.local', '$2y$10$7EqJtq98hPqEX7fNZaFWoO9Jz8Qv9wTn3g7nR2s8F6yK1mV5xQpLe', '', 'Sede Demo', 0);

SELECT setval('usuarios_id_seq', (SELECT MAX(id) FROM usuarios));

-- 3. CATEGORIAS
CREATE TABLE categorias (
  id SERIAL PRIMARY KEY,
  nombre VARCHAR(100) NOT NULL,
  descripcion TEXT DEFAULT NULL,
  activo SMALLINT NOT NULL DEFAULT 1
);

INSERT INTO categorias (id, nombre, descripcion, activo) VALUES
(1, 'Fresas con Crema', 'Nuestras deliciosas copas de fresas con crema artesanal', 1),
(2, 'Especialidades Mango', 'Combinaciones refrescantes con mango dulce y cremoso', 1);

SELECT setval('categorias_id_seq', (SELECT MAX(id) FROM categorias));

-- 4. PRODUCTOS
CREATE TABLE productos (
  id SERIAL PRIMARY KEY,
  categoria_id INT NOT NULL,
  nombre VARCHAR(100) NOT NULL,
  tamano VARCHAR(50) NOT NULL,
  descripcion TEXT NOT NULL,
  precio_base DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  costo DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  max_salsas INT NOT NULL DEFAULT 1,
  max_toppings_clasicos INT NOT NULL DEFAULT 0,
  max_toppings_especiales INT NOT NULL DEFAULT 0,
  incluye_nutella SMALLINT NOT NULL DEFAULT 0,
  incluye_kiwi_fresa SMALLINT NOT NULL DEFAULT 0,
  incluye_crema_mango SMALLINT NOT NULL DEFAULT 0,
  imagen VARCHAR(255) DEFAULT NULL,
  activo SMALLINT NOT NULL DEFAULT 1,
  stock_actual INT NOT NULL DEFAULT 20,
  stock_minimo INT NOT NULL DEFAULT 5,
  FOREIGN KEY (categoria_id) REFERENCES categorias(id) ON DELETE CASCADE
);

-- Imágenes de productos persistidas en PostgreSQL para no depender del disco efímero.
CREATE TABLE imagenes_productos (
  id SERIAL PRIMARY KEY,
  archivo VARCHAR(120) NOT NULL UNIQUE,
  mime VARCHAR(80) NOT NULL,
  datos BYTEA NOT NULL,
  fecha_creacion TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE producto_variantes (
  id SERIAL PRIMARY KEY,
  producto_id INT NOT NULL,
  nombre VARCHAR(100) NOT NULL,
  precio_adicional DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  stock_actual INT NOT NULL DEFAULT 20,
  activo SMALLINT NOT NULL DEFAULT 1,
  FOREIGN KEY (producto_id) REFERENCES productos(id) ON DELETE CASCADE
);

-- 4.1 SUCURSALES, PROVEEDORES E INVENTARIO
CREATE TABLE proveedores (
  id SERIAL PRIMARY KEY,
  nombre VARCHAR(120) NOT NULL,
  contacto VARCHAR(120) DEFAULT NULL,
  telefono VARCHAR(30) DEFAULT NULL,
  email VARCHAR(120) DEFAULT NULL,
  activo SMALLINT NOT NULL DEFAULT 1,
  fecha_creacion TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE inventario_sucursal (
  producto_id INT NOT NULL,
  sucursal_id INT NOT NULL,
  stock_actual INT NOT NULL DEFAULT 0,
  stock_minimo INT NOT NULL DEFAULT 5,
  PRIMARY KEY (producto_id, sucursal_id),
  FOREIGN KEY (producto_id) REFERENCES productos(id) ON DELETE CASCADE,
  FOREIGN KEY (sucursal_id) REFERENCES sucursales(id) ON DELETE CASCADE
);

CREATE TABLE inventario_movimientos (
  id SERIAL PRIMARY KEY,
  producto_id INT NOT NULL,
  sucursal_id INT NOT NULL,
  tipo movimiento_tipo NOT NULL,
  cantidad INT NOT NULL,
  motivo VARCHAR(255) DEFAULT NULL,
  usuario_id INT DEFAULT NULL,
  fecha_creacion TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (producto_id) REFERENCES productos(id) ON DELETE CASCADE,
  FOREIGN KEY (sucursal_id) REFERENCES sucursales(id) ON DELETE CASCADE
);

INSERT INTO sucursales (id, nombre, direccion, telefono) VALUES (1, 'Sede Principal', 'Fusagasugá, Cundinamarca, Colombia', '0000000000');
SELECT setval('sucursales_id_seq', (SELECT MAX(id) FROM sucursales));

INSERT INTO productos (id, categoria_id, nombre, tamano, descripcion, precio_base, max_salsas, max_toppings_clasicos, max_toppings_especiales, incluye_nutella, incluye_kiwi_fresa, incluye_crema_mango, imagen, activo) VALUES
(1, 1, 'FRESS MINI', '8 oz', '🍓 Crema + Fresas | 🍫 1 Salsa | 🍪 2 Toppings clásicos | 🍬 1 Topping especial', 9000.00, 1, 2, 1, 0, 0, 0, 'assets/img/fress_mini.png', 1),
(2, 1, 'FRESS MEDIUM', '12 oz', '🍓 Crema + Fresas | 🍫 1 Salsa | 🍪 2 Toppings clásicos | 🍬 2 Toppings especiales | 🍯 Cubierto en Nutella', 13000.00, 1, 2, 2, 1, 0, 0, 'assets/img/fress_medium.png', 1),
(3, 2, 'MANGO CREAM', '12 oz', '🥭 Crema de mango artesanal | 🌺 Salsa de maracuyá', 13000.00, 1, 0, 0, 0, 0, 1, 'assets/img/mango_cream.png', 1),
(4, 1, 'FRESS SUPER', '14 oz', '🍓 Crema + Fresas | 🍫 2 Salsas | 🍪 3 Toppings clásicos | 🍬 2 Toppings especiales | 🍯 Cubierto en Nutella', 15000.00, 2, 3, 2, 1, 0, 0, 'assets/img/fress_super.png', 1),
(5, 1, 'FRESS BIG LOVE', '16 oz', '🍓 Crema + Fresas | 🍫 2 Salsas | 🍪 3 Toppings clásicos | 🍬 3 Toppings especiales | 🍯 Cubierto en Nutella | 🥝 Kiwi y Fresa fresca', 18000.00, 2, 3, 3, 1, 1, 0, 'assets/img/fress_big_love.png', 1),
(6, 1, 'FRESS TRADICIÓN', '12 oz', '🍓 Fresas frescas seleccionadas | 🍦 Crema artesanal | 🍫 1 Salsa a elección', 6000.00, 1, 0, 0, 0, 0, 0, 'assets/img/fress_tradicion.png', 1),
(7, 1, 'FRESAS CON CHOCOLATE NEGRO', '12 oz', 'Fresas + chocolate negro + 1 topping a elegir', 14000.00, 0, 1, 0, 0, 0, 0, 'assets/img/menu_poststick_1.jpeg', 1),
(8, 1, 'FRESAS CON CHOCOLATE BLANCO', '12 oz', 'Fresas + chocolate blanco + 1 topping a elegir', 16000.00, 0, 1, 0, 0, 0, 0, 'assets/img/menu_poststick_1.jpeg', 1),
(9, 1, 'CHOCO CREAM LOVE BOWL', '26 oz', 'Fresas + crema + chocolate derretido + 1 topping a elegir', 23000.00, 0, 1, 0, 0, 0, 0, 'assets/img/menu_poststick_1.jpeg', 1),
(10, 1, 'MALTEADA', '12 oz', 'Sabor a elegir + crema chantilly + topping + 1 salsa', 12000.00, 1, 1, 0, 0, 0, 0, 'assets/img/menu_poststick_2.jpeg', 1),
(11, 1, 'OBLEA SENCILLA', 'Porción', 'Oblea con manjar de arequipe', 2000.00, 0, 0, 0, 0, 0, 0, 'assets/img/menu_poststick_2.jpeg', 1),
(12, 1, 'OBLEA TRADICIÓN', 'Porción', 'Oblea + manjar de arequipe + queso + crema + 1 salsa', 4000.00, 1, 0, 0, 0, 0, 0, 'assets/img/menu_poststick_2.jpeg', 1),
(13, 1, 'OBLEA ESPECIAL', 'Porción', 'Oblea + manjar + queso + crema + 1 fruta + 1 topping clásico + 1 salsa', 8000.00, 1, 1, 0, 0, 0, 0, 'assets/img/menu_poststick_2.jpeg', 1),
(14, 1, 'OBLEA GRAN FRESS LOVE', 'Porción', 'Oblea + manjar + queso + crema + 2 frutas + 2 toppings clásicos + 1 salsa', 15000.00, 1, 2, 0, 0, 0, 0, 'assets/img/menu_poststick_2.jpeg', 1),
(15, 1, 'JUGO NATURAL EN AGUA', 'Vaso', 'Jugo natural de fruta preparado en agua', 6000.00, 0, 0, 0, 0, 0, 0, 'assets/img/menu_poststick_2.jpeg', 1),
(16, 1, 'JUGO NATURAL EN LECHE', 'Vaso', 'Jugo natural de fruta preparado en leche', 8000.00, 0, 0, 0, 0, 0, 0, 'assets/img/menu_poststick_2.jpeg', 1),
(17, 1, 'ENSALADA MINI LOVE', 'Porción', 'Ensalada de frutas con crema, queso y una porción de helado', 16000.00, 0, 0, 0, 0, 0, 0, 'assets/img/menu_poststick_2.jpeg', 1),
(18, 1, 'ENSALADA MAXI LOVE', 'Porción', 'Ensalada grande de frutas con crema, queso y dos porciones de helado', 20000.00, 0, 0, 0, 0, 0, 0, 'assets/img/menu_poststick_2.jpeg', 1);

SELECT setval('productos_id_seq', (SELECT MAX(id) FROM productos));

INSERT INTO inventario_sucursal (producto_id, sucursal_id, stock_actual, stock_minimo)
SELECT id, 1, stock_actual, stock_minimo FROM productos;

UPDATE roles SET sucursal_id = 1 WHERE id = 3;

-- 5. SALSAS
CREATE TABLE salsas (
  id SERIAL PRIMARY KEY,
  nombre VARCHAR(100) NOT NULL,
  imagen VARCHAR(255) DEFAULT NULL,
  activo SMALLINT NOT NULL DEFAULT 1
);

INSERT INTO salsas (id, nombre, imagen, activo) VALUES
(1, 'Arequipe', 'assets/img/salsas/arequipe.png', 1),
(2, 'Chocolate', 'assets/img/salsas/chocolate.png', 1),
(3, 'Leche condensada', 'assets/img/salsas/leche_condensada.png', 1),
(4, 'Fresa', 'assets/img/salsas/fresa.png', 1),
(5, 'Mora', 'assets/img/salsas/mora.png', 1),
(6, 'Kiwi', 'assets/img/salsas/kiwi.png', 1),
(7, 'Maracuyá', 'assets/img/salsas/maracuya.png', 1),
(8, 'Chicle', 'assets/img/salsas/chicle.png', 1);

SELECT setval('salsas_id_seq', (SELECT MAX(id) FROM salsas));

-- 6. TOPPINGS
CREATE TABLE toppings (
  id SERIAL PRIMARY KEY,
  nombre VARCHAR(100) NOT NULL,
  tipo topping_tipo NOT NULL,
  imagen VARCHAR(255) DEFAULT NULL,
  activo SMALLINT NOT NULL DEFAULT 1
);

INSERT INTO toppings (id, nombre, tipo, imagen, activo) VALUES
(1, 'Chips de chocolate blanco', 'clasico', 'assets/img/toppings/chips_blanco.png', 1),
(2, 'Chips de chocolate negro', 'clasico', 'assets/img/toppings/chips_negro.png', 1),
(3, 'Grajeas de colores', 'clasico', 'assets/img/toppings/grajeas.png', 1),
(4, 'Galleta Noel', 'clasico', 'assets/img/toppings/galleta_noel.png', 1),
(5, 'Zucaritas', 'clasico', 'assets/img/toppings/zucaritas.png', 1),
(6, 'Choco Krispi', 'clasico', 'assets/img/toppings/choco_krispi.png', 1),
(7, 'Gusanitos', 'clasico', 'assets/img/toppings/gusanitos.png', 1),
(8, 'Nanos', 'clasico', 'assets/img/toppings/nanos.png', 1),
(9, 'Lluvia de chocolate', 'clasico', 'assets/img/toppings/lluvia_chocolate.png', 1),
(10, 'Leche en polvo', 'clasico', 'assets/img/toppings/leche_polvo.png', 1),
(11, 'Moritas', 'clasico', 'assets/img/toppings/moritas.png', 1),
(12, 'Mini Chips', 'especial', 'assets/img/toppings/minichips.png', 1),
(13, 'Oreo', 'especial', 'assets/img/toppings/oreo.png', 1),
(14, 'Brownie', 'especial', 'assets/img/toppings/brownie.png', 1),
(15, 'Masmelos', 'especial', 'assets/img/toppings/masmelos.png', 1),
(16, 'M&M', 'especial', 'assets/img/toppings/mym.png', 1),
(17, 'Chocomelos', 'especial', 'assets/img/toppings/chocomelos.png', 1),
(18, 'Barquillo', 'especial', 'assets/img/toppings/barquillo.png', 1),
(19, 'Quipitos', 'especial', 'assets/img/toppings/quipitos.png', 1),
(20, 'Granola', 'especial', 'assets/img/toppings/granola.png', 1),
(21, 'Almendra laminada', 'especial', 'assets/img/toppings/almendra.png', 1),
(22, 'Maní', 'especial', 'assets/img/toppings/mani.png', 1),
(23, 'Golochips', 'especial', 'assets/img/toppings/golochips.png', 1),
(24, 'Choco Ramo', 'especial', 'assets/img/toppings/choco_ramo.png', 1);

SELECT setval('toppings_id_seq', (SELECT MAX(id) FROM toppings));

-- 7. ADICIONES
CREATE TABLE adiciones (
  id SERIAL PRIMARY KEY,
  nombre VARCHAR(100) NOT NULL,
  precio DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  imagen VARCHAR(255) DEFAULT NULL,
  activo SMALLINT NOT NULL DEFAULT 1
);

INSERT INTO adiciones (id, nombre, precio, imagen, activo) VALUES
(1, 'Topping clásico extra', 1500.00, 'assets/img/adiciones/topping_clasico.png', 1),
(2, 'Topping especial extra', 2500.00, 'assets/img/adiciones/topping_especial.png', 1),
(3, 'Nutella', 3000.00, 'assets/img/adiciones/nutella.png', 1),
(4, 'Helado', 3500.00, 'assets/img/adiciones/helado.png', 1),
(5, 'Queso', 3000.00, 'assets/img/adiciones/queso.png', 1),
(6, 'Perlas explosivas', 3500.00, 'assets/img/adiciones/perlas.png', 1);

SELECT setval('adiciones_id_seq', (SELECT MAX(id) FROM adiciones));

-- 8. PUNTOS DE RECOGIDA
CREATE TABLE puntos_recogida (
  id SERIAL PRIMARY KEY,
  sucursal_id INT NOT NULL DEFAULT 1 REFERENCES sucursales(id) ON DELETE RESTRICT,
  nombre VARCHAR(150) NOT NULL,
  direccion VARCHAR(255) NOT NULL,
  telefono VARCHAR(30) NOT NULL,
  horario_atencion VARCHAR(150) NOT NULL,
  activo SMALLINT NOT NULL DEFAULT 1
);

INSERT INTO puntos_recogida (id, nombre, direccion, telefono, horario_atencion, activo) VALUES
(1, 'Post Stick Fusagasugá Centro', 'Fusagasugá, Cundinamarca', '000 000 0000', 'Lunes a Domingo: 11:00 AM - 9:00 PM', 1),
(2, 'Post Stick Fusagasugá', 'Fusagasugá, Cundinamarca', '304 206 5276', 'Lunes a Domingo: 12:00 PM - 10:00 PM', 1);

SELECT setval('puntos_recogida_id_seq', (SELECT MAX(id) FROM puntos_recogida));

-- 9. HORARIOS DE RECOGIDA
CREATE TABLE horarios_recogida (
  id SERIAL PRIMARY KEY,
  punto_id INT NOT NULL,
  hora VARCHAR(20) NOT NULL,
  activo SMALLINT NOT NULL DEFAULT 1,
  FOREIGN KEY (punto_id) REFERENCES puntos_recogida(id) ON DELETE CASCADE
);

INSERT INTO horarios_recogida (punto_id, hora) VALUES
(1, '12:00 PM'), (1, '01:00 PM'), (1, '02:00 PM'), (1, '03:00 PM'),
(1, '04:00 PM'), (1, '05:00 PM'), (1, '06:00 PM'), (1, '07:00 PM'), (1, '08:00 PM'),
(2, '12:30 PM'), (2, '01:30 PM'), (2, '02:30 PM'), (2, '03:30 PM'),
(2, '04:30 PM'), (2, '05:30 PM'), (2, '06:30 PM'), (2, '07:30 PM'), (2, '08:30 PM');

-- 10. CARRITO
CREATE TABLE carrito (
  id SERIAL PRIMARY KEY,
  usuario_id INT DEFAULT NULL UNIQUE,
  session_id VARCHAR(255) NOT NULL UNIQUE,
  fecha_actualizacion TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
);

CREATE TABLE carrito_detalle (
  id SERIAL PRIMARY KEY,
  carrito_id INT NOT NULL,
  producto_id INT NOT NULL,
  variante_id INT DEFAULT NULL,
  cantidad INT NOT NULL DEFAULT 1,
  precio_unitario DECIMAL(10,2) NOT NULL,
  subtotal DECIMAL(10,2) NOT NULL,
  notas VARCHAR(255) DEFAULT NULL,
  FOREIGN KEY (carrito_id) REFERENCES carrito(id) ON DELETE CASCADE,
  FOREIGN KEY (producto_id) REFERENCES productos(id) ON DELETE CASCADE,
  FOREIGN KEY (variante_id) REFERENCES producto_variantes(id) ON DELETE SET NULL
);

CREATE TABLE carrito_salsas (
  id SERIAL PRIMARY KEY,
  detalle_id INT NOT NULL,
  salsa_id INT NOT NULL,
  FOREIGN KEY (detalle_id) REFERENCES carrito_detalle(id) ON DELETE CASCADE,
  FOREIGN KEY (salsa_id) REFERENCES salsas(id) ON DELETE CASCADE
);

CREATE TABLE carrito_toppings (
  id SERIAL PRIMARY KEY,
  detalle_id INT NOT NULL,
  topping_id INT NOT NULL,
  FOREIGN KEY (detalle_id) REFERENCES carrito_detalle(id) ON DELETE CASCADE,
  FOREIGN KEY (topping_id) REFERENCES toppings(id) ON DELETE CASCADE
);

CREATE TABLE carrito_adiciones (
  id SERIAL PRIMARY KEY,
  detalle_id INT NOT NULL,
  adicion_id INT NOT NULL,
  cantidad INT NOT NULL DEFAULT 1,
  precio_unitario DECIMAL(10,2) NOT NULL,
  FOREIGN KEY (detalle_id) REFERENCES carrito_detalle(id) ON DELETE CASCADE,
  FOREIGN KEY (adicion_id) REFERENCES adiciones(id) ON DELETE CASCADE
);

-- 11. PEDIDOS
CREATE TABLE pedidos (
  id SERIAL PRIMARY KEY,
  numero_pedido VARCHAR(50) NOT NULL UNIQUE,
  usuario_id INT DEFAULT NULL,
  sucursal_id INT NOT NULL DEFAULT 1,
  nombre_cliente VARCHAR(100) NOT NULL,
  email_cliente VARCHAR(100) NOT NULL,
  telefono_cliente VARCHAR(30) NOT NULL,
  tipo_entrega entrega_tipo NOT NULL,
  punto_recogida_id INT DEFAULT NULL,
  fecha_recogida DATE DEFAULT NULL,
  hora_recogida VARCHAR(20) DEFAULT NULL,
  direccion_entrega VARCHAR(255) DEFAULT NULL,
  notas TEXT DEFAULT NULL,
  subtotal DECIMAL(10,2) NOT NULL,
  costo_envio DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  total DECIMAL(10,2) NOT NULL,
  metodo_pago VARCHAR(50) NOT NULL DEFAULT 'efectivo',
  estado pedido_estado NOT NULL DEFAULT 'Pendiente',
  fecha_creacion TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE SET NULL,
  FOREIGN KEY (sucursal_id) REFERENCES sucursales(id) ON DELETE RESTRICT,
  FOREIGN KEY (punto_recogida_id) REFERENCES puntos_recogida(id) ON DELETE SET NULL
);

CREATE TABLE pedido_detalle (
  id SERIAL PRIMARY KEY,
  pedido_id INT NOT NULL,
  producto_id INT NOT NULL,
  variante_id INT DEFAULT NULL,
  nombre_producto VARCHAR(100) NOT NULL,
  tamano_producto VARCHAR(50) NOT NULL,
  cantidad INT NOT NULL DEFAULT 1,
  precio_unitario DECIMAL(10,2) NOT NULL,
  subtotal DECIMAL(10,2) NOT NULL,
  FOREIGN KEY (pedido_id) REFERENCES pedidos(id) ON DELETE CASCADE,
  FOREIGN KEY (producto_id) REFERENCES productos(id) ON DELETE CASCADE,
  FOREIGN KEY (variante_id) REFERENCES producto_variantes(id) ON DELETE SET NULL
);

CREATE TABLE pedido_salsas (
  id SERIAL PRIMARY KEY,
  detalle_id INT NOT NULL,
  salsa_id INT DEFAULT NULL,
  nombre_salsa VARCHAR(100) NOT NULL,
  FOREIGN KEY (detalle_id) REFERENCES pedido_detalle(id) ON DELETE CASCADE
);

CREATE TABLE pedido_toppings (
  id SERIAL PRIMARY KEY,
  detalle_id INT NOT NULL,
  topping_id INT DEFAULT NULL,
  nombre_topping VARCHAR(100) NOT NULL,
  tipo_topping topping_tipo NOT NULL,
  FOREIGN KEY (detalle_id) REFERENCES pedido_detalle(id) ON DELETE CASCADE
);

CREATE TABLE pedido_adiciones (
  id SERIAL PRIMARY KEY,
  detalle_id INT NOT NULL,
  adicion_id INT DEFAULT NULL,
  nombre_adicion VARCHAR(100) NOT NULL,
  cantidad INT NOT NULL DEFAULT 1,
  precio_unitario DECIMAL(10,2) NOT NULL,
  FOREIGN KEY (detalle_id) REFERENCES pedido_detalle(id) ON DELETE CASCADE
);

-- 12. CONFIGURACION
CREATE TABLE configuracion (
  clave VARCHAR(100) PRIMARY KEY,
  valor TEXT NOT NULL
);

INSERT INTO configuracion (clave, valor) VALUES
('nombre_tienda', 'Post Stick'),
('eslogan', 'Fresas hechas para enamorar ❤️'),
('telefono_contacto', '000 000 0000'),
('email_contacto', 'demo@poststick.local'),
('direccion_principal', 'Fusagasugá, Cundinamarca, Colombia'),
('costo_envio', '5000.00'),
('color_primario', '#D90429'),
('color_hover', '#EF233C'),
('color_acento', '#FF85A1'),
('color_fondo', '#FFF0F3'),
('color_oscuro', '#3D2314'),
('moneda', 'COP');
