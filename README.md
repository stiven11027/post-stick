# Post Stick · tienda virtual demo

Este repositorio muestra una tienda virtual de demostración con PHP/PostgreSQL y Flutter. El contenido es ficticio y no incluye usuarios, credenciales, pedidos ni datos personales reales.

## Qué muestra la demo

- Web y app con una portada de tienda virtual.
- Catálogo de tres productos ficticios: Demo Mini, Demo Clásico y Demo Especial.
- Imágenes locales de muestra y precios ilustrativos.
- API de catálogo conectada a la base demo.
- Inicio de sesión demo para cliente y administrador.
- Carrito, compra y CRUD de productos funcionando con datos de prueba.
- Modo claro/oscuro persistente en web y app Flutter, con diseño demo neutro.
- Pruebas API, E2E, Flutter y k6.

No se usan marcas heredadas, imágenes temáticas ni contenido real.

## Ejecutar la web

Desde `web/`:

```bash
copy .env.example .env
docker compose up --build -d
```

Abre `http://localhost:8080`. Para usar el puerto 8090:

```powershell
$env:WEB_PORT="8090"
docker compose up --build -d
```

Al crear el volumen PostgreSQL se cargan el esquema, las migraciones y `database/migration_demo_state.sql`. Este último limpia los datos y crea únicamente los tres productos ficticios de presentación.

## API

```bash
curl http://localhost:8080/api/health.php
curl http://localhost:8080/api/productos.php
```

La salud incluye `demo_activa: true`. El catálogo devuelve tres productos con nombre `Demo ...`.

Credenciales ficticias para probar la demo:

- Cliente: `demo@poststick.local` / `demo1234`
- Administrador: `admin@poststick.local` / `demo1234`

La base no contiene datos personales reales. Los tokens y pedidos se crean solo durante la prueba.

## Ejecutar la app Flutter

Desde `app/`:

```bash
flutter run -d chrome --web-port 8091 --dart-define=POST_STICK_API_URL=http://localhost:8090/api
```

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

## k6

```bash
k6 run -e BASE_URL=http://localhost:8080 performance/api.js
```

k6 verifica que la API responde, que la base está en modo demo y que el catálogo contiene los tres productos ficticios.

## GitHub Actions

Cada push a `main` ejecuta sintaxis PHP, carga la base demo, pruebas API, E2E y k6. El flujo está en [`.github/workflows/ci.yml`](.github/workflows/ci.yml).
