const { useDeviceLayout } = require('../helpers/playwright-device-layout');
const { test, expect } = require('@playwright/test');

function payload(data) {
  return { contentType: 'application/json', body: JSON.stringify({ ok: true, success: true, data }) };
}

function normalized(value) {
  return String(value || '').toLowerCase().replace(/đ/g, 'd').normalize('NFD').replace(/[\u0300-\u036f]/g, '');
}

function matchesSearch(row, keys, query) {
  const needle = normalized(query).trim();
  if (!needle) return true;
  return keys.some((key) => normalized(row[key]).includes(needle));
}

async function mockApis(page) {
  await page.route('**/api/**', async (route) => {
    if (new URL(route.request().url()).pathname === '/api/files/42/preview') {
      return route.fulfill({
        contentType: 'image/png',
        body: Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/l2sAAAAASUVORK5CYII=', 'base64')
      });
    }
    const url = new URL(route.request().url());
    const path = url.pathname;
    if (path === '/api/public/login-config') return route.fulfill(payload({ settings: {}, metrics: {} }));
    if (path === '/api/auth/me') return route.fulfill(payload({ id: 1, email: 'admin@example.test', displayName: 'Admin Test', role: 'SUPER_ADMIN', status: 'ACTIVE' }));
    if (path === '/api/households') {
      const search = url.searchParams.get('search') || '';
      const rows = [
        { id: 1, household_code: 'H09-001', head_citizen_name: 'Nguyễn Văn A', area_code: '01', photo_file_id: 42, address: 'Xóm 1 Thon mau', phone: '0912345678', at_home_count: 4, away_count: 0, household_type: 'normal' },
        { id: 2, household_code: 'H09-002', head_citizen_name: 'Trần Văn B', address: 'Xóm 2 Thon mau', phone: '0987654321', at_home_count: 3, away_count: 1, household_type: 'normal' }
      ];
      const items = rows.filter((row) => matchesSearch(row, ['household_code', 'head_citizen_name', 'address', 'phone'], search));
      return route.fulfill(payload({ items, total: items.length, page: 1, pageSize: 20, totalPages: 1 }));
    }
    if (path === '/api/persons') {
      const search = url.searchParams.get('search') || '';
      const rows = [
        { id: 101, household_code: 'H09-001', person_code: 'NK001', citizen_code: 'NK001', full_name: 'Nguyễn Văn C', head_citizen_name: 'Nguyễn Văn A', area_code: '01', relationship: 'Con', date_of_birth: '2000-01-01', identity_number: '012345678901', gender: 'male', residency_status: 'permanent', presence_status: 'at_home' },
        { id: 102, household_code: 'HH-002', person_code: 'NK002', citizen_code: 'NK002', full_name: 'Trần Thị D', head_citizen_name: 'Trần Văn B', relationship: 'Chủ hộ', date_of_birth: '1985-01-01', identity_number: '987654321098', gender: 'female', residency_status: 'permanent', presence_status: 'at_home' }
      ];
      const items = rows.filter((row) => matchesSearch(row, ['full_name', 'head_citizen_name', 'household_code', 'person_code', 'citizen_code', 'identity_number'], search));
      return route.fulfill(payload({ items, total: items.length, page: 1, pageSize: 20, totalPages: 1 }));
    }
    if (path === '/api/household-business/catalogs') return route.fulfill(payload({ economic_type: [], business_scale: [], image_category: [], document_category: [] }));
    if (path === '/api/household-business') return route.fulfill(payload({
      items: [{
        id: 11,
        household_id: 11,
        household_code: 'H09-0007',
        head_citizen_name: 'PHAM VAN BICH',
        business_count: 1,
        activities: [{
          business_name: 'Co so moc Bich',
          business_type_label: 'Ho kinh doanh',
          sector_label: 'Moc dan dung',
          status: 'ACTIVE',
          status_label: 'Dang hoat dong'
        }]
      }],
      total: 1,
      page: 1,
      pageSize: 20,
      totalPages: 1,
      dashboard: {}
    }));
    if (path === '/api/contributions/catalogs') return route.fulfill(payload({
      campaign_statuses: [],
      payment_statuses: [],
      payment_methods: [],
      unit_types: [],
      category_statuses: [],
      collection_cycles: [],
      target_options: [],
      exemption_options: []
    }));
    if (path === '/api/contributions/categories') return route.fulfill(payload({
      items: [{ id: 1, name: 'Quy thon', code: 'QT', status: 'ACTIVE', status_label: 'Dang ap dung', campaign_count: 1 }],
      total: 1
    }));
    if (path === '/api/contributions/dashboard') return route.fulfill(payload({ metrics: {}, charts: {} }));
    if (path === '/api/contributions') return route.fulfill(payload({
      items: [{
        id: 21,
        category_id: 1,
        category_name: 'Quy thon',
        category_code: 'QT',
        contribution_name: 'Quy thon 2026',
        period_name: 'Nam 2026',
        year: 2026,
        unit_type_label: 'Theo ho',
        paid_households: 12,
        unpaid_households: 97,
        expected_total: 10900000,
        collected_amount: 1200000
      }],
      total: 1,
      page: 1,
      pageSize: 20,
      totalPages: 1
    }));
    if (path.includes('/api/dashboard') || path.includes('/api/gis')) return route.fulfill(payload({ items: [], total: 0, metrics: {}, charts: {} }));
    return route.fulfill(payload({ items: [], total: 0, page: 1, pageSize: 20, totalPages: 1 }));
  });
}

async function openAuthenticatedApp(page, layout = 'mobile') {
  await useDeviceLayout(page, layout);
  await page.setViewportSize(layout === 'desktop' ? { width: 1366, height: 768 } : { width: 390, height: 844 });
  await mockApis(page);
  await page.goto('/', { waitUntil: 'domcontentloaded' });
  await page.evaluate(() => {
    const user = { id: 1, email: 'admin@example.test', displayName: 'Admin Test', role: 'SUPER_ADMIN', status: 'ACTIVE' };
    App.token = 'test-token';
    App.csrfToken = 'test-csrf';
    App.user = user;
    localStorage.setItem(tenantStorageKey('token'), 'test-token');
    localStorage.setItem(tenantStorageKey('csrf'), 'test-csrf');
    localStorage.setItem(tenantStorageKey('user'), JSON.stringify(user));
    if (typeof window.showApp === 'function') window.showApp();
  });
  await expect(page.locator('#appView')).not.toHaveClass(/d-none/);
}

async function dedupMetrics(page, screenId, tbodyId, pagerId) {
  return page.evaluate(({ screenId, tbodyId, pagerId }) => {
    const screen = document.querySelector('#' + screenId);
    const tbody = document.querySelector('#' + tbodyId);
    const pager = document.querySelector('#' + pagerId);
    window.TenantAppMobileComponents?.renderModuleScreen(screen);
    const host = screen?.querySelector('.app-v2-module-screen');
    const firstCard = host?.querySelector('.app-v2-record-card');
    const search = host?.querySelector('.app-v2-search input');
    const filterSheet = host?.querySelector('.app-v2-filter-sheet');
    return {
      sourceRows: tbody ? tbody.querySelectorAll(':scope > tr').length : 0,
      decoratedRows: tbody ? tbody.querySelectorAll(':scope > tr.mobile-source-card').length : 0,
      generatedSurfaces: host ? 1 : 0,
      generatedCards: host ? host.querySelectorAll('.app-v2-record-card').length : 0,
      nestedTables: screen ? screen.querySelectorAll('.table-responsive table').length : 0,
      pagers: screen ? screen.querySelectorAll('#' + pagerId).length : 0,
      pagerChildren: pager ? pager.children.length : 0,
      pagerSystem: !!pager,
      title: firstCard?.querySelector('.app-v2-record-title')?.textContent?.trim() || '',
      code: firstCard?.querySelector('.app-v2-record-meta')?.textContent?.trim() || '',
      searchPlaceholder: search?.getAttribute('placeholder') || '',
      searchVisible: search ? getComputedStyle(search).display !== 'none' && search.getBoundingClientRect().width > 0 : false,
      filterTriggerVisible: filterSheet ? getComputedStyle(filterSheet).display !== 'none' : false
    };
  }, { screenId, tbodyId, pagerId });
}

test('mobile render keeps one source row for business households and contributions', async ({ page }) => {
  await openAuthenticatedApp(page);

  await page.evaluate(() => window.TenantAppNavigationController?.navigate('businessHouseholds'));
  await expect(page.locator('#businessHouseholdRows > tr')).toHaveCount(1);
  await expect.poll(() => dedupMetrics(page, 'businessHouseholdsScreen', 'businessHouseholdRows', 'businessHouseholdPager')).toMatchObject({
    sourceRows: 1,
    decoratedRows: 0,
    generatedSurfaces: 1,
    generatedCards: 1,
    nestedTables: 1,
    pagers: 1,
    pagerSystem: true,
    searchVisible: true
  });
  const businessMetrics = await dedupMetrics(page, 'businessHouseholdsScreen', 'businessHouseholdRows', 'businessHouseholdPager');
  expect(businessMetrics.title.length).toBeGreaterThan(0);

  await page.evaluate(() => window.TenantAppNavigationController?.navigate('contributions'));
  await expect(page.locator('#contributionsRows > tr')).toHaveCount(1);
  await expect.poll(() => dedupMetrics(page, 'contributionsScreen', 'contributionsRows', 'contributionsPager')).toMatchObject({
    sourceRows: 1,
    decoratedRows: 0,
    generatedSurfaces: 1,
    generatedCards: 1,
    nestedTables: 2,
    pagers: 1,
    pagerSystem: true
  });
  await expect.poll(() => page.evaluate(() => document.querySelectorAll('#contributionStats > *').length)).toBeGreaterThanOrEqual(6);
  const contributionDashboard = await page.evaluate(() => {
    const grid = document.querySelector('#contributionsScreen .dashboard-kpi-grid');
    const firstCell = grid?.querySelector(':scope > *');
    const rect = firstCell?.getBoundingClientRect();
    return {
      cells: grid ? grid.children.length : 0,
      columns: grid ? getComputedStyle(grid).gridTemplateColumns.split(' ').length : 0,
      cellHeight: rect ? Math.round(rect.height) : 0
    };
  });
  expect(contributionDashboard.cells).toBeGreaterThanOrEqual(6);
  expect(contributionDashboard.columns).toBe(2);
  expect(contributionDashboard.cellHeight).toBeLessThanOrEqual(120);
});

test('mobile shared AppFilterBar search filters records and restores the list', async ({ page }) => {
  await openAuthenticatedApp(page);

  await page.evaluate(() => window.TenantAppNavigationController?.navigate('businessHouseholds'));
  await expect(page.locator('#businessHouseholdRows > tr')).toHaveCount(1);
  await page.evaluate(() => window.TenantAppMobileComponents?.renderModuleScreen(document.querySelector('#businessHouseholdsScreen')));

  const cards = page.locator('#businessHouseholdsScreen .app-v2-record-card');
  const search = page.locator('#businessHouseholdsScreen .app-v2-filter-bar .app-v2-search input');
  const status = page.locator('#businessHouseholdsScreen .app-v2-filter-bar select[data-app-v2-filter-field="status"]');
  const inputKeepsFocus = () => search.evaluate((input) => document.activeElement === input && input.dataset.focusProbe === 'same-node');
  await expect(cards).toHaveCount(1);

  await search.evaluate((input) => { input.dataset.focusProbe = 'same-node'; });
  await search.click();
  await page.keyboard.type('khong-co-ban-ghi-lien-tuc-123');
  await expect(cards).toHaveCount(0);
  await expect.poll(inputKeepsFocus).toBe(true);
  await search.press(process.platform === 'darwin' ? 'Meta+A' : 'Control+A');
  await search.press('Backspace');
  await expect(cards).toHaveCount(1);
  await expect.poll(inputKeepsFocus).toBe(true);

  await search.fill('Bích');
  await expect(cards).toHaveCount(1);
  await expect(cards.first()).toContainText(/Bích|Bich/);

  await search.fill('bich');
  await expect(cards).toHaveCount(1);

  await search.fill('H09-0007');
  await expect(cards).toHaveCount(1);
  await status.selectOption('active');
  await expect(cards).toHaveCount(1);

  await search.fill('khong-co-ban-ghi');
  await expect(cards).toHaveCount(0);
  await expect(page.locator('#businessHouseholdsScreen .app-v2-empty')).toContainText(/Không tìm thấy/);

  await status.selectOption('');
  await search.fill('');
  await expect(cards).toHaveCount(1);
});

test('mobile shared search indexes household and person names, codes and addresses', async ({ page }) => {
  await openAuthenticatedApp(page);

  await page.evaluate(() => window.TenantAppNavigationController?.navigate('households'));
  await expect(page.locator('#householdRows > tr')).toHaveCount(2);
  await page.evaluate(() => window.TenantAppMobileComponents?.renderModuleScreen(document.querySelector('#householdsScreen')));
  const householdCards = page.locator('#householdsScreen .app-v2-record-card');
  const householdSearch = page.locator('#householdsScreen .app-v2-filter-bar .app-v2-search input');
  await expect(householdCards).toHaveCount(2);
  const photographedHousehold = householdCards.filter({ hasText: 'Nguyễn Văn A' });
  const householdPhoto = photographedHousehold.getByRole('img', { name: 'Ảnh hộ' });
  await expect(householdPhoto).toBeVisible();
  expect((await householdPhoto.boundingBox()).x).toBeLessThan((await photographedHousehold.locator('h3').boundingBox()).x);
  await expect(householdCards.filter({ hasText: 'Trần Văn B' }).locator('.app-v2-card-icon')).toBeVisible();
  await expect(householdCards.filter({ hasText: 'Nguyễn Văn A' }).locator('[data-app-v2-summary-key="resident-area"]')).toHaveText('Khu vực: 01');

  await householdSearch.fill('Nguyễn');
  await expect(householdCards).toHaveCount(1);
  await expect(householdCards.first()).toContainText(/H09-001|Nguyễn/);
  await householdSearch.fill('Nguyễn');
  await expect(householdCards).toHaveCount(1);
  await householdSearch.fill('Văn');
  await expect(householdCards).toHaveCount(2);
  await householdSearch.fill('H09-001');
  await expect(householdCards).toHaveCount(1);
  await householdSearch.fill('Xóm 2');
  await expect(householdCards).toHaveCount(1);
  await expect(householdCards.first()).toContainText(/HH-002|Trần/);
  await householdSearch.fill('');
  await expect(householdCards).toHaveCount(2);

  await page.evaluate(() => window.TenantAppNavigationController?.navigate('persons'));
  await expect(page.locator('#personRows > tr:not(.group-row)')).toHaveCount(2);
  await page.evaluate(() => window.TenantAppMobileComponents?.renderModuleScreen(document.querySelector('#personsScreen')));
  const personCards = page.locator('#personsScreen .app-v2-record-card');
  const personSearch = page.locator('#personsScreen .app-v2-filter-bar .app-v2-search input');
  await expect(personCards).toHaveCount(2);
  await expect(personCards.filter({ hasText: 'Nguyễn Văn C' }).locator('[data-app-v2-summary-key="resident-area"]')).toHaveText('Khu vực: 01');

  await personSearch.fill('Nguyễn Văn C');
  await expect(personCards).toHaveCount(1);
  await personSearch.fill('Nguyen');
  await expect(personCards).toHaveCount(1);
  await personSearch.fill('Văn');
  await expect(personCards).toHaveCount(2);
  await personSearch.fill('Nguyễn Văn A');
  await expect(personCards).toHaveCount(1);
  await personSearch.fill('H09-001');
  await expect(personCards).toHaveCount(1);
  await personSearch.fill('012345');
  await expect(personCards).toHaveCount(1);
  await personSearch.fill('');
  await expect(personCards).toHaveCount(2);
});

test('mobile shared filters do not render duplicate icon-only controls and empty lists stay informative', async ({ page }) => {
  await openAuthenticatedApp(page);

  for (const screen of ['households', 'persons', 'movements', 'agriculture', 'livestock', 'businessHouseholds', 'contributions']) {
    await page.evaluate((name) => window.TenantAppNavigationController?.navigate(name), screen);
    await page.waitForTimeout(150);
    const metrics = await page.evaluate(() => {
      const active = document.querySelector('.screen.active');
      window.TenantAppMobileComponents?.renderModuleScreen(active);
      const filters = Array.from(active?.querySelectorAll('.app-v2-filter-sheet') || []);
      const generatedTriggers = Array.from(active?.querySelectorAll('.app-v2-toolbar .app-v2-chip') || []).filter((trigger) => /lọc|loc|filter/i.test(trigger.textContent || ''));
      const orphanTriggers = [];
      const emptyFilterBoxes = filters.filter((filter) => {
        const visibleChildren = Array.from(filter.children).filter((child) => {
          const style = getComputedStyle(child);
          const rect = child.getBoundingClientRect();
          return style.visibility !== 'hidden' && style.display !== 'none' && rect.width > 1 && rect.height > 1;
        });
        return visibleChildren.length === 0;
      });
      const searchControls = Array.from(active?.querySelectorAll('.app-v2-search input, .app-v2-filter-sheet input[type="text"], .app-v2-filter-sheet input[type="search"]') || []);
      const headerSearchControls = Array.from(active?.querySelectorAll('.app-v2-hero .app-v2-search input') || []);
      const filterBarSearchControls = Array.from(active?.querySelectorAll('.app-v2-filter-bar .app-v2-search input') || []);
      const host = active?.querySelector('.app-v2-module-screen');
      const summary = host?.querySelector('.app-v2-section .app-v2-grid');
      const filterBar = host?.querySelector('.app-v2-filter-bar');
      const list = host?.querySelector('.app-v2-list');
      const order = [summary, filterBar, list].map((node) => node ? Array.from(host.querySelectorAll('*')).indexOf(node) : -1);
      return {
        activeId: active?.id || '',
        generatedTriggerCount: generatedTriggers.length,
        orphanTriggerCount: orphanTriggers.length,
        emptyFilterBoxCount: emptyFilterBoxes.length,
        searchControlCount: searchControls.length,
        headerSearchCount: headerSearchControls.length,
        filterBarSearchCount: filterBarSearchControls.length,
        summaryBeforeFilter: order[0] >= 0 && order[1] > order[0],
        filterBeforeList: order[1] >= 0 && order[2] > order[1],
        missingSearchPlaceholder: searchControls.filter((input) => !input.getAttribute('placeholder')).length
      };
    });
    expect(metrics.orphanTriggerCount, `${screen} orphan filter trigger`).toBe(0);
    expect(metrics.emptyFilterBoxCount, `${screen} duplicate icon-only filter boxes`).toBeLessThanOrEqual(1);
    expect(metrics.searchControlCount, `${screen} duplicate search controls`).toBeLessThanOrEqual(1);
    expect(metrics.headerSearchCount, `${screen} header search should be merged into filter bar`).toBe(0);
    expect(metrics.filterBarSearchCount, `${screen} filter bar search`).toBe(metrics.searchControlCount);
    expect(metrics.summaryBeforeFilter, `${screen} summary before filter`).toBe(true);
    expect(metrics.filterBeforeList, `${screen} filter before list`).toBe(true);
    expect(metrics.missingSearchPlaceholder, `${screen} search placeholder`).toBe(0);
    expect(metrics.generatedTriggerCount, `${screen} duplicate generated filter trigger`).toBeLessThanOrEqual(1);
  }

  await page.evaluate(() => window.TenantAppNavigationController?.navigate('temporaryResidence'));
  await expect(page.locator('#temporaryResidenceRows table')).toHaveCount(1);
  await expect.poll(() => page.evaluate(() => {
    const screen = document.querySelector('#temporaryResidenceScreen');
    window.TenantAppMobileComponents?.renderModuleScreen(screen);
    const row = document.querySelector('#temporaryResidenceScreen .app-v2-empty, #temporaryResidenceScreen .app-v2-record-card');
    return {
      exists: !!row,
      message: row?.textContent || '',
      height: row ? Math.round(row.getBoundingClientRect().height) : 0
    };
  })).toMatchObject({
    exists: true
  });
  const emptyState = await page.evaluate(() => {
    const visibleEmpty = document.querySelector('#temporaryResidenceScreen .app-v2-empty, #temporaryResidenceScreen .app-v2-record-card');
    return {
      message: visibleEmpty?.textContent || '',
      height: visibleEmpty ? Math.round(visibleEmpty.getBoundingClientRect().height) : 0
    };
  });
  expect(emptyState.message.length).toBeGreaterThan(0);
  expect(emptyState.height).toBeGreaterThanOrEqual(54);
});

test('mobile shared component shells avoid blank panels, vertical toolbars and oversized whitespace', async ({ page }) => {
  await openAuthenticatedApp(page);

  const screens = ['households', 'persons', 'movements', 'vehicles', 'businessHouseholds', 'agriculture', 'livestock', 'contributions'];
  for (const screen of screens) {
    await page.evaluate((name) => window.TenantAppNavigationController?.navigate(name), screen);
    await page.waitForTimeout(180);
    const metrics = await page.evaluate(() => {
      window.TenantAppMobileUiSystem?.enhance(document);
      const active = document.querySelector('.screen.active');
      window.TenantAppMobileComponents?.renderModuleScreen(active);
      const visible = (el) => {
        const style = getComputedStyle(el);
        const rect = el.getBoundingClientRect();
        return style.display !== 'none' && style.visibility !== 'hidden' && rect.width > 1 && rect.height > 1;
      };
      const shells = Array.from(active?.querySelectorAll('.app-v2-filter-sheet, .app-v2-action-row, .app-v2-toolbar') || []).filter(visible);
      const shellIssues = shells.map((shell) => {
        const rect = shell.getBoundingClientRect();
        const controls = Array.from(shell.querySelectorAll('input, select, button, a[href], .btn')).filter(visible);
        const textLength = shell.innerText.replace(/\s+/g, ' ').trim().length;
        const onlyIcon = controls.length === 1 && textLength <= 3;
        return {
          className: shell.className,
          height: Math.round(rect.height),
          controls: controls.length,
          textLength,
          onlyIcon,
          blankTall: rect.height > 96 && controls.length <= 1
        };
      });
      const actionGroups = Array.from(active?.querySelectorAll('.app-v2-action-row') || []).filter(visible).map((group) => {
        const buttons = Array.from(group.querySelectorAll('button, a[href], .btn, select')).filter(visible);
        const rects = buttons.map((button) => button.getBoundingClientRect());
        const columns = rects.length ? new Set(rects.map((rect) => Math.round(rect.left))).size : 0;
        const rows = rects.length ? new Set(rects.map((rect) => Math.round(rect.top))).size : 0;
        return { buttons: buttons.length, columns, rows, height: Math.round(group.getBoundingClientRect().height) };
      });
      return {
        activeId: active?.id || '',
        shellIssues,
        verticalActionGroups: actionGroups.filter((group) => group.buttons >= 3 && group.columns <= 1 && group.rows >= 3)
      };
    });

    expect(metrics.shellIssues.filter((item) => item.onlyIcon && !/app-v2-toolbar/.test(item.className)), `${screen} icon-only filter/action shell`).toEqual([]);
    expect(metrics.shellIssues.filter((item) => item.blankTall), `${screen} blank tall filter/action shell`).toEqual([]);
    expect(metrics.verticalActionGroups, `${screen} vertical toolbar`).toEqual([]);
  }
});

test('mobile party cards show award icons and open badge history', async ({ page }) => {
  await openAuthenticatedApp(page);
  await page.route('**/api/party-members**', async (route) => {
    const path = new URL(route.request().url()).pathname;
    if (path === '/api/party-members/catalogs') return route.fulfill(payload({}));
    if (path === '/api/party-members/1/badge-receipt') {
      return route.fulfill(payload({ full_name: 'Đảng viên A', items: [] }));
    }
    if (path !== '/api/party-members') return route.fallback();
    return route.fulfill(payload({
      items: [
        { id: 1, full_name: 'Đảng viên A', badge_award_count: 2 },
        { id: 2, full_name: 'Đảng viên B', badge_award_count: 0 }
      ],
      total: 2,
      totalPages: 1
    }));
  });

  await page.evaluate(() => window.TenantAppNavigationController.navigate('partyMembers'));
  await expect(page.locator('#partyMemberRows > tr')).toHaveCount(2);
  await page.evaluate(() => window.TenantAppMobileComponents.renderModuleScreen(document.querySelector('#partyMembersScreen')));
  const cards = page.locator('#partyMembersScreen .app-v2-record-card');
  const awards = cards.filter({ hasText: 'Đảng viên A' }).locator('[data-app-v2-party-badge]');
  await expect(awards).toContainText('Huy hiệu Đảng');
  await expect(awards.locator('.fa-award.text-warning:visible')).toHaveCount(2);
  const noAwards = cards.filter({ hasText: 'Đảng viên B' }).locator('[data-app-v2-party-badge]');
  await expect(noAwards.getByRole('button')).toBeVisible();
  await expect(noAwards.locator('.fa-award.text-warning')).toHaveCount(0);
  await awards.getByRole('button').click();
  await expect(page.locator('#partyBadgeHistory')).toBeVisible();
});

test('mobile household shortcuts save GPS and a photo to the selected household', async ({ page, context }) => {
  const coordinates = { latitude: 20.25, longitude: 106.0, accuracy: 3 };
  await context.grantPermissions(['geolocation']);
  await context.setGeolocation(coordinates);
  await openAuthenticatedApp(page);
  await page.route('**/api/gis/households/2/**', route => route.fulfill(payload({
    household: { id: 2, ...coordinates },
    ...coordinates
  })));
  await page.route('**/api/files', route => route.fulfill(payload({ id: 43 })));
  await page.evaluate(() => window.TenantAppNavigationController.navigate('households'));
  await expect(page.locator('#householdRows > tr')).toHaveCount(2);
  await page.evaluate(() => window.TenantAppMobileComponents.renderModuleScreen(document.querySelector('#householdsScreen')));
  const card = page.locator('#householdsScreen .app-v2-record-card').filter({ hasText: 'Trần Văn B' });
  const actionRow = card.locator('.app-v2-record-actions');
  const buttons = actionRow.getByRole('button');
  await expect(buttons).toHaveCount(5);
  expect(await buttons.evaluateAll(items => items.map(button => button.getAttribute('aria-label'))))
    .toEqual(['Xem', 'Sửa', 'Xóa', 'Định vị', 'Chụp ảnh']);
  for (const width of [390, 480]) {
    await page.setViewportSize({ width, height: 844 });
    await expect.poll(() => card.evaluate(element => {
      const icon = element.querySelector('.app-v2-card-icon').getBoundingClientRect();
      const info = element.querySelector('.app-v2-title-group').getBoundingClientRect();
      const actions = element.querySelector('.app-v2-record-actions').getBoundingClientRect();
      return info.left >= icon.right && info.left - icon.right < 24
        && actions.top >= info.bottom && Math.abs(actions.left - icon.left) < 2;
    })).toBe(true);
    expect(await buttons.evaluateAll(items => new Set(items.map(button => button.offsetTop)).size)).toBe(1);
  }
  await page.setViewportSize({ width: 390, height: 844 });
  const gps = page.waitForRequest(request => request.url().endsWith('/api/gis/households/2/location') && request.method() === 'PUT');
  await card.getByRole('button', { name: 'Định vị' }).click();
  expect((await gps).postDataJSON()).toMatchObject({ ...coordinates, source: 'GPS' });

  await expect(card.locator('[data-household-quick-camera]')).toHaveAttribute('capture', 'environment');
  const chooserPending = page.waitForEvent('filechooser');
  await card.getByRole('button', { name: 'Chụp ảnh' }).click();
  const chooser = await chooserPending;
  const upload = page.waitForRequest(request => request.url().endsWith('/api/files') && request.method() === 'POST');
  await chooser.setFiles({
    name: 'house.png',
    mimeType: 'image/png',
    buffer: Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/l2sAAAAASUVORK5CYII=', 'base64')
  });
  expect((await upload).postData()).toMatch(/name="entityId"\r\n\r\n2\r\n/);
  await expect(page.locator('#householdModal')).not.toBeVisible();
});

test('mobile household cards save the head phone without opening the household form', async ({ page }) => {
  await openAuthenticatedApp(page);
  let phone = '0987654321';
  await page.route('**/api/households?**', route => route.fulfill(payload({
    items: [{ id: 2, household_code: 'H09-002', head_citizen_name: 'Trần Văn B', phone }],
    total: 1
  })));
  await page.route('**/api/households/2', route => {
    phone = route.request().postDataJSON().phone;
    return route.fulfill(payload({ id: 2, phone }));
  });
  await page.evaluate(() => window.TenantAppNavigationController.navigate('households'));
  await expect(page.locator('#householdRows > tr')).toHaveCount(1);
  await page.evaluate(() => window.TenantAppMobileComponents.renderModuleScreen(document.querySelector('#householdsScreen')));
  const card = page.locator('#householdsScreen .app-v2-record-card').filter({ hasText: 'Trần Văn B' });
  const input = card.getByRole('textbox', { name: 'Số điện thoại chủ hộ' });
  await expect(input).toHaveValue('0987654321');
  await input.click();
  await input.fill('09123');
  const viewport = page.viewportSize();
  await page.setViewportSize({ width: viewport.width, height: viewport.height - 280 });
  await page.evaluate(async () => {
    document.dispatchEvent(new CustomEvent('tenant:module-state-change'));
    await new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve)));
  });
  await expect(input).toBeFocused();
  await expect(input).toHaveValue('09123');
  await input.press('End');
  await input.pressSequentially('45678');
  const request = page.waitForRequest(request => request.url().endsWith('/api/households/2') && request.method() === 'PUT');
  await card.getByRole('button', { name: 'Lưu số điện thoại chủ hộ' }).click();
  expect((await request).postDataJSON()).toEqual({ phone: '0912345678' });
  await expect(page.locator('#householdRows > tr')).toHaveAttribute('data-household-phone', '0912345678');
  await expect(input).toHaveValue('0912345678');
  await expect(page.locator('#householdModal')).not.toBeVisible();
});

test('mobile household profile saves presence for one member without closing', async ({ page }) => {
  await openAuthenticatedApp(page);
  let presence = 'AT_HOME';
  let rejected = false;
  const members = [
    { id: 101, full_name: 'Nguyễn Văn C', presence_status: presence, is_current_member: true },
    { id: 102, full_name: 'Trần Thị D', presence_status: 'AWAY', is_current_member: true },
    { id: 103, full_name: 'Nguyễn Văn E', presence_status: 'MOVED_OUT', is_current_member: false }
  ];
  const household = { id: 1, household_code: 'H09-001', head_citizen_name: 'Nguyễn Văn A' };
  await page.route('**/api/households/1', route => route.fulfill(payload({ ...household, related_summary: { members: { total: 2, away: presence === 'AWAY' ? 2 : 1 } } })));
  await page.route('**/api/profiles/household/1', route => route.fulfill(payload({
    profile: household, members, files: [], logs: [], sections: {}
  })));
  await page.route('**/api/persons/101', route => {
    if (rejected) return route.fulfill({ status: 409, json: { ok: false, message: 'Không lưu được trạng thái' } });
    presence = route.request().postDataJSON().presence_status;
    return route.fulfill(payload({ id: 101, presence_status: presence }));
  });
  await page.evaluate(() => window.showHousehold(1));
  const popup = page.locator('#detailModal');
  const table = popup.locator('#digitalProfileMembers').getByRole('table');
  const member = table.getByRole('row', { name: /Nguyễn Văn C/ });
  const status = member.getByRole('combobox', { name: 'Trạng thái của Nguyễn Văn C' });
  const save = member.getByRole('button', { name: 'Lưu', exact: true });
  const summary = popup.locator('[data-household-related-summary]');
  await expect(summary).toContainText('1 tạm vắng');
  await expect(status).toHaveValue('AT_HOME');
  await expect.poll(() => member.locator('[data-member-presence]').evaluate(group => {
    const statusBox = group.querySelector('select').getBoundingClientRect();
    const saveBox = group.querySelector('button').getBoundingClientRect();
    return statusBox.width >= 96 && saveBox.width <= 64 && saveBox.left >= statusBox.right
      && Math.abs(saveBox.top + saveBox.height / 2 - statusBox.top - statusBox.height / 2) < 2;
  })).toBe(true);
  await status.selectOption('AWAY');
  expect(presence).toBe('AT_HOME');
  const request = page.waitForRequest(req => req.url().endsWith('/api/persons/101') && req.method() === 'PUT');
  await save.click();
  expect((await request).postDataJSON()).toEqual({ presence_status: 'AWAY' });
  await expect(member.locator('[data-member-presence]')).toHaveAttribute('data-saved-presence', 'AWAY');
  await expect(summary).toContainText('2 tạm vắng');
  await expect(table.getByRole('row', { name: /Trần Thị D/ }).getByRole('combobox')).toHaveValue('AWAY');
  const historical = table.getByRole('row', { name: /Nguyễn Văn E/ });
  await expect(historical).toContainText('Đã chuyển đi');
  await expect(historical.getByRole('button', { name: 'Lưu', exact: true })).toHaveCount(0);
  rejected = true;
  await status.selectOption('AT_HOME');
  const failed = page.waitForResponse(res => res.url().endsWith('/api/persons/101') && res.status() === 409);
  await save.click();
  await failed;
  await expect(save).toBeEnabled();
  await expect(member.locator('[data-member-presence]')).toHaveAttribute('data-saved-presence', 'AWAY');
  rejected = false;
  await save.click();
  await expect(member.locator('[data-member-presence]')).toHaveAttribute('data-saved-presence', 'AT_HOME');
  await expect(summary).toContainText('1 tạm vắng');
  await expect(popup).toBeVisible();
});

test('mobile person cards apply presence to one current citizen', async ({ page }) => {
  await openAuthenticatedApp(page);
  let presence = 'AT_HOME';
  await page.route('**/api/persons?**', route => route.fulfill(payload({
    items: [
      { id: 101, full_name: 'Nhân khẩu A', household_code: 'H01', presence_status: presence, residency_status: 'PERMANENT' },
      { id: 102, full_name: 'Nhân khẩu B', household_code: 'H01', life_status: 'DECEASED' },
      { id: 103, full_name: 'Nhân khẩu C', household_code: 'H01', presence_status: 'MOVED_OUT' }
    ],
    total: 3
  })));
  await page.route('**/api/persons/101', route => {
    presence = route.request().postDataJSON().presence_status;
    return route.fulfill(payload({ id: 101, presence_status: presence }));
  });
  await page.evaluate(() => window.TenantAppNavigationController.navigate('persons'));
  await expect(page.locator('#personRows tr[data-person-presence]')).toHaveCount(3);
  await page.evaluate(() => window.TenantAppMobileComponents.renderModuleScreen(document.querySelector('#personsScreen')));
  const cards = page.locator('#personsScreen .app-v2-record-card');
  await expect(cards.getByRole('combobox', { name: 'Hiện diện' })).toHaveCount(1);
  const card = cards.filter({ hasText: 'Nhân khẩu A' });
  const control = card.getByRole('combobox', { name: 'Hiện diện' });
  const apply = card.getByRole('button', { name: 'Áp dụng', exact: true });
  await expect(control).toHaveValue('AT_HOME');
  await expect(apply).toBeDisabled();
  for (const status of ['AWAY', 'AT_HOME']) {
    await control.selectOption(status);
    const pending = page.waitForRequest(request => request.url().endsWith('/api/persons/101') && request.method() === 'PUT');
    await apply.click();
    expect((await pending).postDataJSON()).toEqual({ presence_status: status });
    await expect(page.locator('#personRows tr[data-person-presence="' + status + '"]')).toHaveCount(1);
    await expect(apply).toBeDisabled();
  }
});

test('mobile notifications register, test and revoke a push subscription', async ({ page }) => {
  const endpoint = 'https://fcm.googleapis.com/fcm/send/browser-test';
  const requests = [];
  await page.addInitScript(endpoint => {
    let subscription;
    Object.defineProperty(window, 'PushManager', { value: function PushManager() {} });
    Object.defineProperty(Notification, 'permission', { configurable: true, get: () => 'granted' });
    Notification.requestPermission = async () => 'granted';
    const registration = {
      active: {},
      pushManager: {
        getSubscription: async () => subscription,
        subscribe: async ({ applicationServerKey }) => {
          if (!(applicationServerKey instanceof ArrayBuffer) || applicationServerKey.byteLength !== 65
              || new Uint8Array(applicationServerKey)[0] !== 4) {
            throw new DOMException('Invalid applicationServerKey', 'InvalidAccessError');
          }
          subscription = {
            endpoint,
            toJSON: () => ({ endpoint, keys: { p256dh: 'mock-p256dh', auth: 'mock-auth' } }),
            unsubscribe: async () => { subscription = null; return true; }
          };
          return subscription;
        }
      }
    };
    navigator.serviceWorker.getRegistration = async () => registration;
  }, endpoint);
  await openAuthenticatedApp(page);
  await page.route('**/api/notifications/push/**', route => {
    const request = route.request();
    const path = new URL(request.url()).pathname.split('/').pop();
    const method = request.method();
    requests.push({ path, method, body: request.postDataJSON() });
    if (path === 'key') {
      const { createECDH } = require('node:crypto');
      const key = createECDH('prime256v1');
      return route.fulfill(payload({ publicKey: key.generateKeys().toString('base64url') }));
    }
    if (path === 'test') return route.fulfill(payload({ sent: true, title: '4 người sắp đủ 70 tuổi' }));
    return route.fulfill(payload({ active: method === 'POST' }));
  });
  await page.locator('#notificationBtn').click();
  const panel = page.locator('#notificationPanel');
  await panel.getByRole('button', { name: 'Bật thông báo đẩy' }).click();
  await expect(panel.getByRole('button', { name: 'Tắt thông báo đẩy' })).toBeVisible();
  await panel.getByRole('button', { name: 'Gửi thử' }).click();
  await expect(panel.getByRole('status')).toHaveText('Đã gửi cảnh báo: 4 người sắp đủ 70 tuổi');
  await panel.getByRole('button', { name: 'Tắt thông báo đẩy' }).click();
  await expect(panel.getByRole('button', { name: 'Bật thông báo đẩy' })).toBeVisible();
  expect(requests).toEqual([
    { path: 'key', method: 'GET', body: null },
    { path: 'subscription', method: 'POST', body: { endpoint, keys: { p256dh: 'mock-p256dh', auth: 'mock-auth' } } },
    { path: 'test', method: 'POST', body: { endpoint } },
    { path: 'subscription', method: 'DELETE', body: { endpoint } }
  ]);
});

test('notification links open the filtered resident list for a BHYT warning', async ({ page }) => {
  await openAuthenticatedApp(page);
  await page.route('**/api/notifications?**', route => route.fulfill(payload({
    items: [{ key: 'bhyt_expired', title: 'BHYT đã hết hạn', count: 1, screen: 'persons',
      detail_filters: { healthInsuranceExpiry: 'expired' } }],
    unread: 1
  })));
  await page.route('**/api/citizens?**', route => route.fulfill(payload({
    items: [{ id: 101, full_name: 'Nhân khẩu mẫu', health_insurance_end_date: '2026-11-30' }],
    total: 1
  })));
  await page.evaluate(() => {
    history.replaceState(null, '', '/?notifications=1');
    document.dispatchEvent(new CustomEvent('tenant:auth-state', { detail: { authenticated: true } }));
  });
  const panel = page.locator('#notificationPanel');
  await expect(panel).toBeVisible();
  const request = page.waitForRequest(request => {
    const url = new URL(request.url());
    return url.pathname === '/api/citizens' && url.searchParams.get('healthInsuranceExpiry') === 'expired';
  });
  await panel.getByRole('button', { name: 'BHYT đã hết hạn' }).click();
  await request;
  await expect(page.locator('#notificationDetails')).toBeVisible();
  await expect(page.locator('#notificationDetailRows')).toContainText('Nhân khẩu mẫu');
  await expect(page.locator('#notificationDetailRows')).toContainText('30/11/2026');
});

test('medium household records BHYT purchases independently for each member', async ({ page }) => {
  await openAuthenticatedApp(page);
  const household = { id: 7, household_code: 'H09-007', poverty_type: 'MEDIUM', poverty_type_label: 'Hộ trung bình', status: 'ACTIVE' };
  const members = [{ id: 101, full_name: 'Nguyen A', date_of_birth: '2012-02-29', identity_number: '001212345678', purchase_by_year: { 2025: 'NOT_PURCHASED' }, purchase_status: 'NOT_PURCHASED', bhyt_via_school: true, is_student: true, is_current_member: true }, { id: 102, full_name: 'Tran B', purchase_status: 'NOT_PURCHASED', is_age_70_plus: true, is_current_member: true }, { id: 103, full_name: 'Le C', is_current_member: false }, { id: 104, full_name: 'Pham D', is_current_member: true, turns_70_on: '2027-01-20' }];
  await page.route('**/api/poverty/records?**', route => route.fulfill(payload({ items: [household], total: 1, totalPages: 1 })));
  await page.route('**/api/poverty/catalogs', route => route.fulfill(payload({})));
  await page.route('**/api/poverty/records/7', route => route.fulfill(payload({ ...household, insurance_purchase: { year: 2026, years: [2026, 2025], ready: true, members }, can_mark_insurance_purchase: true })));
  await page.route('**/api/poverty/records/7/bhyt/102', route => {
    members[1].purchase_status = route.request().postDataJSON().purchase_status;
    return route.fulfill(payload({ purchase_status: members[0].purchase_status }));
  });
  await page.evaluate(() => window.TenantAppPlatform.navigation.navigate('povertyManagement'));
  const detail = page.locator('[data-platform-action="poverty.detail"][data-id="7"]').filter({ visible: true }).first();
  await detail.click();
  const dialog = page.locator('#povertyDetailModal');
  const student = dialog.locator('[data-bhyt-member="101"]');
  await expect(student).toContainText('Học sinh');
  await expect(student).toContainText('Ngày sinh: 29/02/2012');
  await expect(student).toContainText('Số căn cước: 001212345678');
  const studentCurrent = student.locator('[data-bhyt-column="2026"]');
  await expect(studentCurrent).toContainText('Theo dõi qua nhà trường');
  await expect(studentCurrent.getByRole('button')).toHaveCount(0);
  await expect(studentCurrent).not.toContainText('Chưa mua thẻ');
  const olderMember = dialog.locator('[data-bhyt-member="102"]');
  const formerMember = dialog.locator('[data-bhyt-member="103"]');
  await expect(formerMember).toContainText('Le C');
  await expect(formerMember).toContainText('Ngày sinh: —');
  await expect(formerMember).toContainText('Số căn cước: —');
  await expect(formerMember.getByRole('button')).toHaveCount(0);
  await olderMember.getByRole('combobox').selectOption('PURCHASED');
  const saved = page.waitForResponse(r => r.url().endsWith('/api/poverty/records/7/bhyt/102') && r.request().method() === 'PUT');
  await olderMember.getByRole('button', { name: 'Lưu' }).click();
  expect((await saved).ok()).toBe(true);
  await expect(dialog.locator('[data-bhyt-member="104"]')).toContainText('Đủ 70 tuổi ngày 20/01/2027');
  await expect(olderMember).toContainText('Từ 70 tuổi');
  await expect(olderMember.locator('select')).toHaveValue('PURCHASED');
  await expect(dialog.getByRole('columnheader', { name: '2026' })).toBeVisible();
  await expect(dialog.getByRole('columnheader', { name: '2025' })).toBeVisible();
  const prior = student.locator('[data-bhyt-column="2025"]');
  await expect(prior).toContainText('Chưa mua thẻ');
  await expect(prior.getByRole('button')).toHaveCount(0);
  await expect(student).toContainText('Học sinh');
});

for (const [type, label] of [['POOR', 'Hộ nghèo'], ['NEAR_POOR', 'Hộ cận nghèo']]) {
  test('free BHYT issuance shows all household members for ' + type, async ({ page }) => {
    await openAuthenticatedApp(page);
    const household = { id: 7, household_code: 'H09-007', poverty_type: type, poverty_type_label: label, status: 'ACTIVE' };
    const members = [
      { id: 101, full_name: 'Nguyen A', date_of_birth: '2012-02-29', is_student: true, is_current_member: true },
      { id: 102, full_name: 'Tran B', purchase_status: 'NOT_ISSUED', is_current_member: true },
      { id: 103, full_name: 'Le C', purchase_by_year: { 2025: 'ISSUED' }, is_current_member: false }
    ];
    await page.route('**/api/poverty/records?**', route => route.fulfill(payload({ items: [household], total: 1, totalPages: 1 })));
    await page.route('**/api/poverty/catalogs', route => route.fulfill(payload({})));
    await page.route('**/api/poverty/records/7', route => route.fulfill(payload({ ...household, insurance_purchase: { year: 2026, years: [2026, 2025], ready: true, members }, can_mark_insurance_purchase: true })));
    const period = { health_insurance_group: label, health_insurance_start_date: '2027-01-01', health_insurance_end_date: '2027-12-31', health_insurance_facility: 'Trạm Y tế xã Hồng Phong' };
    let issued = false;
    await page.route('**/api/poverty/records/7/bhyt/101', route => {
      issued = true;
      return route.fulfill(payload({ purchase_status: 'ISSUED', health_insurance_period: period }));
    });
    await page.route('**/api/persons/101', route => route.fulfill(payload({
      id: 101, household_id: 7, full_name: 'Nguyen A', household_health_insurance_periods: issued ? [period] : [],
    })));
    await page.evaluate(() => window.TenantAppPlatform.navigation.navigate('povertyManagement'));
    await page.locator('[data-platform-action="poverty.detail"][data-id="7"]').filter({ visible: true }).first().click();
    const dialog = page.locator('#povertyDetailModal');
    await expect(dialog.locator('[data-bhyt-member]')).toHaveCount(3);
    const student = dialog.locator('[data-bhyt-member="101"]');
    await expect(student).toContainText('Học sinh');
    await expect(student.getByRole('combobox').locator('option')).toHaveText(['Chưa xác nhận', 'Đã cấp thẻ', 'Chưa cấp thẻ']);
    const former = dialog.locator('[data-bhyt-member="103"]');
    await expect(former.locator('[data-bhyt-column="2025"]')).toHaveText('Đã cấp thẻ');
    await expect(former.getByRole('button')).toHaveCount(0);
    await student.getByRole('combobox').selectOption('ISSUED');
    const response = page.waitForResponse(r => r.url().endsWith('/records/7/bhyt/101') && r.request().method() === 'PUT');
    await student.getByRole('button', { name: 'Lưu' }).click();
    expect((await response).request().postDataJSON()).toEqual({ purchase_status: 'ISSUED' });
    await dialog.locator('[data-bs-dismiss="modal"]').first().click();
    await expect(dialog).toBeHidden();
    await page.evaluate(() => window.openPersonForm(101));
    const insurance = page.locator('#personModal .person-bhyt-form-section');
    await expect(insurance).toContainText(label);
    await expect(insurance).toContainText('01/01/2027 – 31/12/2027');
    await expect(insurance).toContainText('Trạm Y tế xã Hồng Phong');
  });
}

test('disability policy compares the recorded citizen health insurance group', async ({ page }) => {
  await openAuthenticatedApp(page);
  const record = { id: 7, citizen_id: 101, citizen_code: 'NK101', full_name: 'Nguyen A', policy_type_code: 'DISABLED_PERSON', policy_type_name: 'Người khuyết tật', status: 'ACTIVE' };
  let card = { enrolled: false };
  await page.route('**/api/policy-subjects/records?**', route => route.fulfill(payload({ items: [record], total: 1, totalPages: 1 })));
  await page.route('**/api/policy-subjects/records/7', route => route.fulfill(payload({ ...record, citizen_health_insurance: card })));
  const group = page.locator('select[name="healthInsuranceGroup"]');
  await expect(group.locator('option', { hasText: 'Người khuyết tật' })).toHaveCount(1);
  await page.evaluate(() => window.TenantAppPlatform.navigation.navigate('policySubjects'));
  const button = page.locator('[data-platform-action="policySubjects.detail"][data-id="7"]').filter({ visible: true }).first();
  await button.click();
  const dialog = page.locator('#policySubjectDetailModal');
  await expect(dialog).toContainText('Chưa ghi nhận thẻ BHYT');
  await dialog.locator('[data-bs-dismiss="modal"]').first().click();
  await expect(dialog).toBeHidden();
  card = { enrolled: true, confirmed_disability_group: true, group: 'Người khuyết tật', expiry_label: 'Còn hạn', end_date: '2027-12-31' };
  await button.click();
  await expect(dialog).toContainText('31/12/2027');
  const opened = page.waitForRequest(request => new URL(request.url()).pathname === '/api/persons/101');
  await dialog.getByRole('button', { name: 'Mở hồ sơ nhân khẩu' }).click();
  await opened;
  const citizenDetail = page.locator('#detailModal');
  await citizenDetail.locator('[data-bs-dismiss="modal"]').first().click();
  await expect(citizenDetail).toBeHidden();
  card = { ...card, can_update: true };
  await page.route('**/api/persons/101', route => route.fulfill(payload({
    id: 101, household_id: 1, household_code: 'H001', full_name: record.full_name, citizen_code: record.citizen_code,
    has_health_insurance: 1, health_insurance_group: card.group, health_insurance_end_date: card.end_date,
  })));
  await button.click();
  await dialog.getByRole('button', { name: 'Cập nhật BHYT trong Nhân khẩu' }).click();
  const editor = page.locator('#personModal');
  await expect(editor).toBeVisible();
  await expect(editor.locator('input[name="id"]')).toHaveValue('101');
  await expect(group).toHaveValue('Người khuyết tật');
  await expect(group).toBeInViewport();
});

test('the senior review menu opens a standalone screen with both age groups', async ({ page }, testInfo) => {
  const desktop = testInfo.project.name.startsWith('desktop');
  await openAuthenticatedApp(page, desktop ? 'desktop' : 'mobile');
  const requests = [];
  await page.route('**/api/policy-alerts?**', route => {
    const type = new URL(route.request().url()).searchParams.get('type');
    requests.push(type);
    const full_name = type === 'age_70' ? 'Người rà soát BHYT' : type === 'upcoming_75_all' ? 'Người sắp đủ tuổi'
      : type === 'social_assistance_70_poverty' ? 'Người thuộc hộ cận nghèo' : 'Người rà soát BTXH';
    const date_of_birth = type === 'upcoming_75_all' ? '1952-01-10' : '1950-02-15';
    const insurance = type === 'age_70' ? { has_health_insurance: true, health_insurance_end_date: '2025-12-31',
      health_insurance_group: 'Hộ gia đình', health_insurance_expiry_status: 'EXPIRED' } : {};
    return route.fulfill(payload({ items: [{ id: 101, full_name, date_of_birth, age_70_date: '2026-09-15', age_75_date: '2027-01-10', ...insurance }], page: 1, total: 1, totalPages: 1 }));
  });
  const menu = page.locator('.gov-nav > button[data-screen="seniorReview"]');
  await expect(menu).toHaveText('Rà soát người cao tuổi');
  if (!desktop) await page.locator('#sidebarToggle').click();
  await menu.click();
  const screen = page.locator('#seniorReviewScreen');
  await expect(screen).toBeVisible();
  await expect(screen).toContainText('Người rà soát BHYT');
  await expect(screen).toContainText('BHYT đã hết hạn');
  await expect(screen).toContainText('Hạn thẻ 31/12/2025');
  await expect(page.locator('#policyAlertModal')).toBeHidden();
  await screen.getByRole('button', { name: 'BTXH từ 75 tuổi' }).click();
  await expect(screen).toContainText('Người rà soát BTXH');
  await screen.getByLabel('Mốc tuổi').selectOption('upcoming');
  await expect(screen).toContainText('Người sắp đủ tuổi');
  await expect(screen).toContainText('Đủ 75 tuổi ngày 10/01/2027');
  await screen.getByLabel('Mốc tuổi').selectOption('reached');
  await screen.getByRole('button', { name: 'Trợ cấp 70–74 tuổi' }).click();
  await expect(screen).toContainText('Người thuộc hộ cận nghèo');
  await expect(screen).toContainText('Đủ 70 tuổi ngày 15/09/2026');
  expect(requests).toEqual(['age_70', 'age_75_social_assistance_legacy_missing_record', 'upcoming_75_all',
    'age_75_social_assistance_legacy_missing_record', 'social_assistance_70_poverty']);
});

test('school BHYT is confirmed for multiple selected persons with one period', async ({ page }) => {
  await openAuthenticatedApp(page, 'desktop');
  const rows = [101, 102].map(id => ({
    id, citizen_code: 'NK' + id, full_name: 'Học sinh ' + id, household_code: 'H09-001',
    date_of_birth: '2013-01-01', health_insurance_coverage_status: 'pending', health_insurance_school_profile: 1,
  }));
  const adult = { id: 103, full_name: 'Adult resident', household_code: 'H09-001', date_of_birth: '1990-01-01' };
  await page.route('**/api/persons?**', route => {
    const filters = new URL(route.request().url()).searchParams;
    const items = filters.get('healthInsuranceSchool') === '1' && filters.get('healthInsuranceCoverage') === 'pending'
      ? rows : [...rows, adult];
    return route.fulfill(payload({ items, total: items.length, page: 1, pageSize: 20 }));
  });
  let submitted;
  await page.route('**/api/persons/school-bhyt', route => {
    submitted = route.request().postDataJSON();
    return route.fulfill(payload({ updated: 2 }));
  });
  await page.evaluate(() => window.TenantAppPlatform.navigation.navigate('persons'));
  await expect(page.locator('#personsScreen')).toContainText('BHYT qua nhà trường – chờ đối soát');
  await expect(page.locator('#personRows')).toContainText('Adult resident');
  await page.locator('#personCoverageFilter').selectOption('pending');
  await page.locator('#personSchoolFilter').selectOption('1');
  await expect(page.locator('#personRows .person-check')).toHaveCount(2);
  await expect(page.locator('#personRows')).not.toContainText('Adult resident');
  await expect(page.locator('#personRows')).toContainText('101');
  await page.locator('#personCheckAll').check();
  await page.getByRole('button', { name: 'Xác nhận BHYT nhà trường' }).click();
  const dialog = page.locator('#personSchoolConfirmModal');
  await expect(dialog).toContainText('2 hồ sơ đã chọn');
  await dialog.locator('[name="start_date"]').fill('01/01/2026');
  await dialog.locator('[name="end_date"]').fill('31/12/2026');
  await dialog.getByRole('button', { name: 'Lưu xác nhận' }).click();
  await expect(dialog).toBeHidden();
  expect(submitted).toEqual({ ids: [101, 102], start_date: '2026-01-01', end_date: '2026-12-31' });
});

test('poverty period displays day first and sends ISO dates', async ({ page }) => {
  await openAuthenticatedApp(page, 'desktop');
  const period = { id: 7, name: 'Giai đoạn năm 2027', start_date: '2027-02-03', end_date: '2027-12-31', status: 'ACTIVE' };
  await page.route('**/api/poverty/catalogs', route => route.fulfill(payload({ period_statuses: [{ value: 'ACTIVE', label: 'Đang áp dụng' }] })));
  await page.route('**/api/poverty/periods?**', route => route.fulfill(payload({ items: [period], total: 1 })));
  let submitted;
  await page.route('**/api/poverty/periods/7', route => {
    if (route.request().method() === 'PUT') submitted = route.request().postDataJSON();
    return route.fulfill(payload(period));
  });
  await page.evaluate(() => window.TenantAppPlatform.navigation.navigate('povertyManagement'));
  await page.locator('[data-platform-action="poverty.periods"]').click();
  await page.locator('[data-platform-action="poverty.editPeriod"][data-id="7"]').click();
  const dialog = page.locator('#povertyPeriodModal');
  await expect(dialog.getByPlaceholder('dd/mm/yyyy').first()).toHaveValue('03/02/2027');
  await expect(dialog.locator('[name="end_date"]')).toHaveValue('31/12/2027');
  await dialog.locator('[name="start_date"]').fill('04/05/2027');
  await dialog.getByRole('button', { name: 'Lưu' }).click();
  await expect(dialog).toBeHidden();
  expect(submitted).toMatchObject({ start_date: '2027-05-04', end_date: '2027-12-31' });
});

test('adding a household to a preparing poverty period selects the preparing status', async ({ page }) => {
  await openAuthenticatedApp(page, 'desktop');
  await page.route('**/api/poverty/catalogs', route => route.fulfill(payload({
    periods: [
      { value: '6', label: 'Năm 2026', status: 'ACTIVE', start_date: '2026-01-01', end_date: '2026-12-31' },
      { value: '7', label: 'Năm 2027', status: 'PREPARING', start_date: '2027-01-01', end_date: '2027-12-31' },
      { value: '8', label: 'Năm 2028', status: 'PREPARING', start_date: '2028-01-01', end_date: '2028-12-31' },
    ],
    record_statuses: [{ value: 'ACTIVE', label: 'Hiệu lực' }, { value: 'PREPARING', label: 'Đang chuẩn bị' }],
  })));
  await page.evaluate(() => window.TenantAppPlatform.navigation.navigate('povertyManagement'));
  await page.locator('[data-platform-action="poverty.openRecord"]').click();
  const dialog = page.locator('#povertyRecordModal');
  await dialog.locator('[name="period_id"]').selectOption('6');
  await expect(dialog.locator('[name="effective_to"]')).toHaveValue('31/12/2026');
  await dialog.locator('[name="period_id"]').selectOption('7');
  await expect(dialog.locator('[name="status"]')).toHaveValue('PREPARING');
  await expect(dialog.locator('[name="effective_from"]')).toHaveValue('01/01/2027');
  await expect(dialog.locator('[name="effective_to"]')).toHaveValue('31/12/2027');
  await dialog.locator('[name="period_id"]').selectOption('8');
  await expect(dialog.locator('[name="effective_from"]')).toHaveValue('01/01/2028');
  await expect(dialog.locator('[name="effective_to"]')).toHaveValue('31/12/2028');
});
