import test from 'node:test';
import assert from 'node:assert/strict';

const baseUrl = (process.env.BASE_URL || 'http://127.0.0.1:8080').replace(/\/$/, '');

async function getJson(path) {
  const response = await fetch(`${baseUrl}${path}`, {
    headers: { Accept: 'application/json' },
  });
  const body = await response.json();
  return { response, body };
}

async function requestJson(path, options = {}) {
  const response = await fetch(`${baseUrl}${path}`, {
    ...options,
    headers: {
      Accept: 'application/json',
      'Content-Type': 'application/json',
      ...(options.headers || {}),
    },
  });
  const body = await response.json();
  return { response, body };
}

test('GET /api/health.php responde un diagnóstico JSON', async () => {
  const { response, body } = await getJson('/api/health.php');

  assert.equal(response.status, 200);
  assert.equal(response.headers.get('content-type')?.includes('application/json'), true);
  assert.equal(body.ok, true);
  assert.equal(body.usuarios, true);
  assert.equal(body.api_tokens, true);
  assert.equal(body.demo_activa, true);
});

test('GET /api/productos.php devuelve productos ficticios de demo', async () => {
  const { response, body } = await getJson('/api/productos.php');

  assert.equal(response.status, 200);
  assert.equal(body.productos.length, 3);
  assert.match(body.productos[0].nombre, /^Demo /);
});

test('POST /api/login.php valida el payload antes de consultar credenciales', async () => {
  const response = await fetch(`${baseUrl}/api/login.php`, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
    body: JSON.stringify({ email: 'no-es-un-correo', password: '' }),
  });
  const body = await response.json();

  assert.equal(response.status, 422);
  assert.match(body.error, /obligatorios/i);
});

test('login, carrito, compra y CRUD funcionan con datos demo', async () => {
  const login = await requestJson('/api/login.php', {
    method: 'POST',
    body: JSON.stringify({ email: 'demo@poststick.local', password: 'demo1234' }),
  });
  assert.equal(login.response.status, 200);
  assert.ok(login.body.token);

  const customerHeaders = { 'X-API-Token': login.body.token };
  const add = await requestJson('/api/carrito.php', {
    method: 'POST',
    headers: customerHeaders,
    body: JSON.stringify({ accion: 'agregar', producto_id: 1, cantidad: 1 }),
  });
  assert.equal(add.response.status, 200);
  assert.equal(add.body.ok, true);

  const cart = await requestJson('/api/carrito.php', { headers: customerHeaders });
  assert.equal(cart.response.status, 200);
  assert.equal(cart.body.items.length, 1);

  const order = await requestJson('/api/pedidos_online.php', {
    method: 'POST',
    headers: customerHeaders,
    body: JSON.stringify({
      nombre_cliente: 'Cliente demo',
      email_cliente: 'demo@poststick.local',
      telefono_cliente: '0000000000',
      tipo_entrega: 'domicilio',
      metodo_pago: 'efectivo',
      direccion_entrega: 'Dirección demo',
    }),
  });
  assert.equal(order.response.status, 201);
  assert.equal(order.body.ok, true);
  assert.match(order.body.numero_pedido, /^PS-/);

  const adminLogin = await requestJson('/api/login.php', {
    method: 'POST',
    body: JSON.stringify({ email: 'admin@poststick.local', password: 'demo1234' }),
  });
  assert.equal(adminLogin.response.status, 200);
  const adminHeaders = { 'X-API-Token': adminLogin.body.token };
  const create = await requestJson('/api/gestion.php', {
    method: 'POST',
    headers: adminHeaders,
    body: JSON.stringify({
      modulo: 'productos',
      accion: 'guardar',
      nombre: 'Demo CRUD',
      tamano: 'Prueba',
      descripcion: 'Producto creado por la prueba CRUD',
      precio_base: 5000,
      costo: 1000,
      max_salsas: 0,
      max_toppings_clasicos: 0,
      max_toppings_especiales: 0,
      activo: 1,
    }),
  });
  assert.equal(create.response.status, 200);
  const afterCreate = await getJson('/api/productos.php');
  const created = afterCreate.body.productos.find((product) => product.nombre === 'Demo CRUD');
  assert.ok(created);

  const remove = await requestJson('/api/gestion.php', {
    method: 'POST',
    headers: adminHeaders,
    body: JSON.stringify({ modulo: 'productos', accion: 'eliminar', id: created.id }),
  });
  assert.equal(remove.response.status, 200);
  const afterRemove = await getJson('/api/productos.php');
  assert.equal(afterRemove.body.productos.length, 3);
});
