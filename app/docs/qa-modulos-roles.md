# Matriz QA de módulos y roles

Esta matriz describe el comportamiento implementado en la app Flutter y separa la
verificación local de las operaciones que necesitan una sesión autorizada del
backend.

## Roles

| Rol | Módulos visibles | Operaciones de gestión en la app |
| --- | --- | --- |
| Cliente (`rol_id = 2`) | Productos, Carrito, Mis pedidos, Notificaciones, Tarjeta de sellos, Perfil | Consulta de catálogo; creación/edición/eliminación del carrito; consulta y cancelación de pedidos cuando el backend lo permite |
| Administrador master (`rol_id = 1`) | Operación completa y administración | Dashboard/ventas/clientes de consulta; POS, mesas y pedidos operativos; catálogo, inventario, materias primas, proveedores, salsas, toppings, puntos, adiciones, variantes, usuarios, roles y sucursales con formularios o acciones de gestión |
| Administrador de tienda (`rol_id = 3`) | Operación de tienda y administración limitada | Igual que el master para productos, inventario, proveedores, salsas, toppings, puntos, adiciones, variantes y usuarios; sin roles ni configuración global |
| Empleado (`rol_id >= 4`) | Dashboard, POS, mesas, pedidos, clientes, sellos y materias primas | Operación de pedidos/mesas, consulta de clientes, sellos y movimientos de materias primas; sin administración de catálogo ni perfil |

## CRUD y acciones especiales

| Módulo | Implementación | Evidencia |
| --- | --- | --- |
| Productos | Crear, editar, eliminar/reactivar; carga de imagen antes de guardar | `gestion.php`, `subir_imagen.php`, formulario genérico |
| Inventario | Registrar entrada, salida o ajuste | Formulario de movimiento `accion: ajustar` |
| Materias primas | Crear movimiento y corregir movimiento auditado | `accion: entrada/desperdicio`, `editar_movimiento` |
| Pedidos | Cambiar estado, confirmar pago y solicitar/rechazar reemplazo | Formularios de estado y acciones en `gestion.php` |
| Proveedores, salsas, toppings, puntos, adiciones, variantes | CRUD genérico con editar y eliminación lógica/reactivación | Formulario genérico y `accion: guardar/editar/eliminar/estado` |
| Usuarios | Crear, editar y desactivar; contraseña opcional al editar | Roles cargados desde `opciones.roles`; validación de contraseña al crear; desactivación usa `editar` con `activo=0` |
| Roles y configuración | Crear/editar/eliminar sucursales o roles según permiso | `gestion.php` con módulos `roles` y `sucursales` |
| Clientes, ventas, dashboard | Consulta; las acciones operativas se encuentran en sellos, POS, mesas y pedidos | Vistas específicas sin botón CRUD genérico |
| Recetas de inventario | Vista de consulta actualmente | El backend responde 401 sin token y no hay contrato público de campos/acciones; no se inventan payloads |

## Comprobaciones ejecutadas

- `flutter test`: matriz de cuatro roles y widget test pasan.
- `flutter test integration_test/app_test.dart`: smoke E2E Android pasa.
- `flutter analyze --no-fatal-infos`: sin errores bloqueantes; quedan avisos de estilo.
- `flutter build apk --release`: APK generada correctamente.
- El catálogo público devuelve URLs de imágenes válidas.
- La carga autenticada de imagen valida ruta, respuesta HTTP y confirmación de `imagen`.
- Con la sesión autorizada del administrador master, los 24 endpoints de módulos
  respondieron `200` y devolvieron sus contratos esperados (`items`, `opciones`,
  `resumen` o el campo específico de cada vista).
- Se ejecutó una prueba controlada contra producción: `subir_imagen.php` confirmó
  una imagen; un producto QA se creó, se editó y se eliminó lógicamente; el listado
  final verificó `activo = 0` para el registro temporal.
- También se validó el ciclo crear/editar/eliminar lógico con registros QA en
  `salsas`, `toppings`, `proveedores` y `adiciones`; todas las respuestas fueron
  exitosas y los registros fueron aislados por nombre temporal.
- Se repitió el ciclo con campos relacionados en `puntos_recogida` y `variantes`,
  usando una sucursal y un producto existentes como referencias y eliminando
  lógicamente los registros QA al terminar.
- Usuarios QA se creó y editó correctamente; el backend no acepta `eliminar` para
  ese módulo, por lo que la app fue corregida para desactivar con `editar` y
  `activo=0`.
- Roles QA y una sucursal QA también se crearon y editaron; ambos se desactivaron
  con `editar` y `activo=0`, porque esos módulos no aceptan `accion: eliminar`.
- Inventario se probó con una entrada y una salida compensatoria; materias primas
  se probó con una entrada y un desperdicio compensatorio, y ambas operaciones
  respondieron correctamente.
- Se creó un pedido POS QA y se canceló correctamente enviando
  `motivo_cancelacion`; la pantalla de pedidos fue corregida para solicitar y
  enviar ese campo al seleccionar `Cancelado`.
- Los endpoints de escritura `gestion.php`, `subir_imagen.php`, `carrito.php`,
  `pedidos.php` y `pedidos_online.php` devuelven `401 Falta el token de acceso`
  cuando se consultan sin sesión.

## Alcance de la verificación autorizada

La escritura real se validó con un registro temporal de productos porque el backend
aplica eliminación lógica y no debe alterarse información histórica. Los demás
módulos de gestión tienen cobertura de contrato en `test/api_service_test.dart` y
de visibilidad por rol en `test/role_modules_test.dart`; sus operaciones reales
requieren repetir la misma prueba controlada con datos QA aislados si se necesita
una certificación individual por módulo.
