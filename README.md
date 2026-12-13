# Estado vacío

Este repositorio conserva la estructura técnica de una aplicación PHP/PostgreSQL y Flutter, pero su estado actual es deliberadamente vacío:

- La web pública no renderiza textos, imágenes, menús, formularios ni productos.
- La aplicación Flutter inicia con una pantalla vacía.
- La base de datos conserva el esquema, pero se limpia al inicializarse y queda sin registros.
- La API de catálogo responde `{"productos":[]}`.
- Las pruebas verifican el estado vacío y la salud técnica del sistema.

## Ejecutar la web

Desde `web/`:

```bash
copy .env.example .env
docker compose up --build -d
```

La web queda disponible en `http://localhost:8080`. Para usar otro puerto:

```bash
$env:WEB_PORT="8090"
docker compose up --build -d
```

Al recrear el volumen de PostgreSQL se ejecutan el esquema, las migraciones y `database/migration_empty_state.sql`, que deja todas las tablas sin datos.

## API vacía

```bash
curl http://localhost:8080/api/health.php
curl http://localhost:8080/api/productos.php
```

La respuesta de salud incluye `datos_vacios: true` cuando no hay usuarios, tokens, productos ni pedidos. El catálogo responde con un arreglo vacío.

## Pruebas

Desde `web/`:

```bash
npm ci
npx playwright install --with-deps chromium
BASE_URL=http://localhost:8080 npm run test:api
BASE_URL=http://localhost:8080 npm run test:e2e
```

Desde `app/`:

```bash
flutter test
flutter build web --release
```

La prueba E2E confirma que la web y sus rutas públicas no tienen contenido visible. La prueba Flutter confirma que la aplicación no muestra textos, imágenes ni barras de navegación.

## k6

```bash
k6 run -e BASE_URL=http://localhost:8080 performance/api.js
```

k6 comprueba que la API responde correctamente, que la base informa un estado vacío y que el catálogo no contiene productos.

## GitHub Actions

Cada push a `main` ejecuta:

1. Sintaxis PHP.
2. Inicialización de PostgreSQL con estado vacío.
3. Pruebas API.
4. Pruebas E2E.
5. Prueba k6.

El flujo está definido en [`.github/workflows/ci.yml`](.github/workflows/ci.yml).
