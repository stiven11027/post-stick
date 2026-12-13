# POST STICK

Software comercial para gestionar tiendas, desarrollado y propiedad de Stiven Cifuentes.

Plataforma de e-commerce para la venta de copas de fresas con crema, salsas, toppings y adiciones personalizables. Incluye carrito de compras, checkout con entrega a domicilio o recogida en punto físico, gestión de pedidos en tiempo real y panel de administración completo.

> **Stack:** PHP 8.6 · PostgreSQL · PDO · Bootstrap 5 · JavaScript vanilla · Apache (Docker/Render)

---

## ✨ Características

### Tienda (clientes)
- 🛒 Catálogo de productos con personalización (tamaño, salsas, toppings, adiciones).
- 🛍️ Carrito de compras persistente (anónimo o vinculado al usuario registrado).
- 📦 Checkout con dos modalidades de entrega: domicilio o recogida en punto físico.
- 💵 Métodos de pago: efectivo contra entrega y Nequi/Daviplata.
- 👤 Registro, inicio de sesión, perfil y cambio de contraseña.
- 📄 Factura y confirmación de pedido con número único (`FL-YYYYMMDD-XXXX`).
- 📚 Historial de pedidos para clientes registrados.

### Panel de administración (`/admin`)
- 📊 Dashboard con métricas de ventas.
- 🛍️ Gestión de pedidos: filtros por estado y transiciones (`Pendiente → Confirmado → Preparando → Listo para recoger → Entregado / Cancelado`).
- 🍓 Gestión de productos, categorías, salsas, toppings y adiciones.
- 📍 Gestión de puntos de recogida y horarios.
- 📈 Reporte de ventas.
- 👥 Gestión de clientes.
- ⚙️ Configuración global (costo de envío, email de contacto, etc.).

### Seguridad
- Sentencias preparadas con PDO en toda la capa de datos.
- Tokens **CSRF** en todos los formularios.
- Token anti-doble-envío en el checkout.
- Hash de contraseñas con `password_hash()` / bcrypt.
- Cookies de sesión con `HttpOnly` y `SameSite=Lax` (y `Secure` en HTTPS).
- Salidas escapadas con `htmlspecialchars()` para prevenir XSS.
- Forzado de cambio de contraseña para cuentas recién creadas.

---

## 📂 Estructura del proyecto

```
post-stick/
├── admin/                  # Panel de administración
│   ├── includes/           # Header/footer del panel
│   ├── index.php           # Dashboard
│   ├── pedidos.php         # Gestión de pedidos
│   ├── productos.php       # CRUD de productos
│   ├── adiciones.php       # CRUD de adiciones
│   ├── salsas.php          # CRUD de salsas
│   ├── toppings.php        # CRUD de toppings
│   ├── puntos_recogida.php # Sedes y horarios
│   ├── clientes.php        # Gestión de clientes
│   ├── ventas.php          # Reportes de ventas
│   └── configuracion.php   # Configuración global
├── assets/
│   ├── css/style.css
│   ├── js/main.js
│   └── img/                # Imágenes de productos y portada
├── config/
│   └── db.php              # Conexión PDO; lee las variables del entorno
├── .env.example            # Plantilla sin secretos
├── database/
│   └── poststick.sql        # Esquema + datos semilla
├── includes/
│   ├── header.php
│   └── footer.php
├── index.php               # Landing
├── productos.php           # Catálogo
├── producto.php            # Ficha + personalización
├── personalizar.php        # Configurador de copa
├── carrito.php             # Carrito de compras
├── checkout.php            # Finalización de compra
├── pedido-confirmado.php   # Confirmación de pedido
├── factura.php             # Factura/imprimible
├── mis-pedidos.php         # Histórico de pedidos
├── perfil.php              # Perfil de usuario
├── login.php               # Inicio de sesión
├── registro.php            # Registro
├── logout.php              # Cierre de sesión
└── README.md
```

---

## 🚀 Instalación

### Requisitos previos
- **PHP** 8.1+ (Render usa el `Dockerfile` incluido).
- **PostgreSQL** 14 o superior.
- **Apache** con `mod_rewrite` (XAMPP lo trae activo por defecto).
- Extensión `pdo_pgsql` habilitada.

### Pasos

1. **Clonar el repositorio** dentro del `htdocs` de XAMPP:
   ```bash
   cd C:\xampp\htdocs
   git clone <repo-url> post-stick
   ```

2. **Crear el esquema PostgreSQL**:
   - `database/poststick.sql` es un dump para MySQL/MariaDB y no se puede importar directamente en PostgreSQL.
   - Migra el esquema y los datos a PostgreSQL antes de iniciar la aplicación.

3. **Configurar la conexión a BD**:
   ```bash
   cp .env.example .env
   ```
   Ajusta `.env` para tu entorno. Para Docker Compose local, usa `DB_HOST=db`, `DB_PORT=5432` y las credenciales del servicio PostgreSQL.

4. **Iniciar la aplicación en Docker**:
   ```bash
   docker compose up --build
   ```

5. **Abrir la tienda**:
   ```
   http://localhost:8080/
   ```

6. **Aplicar mejoras sobre una base ya creada**:
   - Ejecuta `database/migration_mejoras.sql` después de importar `database/poststick_pg.sql`.
   - Después ejecuta `database/migration_inventario_materias_primas.sql` para crear materias primas, recetas, movimientos y alertas por sucursal.
   - Esta migración agrega mesas, tarjetas de sellos, notificaciones y productos de edición limitada sin borrar los datos existentes.
   - También crea el rol `Empleado` con acceso limitado a ventas, mesas, pedidos y clientes.
   Para XAMPP, usa `DB_HOST=localhost` y el `SITE_URL` correspondiente a la ruta bajo `htdocs`.

### Credenciales por defecto (solo entorno local)

| Rol         | Email                  | Contraseña |
|-------------|------------------------|------------|
| Usuario demo | No se publican credenciales reales | — |

> ⚠️ **Importante:** estas credenciales existen solo para pruebas locales. En producción deben cambiarse inmediatamente tras la primera instalación.

---

## ⚙️ Configuración

### Variables de entorno (recomendado para producción)

Define estas variables en la configuración de Apache o en el entorno:

| Variable     | Descripción                          | Por defecto                |
|--------------|--------------------------------------|----------------------------|
| `DB_HOST`    | Hostname del servidor PostgreSQL      | Obligatorio                 |
| `DB_USER`    | Usuario de la BD                     | Obligatorio                 |
| `DB_PASS`    | Contraseña de la BD                  | Obligatorio                 |
| `DB_NAME`    | Nombre de la base de datos PostgreSQL | Obligatorio                 |
| `DB_PORT`    | Puerto PostgreSQL                    | `5432`                      |
| `DB_SSLMODE` | Modo TLS de PostgreSQL               | `prefer`                    |
| `SITE_URL`   | URL pública del sitio, sin `/` final | Obligatorio                 |

### Despliegue en Render con PostgreSQL

1. Crea un **Web Service** conectado al repositorio y selecciona **Docker** para que Render construya la imagen con el `Dockerfile` de la raíz. `docker-compose.yml` y su volumen bind son únicamente para desarrollo local; Render no sincroniza `.:/var/www/html`.
2. En **Environment → Environment Variables**, agrega:
   - `DB_HOST`: el hostname de **Internal Database URL** de Render, sin protocolo ni ruta; usa el hostname externo solo si el servicio no puede conectarse por la red interna.
   - `DB_USER`: usuario PostgreSQL.
   - `DB_PASS`: contraseña PostgreSQL; márcala como secreta.
   - `DB_NAME`: nombre de la base de datos.
   - `DB_PORT`: `5432` (si el panel de Render no proporciona otro puerto).
   - `DB_SSLMODE`: `require` para el endpoint externo; para conexiones internas, usa el modo que indique Render.
   - `SITE_URL`: URL pública del Web Service, por ejemplo `https://<servicio>.onrender.com`, sin `/` al final.
3. Guarda los cambios y espera el nuevo despliegue. Asegúrate de que el esquema y los datos estén migrados a PostgreSQL. No pegues la URL de conexión completa en el código; configura sus componentes en variables separadas.

### Configuración dinámica

Desde el panel de administración → **Configuración** se pueden ajustar en tiempo de ejecución (sin tocar código):

- `costo_envio` — Costo de envío a domicilio (COP).
- `email_contacto` — Email de contacto mostrado en el sitio.

### Inventario y correo

- Ejecuta también `database/migration_inventario_materias_primas.sql`. Después entra a **Recetas de inventario** y registra los gramos de fresa por producto y por cada salsa, topping o adición.
- El descuento de inventario se realiza cuando el pedido pasa a **Entregado**. El POS usa la misma regla y no descuenta dos veces.
- Para enviar correos a clientes desde Resend, verifica el dominio y configura en Render `RESEND_API_KEY` y `MAIL_FROM` con un remitente de ese dominio, por ejemplo `Post Stick <pedidos@post-stick.example>`. Mientras el dominio no esté verificado, Resend solo permite enviar al correo propietario de la cuenta de prueba.

---

## 🗄️ Esquema de base de datos

Las tablas principales del sistema son:

- `usuarios` / `roles` — Autenticación y autorización (RBAC).
- `productos` / `categorias` — Catálogo.
- `salsas` / `toppings` / `adiciones` — Personalizaciones disponibles.
- `producto_salsas` / `producto_toppings` / `producto_adiciones` — Personalizaciones válidas por producto.
- `carrito` / `carrito_detalle` / `carrito_salsas` / `carrito_toppings` / `carrito_adiciones` — Carrito (anónimo o de usuario).
- `pedidos` / `pedido_detalle` / `pedido_salsas` / `pedido_toppings` / `pedido_adiciones` — Pedidos finalizados.
- `puntos_recogida` / `horarios_recogida` — Sedes físicas y franjas horarias.
- `configuracion` — Parámetros globales clave-valor.
- `pagos` — Registro de transacciones de pago.

El script completo (con `DROP TABLE IF EXISTS` para re-importar) está en `database/poststick.sql`.

---

## 🛡️ Seguridad

Esta aplicación implementa controles de seguridad básicos:

| Control                       | Implementación                                                |
|-------------------------------|---------------------------------------------------------------|
| Inyección SQL                 | PDO con sentencias preparadas (`ATTR_EMULATE_PREPARES = false`) |
| XSS                           | `htmlspecialchars()` en todas las salidas dinámicas          |
| CSRF                          | Token por sesión verificado con `hash_equals()`               |
| Doble envío de pedido         | Token `checkout_order_token` de un solo uso                  |
| Contraseñas                    | `password_hash()` + `password_verify()` con bcrypt            |
| Cookies de sesión              | `HttpOnly`, `SameSite=Lax`, `Secure` (en HTTPS)               |
| Fijación de sesión             | `session_regenerate_id(true)` en login y registro             |
| Control de acceso (admin)      | `es_admin()` + `esta_autenticado()` en cada página del panel  |

> 📝 **Nota de auditoría:** se ha realizado una revisión de seguridad y se corrigieron bugs críticos en el flujo de checkout, el modal de detalle de pedido del admin, y la autorización de operaciones sobre el carrito (IDOR). Ver `CHANGELOG` o el historial de commits para más detalles.

---

## 🧪 Pruebas

No se incluye suite de pruebas automatizada todavía. Para validar manualmente:

1. Abre la tienda como usuario anónimo y agrega productos al carrito.
2. Procede al checkout eligiendo **domicilio** y luego **recogida**; verifica que el costo de envío cambie correctamente.
3. Registra un usuario, inicia sesión y verifica que el carrito anónimo se migre a la cuenta.
4. Para una demostración pública usa datos de prueba y configura tus propias credenciales locales en `.env`.
5. Abre el modal "Ver Copa" y confirma que cargan salsas, toppings y adiciones.

---

## 🤝 Contribución

1. Crea un fork del repositorio.
2. Usa una rama descriptiva: `feature/nueva-funcionalidad` o `fix/bug-XYZ`.
3. No commitees `.env` ni secretos. `config/db.php` no contiene credenciales y debe quedar versionado porque la aplicación lo requiere.
4. Verifica la sintaxis con `php -l` antes de commitear.
5. Abre un Pull Request describiendo el cambio.

---

## 📄 Licencia

Proyecto privado. Todos los derechos reservados.

---

## 📞 Soporte

Para reportes de bugs o solicitudes de mejora, abre un issue en el repositorio del proyecto.
