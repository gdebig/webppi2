// E2E Playwright test untuk FAIR2 — Web PPI FT UI (ARCHITECTURE.md bagian 10)
import { test, expect } from '@playwright/test';

const BASE_URL = process.env.APP_URL || 'http://webppi.test';

test.describe('FAIR2 E2E', () => {
  test('Halaman login menampilkan form, captcha lokal, dan header keamanan', async ({ page }) => {
    const response = await page.goto(`${BASE_URL}/login`);
    expect(response?.status()).toBe(200);
    const headers = response?.headers() || {};
    expect(headers['x-frame-options']).toBe('DENY');
    expect(headers['x-content-type-options']).toBe('nosniff');
    expect(headers['content-security-policy']).toContain("script-src 'self'");
    await expect(page.locator('input[name="identifier"]')).toBeVisible();
    await expect(page.locator('input[name="password"]')).toBeVisible();
    await expect(page.locator('img.captcha-image')).toBeVisible();
    await expect(page.locator('input[name="captcha"]')).toBeVisible();
  });

  test('Akses anonim ke /admin/dashboard diarahkan ke /login', async ({ page }) => {
    await page.goto(`${BASE_URL}/admin/dashboard`);
    await expect(page).toHaveURL(/\/login$/);
  });
});
