# Flujo de toma de pedidos

Este plan busca revisar y simplificar cómo se crea, prepara, entrega y consulta un pedido en Post Stick. Incluye el recorrido de clientes en web y app, y el registro manual que realiza el personal en el local.

## In scope

- Recorrido del cliente: elegir productos y complementos, revisar el carrito, iniciar sesión, seleccionar domicilio o recogida y confirmar el pedido.
- Recorrido del personal: tomar pedidos en el local, registrar el método de pago, preparar, entregar y actualizar el estado.
- Pedido asociado a una mesa y compra local para los perfiles empleado y administrador desde web y app.
- Reglas compartidas entre web y app para estados, inventario, reemplazos, cancelaciones y permisos.
- Puntos donde el sistema debe mostrar una confirmación clara, un error accionable o el siguiente paso.

## Open questions

No quedan decisiones funcionales abiertas para este alcance.

## Decisions

- La revisión empieza por el recorrido del empleado.
- El empleado tendrá dos modos: `Venta rápida` y `Pedido para llevar`.
- El sello de fidelidad se coloca al entregar el pedido.
- El empleado elegirá el modo con dos botones grandes al inicio del POS.
- En pedidos para llevar locales, el método de pago se registra y queda confirmado automáticamente por el empleado, con auditoría del usuario que lo registró.
- El pedido para llevar queda en `Confirmado` después de registrarlo; el empleado debe pulsar `Comenzar preparación`.
- Antes de entregar, el empleado debe validar número de pedido y nombre del cliente.
- La acción `Entregar` registra al empleado, descuenta inventario, coloca el sello y guarda el historial en una sola operación.
- El alcance incluye revisar el pedido de mesa y la compra local en web y app para usuario, empleado y administrador.
- La mesa la asigna únicamente el empleado; el usuario web/app no selecciona mesas.
- El administrador puede supervisar y corregir pedidos de su sucursal antes de `Entregado`, con auditoría.
- La matriz de permisos y las acciones de mesa y compra local deben ser iguales en web y app.
- El administrador puede corregir cualquier dato antes de `Entregado`: estado, mesa, cliente, productos, cantidades, personalizaciones, método de pago y precio.
- Cada corrección del administrador debe guardar quién la hizo, cuándo, qué cambió y el motivo operativo.
- El empleado puede editar su pedido mientras esté `Pendiente` o `Confirmado`; después de `Comenzar preparación` ya no modifica productos ni cantidades.
- El administrador puede modificar productos y cantidades solo antes de `Preparando`; durante la preparación solo puede corregir datos operativos permitidos.
- Los bugs que impiden encontrar o registrar una venta local se tratarán como críticos.
- En `Venta rápida`, el nombre y teléfono del cliente son opcionales; el empleado puede completar la venta usando el número de pedido.
- En `Pedido para llevar`, el teléfono también es opcional; la entrega se valida con el número de pedido y el nombre del cliente.
- Los productos vendidos se consultarán en el módulo `Ventas`, agrupados por producto y cantidad, sin crear un registro manual separado del pedido.
- El reporte de productos vendidos tendrá filtros por fecha y sucursal.

## Review boundary

- Se revisarán los mismos recorridos en web y app.
- El usuario puede comprar para domicilio o recogida, pero no asigna mesas.
- El empleado asigna mesas y registra compras locales.
- El administrador supervisa y corrige dentro de su sucursal; el usuario master conserva el alcance global.

## Proposed employee modes

- `Venta rápida`: mesa o mostrador, cobro y entrega inmediata.
- `Pedido para llevar`: sin mesa obligatoria, conserva el pedido en la secuencia operativa hasta que se entregue.
- En ambos modos, el inventario y el sello se aplican al entregar.

## Proposed entry point for local sales

Al entrar a `Punto de venta` en web o app, el primer bloque debe mostrar dos botones grandes:

1. `Venta rápida`: elegir `Mesa` o `Mostrador`, seleccionar productos, registrar pago y entregar. Nombre y teléfono opcionales.
2. `Pedido para llevar`: seleccionar productos, registrar nombre y pago, dejar el pedido en `Confirmado` y continuar con preparación y entrega. El teléfono es opcional.

La selección de mesa solo aparece dentro de `Venta rápida` cuando el empleado decide asociar la venta a una mesa. El administrador puede abrir el mismo punto de entrada para supervisar o corregir, respetando la sucursal y los límites por estado.

```mermaid
flowchart TD
    A[Entrar a Punto de venta] --> B{Elegir modo}
    B --> C[Venta rápida]
    C --> C1{Mesa o mostrador}
    C1 --> C2[Productos y personalizaciones]
    C2 --> C3[Pago confirmado]
    C3 --> C4[Entregar]
    B --> D[Pedido para llevar]
    D --> D1[Productos y personalizaciones]
    D1 --> D2[Cliente y pago]
    D2 --> D3[Confirmado]
    D3 --> D4[Comenzar preparación]
    D4 --> D5[Listo para recoger]
    D5 --> D6[Validar número y nombre]
    D6 --> D7[Entregar]
```

## Current findings

- En la web sí existe el acceso lateral `Punto de venta`, pero abre directamente un formulario único de productos y datos de venta. No hay una elección visible entre venta rápida y pedido para llevar.
- En la app sí aparece el módulo `Punto de venta` para empleado y administradores, pero al abrirlo solo carga la lista de mesas. Por eso no aparece una opción independiente para registrar una venta local sin mesa.
- En la app, para iniciar una venta local el usuario debe tocar una mesa y luego se abre `OrderScreen`; el código no tiene una ruta equivalente para mostrador o pedido para llevar.
- El POS permite elegir mesa, agregar productos y personalizaciones, registrar nombre, teléfono, tarjeta de fidelidad y método de pago.
- Al guardar una venta del POS, el pedido se crea directamente como `Entregado`.
- En esa misma operación se aplica el descuento de inventario, se ocupa la mesa y se registra el sello de fidelidad.
- El panel de pedidos sí tiene una secuencia más detallada: `Pendiente` → `Confirmado` → `Preparando` → `Listo para recoger` → `Entregado`, con cancelación antes de preparar.
- El POS web del personal permite seleccionar una mesa y la API interna acepta `mesa_id`.
- El flujo de compra online del usuario contempla domicilio o recogida, pero no presenta una mesa como destino del pedido.
- La app comparte módulos de POS, mesas y pedidos según permisos, por lo que debe comprobarse que sus acciones respeten la misma regla de sucursal y estado.
- En la app, el módulo POS solo muestra la selección de mesas y abre `OrderScreen`; no ofrece los dos botones iniciales para `Venta rápida` y `Pedido para llevar`.
- El `OrderScreen` de la app envía `sucursal_id: 1` fijo, en lugar de usar la sucursal del usuario autenticado; esto puede registrar compras en la sucursal incorrecta y rompe el alcance por sucursal.
- El `OrderScreen` de la app exige un contexto de mesa para el empleado y no tiene campos completos de cliente para el modo local para llevar.
- La app muestra pedidos y estados, pero no expone una edición de productos/cantidades de un pedido existente antes de `Preparando`.
- La API compartida por web y app (`registrar_venta_pos`) fuerza `estado='Entregado'`, aplica inventario inmediatamente, ocupa la mesa y coloca el sello en el registro; no distingue los dos modos acordados.
- La API de gestión permite cambiar estados y solicitar reemplazos, pero no tiene una operación específica para editar líneas, cantidades y personalizaciones del pedido con auditoría antes de preparar.
- La app sí expone módulos según rol, pero el flujo POS de empleado y administrador no es equivalente al flujo web: ambos terminan en la misma pantalla de selección de mesa y no presentan la matriz de acciones por estado.

## Current employee flow

```mermaid
flowchart TD
    A[Empleado abre POS] --> B[Selecciona mesa o mostrador]
    B --> C[Agrega productos y personalizaciones]
    C --> D[Registra cliente, tarjeta y método de pago]
    D --> E[Registra venta]
    E --> F[Pedido queda Entregado]
    F --> G[Descuenta inventario]
    F --> H[Coloca sello]
    F --> I[Ocupa la mesa si aplica]
```

El flujo actual es rápido, pero no separa una venta inmediata de un pedido que debe prepararse y entregarse después. También aplica inventario y fidelidad al registrar, aunque la regla acordada es hacerlo al entregar.

## Proposed employee flow

```mermaid
flowchart TD
    A[Empleado abre POS] --> B{Elegir modo}

    B --> C[Venta rápida]
    C --> C1[Mesa o mostrador]
    C1 --> C2[Productos y personalizaciones]
    C2 --> C3[Registrar pago]
    C3 --> C4[Entregar inmediatamente]
    C4 --> Z[Inventario + sello + historial]

    B --> D[Pedido para llevar]
    D --> D1[Productos y personalizaciones]
    D1 --> D2[Cliente y método de pago]
    D2 --> D3[Pago confirmado automáticamente]
    D3 --> D4[Estado Confirmado]
    D4 --> D5[Empleado pulsa Comenzar preparación]
    D5 --> D6[Preparando]
    D6 --> D7[Listo para recoger]
    D7 --> D8[Validar número de pedido y nombre]
    D8 --> D9[Empleado pulsa Entregar]
    D9 --> Z
    Z --> E[Estado Entregado]
```

## Acceptance criteria

- El POS muestra dos botones grandes: `Venta rápida` y `Pedido para llevar`.
- Una venta rápida se puede registrar y entregar en el mismo recorrido.
- Un pedido para llevar queda en `Confirmado` hasta que el empleado inicia la preparación.
- El empleado puede avanzar el pedido para llevar por `Preparando` y `Listo para recoger`.
- La entrega exige verificar número de pedido y nombre del cliente.
- La acción `Entregar` es la única que aplica inventario, coloca el sello y registra la auditoría de entrega.
- El historial identifica al empleado que registró, preparó y entregó cuando esos datos estén disponibles.
- La app y la web muestran los mismos dos modos de toma de pedido y las mismas acciones permitidas por estado y rol.
- La sucursal se obtiene de la sesión y nunca se fija en el cliente móvil.
- El pedido local no queda `Entregado` al registrarse salvo que sea una `Venta rápida` realmente entregada en ese momento.
- El inventario y el sello solo se aplican una vez al ejecutar `Entregar`.
- Antes de `Preparando`, el empleado puede editar su pedido y el administrador puede editar productos, cantidades y personalizaciones; cada cambio queda auditado.
- Durante `Preparando`, ni el empleado ni el administrador pueden cambiar productos o cantidades; el administrador solo puede corregir datos operativos permitidos.
- Al entrar a `Punto de venta` desde web o app, el usuario debe ver primero los dos modos; no debe tener que entrar a una mesa para descubrir cómo registrar una venta local.
- La opción de `Mostrador` y `Pedido para llevar` debe funcionar sin `mesa_id`; una mesa solo se envía cuando el empleado la selecciona.
- El teléfono no debe bloquear el registro de una venta rápida ni de un pedido para llevar.
- El módulo `Ventas` debe mostrar el detalle acumulado de productos vendidos a partir de pedidos no cancelados.
- El reporte permitirá consultar la cantidad vendida por producto dentro del rango de fechas y sucursal seleccionados.

