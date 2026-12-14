(function () {
  'use strict';

  const API = '/api/finance';
  const state = { ready: false, page: 1, pageSize: 20, search: '', transaction_type: '', fund_id: '', category_id: '', status: '', date_from: '', date_to: '', sort: 'transaction_date', direction: 'DESC', catalogs: null, catalogsPromise: null, loadPromise: null, loadKey: '', pendingLoad: false, current: null };
  const $ = (selector, root = document) => root.querySelector(selector);
  const safe = value => String(value ?? '').replace(/[&<>'"]/g, char => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', "'": '&#039;', '"': '&quot;' }[char]));
  const money = value => new Intl.NumberFormat('vi-VN').format(Number(value || 0));
  const date = value => value ? new Date(String(value) + 'T00:00:00').toLocaleDateString('vi-VN', {day:'2-digit',month:'2-digit',year:'numeric'}) : '--';
  const text = (value, empty = '--') => String(value ?? '').trim() || empty;
  const toast = (message, type = 'info') => typeof window.showToast === 'function' ? window.showToast(message, type) : console[type === 'danger' ? 'error' : 'log'](message);
  const run = fn => Promise.resolve().then(fn).catch(error => toast(error.message || 'Thao tác không thành công', 'danger'));
  const debounce = (fn, delay) => { let timer; return (...args) => { clearTimeout(timer); timer = setTimeout(() => fn(...args), delay); }; };

  async function request(url, options = {}) {
    if (typeof window.api === 'function' && !(options.body instanceof FormData)) return window.api(url, options);
    const headers = { Accept: 'application/json' };
    if (window.App?.token) headers.Authorization = `Bearer ${window.App.token}`;
    if (window.App?.csrfToken) headers['X-CSRF-Token'] = window.App.csrfToken;
    const init = { method: options.method || 'GET', headers };
    if (options.body instanceof FormData) init.body = options.body;
    else if (options.body) { headers['Content-Type'] = 'application/json'; init.body = JSON.stringify(options.body); }
    const response = await fetch(url, init);
    const payload = await response.json().catch(() => null);
    if (!response.ok || payload?.ok === false || payload?.success === false) throw new Error(payload?.error?.message || payload?.message || 'Không tải được dữ liệu');
    return payload?.data ?? payload;
  }

  const can = action => {
    const service = window.TenantAppPlatform?.permissions;
    if (service?.can) return service.can('finance', action, window.App?.user);
    return typeof window.TenantAppCanAccess === 'function' ? window.TenantAppCanAccess('finance', action) : true;
  };
  const openModal = id => window.TenantAppPlatform?.modals?.open?.(id) || window.bootstrap?.Modal?.getOrCreateInstance?.($('#' + id))?.show();
  const closeModal = id => window.TenantAppPlatform?.modals?.close?.(id) || window.bootstrap?.Modal?.getOrCreateInstance?.($('#' + id))?.hide();

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
  else init();
  document.addEventListener('tenant:screen-change', event => { if (event.detail?.screen === 'finance') run(load); });

  function init() {
    registerActions();
    if ($('#financeScreen')?.classList.contains('active') || window.App?.screen === 'finance') run(load);
  }

  function registerActions() {
    if (window.__TenantAppFinanceActionsRegistered || !window.TenantAppPlatform?.actions) return;
    window.__TenantAppFinanceActionsRegistered = true;
    window.TenantAppPlatform.actions
      .register({ key: 'finance.create', handler: ({ dataset }) => run(() => openForm(null, dataset.type || 'INCOME')) })
      .register({ key: 'finance.detail', handler: ({ dataset }) => run(() => openDetail(Number(dataset.id || 0))) })
      .register({ key: 'finance.edit', handler: ({ dataset }) => run(() => openForm(Number(dataset.id || 0))) })
      .register({ key: 'finance.delete', handler: ({ dataset }) => run(() => remove(Number(dataset.id || 0))) })
      .register({ key: 'finance.reset', handler: () => run(reset) })
      .register({ key: 'finance.sort', handler: ({ dataset }) => run(() => sortBy(dataset.financeSort)) })
      .register({ key: 'finance.page', handler: ({ dataset, target }) => !target.disabled && run(() => { state.page = Number(dataset.page || 1); return load(); }) })
      .register({ key: 'finance.attachment.delete', handler: ({ dataset }) => run(() => deleteAttachment(Number(dataset.id || 0))) })
      .register({ key: 'finance.export', handler: ({ dataset }) => exportReport(dataset.format || 'excel') });
  }

  function shell() {
    const host = $('#financeScreen');
    if (!host || state.ready) return;
    host.classList.remove('module-placeholder-screen');
    host.innerHTML = [
      '<section id="financeDashboard" class="dashboard-kpi-grid" aria-label="Thống kê thu chi"></section>',
      '<section class="agri-filter-card" aria-label="Bộ lọc thu chi"><div class="agri-filter-row">',
      '<div class="agri-field agri-search-field"><label for="financeSearch">Tìm kiếm</label><div class="module-search-input-wrap"><i class="fa-solid fa-magnifying-glass"></i><input id="financeSearch" class="form-control" placeholder="Mã phiếu, số chứng từ, người nộp/nhận, nội dung..."></div></div>',
      '<div class="agri-field"><label for="financeTypeFilter">Loại</label><select id="financeTypeFilter" class="form-select"></select></div>',
      '<div class="agri-field"><label for="financeFundFilter">Quỹ</label><select id="financeFundFilter" class="form-select"></select></div>',
      '<div class="agri-field"><label for="financeCategoryFilter">Danh mục</label><select id="financeCategoryFilter" class="form-select"></select></div>',
      '<div class="agri-field"><label for="financeStatusFilter">Trạng thái</label><select id="financeStatusFilter" class="form-select"></select></div>',
      '<div class="agri-field"><label for="financeDateFrom">Từ ngày</label><input id="financeDateFrom" class="form-control" type="text" inputmode="numeric" placeholder="dd/mm/yyyy" data-vn-date="1"></div>',
      '<div class="agri-field"><label for="financeDateTo">Đến ngày</label><input id="financeDateTo" class="form-control" type="text" inputmode="numeric" placeholder="dd/mm/yyyy" data-vn-date="1"></div>',
      '<div class="agri-field module-page-size-field"><label for="financePageSize">Hiển thị</label><select id="financePageSize" class="form-select"><option>20</option><option>50</option><option>100</option></select></div>',
      '<div class="agri-field agri-actions"><button class="btn btn-outline-secondary" type="button" data-platform-action="finance.reset"><i class="fa-solid fa-rotate-right"></i></button><button class="btn btn-outline-success" type="button" data-platform-action="finance.export" data-format="excel"><i class="fa-solid fa-file-excel"></i> Excel</button><button class="btn btn-outline-danger" type="button" data-platform-action="finance.export" data-format="pdf"><i class="fa-solid fa-file-pdf"></i> PDF</button></div>',
      '</div></section>',
      '<section class="module-list-card household-list-card"><div class="module-list-head"><div><h3>Sổ thu chi</h3><span id="financeTotalCount">Tổng số: 0 phiếu</span></div><div class="d-flex gap-2 flex-wrap"><button class="btn btn-success" type="button" data-platform-action="finance.create" data-type="INCOME"><i class="fa-solid fa-plus"></i> Phiếu thu</button><button class="btn btn-primary" type="button" data-platform-action="finance.create" data-type="EXPENSE"><i class="fa-solid fa-minus"></i> Phiếu chi</button></div></div><div id="financeLoadState" class="text-muted small px-3 pb-2 d-none"></div><div class="table-responsive"><table class="table module-table align-middle mb-0"><thead><tr><th data-platform-action="finance.sort" data-finance-sort="transaction_code">Mã phiếu</th><th data-platform-action="finance.sort" data-finance-sort="transaction_date">Ngày</th><th data-platform-action="finance.sort" data-finance-sort="transaction_type">Loại</th><th data-platform-action="finance.sort" data-finance-sort="fund">Quỹ</th><th data-platform-action="finance.sort" data-finance-sort="category">Danh mục</th><th data-platform-action="finance.sort" data-finance-sort="amount">Số tiền</th><th>Chứng từ</th><th data-platform-action="finance.sort" data-finance-sort="status">Trạng thái</th><th class="text-end">Thao tác</th></tr></thead><tbody id="financeRows"></tbody></table></div><div id="financePager" class="pager module-pager"></div></section>',
      formModal(),
      detailModal()
    ].join('');
    bind();
    state.ready = true;
  }

  function formModal() {
    return '<div class="modal fade" id="financeModal" tabindex="-1"><div class="modal-dialog modal-xl"><form id="financeForm" class="modal-content"><div class="modal-header"><h5 class="modal-title">Phiếu thu chi</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div><div class="modal-body"><input type="hidden" name="id"><div class="row g-3"><div class="col-md-3"><label class="form-label">Loại phiếu</label><select name="transaction_type" id="financeTypeInput" class="form-select" required></select></div><div class="col-md-3"><label class="form-label">Quỹ</label><select name="fund_id" id="financeFundInput" class="form-select" required></select></div><div class="col-md-3"><label class="form-label">Danh mục</label><select name="category_id" id="financeCategoryInput" class="form-select"></select></div><div class="col-md-3"><label class="form-label">Trạng thái</label><select name="status" id="financeStatusInput" class="form-select"></select></div><div class="col-md-4"><label class="form-label">Số tiền</label><input name="amount" class="form-control" type="number" min="0" step="1000" required></div><div class="col-md-4"><label class="form-label">Ngày thu chi</label><input name="transaction_date" type="text" inputmode="numeric" placeholder="dd/mm/yyyy" data-vn-date="1" class="form-control" required></div><div class="col-md-4"><label class="form-label">Số chứng từ</label><input name="receipt_number" class="form-control" maxlength="100"></div><div class="col-md-4"><label class="form-label">Người nộp</label><input name="payer_name" class="form-control" maxlength="180"></div><div class="col-md-4"><label class="form-label">Người nhận</label><input name="receiver_name" class="form-control" maxlength="180"></div><div class="col-md-4"><label class="form-label">Hình thức</label><select name="payment_method" id="financePaymentMethodInput" class="form-select"></select></div><div class="col-md-4"><label class="form-label">Nguồn liên kết</label><input name="source_module" class="form-control" maxlength="80" placeholder="VD: contributions"></div><div class="col-md-4"><label class="form-label">ID nguồn</label><input name="source_id" class="form-control" type="number" min="1"></div><div class="col-md-4"><label class="form-label">File chứng từ</label><input id="financeFiles" class="form-control" type="file" multiple accept="application/pdf,.pdf,.doc,.docx,.xls,.xlsx,image/jpeg,image/png,image/webp"></div><div class="col-12"><label class="form-label">Nội dung</label><textarea name="description" class="form-control" rows="3"></textarea></div></div></div><div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Đóng</button><button class="btn btn-primary" type="submit">Lưu phiếu</button></div></form></div></div>';
  }

  function detailModal() {
    return '<div class="modal fade" id="financeDetailModal" tabindex="-1"><div class="modal-dialog modal-xl modal-dialog-scrollable"><div class="modal-content"><div class="modal-header"><div><h5 id="financeDetailTitle" class="modal-title">Chi tiết thu chi</h5><small id="financeDetailSub" class="text-muted"></small></div><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div><div id="financeDetailBody" class="modal-body"></div><div class="modal-footer"><button class="btn btn-outline-secondary" type="button" data-bs-dismiss="modal">Đóng</button></div></div></div></div>';
  }

  function bind() {
    $('#financeSearch')?.addEventListener('input', debounce(() => run(() => { state.page = 1; readFilters(); return load(); }), 350));
    ['financeTypeFilter','financeFundFilter','financeCategoryFilter','financeStatusFilter','financeDateFrom','financeDateTo'].forEach(id => $('#' + id)?.addEventListener('change', () => run(() => { state.page = 1; readFilters(); return load(); })));
    $('#financePageSize')?.addEventListener('change', event => run(() => { state.pageSize = Number(event.target.value || 20); state.page = 1; return load(); }));
    $('#financeTypeInput')?.addEventListener('change', () => fillCategoryInputs());
    $('#financeForm')?.addEventListener('submit', event => { const form = event.currentTarget; event.preventDefault(); run(() => save(form)); });
  }

  async function catalogs() {
    if (state.catalogs) return state.catalogs;
    if (state.catalogsPromise) return state.catalogsPromise;
    state.catalogsPromise = request(API + '/catalogs', { cacheTtl: 60000 });
    try {
      state.catalogs = await state.catalogsPromise;
    } finally {
      state.catalogsPromise = null;
    }
    fill($('#financeTypeFilter'), state.catalogs.types, 'Tất cả');
    fill($('#financeTypeInput'), state.catalogs.types, '');
    fill($('#financeFundFilter'), state.catalogs.funds, 'Tất cả');
    fill($('#financeFundInput'), state.catalogs.funds, 'Chọn quỹ');
    fill($('#financeStatusFilter'), state.catalogs.statuses, 'Tất cả');
    fill($('#financeStatusInput'), state.catalogs.statuses, '');
    fill($('#financePaymentMethodInput'), state.catalogs.payment_methods, '');
    fillCategoryFilters();
    return state.catalogs;
  }

  function fill(select, items = [], first = '') {
    if (!select) return;
    const current = select.value;
    select.innerHTML = first ? `<option value="">${safe(first)}</option>` : '';
    items.forEach(item => { const option = document.createElement('option'); option.value = item.value; option.textContent = item.label; select.appendChild(option); });
    if ([...select.options].some(option => option.value === current)) select.value = current;
  }

  function categoriesFor(type) {
    return (state.catalogs?.categories || []).filter(item => !type || item.transaction_type === type);
  }

  const FILTER_KEYS = ['search','transaction_type','fund_id','category_id','status','date_from','date_to','pageSize'];
  const FILTER_CONTROLS = {
    search: 'financeSearch',
    transaction_type: 'financeTypeFilter',
    fund_id: 'financeFundFilter',
    category_id: 'financeCategoryFilter',
    status: 'financeStatusFilter',
    date_from: 'financeDateFrom',
    date_to: 'financeDateTo',
    pageSize: 'financePageSize'
  };

  function optionList(items, first = 'Tất cả') {
    return [{ label: first, value: '' }].concat((items || []).map(item => ({ label: item.label || item.value, value: item.value })));
  }

  function pageSizeOptions() {
    const select = $('#financePageSize');
    const options = Array.from(select?.options || []).map(option => ({ label: option.textContent || option.value, value: option.value }));
    return options.length ? options : [{ label: '20', value: '20' }, { label: '50', value: '50' }, { label: '100', value: '100' }];
  }

  function normalizeFilterDependencies() {
    if (!state.category_id) return;
    const allowed = categoriesFor(state.transaction_type).map(item => String(item.value));
    if (!allowed.includes(String(state.category_id))) state.category_id = '';
  }

  function fillCategoryFilters() {
    normalizeFilterDependencies();
    fill($('#financeCategoryFilter'), categoriesFor(state.transaction_type), 'Tất cả');
    const category = $('#financeCategoryFilter');
    if (category) category.value = state.category_id || '';
  }

  function fillCategoryInputs() {
    const current = $('#financeCategoryInput')?.value || '';
    fill($('#financeCategoryInput'), categoriesFor($('#financeTypeInput')?.value || ''), 'Chọn danh mục');
    if ([...($('#financeCategoryInput')?.options || [])].some(option => option.value === current)) $('#financeCategoryInput').value = current;
  }

  function readFilters() {
    state.search = $('#financeSearch')?.value.trim() || '';
    state.transaction_type = $('#financeTypeFilter')?.value || '';
    state.fund_id = $('#financeFundFilter')?.value || '';
    state.category_id = $('#financeCategoryFilter')?.value || '';
    state.status = $('#financeStatusFilter')?.value || '';
    state.date_from = $('#financeDateFrom')?.value || '';
    state.date_to = $('#financeDateTo')?.value || '';
    state.pageSize = Number($('#financePageSize')?.value || state.pageSize || 20);
    normalizeFilterDependencies();
  }

  function syncFilterControls() {
    normalizeFilterDependencies();
    Object.entries(FILTER_CONTROLS).forEach(([key, id]) => {
      if (key === 'category_id') return;
      const el = $('#' + id);
      if (!el) return;
      const value = key === 'pageSize' ? String(state.pageSize || 20) : String(state[key] || '');
      if (el.value !== value) el.value = value;
    });
    fillCategoryFilters();
  }

  function filterState() {
    return FILTER_KEYS.reduce((out, key) => {
      out[key] = key === 'pageSize' ? Number(state.pageSize || 20) : String(state[key] || '');
      return out;
    }, {});
  }

  function mobileFilterDefinition() {
    const data = state.catalogs || {};
    return { supportsCombinedFilter: true, fields: [
      { key: 'search', label: 'Từ khóa', type: 'search', placeholder: 'Mã phiếu, số chứng từ, người nộp/nhận, nội dung...' },
      { key: 'transaction_type', label: 'Loại', type: 'select', options: optionList(data.types) },
      { key: 'fund_id', label: 'Quỹ', type: 'select', options: optionList(data.funds) },
      { key: 'category_id', label: 'Danh mục', type: 'select', options: optionList(categoriesFor(state.transaction_type)) },
      { key: 'status', label: 'Trạng thái', type: 'select', options: optionList(data.statuses, 'Tất cả trạng thái') },
      { key: 'date_from', label: 'Từ ngày', type: 'date' },
      { key: 'date_to', label: 'Đến ngày', type: 'date' },
      { key: 'pageSize', label: 'Hiển thị', type: 'select', options: pageSizeOptions() }
    ] };
  }

  function applyMobileFilters(filters = {}) {
    if (Object.prototype.hasOwnProperty.call(filters, 'search')) state.search = String(filters.search || '').trim();
    ['transaction_type','fund_id','category_id','status','date_from','date_to'].forEach(key => {
      if (Object.prototype.hasOwnProperty.call(filters, key)) state[key] = String(filters[key] || '');
    });
    if (Object.prototype.hasOwnProperty.call(filters, 'pageSize')) state.pageSize = Number(filters.pageSize || 20);
    normalizeFilterDependencies();
    state.page = 1;
    syncFilterControls();
    return load();
  }

  async function ensureFinanceReady() {
    shell();
    await catalogs();
    syncFilterControls();
    return state.catalogs;
  }

  function registerMobileFilterAdapter() {
    const registry = window.TenantAppMobileFilterAdapters = window.TenantAppMobileFilterAdapters || {};
    const adapter = {
      isReady() { return !!state.catalogs; },
      ensureReady: ensureFinanceReady,
      getState: filterState,
      getDefinition: mobileFilterDefinition,
      applyFilters: applyMobileFilters,
      reset,
      reload: load,
      setPage(page) { state.page = Number(page || 1); return load(); },
      queryString() { return params().toString(); }
    };
    registry.finance = adapter;
    registry.financeScreen = adapter;
  }
  function params() { readFilters(); return new URLSearchParams({ page: state.page, pageSize: state.pageSize, search: state.search, transaction_type: state.transaction_type, fund_id: state.fund_id, category_id: state.category_id, status: state.status, date_from: state.date_from, date_to: state.date_to, sort: state.sort, direction: state.direction }); }
  function setLoading(on, message = '') {
    const el = $('#financeLoadState');
    if (!el) return;
    el.classList.toggle('d-none', !on && !message);
    el.textContent = on ? (message || 'Đang tải dữ liệu...') : message;
  }
  async function load() {
    if (!$('#financeScreen')) return;
    registerActions();
    shell();
    await catalogs();
    syncFilterControls();
    const query = params();
    const queryKey = query.toString();
    if (state.loadPromise) {
      if (state.loadKey !== queryKey) state.pendingLoad = true;
      return state.loadPromise;
    }
    state.loadKey = queryKey;
    setLoading(true);
    state.loadPromise = (async () => {
    try {
      const [list, dashboard] = await Promise.all([request(API + '?' + query), request(API + '/dashboard?' + query, { cacheTtl: 15000 })]);
      renderDashboard(dashboard);
      renderRows(list);
      renderPager(list);
      setLoading(false, '');
      window.TenantAppApplyAccessControls?.();
      window.TenantAppSyncResponsiveTableLabels?.($('#financeScreen'));
    } catch (error) {
      renderDashboard({});
      renderRows({ items: [], total: 0 });
      renderPager({});
      setLoading(false, error.message || 'Không tải được thu chi');
      toast(error.message || 'Không tải được thu chi', 'danger');
    } finally {
      state.loadPromise = null;
      state.loadKey = '';
      if (state.pendingLoad) {
        state.pendingLoad = false;
        return load();
      }
    }
    })();
    return state.loadPromise;
  }

  function renderDashboard(data = {}) {
    const m = data.metrics || {};
    const cards = [['Tổng thu', 'fa-arrow-trend-up', m.total_income || 0, 'VNĐ', 'success'], ['Tổng chi', 'fa-arrow-trend-down', m.total_expense || 0, 'VNĐ', 'danger'], ['Chênh lệch', 'fa-scale-balanced', m.balance || 0, 'VNĐ', Number(m.balance || 0) >= 0 ? 'primary' : 'warning'], ['Số phiếu', 'fa-receipt', m.total || 0, 'phiếu', 'secondary']];
    $('#financeDashboard').innerHTML = cards.map(card => `<article class="dashboard-kpi dashboard-tone-${safe(card[4])}" data-kpi-label="${safe(card[0])}" data-kpi-value="${safe(card[2])}" data-kpi-unit="${safe(card[3])}"><div class="dashboard-kpi-head"><span class="dashboard-kpi-icon" aria-hidden="true"><i class="fa-solid ${card[1]}"></i></span><span class="dashboard-kpi-label">${safe(card[0])}</span></div><div class="dashboard-kpi-value"><strong>${money(card[2])}</strong><span class="dashboard-kpi-unit">${safe(card[3])}</span></div></article>`).join('');
  }

  function renderRows(data = {}) {
    const rows = data.items || [], tbody = $('#financeRows');
    $('#financeTotalCount').textContent = `Tổng số: ${money(data.total || 0)} phiếu`;
    if (!rows.length) { tbody.innerHTML = '<tr><td colspan="9" class="text-center text-muted py-4">Chưa có phiếu thu chi phù hợp bộ lọc.</td></tr>'; return; }
    tbody.innerHTML = rows.map(item => {
      const typeClass = item.transaction_type === 'EXPENSE' ? 'danger' : 'success';
      const actions = [`<button class="btn btn-sm btn-outline-primary" type="button" data-platform-action="finance.detail" data-id="${item.id}" title="Xem"><i class="fa-solid fa-eye"></i></button>`, can('update') ? `<button class="btn btn-sm btn-outline-secondary" type="button" data-platform-action="finance.edit" data-id="${item.id}" title="Sửa"><i class="fa-solid fa-pen"></i></button>` : '', can('delete') ? `<button class="btn btn-sm btn-outline-danger" type="button" data-platform-action="finance.delete" data-id="${item.id}" title="Xóa"><i class="fa-solid fa-trash"></i></button>` : ''].filter(Boolean).join(' ');
      return `<tr><td><strong>${safe(item.transaction_code)}</strong><br><small class="text-muted">${safe(text(item.receipt_number, ''))}</small></td><td>${date(item.transaction_date)}</td><td><span class="badge bg-${typeClass}">${safe(item.type_label)}</span></td><td>${safe(text(item.fund_name))}</td><td>${safe(text(item.category_name))}</td><td class="fw-semibold">${money(item.amount)}</td><td>${money(item.attachment_count || 0)}</td><td><span class="badge bg-${item.status === 'CANCELLED' ? 'secondary' : 'primary'}">${safe(item.status_label)}</span></td><td class="text-end">${actions}</td></tr>`;
    }).join('');
  }

  function renderPager(data = {}) { const host = $('#financePager'), totalPages = Number(data.totalPages || 1), page = Number(data.page || state.page || 1); state.page = page; host.innerHTML = totalPages <= 1 ? '' : `<div class="d-flex gap-2 justify-content-end flex-wrap"><button class="btn btn-sm btn-outline-secondary" type="button" data-platform-action="finance.page" data-page="${Math.max(1, page - 1)}" ${page <= 1 ? 'disabled' : ''}>Trước</button><span class="px-2">${page} / ${totalPages}</span><button class="btn btn-sm btn-outline-secondary" type="button" data-platform-action="finance.page" data-page="${Math.min(totalPages, page + 1)}" ${page >= totalPages ? 'disabled' : ''}>Sau</button></div>`; }

  async function openForm(id = null, type = 'INCOME') {
    if (id && !can('update')) return toast('Không có quyền sửa', 'warning');
    if (!id && !can('create')) return toast('Không có quyền thêm', 'warning');
    shell();
    const form = $('#financeForm');
    if (!form) return toast('Không mở được form thu chi', 'danger');
    form.reset(); form.elements.id.value = ''; form.elements.transaction_date.value = new Intl.DateTimeFormat('vi-VN', {day:'2-digit',month:'2-digit',year:'numeric',timeZone:'Asia/Ho_Chi_Minh'}).format(new Date()); $('#financeFiles').value = '';
    if (!id) openModal('financeModal');
    await catalogs();
    form.elements.transaction_type.value = type; form.elements.status.value = 'POSTED'; form.elements.payment_method.value = 'CASH'; fillCategoryInputs();
    if (id) { const item = await request(API + '/' + id); Object.entries(item).forEach(([key, value]) => { if (form.elements[key]) form.elements[key].value = key === 'transaction_date' ? formatDate(value) : value ?? ''; }); form.elements.id.value = item.id; fillCategoryInputs(); if (item.category_id) form.elements.category_id.value = item.category_id; openModal('financeModal'); }
  }

  async function save(form) {
    const body = Object.fromEntries(new FormData(form).entries());
    body.transaction_date = dateInputIso(body.transaction_date); const id = Number(body.id || 0); delete body.id;
    const saved = await request(id ? API + '/' + id : API, { method: id ? 'PUT' : 'POST', body });
    for (const file of Array.from($('#financeFiles')?.files || [])) { const upload = new FormData(); upload.append('file', file); await request(API + '/' + saved.id + '/attachments', { method: 'POST', body: upload }); }
    closeModal('financeModal'); toast('Đã lưu phiếu thu chi', 'success'); await load();
  }

  async function openDetail(id) {
    const item = await request(API + '/' + id);
    state.current = item;
    $('#financeDetailTitle').textContent = `${item.type_label || 'Thu chi'} ${item.transaction_code || ''}`.trim();
    $('#financeDetailSub').textContent = [date(item.transaction_date), item.fund_name, item.status_label].filter(Boolean).join(' - ');
    const files = (item.attachments || []).map(file => `<div class="work-task-file"><i class="fa-solid ${file.file_kind === 'PDF' ? 'fa-file-pdf' : file.file_kind === 'IMAGE' ? 'fa-file-image' : 'fa-file-lines'}"></i><a href="${safe(file.preview_url)}" target="_blank" rel="noopener">${safe(file.original_name)}</a><small>${safe(file.file_kind)}</small>${can('delete') ? `<button class="btn btn-sm btn-outline-danger" type="button" data-platform-action="finance.attachment.delete" data-id="${file.id}"><i class="fa-solid fa-trash"></i></button>` : ''}</div>`).join('') || '<div class="text-muted">Chưa có chứng từ đính kèm</div>';
    $('#financeDetailBody').innerHTML = `<div class="row g-3"><div class="col-md-7"><dl class="row mb-0"><dt class="col-sm-3">Loại</dt><dd class="col-sm-9">${safe(item.type_label)}</dd><dt class="col-sm-3">Số tiền</dt><dd class="col-sm-9 fw-semibold">${money(item.amount)}</dd><dt class="col-sm-3">Quỹ</dt><dd class="col-sm-9">${safe(text(item.fund_name))}</dd><dt class="col-sm-3">Danh mục</dt><dd class="col-sm-9">${safe(text(item.category_name))}</dd><dt class="col-sm-3">Người nộp</dt><dd class="col-sm-9">${safe(text(item.payer_name))}</dd><dt class="col-sm-3">Người nhận</dt><dd class="col-sm-9">${safe(text(item.receiver_name))}</dd><dt class="col-sm-3">Số chứng từ</dt><dd class="col-sm-9">${safe(text(item.receipt_number))}</dd><dt class="col-sm-3">Nội dung</dt><dd class="col-sm-9">${safe(text(item.description))}</dd></dl></div><div class="col-md-5"><h6>Chứng từ đính kèm</h6><div class="work-task-files">${files}</div></div></div>`;
    openModal('financeDetailModal');
  }

  async function deleteAttachment(fileId) { if (!state.current?.id || !fileId) return; if (!window.confirm('Xóa chứng từ này?')) return; await request(API + '/' + state.current.id + '/attachments/' + fileId, { method: 'DELETE' }); await openDetail(state.current.id); }
  async function remove(id) { if (!can('delete')) return toast('Không có quyền xóa', 'warning'); if (!window.confirm('Xóa phiếu thu chi này?')) return; await request(API + '/' + id, { method: 'DELETE' }); toast('Đã xóa phiếu thu chi', 'success'); await load(); }
  async function reset() { ['financeSearch','financeTypeFilter','financeFundFilter','financeCategoryFilter','financeStatusFilter','financeDateFrom','financeDateTo'].forEach(id => { const el = $('#' + id); if (el) el.value = ''; }); Object.assign(state, { page: 1, pageSize: 20, search: '', transaction_type: '', fund_id: '', category_id: '', status: '', date_from: '', date_to: '', sort: 'transaction_date', direction: 'DESC' }); syncFilterControls(); await load(); }
  function sortBy(field) { if (!field) return; state.direction = state.sort === field && state.direction === 'ASC' ? 'DESC' : 'ASC'; state.sort = field; return load(); }
  function exportReport(format) { const query = params(); window.open(API + (format === 'pdf' ? '/export-pdf?' : '/export-excel?') + query.toString(), '_blank', 'noopener'); }

  registerMobileFilterAdapter();
  window.loadFinance = load;
})();
