import { test, expect } from '@playwright/test';

test.beforeEach(async ({ page }) => {
  await page.addInitScript(() => {
    localStorage.setItem('pos_stic_cookie_consent', 'essential_only');
  });
});

test('la portada pública muestra la tienda demo', async ({ page }) => {
  await page.goto('/');

  await expect(page).toHaveTitle(/Post Stick.*Tienda demo/i);
  await expect(page.getByRole('heading', { name: /Una muestra lista para enseñar/i })).toBeVisible();
  await expect(page.getByRole('heading', { name: 'Productos demo' })).toBeVisible();
  await expect(page.getByText('Demo Mini')).toBeVisible();
  await expect(page.getByText('Demo Clásico')).toBeVisible();
  await expect(page.getByText('Demo Especial')).toBeVisible();
  await expect(page.locator('.hero-art')).toHaveCount(1);
  await expect(page.locator('img')).toHaveCount(0);
  await expect(page.locator('form')).toHaveCount(0);
});

test('la demo tiene un catálogo visible', async ({ page }) => {
  await page.goto('/');
  await page.getByRole('link', { name: 'Ver productos' }).click();
  await expect(page).toHaveURL(/#catalogo$/);
  await expect(page.locator('.card')).toHaveCount(3);
});

test('la tienda demo no genera desplazamiento horizontal en móvil', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 });
  await page.goto('/');

  await expect(page.locator('html')).toHaveAttribute('lang', 'es');
  await expect(page.getByText('Productos demo')).toBeVisible();
  const viewportWidth = await page.evaluate(() => document.documentElement.scrollWidth);
  expect(viewportWidth).toBeLessThanOrEqual(390);
});

test('la demo no contiene referencias heredadas ni imágenes de fresas', async ({ page }) => {
  await page.goto('/');
  await expect(page.locator('img')).toHaveCount(0);
  await expect(page.locator('form')).toHaveCount(0);
  await expect(page.locator('body')).not.toContainText(/Fress|Love|Fresa|🍓/i);
});

test('el usuario puede activar y conservar el modo oscuro', async ({ page }) => {
  await page.goto('/');
  const themeToggle = page.getByRole('button', { name: 'Activar modo oscuro' });
  await themeToggle.click();
  await expect(page.locator('body')).toHaveAttribute('data-theme', 'dark');
  await expect(page.getByRole('button', { name: 'Activar modo claro' })).toHaveAttribute('aria-pressed', 'true');

  await page.reload();
  await expect(page.locator('body')).toHaveAttribute('data-theme', 'dark');
});

test('el cliente demo puede iniciar sesión', async ({ page }) => {
  await page.goto('/login.php');
  await page.locator('input[name="email"]').fill('demo@poststick.local');
  await page.locator('input[name="password"]').fill('demo1234');
  await page.getByRole('button', { name: 'INGRESAR' }).click();

  await expect(page).toHaveURL(/index\.php/);
  await expect(page.getByText('Productos demo')).toBeVisible();
});
