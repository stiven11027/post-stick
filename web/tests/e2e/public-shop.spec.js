import { test, expect } from '@playwright/test';

test.beforeEach(async ({ page }) => {
  await page.addInitScript(() => localStorage.setItem('pos_stic_cookie_consent', 'essential_only'));
});

test('la portada pública muestra la propuesta y el catálogo', async ({ page }) => {
  await page.goto('/');

  await expect(page).toHaveTitle(/Post Stick|Fresas hechas para enamorar/i);
  await expect(page.getByRole('heading', { name: /Fresas hechas para enamorar/i })).toBeVisible();
  await expect(page.locator('.hero-section').getByRole('link', { name: /Comprar ahora/i })).toBeVisible();
  await expect(page.getByText('Menú Oficial', { exact: true })).toBeVisible();
});

test('el usuario puede navegar desde la portada a productos', async ({ page }) => {
  await page.goto('/');
  await page.locator('#poststickNavbar').getByRole('link', { name: 'Productos', exact: true }).click();

  await expect(page).toHaveURL(/productos\.php/);
  await expect(page.getByRole('heading', { name: /Menú de fresas/i })).toBeVisible();
});

test('la portada conserva criterios básicos de usabilidad en móvil', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 });
  await page.goto('/');

  await expect(page.locator('html')).toHaveAttribute('lang', 'es');
  const menuButton = page.getByRole('button', { name: /Abrir menú de navegación/i });
  await expect(menuButton).toBeVisible();
  await menuButton.click();
  await expect(page.locator('#poststickNavbar')).toBeVisible();
  await expect(page.locator('#poststickNavbar').getByRole('link', { name: 'Productos', exact: true })).toBeVisible();
  await expect(page.locator('img[alt="Fresas con crema Post Stick"]')).toHaveCount(1);

  const viewportWidth = await page.evaluate(() => document.documentElement.scrollWidth);
  expect(viewportWidth).toBeLessThanOrEqual(390);
});

test('la portada no muestra imágenes rotas ni referencias heredadas', async ({ page }) => {
  await page.goto('/');

  for (const image of await page.locator('img').all()) {
    await image.scrollIntoViewIfNeeded();
  }
  await page.waitForFunction(
    () => Array.from(document.images).every((image) => image.complete && image.naturalWidth > 0),
    undefined,
    { timeout: 10000 },
  );

  const audit = await page.locator('img').evaluateAll((images) => ({
    broken: images.filter((image) => !image.complete || image.naturalWidth === 0).length,
    wrongOrigin: images.filter((image) => new URL(image.src).origin !== window.location.origin).length,
  }));
  expect(audit.broken).toBe(0);
  expect(audit.wrongOrigin).toBe(0);
  await expect(page.locator('body')).not.toContainText(/Fress|Love/i);
});
