# Post Stick

Post Stick es una copia demostrativa e independiente de Fress and Love para
mostrar en el portafolio de Stiven Cifuentes. Conserva la experiencia de tienda
virtual, pero usa identidad azul y blanca, datos de prueba y pagos simulados.

## Estructura

- `web/`: tienda PHP, API, catálogo, carrito, pedidos y base de datos PostgreSQL.
- `app/`: aplicación Flutter para Android y web.

## Seguridad

Esta copia no debe conectarse a la base de datos, Firebase, correo ni pagos de
Fress and Love en producción. Copia `.env.example` como `.env` dentro de `web/`
y configura una base de datos independiente para Post Stick.

## Ejecutar la web en XAMPP

1. Copia `web/` dentro de `C:\xampp\htdocs\post-stick` o configura un alias.
2. Crea una base de datos de prueba e importa `web/database/freslove_pg.sql`.
3. Configura `web/.env` con datos locales.
4. Abre `http://localhost/post-stick/`.

## Ejecutar la aplicación

Desde `app/`:

```bash
flutter pub get
flutter run
```

Para la API local:

```bash
flutter run --dart-define=POST_STICK_API_URL=http://localhost/post-stick/api
```

Para compilar la web Flutter:

```bash
flutter build web --release
```

Para generar un APK instalable de demostración:

```bash
flutter build apk --debug
```

El archivo queda en `app/build/app/outputs/flutter-apk/app-debug.apk`.

## Verificaciones realizadas

- `flutter analyze`: sin errores de compilación; quedan avisos de estilo heredados.
- `flutter build web --release`: correcto.
- `flutter build apk --debug`: correcto.
- Sintaxis PHP: correcta en los archivos de la web.
