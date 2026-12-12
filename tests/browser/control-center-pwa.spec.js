const { test, expect } = require('@playwright/test');

test('Control Center can launch in its own app scope and shows a network fallback', async ({ page, context }) => {
  const response = await page.goto('/control-center/', { waitUntil: 'domcontentloaded' });
  expect(response.status()).toBe(200);
  await expect(page.locator('#loginScreen [data-cc-install]')).toBeVisible();

  const manifestResponse = await page.request.get('/control-center/manifest.webmanifest');
  expect(manifestResponse.headers()['content-type']).toContain('application/manifest+json');
  const manifest = await manifestResponse.json();
  expect(manifest).toMatchObject({
    id: '/control-center/', start_url: '/control-center/', scope: '/control-center/', display: 'standalone'
  });
  for (const icon of manifest.icons) {
    expect(icon.src).toMatch(/^\/assets\/icons\/control-center-/);
    const iconResponse = await page.request.get(icon.src);
    expect(iconResponse.ok()).toBe(true);
    expect(iconResponse.headers()['content-type']).toContain('image/png');
    const png = await iconResponse.body();
    expect(`${png.readUInt32BE(16)}x${png.readUInt32BE(20)}`).toBe(icon.sizes);
  }
  const appleIcon = await page.locator('link[rel="apple-touch-icon"]').getAttribute('href');
  await expect(page.locator('link[rel="icon"]')).toHaveAttribute('href', '/assets/icons/control-center-icon-192.png');
  expect(appleIcon).toBe('/assets/icons/control-center-apple-180.png');
  const appleResponse = await page.request.get(appleIcon);
  expect(appleResponse.ok()).toBe(true);
  const applePng = await appleResponse.body();
  expect([applePng.readUInt32BE(16), applePng.readUInt32BE(20)]).toEqual([180, 180]);

  await expect.poll(() => page.evaluate(() => navigator.serviceWorker.controller?.scriptURL))
    .toMatch(/\/control-center\/service-worker\.js$/);
  const session = await context.newCDPSession(page);
  const app = await session.send('Page.getAppManifest');
  expect(app.errors.filter(error => error.critical)).toEqual([]);
  expect(JSON.parse(app.data).scope).toBe('/control-center/');

  await context.setOffline(true);
  try {
    const offline = await page.reload();
    expect(offline.status()).toBe(503);
    await expect(page.getByRole('heading', { name: 'Không có kết nối' })).toBeVisible();
    await expect(page.locator('#loginForm')).toHaveCount(0);
    expect(await page.evaluate(() => caches.keys())).toEqual([]);
  } finally {
    await context.setOffline(false);
  }
  await page.getByRole('link', { name: 'Thử lại' }).click();
  await expect(page.locator('#loginForm')).toBeVisible();
});

test('Control Center uses the install prompt and hides the button in the installed app', async ({ page }) => {
  await page.goto('/control-center/', { waitUntil: 'domcontentloaded' });
  await page.evaluate(() => {
    const event = new Event('beforeinstallprompt', { cancelable: true });
    event.prompt = async () => ({ outcome: 'accepted', platform: 'web' });
    window.dispatchEvent(event);
  });
  const button = page.locator('#loginScreen [data-cc-install]');
  await button.click();
  await expect(button).toBeHidden();
});
