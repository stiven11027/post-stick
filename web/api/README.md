# API Post Stick

Base URL local: `http://localhost/post-stick/api`

Endpoints:

- `POST /login.php` con `{ "email": "...", "password": "..." }`
- `GET /me.php`
- `GET /productos.php`
- `GET /tarjeta.php`
- `GET /pedidos.php`
- `GET /health.php` (diagnóstico de conexión)

Después de iniciar sesión, envía el token así:

```text
Authorization: Bearer TOKEN
```

Ejecuta `database/migration_mejoras.sql` antes de usar el login móvil porque crea `api_tokens`.

Para registrar ventas locales desde web o app, ejecuta también
`database/migration_ventas_locales.sql`. Esta migración agrega el modo del pedido
(`venta_rapida` o `para_llevar`) y su índice.

Para que el APK único use el flujo actualizado, ejecuta también
`database/migration_inventario_materias_primas.sql`. El mismo token respeta el rol
y la sucursal asignada. Operaciones principales vía `POST /gestion.php`:

- `modulo: "pedidos", accion: "estado"` — avanza el pedido; para cancelar envía `motivo_cancelacion`.
- `modulo: "pedidos", accion: "confirmar_pago"` — confirma el pago desde empleado o administrador.
- `modulo: "materias_primas", accion: "entrada"|"desperdicio"` — registra gramos y auditoría.
- `modulo: "materias_primas", accion: "alerta_cerrar"|"alerta_reabrir"` — cierra/reabre sin motivo; al reabrir reenvía correo.
- `modulo: "recetas", accion: "guardar_producto"|"guardar_componente"` — configura el consumo automático en gramos.

Consulta `GET /modulos.php?modulo=materias_primas` o `?modulo=recetas` para alimentar
las pantallas del mismo APK según los permisos del usuario.

El cliente puede cancelar desde `POST /pedidos_online.php` enviando
`{ "accion": "cancelar", "pedido_id": 123, "motivo": "..." }`; solo se acepta
cuando el pedido está `Pendiente` o `Confirmado`.
