# Carga de imágenes desde la app

La app usa el endpoint autenticado `POST /api/subir_imagen.php`.

## Solicitud

- Encabezado: `Authorization: Bearer <token_api>`.
- Tipo: `multipart/form-data`.
- Campo obligatorio: `imagen_archivo`.
- Formatos permitidos: JPG, PNG, WEBP y GIF.
- Tamaño máximo: 5 MB.
- Dimensiones máximas: 4096 × 4096 px.

## Respuesta exitosa

```json
{
  "ok": true,
  "imagen": "https://dominio/api/imagen_producto.php?archivo=producto_<token>.jpg"
}
```

Después de recibir `imagen`, la app debe enviarla en el campo `imagen` de `POST /api/gestion.php` con:

```json
{
  "modulo": "productos",
  "accion": "editar",
  "id": 123,
  "imagen": "https://dominio/api/imagen_producto.php?archivo=producto_<token>.jpg"
}
```

La carga requiere el permiso `productos.gestionar`. El archivo se almacena en la tabla `imagenes_productos`; no se ejecuta desde el filesystem público.
