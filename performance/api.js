import http from 'k6/http';
import { check, sleep } from 'k6';

const BASE_URL = (__ENV.BASE_URL || 'http://127.0.0.1:8080').replace(/\/$/, '');

export const options = {
  scenarios: {
    api_smoke: {
      executor: 'ramping-vus',
      startVUs: 0,
      stages: [
        { duration: '5s', target: 2 },
        { duration: '15s', target: 2 },
        { duration: '5s', target: 0 },
      ],
    },
  },
  thresholds: {
    http_req_failed: ['rate<0.01'],
    http_req_duration: ['p(95)<1000'],
    checks: ['rate>0.99'],
  },
};

export default function () {
  const health = http.get(`${BASE_URL}/api/health.php`, { tags: { endpoint: 'health' } });
  check(health, {
    'health status is 200': (response) => response.status === 200,
    'health reports ok': (response) => response.json('ok') === true,
    'database reports demo mode': (response) => response.json('demo_activa') === true,
  });

  const products = http.get(`${BASE_URL}/api/productos.php`, { tags: { endpoint: 'productos' } });
  check(products, {
    'products status is 200': (response) => response.status === 200,
    'products is an array': (response) => Array.isArray(response.json('productos')),
    'products contain demo data': (response) => response.json('productos').length === 3,
  });
  sleep(1);
}
