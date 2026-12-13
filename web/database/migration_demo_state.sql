-- Datos ficticios mínimos para mostrar una tienda virtual de demostración.
-- Crea solo cuentas ficticias de demostración; no contiene datos personales reales.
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

INSERT INTO roles (id, nombre, tipo, puede_gestionar_roles, puede_ver_panel_master)
VALUES
    (1, 'Administrador demo', 'master', 1, 1),
    (2, 'Cliente demo', 'cliente', 0, 0);

INSERT INTO usuarios (id, rol_id, nombre, email, password, telefono, direccion, debe_cambiar_password)
VALUES
    (1, 1, 'Administrador demo', 'admin@poststick.local', '$2y$12$EucCU6AJ0zXn3811Ey76oOJNBNaVXAxdQCkF.O3JyDRsBpa5GGNUa', '', 'Demo', 0),
    (2, 2, 'Cliente demo', 'demo@poststick.local', '$2y$12$EucCU6AJ0zXn3811Ey76oOJNBNaVXAxdQCkF.O3JyDRsBpa5GGNUa', '', 'Demo', 0);

INSERT INTO sucursales (id, nombre, direccion, telefono)
VALUES (1, 'Punto demo', 'Ubicación de muestra', '0000000000');

INSERT INTO categorias (id, nombre, descripcion, activo)
VALUES (1, 'Colección demo', 'Productos ficticios para mostrar la tienda.', 1);

INSERT INTO productos (
    id, categoria_id, nombre, tamano, descripcion, precio_base, costo,
    max_salsas, max_toppings_clasicos, max_toppings_especiales,
    imagen, activo, stock_actual, stock_minimo
)
VALUES
    (1, 1, 'Demo Mini', 'Pequeño', 'Producto ficticio de demostración.', 9000.00, 0.00, 1, 1, 0, 'assets/img/post_mini.png', 1, 10, 1),
    (2, 1, 'Demo Clásico', 'Mediano', 'Producto ficticio de demostración.', 13000.00, 0.00, 1, 2, 1, 'assets/img/post_medium.png', 1, 10, 1),
    (3, 1, 'Demo Especial', 'Grande', 'Producto ficticio de demostración.', 18000.00, 0.00, 2, 2, 1, 'assets/img/post_super.png', 1, 10, 1);

INSERT INTO inventario_sucursal (producto_id, sucursal_id, stock_actual, stock_minimo)
SELECT id, 1, stock_actual, stock_minimo FROM productos;

SELECT setval('sucursales_id_seq', 1);
SELECT setval('roles_id_seq', 2);
SELECT setval('usuarios_id_seq', 2);
SELECT setval('categorias_id_seq', 1);
SELECT setval('productos_id_seq', 3);
