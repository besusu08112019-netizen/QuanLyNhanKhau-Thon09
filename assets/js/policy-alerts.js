(function () {
  'use strict';

  const API = '/api/policy-alerts';
  const SUMMARY_CACHE_MS = 30000;
  const state = { type: 'age_70', page: 1, pageSize: 20, search: '', status: 'pending', summary: null, summaryLoadedAt: 0, summaryPromise: null, summaryTimer: null, rowsById: new Map() };
  const BHYT_TYPE = 'age_70';
  const BHYT_RECEIVING = 'RECEIVING_HEALTH_INSURANCE';
  const BHYT_NOT_RECEIVING = 'NOT_RECEIVING_HEALTH_INSURANCE';
  const BTXH_TYPE = 'age_75_social_assistance_legacy_missing_record';
  const BTXH_POVERTY_TYPE = 'social_assistance_70_poverty';
  const UPCOMING_BTXH_POVERTY_TYPE = 'upcoming_social_assistance_70_poverty';
  const seniorReview = { tab: 'bhyt', period: 'reached' };
  let listRequest = 0;
  const BTXH_RESULTS = [
    ['RECEIVING_SOCIAL_ASSISTANCE', '\u0110ang h\u01b0\u1edfng'],
    ['ELIGIBLE_NOT_RECEIVING', 'Ch\u01b0a h\u01b0\u1edfng'],
    ['NOT_ELIGIBLE', 'Kh\u00f4ng thu\u1ed9c di\u1ec7n'],
    ['UNVERIFIED', 'Ch\u01b0a x\u00e1c minh']
  ];
  const $ = (selector, root = document) => root.querySelector(selector);
  const $$ = (selector, root = document) => Array.from(root.querySelectorAll(selector));
  const safe = value => String(value ?? '').replace(/[&<>"']/g, char => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[char]));
  const number = value => new Intl.NumberFormat('vi-VN').format(Number(value || 0));
  let lastToast = { message: '', type: '', at: 0 };
  const markRequests = new Set();
  function toast(message, type = 'info') {
    const text = String(message || '');
    const now = Date.now();
    if (lastToast.message === text && lastToast.type === type && now - lastToast.at < 2500) return;
    lastToast = { message: text, type, at: now };
    if (typeof window.showToast === 'function') window.showToast(text, type);
    else console[type === 'danger' ? 'error' : 'log'](text);
  }
  const policyDefaults = window.AppSettings?.citizenPolicyDefaults || {};
  const BHYT_GROUPS = Array.isArray(policyDefaults.healthInsuranceGroups) ? policyDefaults.healthInsuranceGroups.filter(Boolean) : [];
  const SUMMARY_SCREENS = new Set(['dashboard', 'dashboardPopulation', 'persons', 'households']);
  const PERSON_FILTER_SCREENS = new Set(['persons']);

  document.readyState === 'loading' ? document.addEventListener('DOMContentLoaded', init) : init();
  document.addEventListener('tenant:screen-change', event => {
    const screen = normalizeScreen(event.detail?.screen);
    if (isSummaryScreen(screen)) queueSummaryRefresh(80);
    else removeDashboardCard();
    if (isPersonFilterScreen(screen)) setTimeout(installPersonFilters, 80);
  });
  document.addEventListener('tenant:auth-state', () => {
    if (isSummaryScreen(currentScreen())) queueSummaryRefresh(120);
  });

  function init() {
    registerActions();
    registerInlineValidation();
    installSeniorScreen();
    wrapDashboardLoader();
    if (isSummaryScreen(currentScreen())) queueSummaryRefresh(0);
    if (isPersonFilterScreen(currentScreen())) installPersonFilters();
  }

  function registerActions() {
    const actions = window.TenantAppPlatform?.actions;
    if (!actions || window.__TenantPolicyAlertActionsRegistered) return;
    window.__TenantPolicyAlertActionsRegistered = true;
    actions
      .register('policyAlerts.open', ({ dataset }) => openList(dataset.type || 'age_70', statusFromDataset(dataset || {})))
      .register('policyAlerts.seniorTab', ({ dataset }) => {
        seniorReview.tab = dataset.tab;
        return loadSeniorReview();
      })
      .register('policyAlerts.page', ({ dataset, target }) => !target.disabled && loadList(Number(dataset.page || 1)))
      .register('policyAlerts.search', () => { state.search = $('#policyAlertSearch')?.value.trim() || ''; loadList(1); })
      .register('policyAlerts.status', ({ target }) => { state.status = target.value || ''; loadList(1); })
      .register('policyAlerts.mark', ({ dataset, target }) => {
        const row = target?.closest?.('tr');
        const result = row?.querySelector?.('[data-policy-alert-bhyt-status]')?.value || row?.querySelector?.('[data-policy-alert-result]')?.value || dataset.resultStatus || '';
        const status = row?.querySelector?.('[data-policy-alert-status]')?.value || dataset.status || 'reviewed';
        const group = row?.querySelector?.('[data-policy-alert-bhyt-group]')?.value || dataset.healthInsuranceGroup || '';
        const note = row?.querySelector?.('[data-policy-alert-note]')?.value || '';
        return mark(Number(dataset.id || 0), status, result, target, { health_insurance_group: group }, note);
      })
      .register('policyAlerts.openBhytReview', ({ dataset }) => openBhytReview(Number(dataset.id || 0)))
      .register('policyAlerts.submitBhytReview', ({ target }) => submitBhytReview(target))
      .register('policyAlerts.openCitizen', ({ dataset }) => openCitizen(dataset.code || '', Number(dataset.id || 0)))
      .register('policyAlerts.export', ({ dataset }) => exportReport(dataset.format || 'excel'))
      .register('policyAlerts.print', () => printReport());
    const previousPersonReset = actions.get?.('personFilters.reset')?.handler;
    if (previousPersonReset && !window.__TenantPolicyAlertPersonResetWrapped) {
      window.__TenantPolicyAlertPersonResetWrapped = true;
      actions.register('personFilters.reset', context => {
        clearPersonPolicyChecks();
        return previousPersonReset(context);
      });
    }
    actions.bind?.(document);
  }

  function registerInlineValidation() {
    if (window.__TenantPolicyAlertInlineValidationRegistered) return;
    window.__TenantPolicyAlertInlineValidationRegistered = true;
    document.addEventListener('change', event => {
      const target = event.target;
      if (target?.matches?.('#policyAlertReviewStatus,#policyAlertReviewGroup')) {
        updateBhytReviewModalControls();
        return;
      }
      if (!target?.matches?.('[data-policy-alert-bhyt-status],[data-policy-alert-bhyt-group]')) return;
      const row = target.closest('tr');
      if (row) updateBhytReviewControls(row);
    });
  }

  function wrapDashboardLoader() {
    if (window.__TenantPolicyAlertDashboardWrapped || typeof window.loadDashboard !== 'function') return;
    const previousLoadDashboard = window.loadDashboard;
    window.__TenantPolicyAlertDashboardWrapped = true;
    window.loadDashboard = async function policyAlertDashboardLoader(...args) {
      const result = await previousLoadDashboard.apply(this, args);
      if (isSummaryScreen(currentScreen())) queueSummaryRefresh(0);
      return result;
    };
  }

  async function request(url, options = {}) {
    if (typeof window.api === 'function') return window.api(url, options);
    const token = window.App?.token || localStorage.getItem(tenantStorageKey('token')) || '';
    const headers = { Accept: 'application/json' };
    if (token) headers.Authorization = 'Bearer ' + token;
    if (window.App?.csrfToken) headers['X-CSRF-Token'] = window.App.csrfToken;
    const initOptions = { method: options.method || 'GET', headers };
    if (options.body) { headers['Content-Type'] = 'application/json'; initOptions.body = JSON.stringify(options.body); }
    const response = await fetch(url, initOptions);
    const payload = await response.json().catch(() => null);
    if (!response.ok || payload?.ok === false || payload?.success === false) throw new Error(payload?.error?.message || payload?.message || 'Không tải được dữ liệu');
    return payload?.data ?? payload;
  }

  function queueSummaryRefresh(delay = 0, options = {}) {
    if (state.summaryTimer) clearTimeout(state.summaryTimer);
    state.summaryTimer = setTimeout(() => {
      state.summaryTimer = null;
      loadSummary(options).catch(() => {});
    }, delay);
  }

  async function loadSummary(options = {}) {
    if (!isSummaryScreen(currentScreen())) {
      removeDashboardCard();
      return null;
    }
    const now = Date.now();
    if (!options.force && state.summary && now - state.summaryLoadedAt < SUMMARY_CACHE_MS) {
      renderDashboardCard(state.summary);
      return state.summary;
    }
    if (state.summaryPromise) return state.summaryPromise;
    state.summaryPromise = (async () => {
      try {
        state.summary = await request(API + '/summary', { cacheTtl: SUMMARY_CACHE_MS });
        state.summaryLoadedAt = Date.now();
        renderDashboardCard(state.summary);
        return state.summary;
      } catch (error) {
        state.summaryLoadedAt = 0;
        renderDashboardCard({ items: [], total: 0 });
        throw error;
      } finally {
        state.summaryPromise = null;
      }
    })();
    return state.summaryPromise;
  }

  function renderDashboardCard(summary) {
    if (!isSummaryScreen(currentScreen())) {
      removeDashboardCard();
      return;
    }
    const screen = policyScreen();
    if (!screen) return;
    let card = $('#policyAlertDashboardCard');
    if (!card || !screen.contains(card)) {
      removeDashboardCard();
      const anchor = policyAnchor(screen);
      anchor.insertAdjacentHTML(policyInsertPosition(anchor), '<section id="policyAlertDashboardCard" class="policy-alert-card"></section>');
      card = $('#policyAlertDashboardCard');
    }
    const items = summary?.items || [];
    card.innerHTML = '<div class="policy-alert-head"><div><h3><i class="fa-solid fa-triangle-exclamation"></i> Cảnh báo chính sách</h3><span>Tự động tính theo ngày sinh, chỉ hiển thị nhân khẩu đang cư trú và còn sống.</span></div><button class="btn btn-warning btn-sm" type="button" data-platform-action="policyAlerts.open" data-type="age_70">Xem chi tiết</button></div>'
      + '<div class="policy-alert-grid">'
      + items.map(item => '<button type="button" class="policy-alert-tile" data-platform-action="policyAlerts.open" data-type="' + safe(item.key) + '" data-status="pending"><span>' + safe(item.label) + '</span><strong>' + number(item.count) + '</strong><small>' + safe(item.purpose || item.message || '') + '</small></button>').join('')
      + '</div>';
  }

  function removeDashboardCard() {
    $('#policyAlertDashboardCard')?.remove();
  }

  function policyScreen() {
    return $('#' + currentScreen() + 'Screen');
  }

  function policyAnchor(screen) {
    if (!screen) return document.body;
    if (screen.id === 'dashboardScreen') return $('#dashboardKpis') || $('.dashboard-status-row', screen) || screen;
    return $('.content-card', screen) || screen;
  }

  function policyInsertPosition(anchor) {
    return anchor?.classList?.contains('screen') ? 'afterbegin' : 'beforebegin';
  }

  function installModal() {
    if ($('#policyAlertModal')) return;
    document.body.insertAdjacentHTML('beforeend',
      '<div class="modal fade" id="policyAlertModal" tabindex="-1"><div class="modal-dialog modal-xl modal-dialog-scrollable"><div class="modal-content">'
      + '<div class="modal-header"><div><h5 id="policyAlertTitle" class="modal-title">C\u1ea3nh b\u00e1o ch\u00ednh s\u00e1ch</h5><small id="policyAlertSubtitle" class="text-muted"></small></div><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>'
      + '<div class="modal-body"><div class="policy-alert-toolbar"><div class="module-search-input-wrap"><i class="fa-solid fa-magnifying-glass"></i><input id="policyAlertSearch" class="form-control" placeholder="T\u00ecm h\u1ecd t\u00ean, CCCD, m\u00e3 nh\u00e2n kh\u1ea9u, m\u00e3 h\u1ed9..."></div><select id="policyAlertStatus" class="form-select"><option value="pending">Ch\u01b0a x\u1eed l\u00fd</option><option value="reviewed">\u0110\u00e3 r\u00e0 so\u00e1t</option><option value="processed">\u0110\u00e3 x\u1eed l\u00fd</option><option value="">T\u1ea5t c\u1ea3</option></select><button class="btn btn-outline-success" type="button" data-platform-action="policyAlerts.export" data-format="excel"><i class="fa-solid fa-file-excel"></i> Excel</button><button class="btn btn-outline-danger" type="button" data-platform-action="policyAlerts.export" data-format="pdf"><i class="fa-solid fa-file-pdf"></i> PDF</button><button class="btn btn-outline-secondary" type="button" data-platform-action="policyAlerts.print"><i class="fa-solid fa-print"></i> In</button></div><div class="table-responsive policy-alert-table-wrap"><table class="table module-table policy-alert-table align-middle mb-0"><thead id="policyAlertHead"></thead><tbody id="policyAlertRows"></tbody></table></div><div id="policyAlertPager" class="pager module-pager"></div></div>'
      + '<div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">\u0110\u00f3ng</button></div></div></div></div>');
    $('#policyAlertSearch')?.addEventListener('input', debounce(() => window.TenantAppPlatform?.actions?.dispatch('policyAlerts.search'), 300));
    $('#policyAlertModal .modal-body').id = 'policyAlertListBody';
    $('#policyAlertStatus')?.addEventListener('change', event => window.TenantAppPlatform?.actions?.dispatch('policyAlerts.status', { target: event.target }));
    window.TenantAppPlatform?.modals?.registerBootstrap?.('policyAlertModal', '#policyAlertModal');
  }

  function installSeniorScreen() {
    if ($('#seniorReviewScreen')) return;
    const main = $('#mainContent') || $('.main-area');
    if (!main) return;
    main.insertAdjacentHTML('beforeend', '<section class="screen" id="seniorReviewScreen">'
      + '<div class="content-card"><h3>Rà soát người cao tuổi</h3>'
      + '<div class="nav nav-tabs flex-wrap mb-3" aria-label="Nhóm rà soát">'
      + '<button type="button" class="nav-link" data-platform-action="policyAlerts.seniorTab" data-tab="bhyt">BHYT từ 70 tuổi</button>'
      + '<button type="button" class="nav-link" data-platform-action="policyAlerts.seniorTab" data-tab="btxh">BTXH từ 75 tuổi</button>'
      + '<button type="button" class="nav-link" data-platform-action="policyAlerts.seniorTab" data-tab="btxhPoverty">Trợ cấp 70–74 tuổi</button></div>'
      + '<label class="form-label" for="seniorReviewPeriod">Mốc tuổi</label><select id="seniorReviewPeriod" class="form-select w-auto mw-100 mb-2">'
      + '<option value="reached">Đã đủ tuổi</option><option value="upcoming">Sắp đủ tuổi trong 90 ngày</option></select>'
      + '<p id="seniorReviewSubtitle" class="text-muted small mb-2"></p><div id="seniorReviewList"></div></div></section>');
    $('#seniorReviewPeriod').addEventListener('change', event => {
      seniorReview.period = event.target.value;
      void loadSeniorReview();
    });
  }

  async function loadSeniorReview() {
    installSeniorScreen();
    installModal();
    const list = $('#policyAlertListBody');
    $('#seniorReviewList').append(list);
    list.classList.remove('modal-body');
    $$('#seniorReviewScreen [data-tab]').forEach(button => {
      const active = button.dataset.tab === seniorReview.tab;
      button.classList.toggle('active', active);
      button.setAttribute('aria-pressed', String(active));
    });
    const upcoming = seniorReview.period === 'upcoming';
    const bhyt = seniorReview.tab === 'bhyt';
    const poverty = seniorReview.tab === 'btxhPoverty';
    const type = bhyt ? (upcoming ? 'upcoming_70' : BHYT_TYPE)
      : poverty ? (upcoming ? UPCOMING_BTXH_POVERTY_TYPE : BTXH_POVERTY_TYPE)
      : (upcoming ? 'upcoming_75_all' : BTXH_TYPE);
    $('#seniorReviewPeriod').value = seniorReview.period;
    $('#seniorReviewSubtitle').textContent = '';
    resetList(type, upcoming ? '' : 'pending');
    $('#policyAlertStatus').classList.toggle('d-none', upcoming);
    try {
      await loadList(1);
    } catch (error) {
      $('#policyAlertRows').innerHTML = '<tr><td colspan="9" class="text-center text-danger py-4">Không tải được danh sách.</td></tr>';
      toast(error.message, 'danger');
    }
  }
  window.loadSeniorReview = loadSeniorReview;

  function statusFromDataset(dataset) {
    return Object.prototype.hasOwnProperty.call(dataset, 'status') ? dataset.status : 'pending';
  }

  async function openList(type, status = 'pending') {
    if (!isSummaryScreen(currentScreen())) return;
    installModal();
    const list = $('#policyAlertListBody');
    const modal = $('#policyAlertModal');
    if (!modal.contains(list)) {
      $('.modal-footer', modal).before(list);
      list.classList.add('modal-body');
    }
    resetList(type, status);
    $('#policyAlertStatus').classList.remove('d-none');
    window.TenantAppPlatform?.modals?.open?.('policyAlertModal') || window.bootstrap?.Modal?.getOrCreateInstance?.(modal)?.show();
    await loadList(1);
  }

  function resetList(type, status) {
    state.type = type;
    state.page = 1;
    state.search = '';
    state.status = status;
    if ($('#policyAlertSearch')) $('#policyAlertSearch').value = '';
    renderStatusOptions(type);
    if ($('#policyAlertStatus')) $('#policyAlertStatus').value = status;
    $('#policyAlertRows').innerHTML = '<tr><td colspan="9" class="text-center py-4">Đang tải…</td></tr>';
    $('#policyAlertPager').textContent = '';
  }

  async function loadList(page = state.page) {
    const requestId = ++listRequest;
    state.page = page;
    const params = new URLSearchParams({ type: state.type, page: state.page, pageSize: state.pageSize, status: state.status, search: state.search });
    const data = await request(API + '?' + params.toString(), { cacheTtl: 5000 }).catch(error => {
      if (requestId === listRequest) throw error;
      return null;
    });
    if (requestId !== listRequest) return;
    const current = (data.summary?.items || state.summary?.items || []).find(item => item.key === state.type) || {};
    $('#policyAlertTitle').textContent = current.label || 'C\u1ea3nh b\u00e1o ch\u00ednh s\u00e1ch';
    $('#policyAlertSubtitle').textContent = current.message || '';
    if ($('#seniorReviewList')?.contains($('#policyAlertListBody'))) {
      const guidance = seniorReview.tab === 'btxhPoverty'
        ? ' · Hộ nghèo, cận nghèo đang áp dụng. Đối chiếu lương hưu, trợ cấp BHXH hằng tháng và hồ sơ đề nghị.'
        : '';
      $('#seniorReviewSubtitle').textContent = number(data.total || 0) + ' hồ sơ' + guidance;
    }
    renderTableHead();
    renderRows(data.items || []);
    renderPager(data);
  }

  function renderTableHead() {
    const head = $('#policyAlertHead');
    if (!head) return;
    const policy = policyColumnLabel();
    head.innerHTML = '<tr><th>Nh\u00e2n kh\u1ea9u</th><th>CCCD</th><th>Ng\u00e0y sinh / Tu\u1ed5i</th><th>H\u1ed9</th><th>Khu v\u1ef1c</th><th>C\u01b0 tr\u00fa</th><th>' + safe(policy) + '</th><th>R\u00e0 so\u00e1t</th><th class="text-end">Thao t\u00e1c</th></tr>';
  }

  function renderRows(rows) {
    const tbody = $('#policyAlertRows');
    if (!tbody) return;
    state.rowsById = new Map(rows.map(row => [Number(row.id), row]));
    if (!rows.length) {
      tbody.innerHTML = '<tr><td colspan="9" class="text-center text-muted py-4">Kh\u00f4ng c\u00f3 d\u1eef li\u1ec7u ph\u00f9 h\u1ee3p.</td></tr>';
      return;
    }
    const policyLabel = policyColumnLabel();
    tbody.innerHTML = rows.map(row => '<tr>'
      + '<td data-label="Nh\u00e2n kh\u1ea9u">' + personCell(row) + '</td>'
      + '<td data-label="CCCD" class="policy-alert-identity">' + identityCell(row) + '</td>'
      + '<td data-label="Ng\u00e0y sinh / Tu\u1ed5i">' + dateAgeCell(row) + '</td>'
      + '<td data-label="H\u1ed9">' + householdCell(row) + '</td>'
      + '<td data-label="Khu v\u1ef1c">' + areaCell(row) + '</td>'
      + '<td data-label="C\u01b0 tr\u00fa"><div class="policy-alert-badge-row">' + residencyBadge(row) + presenceBadge(row) + '</div></td>'
      + '<td data-label="' + safe(policyLabel) + '">' + policyCell(row) + '</td>'
      + '<td data-label="R\u00e0 so\u00e1t">' + reviewCell(row) + '</td>'
      + '<td data-label="Thao t\u00e1c" class="text-end"><div class="policy-alert-actions">' + actionButtons(row) + '</div></td>'
      + '</tr>').join('');
  }

  function personCell(row) {
    const meta = [row.citizen_code, genderLabel(row.gender)].filter(Boolean).map(safe).join(' · ');
    return '<strong class="policy-alert-person-name">' + safe(row.full_name) + '</strong>' + (meta ? '<small class="policy-alert-secondary">' + meta + '</small>' : '');
  }

  function identityCell(row) {
    const value = String(row.identity_number || row.cccd || row.personal_id || '').trim();
    return value ? '<span title="' + safe(value) + '">' + safe(value) + '</span>' : '<span class="policy-alert-muted" title="Ch\u01b0a ghi nh\u1eadn CCCD/M\u00e3 \u0111\u1ecbnh danh">Tr\u1ed1ng</span>';
  }

  function dateAgeCell(row) {
    const date = formatDate(row.date_of_birth || '');
    const age = row.age !== undefined && row.age !== null && row.age !== '' ? number(row.age) + ' tu\u1ed5i' : '';
    let milestone = '';
    if ($('#seniorReviewList')?.contains($('#policyAlertListBody'))) {
      const targetsAge70 = seniorReview.tab !== 'btxh';
      const targetDate = targetsAge70 ? row.age_70_date : row.age_75_date;
      if (targetDate) milestone = '<small class="policy-alert-secondary">Đủ ' + (targetsAge70 ? 70 : 75)
        + ' tuổi ngày ' + safe(formatDate(targetDate)) + '</small>';
    }
    return '<div class="policy-alert-date-age"><span class="policy-alert-date">' + safe(date) + '</span>' + (age ? '<small class="policy-alert-age policy-alert-secondary">' + safe(age) + '</small>' : '') + milestone + '</div>';
  }

  function formatDate(value) {
    const text = String(value || '').trim();
    const match = /^(\d{4})-(\d{2})-(\d{2})/.exec(text);
    return match ? match[3] + '/' + match[2] + '/' + match[1] : text;
  }

  function householdCell(row) {
    const code = row.household_code || '';
    const head = row.head_citizen_name || '';
    return '<strong class="policy-alert-household-code">' + safe(code || head || '') + '</strong>' + (code && head ? '<small class="policy-alert-secondary" title="' + safe(head) + '">' + safe(head) + '</small>' : '');
  }

  function areaCell(row) {
    const area = row.area_code || '';
    const address = shortAreaAddress(row.address || '');
    return '<strong>' + safe(area || address || '') + '</strong>' + (area && address ? '<small class="policy-alert-secondary" title="' + safe(row.address || '') + '">' + safe(address) + '</small>' : '');
  }

  function shortAreaAddress(value) {
    return String(value || '')
      .split(',')
      .map(part => part.trim())
      .filter(Boolean)
      .filter(part => !/^th[oô]n\s*\d+/i.test(part) && !/^x[aã]\s+/i.test(part))
      .slice(0, 1)
      .join('');
  }

  function policyColumnLabel() {
    return isBtxhPolicy() ? 'BTXH' : 'BHYT';
  }

  function policyCell(row) {
    return isBtxhPolicy() ? socialAssistanceBadges(row) : healthInsuranceBadge(row);
  }

  function reviewCell(row) {
    const note = row.review_note ? '<small class="policy-alert-secondary" title="' + safe(row.review_note) + '">' + safe(row.review_note) + '</small>' : '';
    return '<div class="policy-alert-review">' + statusBadge(row) + note + '</div>';
  }

  function genderLabel(value) {
    const gender = String(value || '').toUpperCase();
    if (gender === 'MALE' || value === 'Nam') return 'Nam';
    if (gender === 'FEMALE' || value === 'N\u1eef') return 'N\u1eef';
    return value ? String(value) : 'Kh\u00e1c/Ch\u01b0a x\u00e1c \u0111\u1ecbnh';
  }

  function residencyBadge(row) {
    const value = String(row.residency_status || '').toUpperCase();
    const label = value === 'TEMPORARY' ? 'T\u1ea1m tr\u00fa' : (value === 'TRANSFERRED_OUT' ? '\u0110\u00e3 chuy\u1ec3n \u0111i' : 'Th\u01b0\u1eddng tr\u00fa');
    return '<span class="badge bg-light text-dark border">' + safe(label) + '</span>';
  }

  function presenceBadge(row) {
    const value = String(row.presence_status || '').toUpperCase();
    if (value === 'AWAY') return '<span class="badge bg-warning text-dark">T\u1ea1m v\u1eafng</span>';
    return '<span class="badge bg-success">\u0110ang c\u01b0 tr\u00fa</span>';
  }

  function healthInsuranceBadge(row) {
    const expiry = row.health_insurance_end_date
      ? '<small class="policy-alert-secondary">Hạn thẻ ' + safe(formatDate(row.health_insurance_end_date)) + '</small>'
      : (row.has_health_insurance ? '<small class="policy-alert-secondary">' + safe(row.health_insurance_expiry_label || '') + '</small>' : '');
    if (row.has_health_insurance && row.health_insurance_expiry_status === 'EXPIRED') {
      const group = row.health_insurance_group ? '<small class="policy-alert-secondary">' + safe(row.health_insurance_group) + '</small>' : '';
      return '<div class="policy-alert-badge-row"><span class="badge bg-warning text-dark">BHYT đã hết hạn</span>' + group + expiry + '</div>';
    }
    if (isBhytType()) {
      if (row.review_result_status === BHYT_RECEIVING) {
        const group = row.health_insurance_review_group || '';
        return '<div class="policy-alert-badge-row"><span class="badge bg-success">\u0110ang h\u01b0\u1edfng BHYT</span>' + (group ? '<small class="policy-alert-secondary">' + safe(group) + '</small>' : '') + expiry + '</div>';
      }
      if (row.review_result_status === BHYT_NOT_RECEIVING) {
        return '<span class="badge bg-warning text-dark">Ch\u01b0a h\u01b0\u1edfng BHYT</span>';
      }
      if (row.reviewed_at || row.processed_at) {
        return '<span class="badge bg-light text-dark border" title="Legacy review ch\u01b0a c\u00f3 k\u1ebft qu\u1ea3 BHYT c\u00f3 c\u1ea5u tr\u00fac">Ch\u01b0a c\u00f3 k\u1ebft qu\u1ea3 BHYT</span>' + expiry;
      }
    }
    if (row.has_health_insurance) {
      const group = row.health_insurance_group ? '<small class="policy-alert-secondary">' + safe(row.health_insurance_group) + '</small>' : '';
      return '<div class="policy-alert-badge-row"><span class="badge bg-success">Có BHYT</span>' + group + expiry + '</div>';
    }
    return '<span class="badge bg-warning text-dark" title="Ch\u01b0a ghi nh\u1eadn d\u1eef li\u1ec7u BHYT hi\u1ec7n h\u00e0nh">Ch\u01b0a c\u00f3 BHYT</span>';
  }

  function socialAssistanceBadges(row) {
    const legacy = row.legacy_social_assistance || row.social_assistance;
    const parts = [legacy ? '<span class="badge bg-info text-dark" title="C\u00f3 d\u1eef li\u1ec7u BTXH c\u0169">C\u00f3 BTXH c\u0169</span>' : '<span class="badge bg-light text-dark border" title="Ch\u01b0a ghi nh\u1eadn d\u1eef li\u1ec7u BTXH c\u0169">Ch\u01b0a c\u00f3</span>'];
    if (row.has_social_assistance_record) parts.push('<span class="badge bg-success" title="B\u1ea3n ghi BTXH hi\u1ec7n h\u00e0nh">C\u00f3 BTXH</span>');
    else if (row.has_any_social_assistance_record) parts.push('<span class="badge bg-warning text-dark" title="B\u1ea3n ghi BTXH kh\u00f4ng hi\u1ec7n h\u00e0nh: ' + safe(row.social_assistance_record_status || '') + '">BTXH kh\u00f4ng hi\u1ec7n h\u00e0nh</span>');
    return '<div class="policy-alert-badge-row">' + parts.join('') + '</div>';
  }

  function statusBadge(row) {
    if (isBhytType()) {
      if (row.processed_at) return '<span class="badge bg-success">\u0110\u00e3 x\u1eed l\u00fd</span>';
      if (row.reviewed_at) return '<span class="badge bg-info text-dark">\u0110\u00e3 r\u00e0 so\u00e1t</span>' + (!row.review_has_structured_result ? '<small class="policy-alert-secondary">Ch\u01b0a c\u00f3 k\u1ebft qu\u1ea3 BHYT</small>' : '');
      return '<span class="badge bg-warning text-dark">Ch\u01b0a r\u00e0 so\u00e1t</span>';
    }
    const result = row.review_result_status || '';
    if (result) {
      const done = row.review_completed ? '\u0110\u00e3 r\u00e0 so\u00e1t' : 'Ch\u01b0a x\u00e1c minh xong';
      return '<span class="badge ' + (row.review_completed ? 'bg-success' : 'bg-warning text-dark') + '" title="' + safe(btxhResultLabel(result)) + '">' + done + '</span><small class="policy-alert-secondary">' + safe(btxhResultLabel(result)) + '</small>';
    }
    if (row.processed_at && !isBtxhType()) return '<span class="badge bg-success">\u0110\u00e3 x\u1eed l\u00fd</span>';
    if (row.reviewed_at && !isBtxhType()) return '<span class="badge bg-info text-dark">\u0110\u00e3 r\u00e0 so\u00e1t</span>';
    return '<span class="badge bg-warning text-dark">Ch\u01b0a r\u00e0 so\u00e1t</span>';
  }

  function isBtxhType(type = state.type) {
    return type === BTXH_TYPE || type === BTXH_POVERTY_TYPE;
  }

  function isBhytType(type = state.type) {
    return type === BHYT_TYPE;
  }

  function isBtxhPolicy(type = state.type) {
    return isBtxhType(type) || String(type || '').includes('age_75') || String(type || '').includes('upcoming_75') || String(type || '').includes('social_assistance');
  }

  function renderStatusOptions(type = state.type) {
    const select = $('#policyAlertStatus');
    if (!select) return;
    if (isBtxhType(type)) {
      select.innerHTML = '<option value="pending">C\u1ea7n r\u00e0 so\u00e1t</option><option value="unreviewed">Ch\u01b0a r\u00e0 so\u00e1t</option><option value="reviewed">\u0110\u00e3 r\u00e0 so\u00e1t</option><option value="receiving">\u0110ang h\u01b0\u1edfng</option><option value="not_receiving">Kh\u00f4ng h\u01b0\u1edfng</option><option value="unverified">Ch\u01b0a x\u00e1c minh</option><option value="all">T\u1ea5t c\u1ea3</option>';
    } else if (isBhytType(type)) {
      select.innerHTML = '<option value="pending">C\u1ea7n r\u00e0 so\u00e1t</option><option value="unreviewed">Ch\u01b0a r\u00e0 so\u00e1t</option><option value="reviewed_receiving">\u0110\u00e3 r\u00e0 so\u00e1t - \u0110ang h\u01b0\u1edfng BHYT</option><option value="reviewed_missing">\u0110\u00e3 r\u00e0 so\u00e1t - Ch\u01b0a h\u01b0\u1edfng BHYT</option><option value="legacy">\u0110\u00e3 r\u00e0 so\u00e1t tr\u01b0\u1edbc \u0111\u00e2y / Ch\u01b0a c\u00f3 k\u1ebft qu\u1ea3 BHYT</option><option value="processed">\u0110\u00e3 x\u1eed l\u00fd</option><option value="all">T\u1ea5t c\u1ea3</option>';
    } else {
      select.innerHTML = '<option value="pending">Ch\u01b0a x\u1eed l\u00fd</option><option value="reviewed">\u0110\u00e3 r\u00e0 so\u00e1t</option><option value="processed">\u0110\u00e3 x\u1eed l\u00fd</option><option value="">T\u1ea5t c\u1ea3</option>';
    }
  }

  function btxhResultLabel(value) {
    const found = BTXH_RESULTS.find(item => item[0] === value);
    return found ? found[1] : '';
  }

  function actionButtons(row) {
    const profileButton = '<button class="btn btn-sm btn-outline-secondary" type="button" data-platform-action="policyAlerts.openCitizen" data-id="' + row.id + '" data-code="' + safe(row.citizen_code) + '">M\u1edf h\u1ed3 s\u01a1</button>';
    if ($('#seniorReviewList')?.contains($('#policyAlertListBody'))
      && (seniorReview.period === 'upcoming' || window.TenantAppCanAccess?.('citizen', 'update') === false)) return profileButton;
    if (isBhytType()) return bhytReviewActions(row, profileButton);
    if (!isBtxhType()) {
      const processed = row.processed_at ? 'processed' : (row.reviewed_at ? 'reviewed' : 'reviewed');
      const options = '<option value="reviewed" ' + (processed === 'reviewed' ? 'selected' : '') + '>\u0110\u00e3 r\u00e0 so\u00e1t</option><option value="processed" ' + (processed === 'processed' ? 'selected' : '') + '>\u0110\u00e3 x\u1eed l\u00fd</option>';
      return profileButton + '<select class="form-select form-select-sm" data-policy-alert-status aria-label="Tr\u1ea1ng th\u00e1i r\u00e0 so\u00e1t">' + options + '</select><button class="btn btn-sm btn-primary" type="button" data-platform-action="policyAlerts.mark" data-id="' + row.id + '">L\u01b0u</button>';
    }
    const current = row.review_result_status || '';
    const options = '<option value="">Ch\u1ecdn k\u1ebft qu\u1ea3</option>' + BTXH_RESULTS.map(item => '<option value="' + safe(item[0]) + '" ' + (current === item[0] ? 'selected' : '') + '>' + safe(item[1]) + '</option>').join('');
    return profileButton + '<select class="form-select form-select-sm" data-policy-alert-result>' + options + '</select><button class="btn btn-sm btn-success" type="button" data-platform-action="policyAlerts.mark" data-id="' + row.id + '" data-status="processed">L\u01b0u</button>';
  }

  function bhytReviewActions(row, profileButton) {
    const review = '<button class="btn btn-sm btn-primary" type="button" data-platform-action="policyAlerts.openBhytReview" data-id="' + row.id + '">R\u00e0 so\u00e1t</button>';
    const process = row.review_has_structured_result && !row.processed_at
      ? '<button class="btn btn-sm btn-outline-success" type="button" data-platform-action="policyAlerts.mark" data-id="' + row.id + '" data-status="processed" data-result-status="' + safe(row.review_result_status || '') + '" data-health-insurance-group="' + safe(row.health_insurance_review_group || '') + '">\u0110\u00e3 x\u1eed l\u00fd</button>'
      : '';
    return profileButton + review + process;
  }

  function bhytReviewControls(row) {
    const result = row.review_result_status || '';
    const group = row.health_insurance_review_group || '';
    const resultOptions = '<option value="">Ch\u1ecdn t\u00ecnh tr\u1ea1ng</option>'
      + '<option value="' + BHYT_RECEIVING + '" ' + (result === BHYT_RECEIVING ? 'selected' : '') + '>\u0110ang h\u01b0\u1edfng BHYT</option>'
      + '<option value="' + BHYT_NOT_RECEIVING + '" ' + (result === BHYT_NOT_RECEIVING ? 'selected' : '') + '>Ch\u01b0a h\u01b0\u1edfng BHYT</option>';
    const groupOptions = '<option value="">Ch\u1ecdn di\u1ec7n BHYT</option>' + BHYT_GROUPS.map(item => '<option value="' + safe(item) + '" ' + (group === item ? 'selected' : '') + '>' + safe(item) + '</option>').join('');
    const needsGroup = result === BHYT_RECEIVING;
    const canConfirm = result === BHYT_NOT_RECEIVING || (result === BHYT_RECEIVING && group);
    const processButton = row.review_has_structured_result && !row.processed_at ? '<button class="btn btn-sm btn-outline-success" type="button" data-platform-action="policyAlerts.mark" data-id="' + row.id + '" data-status="processed">\u0110\u00e3 x\u1eed l\u00fd</button>' : '';
    return '<select class="form-select form-select-sm" data-policy-alert-bhyt-status aria-label="T\u00ecnh tr\u1ea1ng BHYT">' + resultOptions + '</select>'
      + '<select class="form-select form-select-sm ' + (needsGroup ? '' : 'd-none') + '" data-policy-alert-bhyt-group aria-label="Di\u1ec7n BHYT" ' + (needsGroup ? '' : 'disabled') + '>' + groupOptions + '</select>'
      + '<button class="btn btn-sm btn-primary" type="button" data-platform-action="policyAlerts.mark" data-id="' + row.id + '" data-status="reviewed" ' + (canConfirm ? '' : 'disabled') + '>X\u00e1c nh\u1eadn r\u00e0 so\u00e1t</button>'
      + processButton;
  }

  function updateBhytReviewControls(row) {
    const result = row.querySelector('[data-policy-alert-bhyt-status]')?.value || '';
    const group = row.querySelector('[data-policy-alert-bhyt-group]');
    const confirm = row.querySelector('[data-platform-action="policyAlerts.mark"][data-status="reviewed"]');
    if (group) {
      const needsGroup = result === BHYT_RECEIVING;
      group.disabled = !needsGroup;
      group.classList.toggle('d-none', !needsGroup);
      if (!needsGroup) group.value = '';
    }
    if (confirm) confirm.disabled = !(result === BHYT_NOT_RECEIVING || (result === BHYT_RECEIVING && group?.value));
  }

  function normalizeBhytGroupOption(value) {
    const text = String(value || '').trim();
    if (!text) return '';
    if (BHYT_GROUPS.includes(text)) return text;
    const groupKey = (item) => String(item || '')
      .normalize('NFD')
      .replace(/[\u0300-\u036f]/g, '')
      .replace(/\u0111/g, 'd')
      .replace(/\u0110/g, 'D')
      .toLowerCase()
      .replace(/[^a-z0-9+]+/g, ' ')
      .trim();
    const aliases = new Map([
      ['nguoi cao tuoi 70+', 'nguoi cao tuoi'],
      ['doi tuong khac', 'khac'],
      ['chinh sach', 'nguoi cao tuoi'],
      ['hoc sinh', 'hoc sinh sinh vien']
    ]);
    const wanted = aliases.get(groupKey(text)) || groupKey(text);
    return BHYT_GROUPS.find(item => groupKey(item) === wanted) || '';
  }

  function currentBhytSuggestion(row) {
    if (!row || !row.has_health_insurance) return '';
    return normalizeBhytGroupOption(row.health_insurance_group);
  }

  function currentBhytStatusText(row) {
    return row?.has_health_insurance ? 'C\u00f3 BHYT' : 'Ch\u01b0a ghi nh\u1eadn BHYT';
  }

  function currentBhytGroupText(row) {
    return currentBhytSuggestion(row) || 'Ch\u01b0a x\u00e1c \u0111\u1ecbnh';
  }

  function installBhytReviewModal() {
    if ($('#policyAlertReviewModal')) return;
    document.body.insertAdjacentHTML('beforeend',
      '<div class="modal fade" id="policyAlertReviewModal" tabindex="-1"><div class="modal-dialog"><div class="modal-content">'
      + '<div class="modal-header"><div><h5 class="modal-title">R\u00e0 so\u00e1t BHYT</h5><small id="policyAlertReviewPerson" class="text-muted"></small></div><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>'
      + '<div class="modal-body"><input type="hidden" id="policyAlertReviewCitizenId"><div class="policy-alert-review-current mb-3" id="policyAlertReviewCurrentInfo"><div class="fw-semibold mb-2">Th\u00f4ng tin h\u1ec7 th\u1ed1ng hi\u1ec7n ghi nh\u1eadn</div><div class="small"><span class="text-muted">T\u00ecnh tr\u1ea1ng:</span> <span id="policyAlertReviewCurrentStatus"></span></div><div class="small"><span class="text-muted">Di\u1ec7n hi\u1ec7n t\u1ea1i:</span> <span id="policyAlertReviewCurrentGroup"></span></div></div>'
      + '<div class="border-top pt-3"><div class="fw-semibold mb-2">K\u1ebft qu\u1ea3 r\u00e0 so\u00e1t</div><div class="mb-3"><label class="form-label" for="policyAlertReviewStatus">T\u00ecnh tr\u1ea1ng BHYT</label><select id="policyAlertReviewStatus" class="form-select"><option value="">Ch\u1ecdn t\u00ecnh tr\u1ea1ng</option><option value="' + BHYT_RECEIVING + '">\u0110ang h\u01b0\u1edfng BHYT</option><option value="' + BHYT_NOT_RECEIVING + '">Ch\u01b0a h\u01b0\u1edfng BHYT</option></select></div>'
      + '<div class="mb-3 d-none" id="policyAlertReviewGroupWrap"><label class="form-label" for="policyAlertReviewGroup">Di\u1ec7n BHYT \u0111ang h\u01b0\u1edfng <span aria-hidden="true">*</span></label><select id="policyAlertReviewGroup" class="form-select"><option value="">Ch\u1ecdn di\u1ec7n BHYT</option>' + BHYT_GROUPS.map(item => '<option value="' + safe(item) + '">' + safe(item) + '</option>').join('') + '</select><div id="policyAlertReviewCurrentBhyt" class="form-text d-none"></div></div>'
      + '<div class="mb-0"><label class="form-label" for="policyAlertReviewNote">Ghi ch\u00fa</label><textarea id="policyAlertReviewNote" class="form-control" rows="2" maxlength="500"></textarea></div></div></div>'
      + '<div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">H\u1ee7y</button><button type="button" class="btn btn-primary" id="policyAlertReviewSubmit" data-platform-action="policyAlerts.submitBhytReview" disabled>X\u00e1c nh\u1eadn r\u00e0 so\u00e1t</button></div>'
      + '</div></div></div>');
    $('#policyAlertReviewStatus')?.addEventListener('change', updateBhytReviewModalControls);
    $('#policyAlertReviewGroup')?.addEventListener('change', updateBhytReviewModalControls);
    window.TenantAppPlatform?.modals?.registerBootstrap?.('policyAlertReviewModal', '#policyAlertReviewModal');
    window.TenantAppPlatform?.actions?.bind?.($('#policyAlertReviewModal'));
  }

  function openBhytReview(id) {
    const row = state.rowsById.get(Number(id));
    if (!row) return;
    installBhytReviewModal();
    $('#policyAlertReviewCitizenId').value = String(row.id);
    $('#policyAlertReviewPerson').textContent = [row.full_name, row.identity_number || row.citizen_code].filter(Boolean).join(' - ');
    $('#policyAlertReviewStatus').value = row.review_has_structured_result ? (row.review_result_status || '') : '';
    $('#policyAlertReviewGroup').value = row.review_has_structured_result ? (row.health_insurance_review_group || '') : '';
    $('#policyAlertReviewNote').value = row.review_note || '';
    const suggestion = currentBhytSuggestion(row);
    const currentStatus = $('#policyAlertReviewCurrentStatus');
    const currentGroup = $('#policyAlertReviewCurrentGroup');
    if (currentStatus) currentStatus.textContent = currentBhytStatusText(row);
    if (currentGroup) currentGroup.textContent = currentBhytGroupText(row);
    const current = $('#policyAlertReviewCurrentBhyt');
    if (current) {
      current.textContent = suggestion ? 'G\u1ee3i \u00fd theo d\u1eef li\u1ec7u hi\u1ec7n c\u00f3: ' + suggestion : '';
      current.classList.toggle('d-none', !suggestion);
    }
    updateBhytReviewModalControls();
    window.TenantAppPlatform?.modals?.open?.('policyAlertReviewModal') || window.bootstrap?.Modal?.getOrCreateInstance?.($('#policyAlertReviewModal'))?.show();
  }

  function updateBhytReviewModalControls() {
    const result = $('#policyAlertReviewStatus')?.value || '';
    const group = $('#policyAlertReviewGroup');
    const wrap = $('#policyAlertReviewGroupWrap');
    const submit = $('#policyAlertReviewSubmit');
    const needsGroup = result === BHYT_RECEIVING;
    if (wrap) wrap.classList.toggle('d-none', !needsGroup);
    if (group) {
      group.disabled = !needsGroup;
      if (!needsGroup) group.value = '';
    }
    if (submit) submit.disabled = !(result === BHYT_NOT_RECEIVING || (result === BHYT_RECEIVING && group?.value));
  }

  async function submitBhytReview(trigger) {
    const id = Number($('#policyAlertReviewCitizenId')?.value || 0);
    const result = $('#policyAlertReviewStatus')?.value || '';
    const group = $('#policyAlertReviewGroup')?.value || '';
    const note = $('#policyAlertReviewNote')?.value || '';
    await mark(id, 'reviewed', result, trigger, { health_insurance_group: group }, note);
    window.bootstrap?.Modal?.getInstance?.($('#policyAlertReviewModal'))?.hide?.();
  }

  function renderPager(data) {
    const host = $('#policyAlertPager');
    if (!host) return;
    const totalPages = Number(data.totalPages || 1);
    const page = Number(data.page || 1);
    if (totalPages <= 1) { host.innerHTML = ''; return; }
    host.innerHTML = '<div class="d-flex gap-2 justify-content-end flex-wrap"><button class="btn btn-sm btn-outline-secondary" type="button" data-platform-action="policyAlerts.page" data-page="' + Math.max(1, page - 1) + '" ' + (page <= 1 ? 'disabled' : '') + '>Tr\u01b0\u1edbc</button><span class="px-2">' + page + ' / ' + totalPages + '</span><button class="btn btn-sm btn-outline-secondary" type="button" data-platform-action="policyAlerts.page" data-page="' + Math.min(totalPages, page + 1) + '" ' + (page >= totalPages ? 'disabled' : '') + '>Sau</button></div>';
  }

  async function mark(id, status, resultStatus = '', trigger = null, resultPayload = {}, note = '') {
    if (!id) return;
    const key = state.type + ':' + id;
    if (markRequests.has(key)) return;
    if (isBtxhType() && !resultStatus) {
      toast('Vui lòng chọn kết quả rà soát BTXH', 'warning');
      return;
    }
    if (isBhytType() && !resultStatus) {
      toast('Vui l\u00f2ng ch\u1ecdn t\u00ecnh tr\u1ea1ng BHYT', 'warning');
      return;
    }
    if (isBhytType() && resultStatus === BHYT_RECEIVING && !String(resultPayload.health_insurance_group || '').trim()) {
      toast('Vui l\u00f2ng ch\u1ecdn di\u1ec7n BHYT \u0111ang h\u01b0\u1edfng', 'warning');
      return;
    }
    markRequests.add(key);
    const previousHtml = trigger?.innerHTML;
    if (trigger) {
      trigger.disabled = true;
      trigger.setAttribute('aria-busy', 'true');
    }
    try {
      await request(API + '/' + id + '/mark', { method: 'POST', body: { alert_key: state.type, status, result_status: resultStatus, result_payload: resultPayload, note } });
      toast(status === 'processed' ? '\u0110\u00e3 l\u01b0u k\u1ebft qu\u1ea3 r\u00e0 so\u00e1t' : '\u0110\u00e3 l\u01b0u tr\u1ea1ng th\u00e1i r\u00e0 so\u00e1t', 'success');
      await loadList(state.page);
      await loadSummary({ force: true });
    } catch (error) {
      toast(error.message || 'Kh\u00f4ng c\u1eadp nh\u1eadt \u0111\u01b0\u1ee3c tr\u1ea1ng th\u00e1i r\u00e0 so\u00e1t', 'danger');
    } finally {
      markRequests.delete(key);
      if (trigger) {
        trigger.disabled = false;
        trigger.removeAttribute('aria-busy');
        if (previousHtml !== undefined) trigger.innerHTML = previousHtml;
      }
    }
  }

  function openCitizen(code, id) {
    const query = String(code || id || '').trim();
    if (!query) return;
    if (window.App?.persons) {
      window.App.persons.search = query;
      window.App.persons.page = 1;
    }
    const nav = window.TenantAppNavigationController?.navigate || window.TenantAppPlatform?.navigation?.navigate;
    if (typeof nav === 'function') nav.call(window.TenantAppNavigationController || window.TenantAppPlatform?.navigation, 'persons');
    setTimeout(() => {
      const search = document.querySelector('#personSearch, [data-person-filter="search"], input[name="person_search"]');
      if (search) search.value = query;
      window.loadPersons?.();
    }, 160);
  }
  function exportReport(format) {
    const params = new URLSearchParams({ type: state.type, status: state.status, search: state.search });
    const token = window.App?.token || localStorage.getItem(tenantStorageKey('token')) || '';
    fetch(API + (format === 'pdf' ? '/export-pdf?' : '/export-excel?') + params.toString(), { headers: { Authorization: 'Bearer ' + token } })
      .then(response => { if (!response.ok) throw new Error('Kh\u00f4ng xu\u1ea5t \u0111\u01b0\u1ee3c b\u00e1o c\u00e1o'); return response.blob(); })
      .then(blob => {
        const link = document.createElement('a');
        link.href = URL.createObjectURL(blob);
        link.download = 'canh-bao-chinh-sach.' + (format === 'pdf' ? 'pdf' : 'xls');
        document.body.appendChild(link);
        link.click();
        URL.revokeObjectURL(link.href);
        link.remove();
      })
      .catch(error => toast(error.message, 'danger'));
  }

  async function printReport() {
    const params = new URLSearchParams({ type: state.type, status: state.status, search: state.search });
    const report = await request(API + '/print?' + params.toString());
    if (!window.TenantAppPrint?.render) return toast('Print Framework ch\u01b0a s\u1eb5n s\u00e0ng', 'warning');
    window.TenantAppPrint.render({ title: report.title, type: 'policy-alerts', paperSize: 'A4', headers: report.headers, rows: report.rows, totalRows: report.totalRows, filters: report.filters, summary: report.summary, repeatHeader: true, showFooter: true, showSignature: true });
  }

  function installPersonFilters() {
    if (!isPersonFilterScreen(currentScreen())) return;
    const grid = $('.person-quick-filter-grid');
    if (!grid || $('#policyAlertPersonFilters')) return;
    const bhytAge = Number(policyDefaults.bhytDefaultAge || '');
    const allowanceAge = Number(policyDefaults.socialAllowanceDefaultAge || '');
    const bhytLabel = safe(Number.isFinite(bhytAge) ? bhytAge : '');
    const allowanceLabel = safe(Number.isFinite(allowanceAge) ? allowanceAge : '');
    grid.insertAdjacentHTML('beforeend', '<div id="policyAlertPersonFilters" class="person-field policy-person-filter"><label>C\u1ea3nh b\u00e1o ch\u00ednh s\u00e1ch</label><div class="policy-person-checks"><label><input type="checkbox" value="upcoming_70"> S\u1eafp \u0111\u1ee7 ' + bhytLabel + '</label><label><input type="checkbox" value="age_70"> 70+ c\u1ea7n r\u00e0 so\u00e1t BHYT</label><label><input type="checkbox" value="upcoming_75"> S\u1eafp \u0111\u1ee7 ' + allowanceLabel + '</label><label><input type="checkbox" value="' + BTXH_TYPE + '"> 75+ c\u1ea7n r\u00e0 so\u00e1t BTXH</label></div><input type="hidden" data-person-filter="policyAlert" name="policyAlert"></div>');
    $$('#policyAlertPersonFilters input[type="checkbox"]').forEach(input => input.addEventListener('change', event => {
      $$('#policyAlertPersonFilters input[type="checkbox"]').forEach(other => { if (other !== event.target) other.checked = false; });
      const hidden = $('#policyAlertPersonFilters input[type="hidden"]');
      hidden.value = event.target.checked ? event.target.value : '';
      window.App.persons.page = 1;
      window.loadPersons?.();
    }));
  }
  function clearPersonPolicyChecks() {
    $$('#policyAlertPersonFilters input[type="checkbox"]').forEach(input => { input.checked = false; });
  }

  function currentScreen() {
    const appScreen = normalizeScreen(window.App?.screen);
    if (appScreen) return appScreen;
    const active = $('.screen.active, [data-screen-id].active');
    if (active?.dataset?.screenId) return normalizeScreen(active.dataset.screenId);
    if (active?.id) return normalizeScreen(active.id.replace(/Screen$/, ''));
    return '';
  }

  function normalizeScreen(screen) {
    return String(screen || '').replace(/Screen$/, '');
  }

  function isSummaryScreen(screen) {
    return SUMMARY_SCREENS.has(normalizeScreen(screen));
  }

  function isPersonFilterScreen(screen) {
    return PERSON_FILTER_SCREENS.has(normalizeScreen(screen));
  }

  function debounce(fn, delay) {
    let timer;
    return (...args) => { clearTimeout(timer); timer = setTimeout(() => fn(...args), delay); };
  }
})();


