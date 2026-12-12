# Entrega de ventas locales

## 1. Base de datos

Ejecuta una sola vez en la base PostgreSQL de producción:

```sql
-- contenido de database/migration_ventas_locales.sql
```

La migración agrega `pedidos.modo_local`, sus valores válidos (`online`,
`venta_rapida`, `para_llevar`) y un índice para reportes.

## 2. Código web

Publica los cambios de `admin/pos.php`, `admin/ventas.php`, `api/modulos.php`,
`api/health.php` e `includes/venta_pos.php`. Después verifica:

```text
http://localhost/post-stick/api/health.php
```

La respuesta debe incluir `"modo_local":true` y `"ok":true`.

## 3. App

Instala `fressandlove.apk`. Es el mismo APK para todos los roles; los módulos
se muestran según la matriz de permisos del usuario y la sucursal asignada.
