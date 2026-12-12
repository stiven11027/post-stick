-- Actualización de ubicación: reemplaza referencias de Bogotá por Fusagasugá.
-- Ejecutar una vez en instalaciones existentes; las sentencias son idempotentes.
BEGIN;

UPDATE configuracion
SET valor = 'Fusagasugá, Cundinamarca, Colombia'
WHERE clave = 'direccion_principal'
  AND (valor ILIKE '%Bogot%' OR valor ILIKE '%Calle 63%');

UPDATE sucursales
SET direccion = 'Fusagasugá, Cundinamarca'
WHERE direccion ILIKE '%Bogot%'
   OR direccion ILIKE '%Calle 63%'
   OR direccion ILIKE '%Carrera 14%';

UPDATE puntos_recogida
SET nombre = CASE id
    WHEN 1 THEN 'Post Stick Fusagasugá Centro'
    WHEN 2 THEN 'Post Stick Fusagasugá'
    ELSE nombre
END,
direccion = 'Fusagasugá, Cundinamarca'
WHERE direccion ILIKE '%Bogot%'
   OR direccion ILIKE '%Calle 63%'
   OR direccion ILIKE '%Carrera 14%';

COMMIT;
