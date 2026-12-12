-- Catálogo actualizado según el menú visual de Post Stick.
-- Ejecutar una sola vez en PostgreSQL de producción.

BEGIN;

-- Precios corregidos del menú actual.
UPDATE productos SET precio_base = 9000 WHERE UPPER(nombre) = 'FRESS MINI';
UPDATE productos SET precio_base = 13000 WHERE UPPER(nombre) = 'FRESS MEDIUM';
UPDATE productos SET precio_base = 13000 WHERE UPPER(nombre) = 'MANGO CREAM';
UPDATE productos SET precio_base = 15000 WHERE UPPER(nombre) = 'FRESS SUPER';
UPDATE productos SET precio_base = 18000 WHERE UPPER(nombre) = 'FRESS BIG LOVE';
UPDATE productos SET precio_base = 6000 WHERE UPPER(nombre) = 'FRESS TRADICIÓN';

-- Nuevos productos visibles en las imágenes del menú.
INSERT INTO productos (categoria_id, nombre, tamano, descripcion, precio_base, max_salsas, max_toppings_clasicos, max_toppings_especiales, imagen, activo, stock_actual, stock_minimo)
SELECT 1, v.nombre, v.tamano, v.descripcion, v.precio, v.max_salsas, v.max_clasicos, v.max_especiales, v.imagen, 1, 20, 5
FROM (VALUES
    ('FRESAS CON CHOCOLATE NEGRO', '12 oz', 'Fresas + chocolate negro + 1 topping a elegir', 14000, 0, 1, 0, 'assets/img/menu_poststick_1.jpeg'),
    ('FRESAS CON CHOCOLATE BLANCO', '12 oz', 'Fresas + chocolate blanco + 1 topping a elegir', 16000, 0, 1, 0, 'assets/img/menu_poststick_1.jpeg'),
    ('CHOCO CREAM LOVE BOWL', '26 oz', 'Fresas + crema + chocolate derretido + 1 topping a elegir', 23000, 0, 1, 0, 'assets/img/menu_poststick_1.jpeg'),
    ('MALTEADA', '12 oz', 'Sabor a elegir + crema chantilly + topping + 1 salsa', 12000, 1, 1, 0, 'assets/img/menu_poststick_2.jpeg'),
    ('OBLEA SENCILLA', 'Porción', 'Oblea con manjar de arequipe', 2000, 0, 0, 0, 'assets/img/menu_poststick_2.jpeg'),
    ('OBLEA TRADICIÓN', 'Porción', 'Oblea + manjar de arequipe + queso + crema + 1 salsa', 4000, 1, 0, 0, 'assets/img/menu_poststick_2.jpeg'),
    ('OBLEA ESPECIAL', 'Porción', 'Oblea + manjar + queso + crema + 1 fruta + 1 topping clásico + 1 salsa', 8000, 1, 1, 0, 'assets/img/menu_poststick_2.jpeg'),
    ('OBLEA GRAN FRESS LOVE', 'Porción', 'Oblea + manjar + queso + crema + 2 frutas + 2 toppings clásicos + 1 salsa', 15000, 1, 2, 0, 'assets/img/menu_poststick_2.jpeg'),
    ('JUGO NATURAL EN AGUA', 'Vaso', 'Jugo natural de fruta preparado en agua', 6000, 0, 0, 0, 'assets/img/menu_poststick_2.jpeg'),
    ('JUGO NATURAL EN LECHE', 'Vaso', 'Jugo natural de fruta preparado en leche', 8000, 0, 0, 0, 'assets/img/menu_poststick_2.jpeg'),
    ('ENSALADA MINI LOVE', 'Porción', 'Ensalada de frutas con crema, queso y una porción de helado', 16000, 0, 0, 0, 'assets/img/menu_poststick_2.jpeg'),
    ('ENSALADA MAXI LOVE', 'Porción', 'Ensalada grande de frutas con crema, queso y dos porciones de helado', 20000, 0, 0, 0, 'assets/img/menu_poststick_2.jpeg')
) AS v(nombre, tamano, descripcion, precio, max_salsas, max_clasicos, max_especiales, imagen)
WHERE NOT EXISTS (SELECT 1 FROM productos p WHERE UPPER(p.nombre) = UPPER(v.nombre));

SELECT setval('productos_id_seq', (SELECT MAX(id) FROM productos));

-- Habilita inventario inicial en cada sucursal existente para los productos nuevos.
INSERT INTO inventario_sucursal (producto_id, sucursal_id, stock_actual, stock_minimo)
SELECT p.id, s.id, p.stock_actual, p.stock_minimo
FROM productos p CROSS JOIN sucursales s
WHERE NOT EXISTS (
    SELECT 1 FROM inventario_sucursal i
    WHERE i.producto_id = p.id AND i.sucursal_id = s.id
);

COMMIT;
