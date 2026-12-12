const { test, expect } = require('@playwright/test');
const fs = require('fs');
const path = require('path');

const root = path.resolve(__dirname, '..', '..');
function renderControlCenterHtml() {
  const settings = { tenantNamespace: 'control_center_test', systemName: 'Control Center Test' };
  return fs.readFileSync(path.join(root, 'views', 'control-center.php'), 'utf8')
    .replace(/{{APP_NAME}}/g, 'Control Center Test')
    .replace(/{{PLATFORM_FAVICON_URL}}/g, '/favicon.ico')
    .replace(/{{APP_SETTINGS_JSON}}/g, JSON.stringify(settings))
    .replace(/{{CONTROL_CENTER_LOGO_HTML}}/g, 'HP');
}

test('Tenant Management UI renders without console errors across responsive viewports', async ({ page }) => {
  const errors = [];
  page.on('console', (message) => {
    if (message.type() === 'error') errors.push(message.text());
  });
  page.on('pageerror', (error) => errors.push(error.message));

  const html = renderControlCenterHtml();
  await page.route('**/', async (route) => {
    if (route.request().resourceType() === 'document') {
      return route.fulfill({ contentType: 'text/html; charset=utf-8', body: html });
    }
    return route.fallback();
  });
  await page.route('**/api/control-center/**', async (route) => {
    const url = route.request().url();
    const ok = (data) => route.fulfill({ contentType: 'application/json', body: JSON.stringify({ ok: true, success: true, data }) });
    if (url.includes('/permissions')) {
      return ok({
        roles: [{ role: 'SYSTEM_ADMIN', label: 'Quáº£n trá»‹ há»‡ thá»‘ng' }],
        groups: [{ id: 'tenants', name: 'Quáº£n lÃ½ Tenant', permissions: [
          { key: 'tenant.view', label: 'Xem Tenant' },
          { key: 'tenant.create', label: 'ThÃªm Tenant' },
          { key: 'tenant.update', label: 'Sá»­a Tenant' },
          { key: 'tenant.lock', label: 'KhÃ³a Tenant' },
          { key: 'tenant.unlock', label: 'Má»Ÿ khÃ³a Tenant' },
          { key: 'tenant.delete', label: 'XÃ³a Tenant' },
          { key: 'tenant.activity.view', label: 'Xem nháº­t kÃ½ Tenant' },
        ] }],
        matrix: [],
      });
    }
    if (url.includes('/tenants/1/activity')) return ok({ items: [] });
    if (url.includes('/tenants')) {
      return ok({
        items: [{
          id: 1,
          code: 'thon09',
          name: 'ThÃ´n 09',
          domain: 'thon09.hongphongnb.com',
          databaseName: 'tenant_thon09',
          status: 'ACTIVE',
          appVersion: 'v2.1',
          storageUsageBytes: 1048576,
          storageQuotaBytes: 1073741824,
          updatedAt: '2026-07-30 09:00:00',
        }],
        pagination: { page: 1, perPage: 25, total: 1, totalPages: 1 },
      });
    }
    return ok({ items: [] });
  });

  await page.goto('/', { waitUntil: 'domcontentloaded' });
  await page.evaluate(() => {
    window.App = { token: 'a'.repeat(64), csrfToken: 'csrf', user: { role: 'SUPER_ADMIN', displayName: 'Admin', email: 'admin@example.test' } };
    document.getElementById('loginScreen')?.classList.add('hidden');
  });

  for (const viewport of [
    { width: 1366, height: 768 },
    { width: 768, height: 1024 },
    { width: 390, height: 844 },
  ]) {
    await page.setViewportSize(viewport);
    await page.evaluate(() => activateSection('tenants'));
    await page.evaluate(() => loadPermissions());
    await page.evaluate(() => loadTenants());
    await expect(page.locator('#tenantsSection')).toHaveClass(/active/);
    await expect(page.locator('#tenantsBody tr')).toHaveCount(1);
    await expect(page.locator('#addTenantButton')).toBeVisible();
    const horizontalOverflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
    expect(horizontalOverflow).toBeLessThanOrEqual(4);
  }

  expect(errors).toEqual([]);
});

test('Control Center keeps compact navigation and toolbar controls within the viewport', async ({ page }) => {
  await page.route('**/', route => route.fulfill({
    contentType: 'text/html; charset=utf-8',
    body: renderControlCenterHtml(),
  }));
  await page.goto('/', { waitUntil: 'domcontentloaded' });
  await page.evaluate(() => {
    window.App = { token: 'layout-fixture', user: { role: 'SYSTEM_ADMIN', displayName: 'Admin Test' } };
    renderAuthState();
  });

  const toggle = page.locator('#controlCenterMenuToggle');
  const nav = page.locator('#controlCenterNav');
  const targetSections = ['units', 'tenants', 'permissions'];
  for (const width of [320, 390, 768, 900, 1024, 1201, 1366]) {
    await page.setViewportSize({ width, height: 844 });
    if (width <= 900) {
      await expect(nav).toBeHidden();
      expect((await page.locator('.cc-sidebar').boundingBox()).height).toBeLessThan(130);
      await toggle.click();
      await expect(toggle).toHaveAttribute('aria-expanded', 'true');
      await expect(nav.locator('[data-section]')).toHaveCount(11);
      await nav.locator('[data-section="tenants"]').click();
      await expect(page.locator('#tenantsSection')).toHaveClass(/active/);
      await expect(nav).toBeHidden();
      await expect(page.locator('#sectionTitle')).toBeFocused();
      await toggle.click();
      await page.keyboard.press('Escape');
      await expect(toggle).toBeFocused();
      await expect(nav).toBeHidden();
    } else {
      await expect(toggle).toBeHidden();
      await expect(nav).toBeVisible();
    }
    for (const section of targetSections) {
      await page.evaluate(section => activateSection(section), section);
      const overflows = await page.locator('.cc-content .active .cc-toolbar').evaluateAll(toolbars =>
        toolbars.flatMap(toolbar => {
          const bounds = toolbar.getBoundingClientRect();
          return [...toolbar.children].filter(control => {
            const rect = control.getBoundingClientRect();
            return rect.width > 0 && (rect.right > bounds.right + 1 || rect.left < bounds.left - 1);
          }).map(control => control.id);
        }));
      expect(overflows, `${section} toolbar at ${width}px`).toEqual([]);
    }
  }
});
