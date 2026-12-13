import { test, expect } from '@playwright/test';

test.beforeEach(async ({ page }) => {
  await page.addInitScript(() => localStorage.setItem('pos_stic_cookie_consent', 'essential_only'));
});

test('la portada pública está vacía', async ({ page }) => {
  await page.goto('/');

  await expect(page.locator('body')).toBeEmpty();
  await expect(page.locator('img')).toHaveCount(0);
  await expect(page.locator('form')).toHaveCount(0);
});

test('las rutas públicas también muestran una página vacía', async ({ page }) => {
  await page.goto('/');
  await page.goto('/productos.php');
  await expect(page.locator('body')).toBeEmpty();
});

test('la página vacía no genera desplazamiento horizontal', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 });
  await page.goto('/');

  await expect(page.locator('html')).toHaveAttribute('lang', 'es');
  const viewportWidth = await page.evaluate(() => document.documentElement.scrollWidth);
  expect(viewportWidth).toBeLessThanOrEqual(390);
});

test('la portada no contiene imágenes, formularios ni referencias heredadas', async ({ page }) => {
  await page.goto('/');
  await expect(page.locator('img')).toHaveCount(0);
  await expect(page.locator('form')).toHaveCount(0);
  await expect(page.locator('body')).not.toContainText(/Fress|Love/i);
});
