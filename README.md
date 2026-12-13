# Post Stick

Post Stick es una tienda demostrativa de postres construida con PHP/PostgreSQL y una aplicación Flutter. Incluye catálogo, personalización, carrito, pedidos, roles administrativos y una API para el cliente móvil.

## Arquitectura y lógica

```text
Navegador / Flutter
        │
        ├── Web PHP: catálogo → personalización → carrito → checkout → pedido
        │                                      └── PostgreSQL
        └── API PHP: login → Bearer token → módulos protegidos
```

- `web/` contiene la tienda web, panel administrativo, API y scripts SQL.
- `web/api/_bootstrap.php` centraliza CORS, JSON, errores y autenticación Bearer.
- `POST /api/login.php` crea un token aleatorio, guarda solo su hash en `api_tokens` y lo valida en endpoints protegidos.
- Los permisos se resuelven por rol mediante `roles`, `permisos` y `rol_permisos`; las operaciones de gestión pasan por `gestion.php`.
- El pedido conserva el modo (`venta_rapida` o `para_llevar`), controla inventario y registra historial/auditoría según las migraciones.
- `app/` es el cliente Flutter y consume la API con `POST_STICK_API_URL`.

## Requisitos

- PHP 8.1+ con `pdo_pgsql`, PostgreSQL 14+ y Apache, o Docker Desktop.
- Node.js 20+ para las pruebas API/E2E.
- Flutter 3.x para la aplicación móvil.
- k6 para la prueba de carga.

## Configuración local con Docker

```bash
cd web
copy .env.example .env       # Windows; en Linux/macOS: cp .env.example .env
docker compose up --build -d
```

La web queda en `http://localhost:8080`. El servicio `db` importa `database/freslove_pg.sql` al crear el volumen por primera vez. Para una base existente, aplica además las migraciones `migration_mejoras.sql` y `migration_ventas_locales.sql`.

Si el puerto 8080 está ocupado, inicia con `WEB_PORT=8090` y abre `http://localhost:8090`.

Si se usa XAMPP, apunta el DocumentRoot a `web/`, crea la base `poststick_demo`, importa `web/database/freslove_pg.sql` y configura `web/.env` a partir de [`web/.env.example`](web/.env.example).

## API

Base local: `http://localhost:8080/api`.

| Método | Endpoint | Propósito | Auth |
|---|---|---|---|
| GET | `/health.php` | Estado de conexión y migraciones | No |
| GET | `/productos.php` | Catálogo activo | No |
| POST | `/login.php` | Crear token de sesión | No |
| GET | `/me.php` | Perfil y permisos | Bearer |
| GET | `/pedidos.php` | Pedidos del usuario/rol | Bearer |
| POST | `/gestion.php` | Operaciones administrativas | Bearer + permiso |

```bash
curl http://localhost:8080/api/health.php
curl http://localhost:8080/api/productos.php
curl -X POST http://localhost:8080/api/login.php -H "Content-Type: application/json" -d '{"email":"usuario@ejemplo.com","password":"tu-clave"}'
```

El login devuelve `token`; envíalo como `Authorization: Bearer TOKEN`. Nunca guardes credenciales reales en el repositorio.

## Pruebas API y E2E

Desde `web/`:

```bash
npm ci
npx playwright install --with-deps chromium
BASE_URL=http://localhost:8080 npm run test:api
BASE_URL=http://localhost:8080 npm run test:e2e
npm run test:e2e:ui
```

La suite API usa el runner nativo de Node y valida códigos HTTP, JSON y validación de payload. El E2E usa Playwright Chromium y verifica la landing, títulos, enlaces y navegación al catálogo.

## Usabilidad

La prueba E2E también revisa un recorrido móvil de 390 × 844 px:

- el documento declara `lang="es"`;
- el menú y la búsqueda tienen nombres accesibles para lectores de pantalla;
- la imagen principal tiene texto alternativo descriptivo;
- la página no genera desplazamiento horizontal en móvil;
- los enlaces principales se pueden localizar por su nombre visible.

Para una revisión manual, abre las herramientas del navegador en modo responsive, prueba solo con teclado (`Tab`, `Enter` y `Escape`) y confirma que el foco sea visible y que el menú colapsable pueda abrirse y cerrarse.

## k6: carga de API

`performance/api.js` ejecuta VUs escalonados sobre `/api/health.php` y `/api/productos.php`. Umbrales: menos de 1% de errores, p95 menor a 1 segundo y más de 99% de checks correctos.

```bash
k6 run -e BASE_URL=http://localhost:8080 performance/api.js
k6 run -e BASE_URL=https://tu-dominio.example performance/api.js
```

## Flutter

```bash
cd app
flutter pub get
flutter analyze
flutter test
flutter test integration_test/app_test.dart --dart-define=POST_STICK_API_URL=http://10.0.2.2:8080/api
flutter run --dart-define=POST_STICK_API_URL=http://localhost:8080/api
flutter build web --release
flutter build apk --debug
```

El flujo de integración público verifica la landing y el acceso al login. El login autenticado es opt-in mediante `E2E_EMAIL` y `E2E_PASSWORD`; pásalos solo como secretos locales/CI.

## GitHub Actions

`.github/workflows/ci.yml` se ejecuta en cada push a `main` y pull request:

1. valida la sintaxis de todos los PHP;
2. crea PostgreSQL, aplica esquema y migraciones y levanta el contenedor PHP;
3. ejecuta API y E2E y publica `playwright-report` como artefacto;
4. ejecuta el smoke test k6 contra el entorno desplegado.

El job k6 usa `https://post-stick-dbbq.onrender.com`; si cambia el dominio, actualiza `BASE_URL` en el workflow o conviértelo en una variable de repositorio.

## Seguridad y datos

Esta copia es independiente y no debe conectarse a la base de datos, Firebase, correo o pagos de Fress and Love. Mantén `.env`, contraseñas, tokens y credenciales OAuth fuera de Git. Los archivos de `web/storage/uploads` están ignorados por Git.
