# Post Stick

Aplicación Flutter para explorar y pedir postres de Post Stick. Incluye una experiencia para clientes y herramientas de operación para el personal y los administradores de tienda.

## Funciones

### Clientes

- Consultar el catálogo y personalizar productos.
- Usar el carrito y registrar pedidos en línea.
- Elegir entrega a domicilio o recogida, y seleccionar un método de pago.
- Consultar pedidos, facturas y seguimiento; cancelar pedidos cuando esté disponible.
- Administrar el perfil y consultar notificaciones y la tarjeta de sellos.

### Personal y administración

- Acceder a módulos según el rol y los permisos que entrega el backend.
- Consultar el panel, gestionar pedidos y ventas, y registrar ventas en el punto de venta o en mesas.
- Administrar productos, inventario, materias primas y otros elementos del catálogo, según los permisos.

La app también ofrece inicio de sesión y registro, acceso con Google, y tema claro/oscuro.

## Tecnologías

- Flutter y Dart (`>=3.3.0 <4.0.0`).
- `http` para las solicitudes al backend.
- `shared_preferences` para conservar la sesión y la preferencia de tema en el dispositivo.
- `google_sign_in` para el acceso con Google.

## Requisitos

- Flutter instalado y disponible en el `PATH`.
- Un backend Post Stick accesible desde el dispositivo o emulador.
- Las herramientas del sistema necesarias para la plataforma de destino. Consulta la [guía de instalación de Flutter](https://docs.flutter.dev/get-started/install).

## Ejecutar localmente

Desde la carpeta del proyecto:

```bash
flutter pub get
flutter run
```

La URL base de la API está definida en `lib/services/api_service.dart` como `ApiService.baseUrl`. Actualízala si vas a usar otro entorno. La aplicación espera que el backend exponga, entre otros, los endpoints de autenticación, catálogo, perfil, carrito y pedidos utilizados por las pantallas.

## APK de demostración

Después de ejecutar `flutter build apk --debug`, el archivo queda en
`build/app/outputs/flutter-apk/app-debug.apk`. Esta copia usa datos y pagos de
demostración; no debe conectarse a servicios de producción.

## Comprobaciones

```bash
flutter analyze
flutter test
flutter test integration_test/app_test.dart
```

La prueba E2E requiere un dispositivo o emulador Android conectado. GitHub Actions
la ejecuta automáticamente en un emulador Android al hacer push a `main`.

Para activar también el recorrido E2E autenticado, configura en GitHub Actions los
secretos `POST STICK_E2E_EMAIL` y `POST STICK_E2E_PASSWORD`. Si no están definidos,
la acción ejecuta únicamente el smoke test público y nunca usa credenciales del
repositorio.

## Estructura principal

```text
lib/
  main.dart
  screens/       Pantallas de inicio, acceso, catálogo, pedidos y módulos
  services/      Comunicación con la API
assets/images/   Recursos gráficos de la aplicación
test/            Pruebas de Flutter
```
