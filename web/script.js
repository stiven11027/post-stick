import http from 'k6/http';
import { check, sleep } from 'k6';

export const options = {
  stages: [
    { duration: '20s', target: 5 },  // Simula un ascenso gradual hasta 5 usuarios simultáneos
    { duration: '30s', target: 5 },  // Mantiene los 5 usuarios navegando
    { duration: '10s', target: 0 },  // Cierre gradual
  ],
  thresholds: {
    http_req_duration: ['p(95)<1500'], // El 95% de las peticiones deben responder en menos de 1.5s (por Render)
    http_req_failed: ['rate<0.05'],    // Menos del 5% de errores permitidos
  },
};

const BASE_URL = 'http://localhost/post-stick';

export default function () {
  // 1. Prueba de carga en la Página Principal (GET)
  let resHome = http.get(`${BASE_URL}/index.php`);
  check(resHome, {
    'Home carga correctamente (200)': (r) => r.status === 200,
  });

  sleep(1);

  // 2. Prueba de carga en el Catálogo de Productos / Buscador (GET)
  let resProductos = http.get(`${BASE_URL}/productos.php?q=postre`);
  check(resProductos, {
    'Catalogo responde bien (200)': (r) => r.status === 200,
  });

  sleep(1);

  // 3. Prueba de lectura a una vista de producto específico (GET)
  let resDetalle = http.get(`${BASE_URL}/producto.php?id=1`);
  check(resDetalle, {
    'Detalle de producto responde bien (200 o redirección)': (r) => r.status === 200 || r.status === 302,
  });

  sleep(2);
}