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

test('GET /api/health.php responde un diagnóstico JSON', async () => {
  const { response, body } = await getJson('/api/health.php');

  assert.equal(response.status, 200);
  assert.equal(response.headers.get('content-type')?.includes('application/json'), true);
  assert.equal(body.ok, true);
  assert.equal(body.usuarios, true);
  assert.equal(body.api_tokens, true);
});

test('GET /api/productos.php expone un catálogo con contrato estable', async () => {
  const { response, body } = await getJson('/api/productos.php');

  assert.equal(response.status, 200);
  assert.ok(Array.isArray(body.productos));
  if (body.productos.length > 0) {
    assert.ok(body.productos[0].id);
    assert.equal(typeof body.productos[0].nombre, 'string');
    assert.ok(['number', 'string'].includes(typeof body.productos[0].precio));
  }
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
