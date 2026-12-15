(function () {
  'use strict';

  const API = '/api/public-assets';
  const EMPTY = '--';
  const NO_DATA = 'Chưa có dữ liệu';
  const state = { page: 1, pageSize: 20, search: '', type_id: '', area_code: '', status: '', located: '', area_min: '', area_max: '', sort: 'asset_code', direction: 'ASC', catalogs: null, inventoryCatalogs: null, current: null, inventoryItems: [], maintenanceItems: [] };

  const $ = (selector, root = document) => root.querySelector(selector);
  const $$ = (selector, root = document) => Array.from(root.querySelectorAll(selector));
  const safe = value => String(value ?? '').replace(/[&<>'"]/g, char => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', "'": '&#039;', '"': '&quot;' }[char]));
  const number = value => new Intl.NumberFormat('vi-VN').format(Number(value || 0));
  const toast = (message, type = 'info') => typeof window.showToast === 'function' ? window.showToast(message, type) : console[type === 'danger' ? 'error' : 'log'](message);
  const hasPlatformPermissionRule = (moduleKey, action) => {
    const service = window.TenantAppPlatform?.permissions;
    if (!service?.list) return false;
    const normalizedModule = service.normalizeModule ? service.normalizeModule(moduleKey) : moduleKey;
    const normalizedAction = service.normalizeAction ? service.normalizeAction(action) : action;
    const keys = new Set(service.list().map(item => item.key));
    return keys.has(normalizedModule + ':' + normalizedAction) || keys.has(normalizedModule + ':manage') || keys.has(normalizedModule + ':*');
  };
  const can = action => {
    const service = window.TenantAppPlatform?.permissions;
    if (service?.can && hasPlatformPermissionRule('public_assets', action)) return service.can('public_assets', action, window.App?.user);
    return typeof window.TenantAppCanAccess === 'function' ? window.TenantAppCanAccess('public_assets', action) : true;
  };
  const confirmAction = options => {
    const dialog = window.TenantAppPlatform?.confirmDialog;
    if (dialog?.ask) return dialog.ask(options);
    return Promise.resolve(typeof window.confirm === 'function' ? window.confirm(options.message || 'Xác nhận thao tác?') : false);
  };
  const openModal = id => {
    if (window.TenantAppPlatform?.modals?.open) {
      const result = window.TenantAppPlatform.modals.open(id);
      if (result) return result;
    }
    return window.bootstrap?.Modal?.getOrCreateInstance?.($('#' + id))?.show();
  };
  const closeModal = id => {
    if (window.TenantAppPlatform?.modals?.close) {
      const result = window.TenantAppPlatform.modals.close(id);
      if (result) return result;
    }
    return window.bootstrap?.Modal?.getOrCreateInstance?.($('#' + id))?.hide();
  };
  const closeModalImmediately = id => {
    closeModal(id);
    const modal = $('#' + id);
    if (!modal) return;
    modal.classList.remove('show');
    modal.style.display = 'none';
    modal.setAttribute('aria-hidden', 'true');
    modal.removeAttribute('aria-modal');
    window.bootstrap?.Modal?.getInstance?.(modal)?.dispose?.();
    if (!document.querySelector('.modal.show')) {
      document.body.classList.remove('modal-open');
      document.body.style.removeProperty('padding-right');
      $$('.modal-backdrop').forEach(backdrop => backdrop.remove());
    }
  };

  const request = (url, options = {}) => {
    if (typeof window.api === 'function') return window.api(url, options);
    return fetch(url, options).then(response => response.json()).then(payload => {
      if (payload?.ok === false || payload?.success === false) throw new Error(payload?.error?.message || payload?.message || 'Request failed');
      return payload?.data ?? payload;
    });
  };

  async function loadAuthorizedImage(url) {
    const response = await fetch(url, { headers: authHeaders(), cache: 'no-store' });
    if (!response.ok) throw new Error('Image preview failed');
    return URL.createObjectURL(await response.blob());
  }

  function imageMarkup(url, alt, attrs = '') {
    return `<img data-public-asset-image="${safe(url)}" alt="${safe(alt)}" ${attrs}>`;
  }

  function hydratePublicAssetImages(root = document) {
    $$('[data-public-asset-image]', root).forEach(async element => {
      if (element.dataset.previewLoaded === '1') return;
      const url = element.dataset.publicAssetImage || '';
      if (!url) return;
      element.dataset.previewLoaded = '1';
      try {
        const objectUrl = await loadAuthorizedImage(url);
        element.src = objectUrl;
        element.addEventListener('load', () => setTimeout(() => URL.revokeObjectURL(objectUrl), 60000), { once: true });
      } catch (_) {
        element.removeAttribute('src');
        element.alt = 'Không tải được ảnh';
        element.classList.add('is-preview-error');
      }
    });
  }

  function run(fn) { Promise.resolve().then(fn).catch(error => toast(error.message || 'Thao tác không thành công', 'danger')); }
  function text(value, empty = EMPTY) { const raw = String(value ?? '').trim(); return raw === '' ? empty : raw; }
  function address(value) { const raw = text(value); return raw === EMPTY ? raw : raw.replace(/\s*,\s*/g, ', ').replace(/\s+/g, ' ').trim(); }
  function area(value, empty = EMPTY) { const n = Number(value); return Number.isFinite(n) && n > 0 ? number(n) + ' m²' : empty; }
  function year(value) { const n = Number(value); return Number.isInteger(n) && n > 0 ? String(n) : EMPTY; }
  function gpsText(item) {
    const lat = Number(item?.latitude);
    const lng = Number(item?.longitude);
    if (!Number.isFinite(lat) || !Number.isFinite(lng)) return EMPTY;
    return `${lat.toFixed(6)}, ${lng.toFixed(6)}${item.gps_updated_at ? ' - Cập nhật: ' + item.gps_updated_at : ''}`;
  }
  function dateTime(value) { return value ? new Date(value).toLocaleString('vi-VN') : EMPTY; }
  function managerSummary(item) {
    const unit = text(item?.managing_unit);
    const name = text(item?.manager_name);
    const position = text(item?.manager_position, '');
    const phone = text(item?.manager_phone, '');
    const primary = unit !== EMPTY ? unit : name;
    const secondary = [name !== primary ? name : '', position, phone].filter(Boolean).join(' - ');
    return { primary, secondary };
  }
  function debounce(fn, delay) { let timer; return (...args) => { clearTimeout(timer); timer = setTimeout(() => fn(...args), delay); }; }

  function init() {
    ensurePhase3InventoryFields();
    ensureMaintenanceModal();
    registerPublicAssetPlatformActions();
    bind();
    wrapGisLoader();
    if (window.App?.screen === 'publicAssets') run(load);
    if (window.App?.screen === 'gis') scheduleGisLayer();
  }

  function registerPublicAssetPlatformActions() {
    if (window.__tenantAppPublicAssetActionsRegistered || !window.TenantAppPlatform?.actions) return;
    window.__tenantAppPublicAssetActionsRegistered = true;
    window.TenantAppPlatform.actions
      .register({ key: 'publicAssets.detail', handler: ({ dataset }) => run(() => openDetail(Number(dataset.id || 0))) })
      .register({ key: 'publicAssets.edit', handler: ({ dataset }) => run(() => openForm(Number(dataset.id || 0))) })
      .register({ key: 'publicAssets.delete', handler: ({ dataset }) => run(() => remove(Number(dataset.id || 0))) })
      .register({ key: 'publicAssets.search', handler: () => run(() => { state.page = 1; readFilters(); return load(); }) })
      .register({ key: 'publicAssets.reset', handler: () => run(reset) })
      .register({ key: 'publicAssets.export', handler: ({ dataset }) => run(() => exportPublicAssets(dataset.format)) })
      .register({ key: 'publicAssets.create', handler: () => run(() => openForm()) })
      .register({ key: 'publicAssets.gps.use', handler: useGps })
      .register({ key: 'publicAssets.map.pick', handler: pickMap })
      .register({ key: 'publicAssets.photo.delete', handler: () => run(deletePhoto) })
      .register({ key: 'publicAssets.detail.edit', handler: () => state.current?.id && run(() => openForm(state.current.id)) })
      .register({ key: 'publicAssets.page', handler: ({ dataset, target }) => !target.disabled && run(() => { state.page = Number(dataset.page || 1); return load(); }) })
      .register({ key: 'publicAssets.dashboard.filter', handler: ({ target }) => dashboardFilter(target) })
      .register({ key: 'publicAssets.sort', handler: ({ dataset }) => run(() => sortBy(dataset.publicAssetSort)) })
      .register({ key: 'publicAssets.inventory.add', handler: () => run(() => openInventoryForm()) })
      .register({ key: 'publicAssets.inventory.edit', handler: ({ dataset }) => run(() => openInventoryForm(Number(dataset.id || 0))) })
      .register({ key: 'publicAssets.inventory.delete', handler: ({ dataset }) => run(() => deleteInventory(Number(dataset.id || 0))) })
      .register({ key: 'publicAssets.maintenance.add', handler: () => run(() => openMaintenanceForm()) })
      .register({ key: 'publicAssets.maintenance.edit', handler: ({ dataset }) => run(() => openMaintenanceForm(Number(dataset.id || 0))) })
      .register({ key: 'publicAssets.maintenance.delete', handler: ({ dataset }) => run(() => deleteMaintenance(Number(dataset.id || 0))) });
  }

  function bind() {
    $('#publicAssetsSearch')?.addEventListener('input', debounce(() => run(() => { state.page = 1; readFilters(); return load(); }), 350));
    ['publicAssetsTypeFilter', 'publicAssetsAreaFilter', 'publicAssetsStatusFilter', 'publicAssetsLocatedFilter', 'publicAssetsAreaMin', 'publicAssetsAreaMax'].forEach(id => $('#' + id)?.addEventListener('change', () => run(() => { state.page = 1; readFilters(); return load(); })));
    $('#publicAssetsPageSize')?.addEventListener('change', event => run(() => { state.pageSize = Number(event.target.value || 20); state.page = 1; return load(); }));
    $('#publicAssetForm')?.addEventListener('submit', event => {
      event.preventDefault();
      run(() => save(event.currentTarget));
    });
    $('#publicAssetPhotoFile')?.addEventListener('change', previewFile);
    $('#publicAssetInventoryForm')?.addEventListener('submit', event => {
      event.preventDefault();
      run(() => saveInventory(event.currentTarget));
    });
    $('#publicAssetMaintenanceForm')?.addEventListener('submit', event => {
      event.preventDefault();
      run(() => saveMaintenance(event.currentTarget));
    });
    document.addEventListener('tenant:screen-change', event => {
      if (event.detail?.screen === 'publicAssets') run(load);
      if (event.detail?.screen === 'gis') scheduleGisLayer();
    });
  }

  function ensurePhase3InventoryFields() {
    const form = $('#publicAssetInventoryForm');
    const row = form?.querySelector('.row.g-3');
    if (!form || !row || form.elements.estimated_value) return;
    const anchor = form.elements.unit?.closest('[class*="col-"]');
    const fields = document.createElement('div');
    fields.className = 'contents';
    fields.innerHTML = '<div class="col-md-4"><label class="form-label">Giá trị</label><input name="estimated_value" type="number" min="0" step="1000" class="form-control"></div><div class="col-md-4"><label class="form-label">Ngày mua</label><input name="purchase_date" type="text" inputmode="numeric" placeholder="dd/mm/yyyy" data-vn-date="1" class="form-control"></div><div class="col-md-4"><label class="form-label">Bảo hành đến</label><input name="warranty_until" type="text" inputmode="numeric" placeholder="dd/mm/yyyy" data-vn-date="1" class="form-control"></div><div class="col-md-4"><label class="form-label">Người quản lý</label><input name="manager_name" class="form-control"></div><div class="col-md-4"><label class="form-label">Điện thoại quản lý</label><input name="manager_phone" class="form-control"></div><div class="col-md-4"><label class="form-label">Chu kỳ bảo trì</label><input name="maintenance_cycle" class="form-control" placeholder="Hàng tháng, hàng quý..."></div>';
    anchor ? anchor.after(...Array.from(fields.children)) : row.append(...Array.from(fields.children));
  }

  function ensureMaintenanceModal() {
    if ($('#publicAssetMaintenanceModal')) return;
    const wrapper = document.createElement('div');
    wrapper.innerHTML = '<div class="modal fade" id="publicAssetMaintenanceModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-lg modal-dialog-scrollable"><form class="modal-content" id="publicAssetMaintenanceForm" novalidate><div class="modal-header"><h5 class="modal-title">Lịch bảo trì tài sản</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button></div><div class="modal-body"><input type="hidden" name="id"><div class="row g-3"><div class="col-md-4"><label class="form-label">Mã bảo trì</label><input name="maintenance_code" class="form-control" readonly placeholder="Tự sinh khi lưu"></div><div class="col-md-8"><label class="form-label">Nội dung bảo trì</label><input name="title" class="form-control" required></div><div class="col-md-6"><label class="form-label">Tài sản liên quan</label><select name="inventory_item_id" class="form-select" id="publicAssetMaintenanceItemSelect"></select></div><div class="col-md-3"><label class="form-label">Ngày bảo trì</label><input name="scheduled_date" type="text" inputmode="numeric" placeholder="dd/mm/yyyy" data-vn-date="1" class="form-control" required></div><div class="col-md-3"><label class="form-label">Trạng thái</label><select name="status" class="form-select" id="publicAssetMaintenanceStatusSelect"></select></div><div class="col-md-6"><label class="form-label">Người phụ trách</label><input name="manager_name" class="form-control"></div><div class="col-md-6"><label class="form-label">Chi phí</label><input name="cost" type="number" min="0" step="1000" class="form-control"></div><div class="col-12"><label class="form-label">Ghi chú</label><textarea name="note" class="form-control" rows="3"></textarea></div></div></div><div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Hủy</button><button type="submit" class="btn btn-primary">Lưu lịch bảo trì</button></div></form></div></div>';
    document.body.appendChild(wrapper.firstElementChild);
  }

  function readFilters() {
    state.search = $('#publicAssetsSearch')?.value.trim() || '';
    state.type_id = $('#publicAssetsTypeFilter')?.value || '';
    state.area_code = $('#publicAssetsAreaFilter')?.value || '';
    state.status = $('#publicAssetsStatusFilter')?.value || '';
    state.located = $('#publicAssetsLocatedFilter')?.value || '';
    state.area_min = $('#publicAssetsAreaMin')?.value.trim() || '';
    state.area_max = $('#publicAssetsAreaMax')?.value.trim() || '';
    state.pageSize = Number($('#publicAssetsPageSize')?.value || state.pageSize || 20);
  }

  async function reset() {
    ['publicAssetsSearch', 'publicAssetsTypeFilter', 'publicAssetsAreaFilter', 'publicAssetsStatusFilter', 'publicAssetsLocatedFilter', 'publicAssetsAreaMin', 'publicAssetsAreaMax'].forEach(id => { const el = $('#' + id); if (el) el.value = ''; });
    Object.assign(state, { page: 1, search: '', type_id: '', area_code: '', status: '', located: '', area_min: '', area_max: '', sort: 'asset_code', direction: 'ASC' });
    await load();
  }

  async function catalogs() {
    if (state.catalogs) return state.catalogs;
    state.catalogs = await request(API + '/catalogs', { cacheTtl: 60000 });
    fill($('#publicAssetsTypeFilter'), state.catalogs.types, 'Tất cả');
    fill($('#publicAssetsAreaFilter'), state.catalogs.areas, 'Tất cả');
    fill($('#publicAssetsStatusFilter'), state.catalogs.statuses, 'Tất cả');
    fill($('#publicAssetTypeSelect'), state.catalogs.types, 'Chọn loại');
    fill($('#publicAssetStatusSelect'), state.catalogs.statuses, 'Chọn trạng thái');
    return state.catalogs;
  }

  async function inventoryCatalogs() {
    if (state.inventoryCatalogs) return state.inventoryCatalogs;
    state.inventoryCatalogs = await request(API + '/inventory/catalogs', { cacheTtl: 60000 });
    fill($('#publicAssetInventoryGroupSelect'), state.inventoryCatalogs.groups, 'Chọn nhóm');
    fill($('#publicAssetInventoryConditionSelect'), state.inventoryCatalogs.conditions, 'Chọn tình trạng');
    fill($('#publicAssetMaintenanceStatusSelect'), state.inventoryCatalogs.maintenance_statuses, 'Chọn trạng thái');
    return state.inventoryCatalogs;
  }

  function fill(select, items = [], first = '') {
    if (!select) return;
    const current = select.value;
    select.innerHTML = first ? `<option value="">${safe(first)}</option>` : '';
    items.forEach(item => {
      const option = document.createElement('option');
      option.value = item.value;
      option.textContent = item.category ? `${item.category} - ${item.label}` : item.label;
      select.appendChild(option);
    });
    if ([...select.options].some(option => option.value === current)) select.value = current;
  }

  async function exportPublicAssets(format) {
    const query = params();
    query.delete('page');
    query.delete('pageSize');
    query.set('type', 'public-assets');
    for (const [key, value] of [...query]) if (!value) query.delete(key);
    if (format === 'excel' || format === 'pdf') {
      if (!window.TenantAppExport) throw new Error('Chưa tải được công cụ xuất tệp.');
      return window.TenantAppExport.download('/api/reports/export-' + format + '?' + query, {
        extension: format === 'excel' ? 'xlsx' : 'pdf'
      });
    }
    if (!window.TenantAppPrint) throw new Error('Chưa tải được công cụ in.');
    const popup = window.open('', '_blank', 'width=1120,height=780');
    if (!popup) throw new Error('Vui lòng cho phép cửa sổ bật lên để in.');
    try {
      popup.document.body.textContent = 'Đang chuẩn bị bản in…';
      const report = await request('/api/reports/print?' + query, { cacheTtl: 0 });
      if (popup.closed) return;
      popup.document.open();
      popup.document.write(window.TenantAppPrint.renderHtml({ ...report, type: 'public-assets', orientation: 'landscape', paperSize: 'A4' }));
      popup.document.close();
    } catch (error) {
      if (!popup.closed) popup.close();
      throw error;
    }
  }

  function params() {
    readFilters();
    return new URLSearchParams({ page: state.page, pageSize: state.pageSize, search: state.search, type_id: state.type_id, area_code: state.area_code, status: state.status, located: state.located, area_min: state.area_min, area_max: state.area_max, sort: state.sort, direction: state.direction });
  }

  async function load() {
    if (!$('#publicAssetsScreen')) return;
    await catalogs();
    const query = params();
    const [list, dashboard, inventoryDashboard] = await Promise.all([request(API + '?' + query), request(API + '/dashboard?' + query, { cacheTtl: 15000 }), request(API + '/inventory/dashboard?' + query, { cacheTtl: 15000 })]);
    renderDashboard(dashboard, inventoryDashboard);
    renderRows(list);
    renderPager(list);
    window.TenantAppApplyAccessControls?.();
  }

  function renderDashboard(data = {}, inventory = {}) {
    const host = $('#publicAssetsMiniDashboard');
    if (!host) return;
    const metrics = data.metrics || {};
    const cards = [
      ['Tổng công trình', 'fa-building-columns', number(metrics.total_assets || 0), ''],
      ['Đang sử dụng', 'fa-circle-check', number(metrics.active_assets || 0), 'status:ACTIVE'],
      ['Đã định vị GPS', 'fa-location-dot', number(metrics.located_assets || 0), 'located:1'],
      ['Tổng diện tích khuôn viên', 'fa-ruler-combined', area(metrics.total_campus_area || 0, '0 m²'), ''],
      ['Tổng tài sản kiểm kê', 'fa-boxes-stacked', number(inventory.total_items || 0), '']
    ];
    host.innerHTML = cards.map(card => `<article class="agri-kpi-card" ${card[3] ? `data-platform-action="publicAssets.dashboard.filter" data-public-asset-filter="${card[3]}"` : ''}><span><i class="fa-solid ${card[1]}"></i></span><div><strong>${card[2]}</strong><small>${safe(card[0])}</small></div></article>`).join('') + breakdown(data.charts || {}) + inventoryBreakdown(inventory);
  }

  function breakdown(charts) {
    const areaItems = (charts.area_by_category || charts.area_by_type || []).slice(0, 4).map(row => `<span class="badge bg-light text-dark border me-1 mb-1">${safe(text(row.label, NO_DATA))}: ${area(row.campus_area)}</span>`).join('');
    const typeItems = (charts.types || []).slice(0, 4).map(row => `<span class="badge bg-light text-dark border me-1 mb-1">${safe(text(row.label, NO_DATA))}: ${number(row.value)}</span>`).join('');
    if (!areaItems && !typeItems) return '';
    return `<article class="agri-kpi-card" style="grid-column:span 2"><span><i class="fa-solid fa-chart-pie"></i></span><div><strong>Thống kê</strong><small>${areaItems || typeItems}</small></div></article>`;
  }

  function inventoryBreakdown(data = {}) {
    const groupItems = (data.by_group || []).slice(0, 4).map(row => `<span class="badge bg-light text-dark border me-1 mb-1">${safe(text(row.label, NO_DATA))}: ${number(row.value)}</span>`).join('');
    const conditionItems = (data.by_condition || []).slice(0, 4).map(row => `<span class="badge bg-light text-dark border me-1 mb-1">${safe(text(row.label, NO_DATA))}: ${number(row.value)}</span>`).join('');
    if (!groupItems && !conditionItems) return '';
    return `<article class="agri-kpi-card" style="grid-column:span 2"><span><i class="fa-solid fa-clipboard-list"></i></span><div><strong>Kiểm kê tài sản</strong><small>${groupItems || conditionItems}</small></div></article>`;
  }

  function photo(item) {
    return item.cover_photo_url
      ? imageMarkup(item.cover_photo_url, 'Ảnh công trình', 'style="width:52px;height:42px;object-fit:cover;border-radius:8px;border:1px solid #e5e7eb" loading="lazy"')
      : `<span class="d-inline-flex align-items-center justify-content-center bg-light border rounded" style="width:52px;height:42px"><i class="fa-solid ${safe(item.type_icon || 'fa-building-columns')} text-secondary"></i></span>`;
  }
  function areaHtml(item) { return `KV: ${area(item.campus_area)}<br><small class="text-muted">XD: ${area(item.building_area)}</small>`; }
  function statusBadge(item) { const tones = { ACTIVE: 'success', REPAIRING: 'warning', SUSPENDED: 'secondary', INACTIVE: 'dark' }; return `<span class="badge bg-${tones[item.status] || 'secondary'}">${safe(item.status_label || item.status)}</span>`; }

  function renderRows(data = {}) {
    const rows = data.items || [];
    const tbody = $('#publicAssetsRows');
    if (!tbody) return;
    const total = $('#publicAssetsTotalCount');
    if (total) total.textContent = `Tổng số: ${number(data.total || 0)} công trình`;
    if (!rows.length) {
      tbody.innerHTML = '<tr><td colspan="11" class="text-center text-muted py-4">Chưa có công trình phù hợp bộ lọc.</td></tr>';
      return;
    }
    tbody.innerHTML = rows.map((item, index) => {
      const actions = [`<button class="btn btn-sm btn-outline-primary" type="button" data-platform-action="publicAssets.detail" data-id="${item.id}" title="Chi tiết"><i class="fa-solid fa-eye"></i></button>`, can('update') ? `<button class="btn btn-sm btn-outline-secondary" type="button" data-platform-action="publicAssets.edit" data-id="${item.id}" title="Sửa"><i class="fa-solid fa-pen"></i></button>` : '', can('delete') ? `<button class="btn btn-sm btn-outline-danger" type="button" data-platform-action="publicAssets.delete" data-id="${item.id}" title="Xóa"><i class="fa-solid fa-trash"></i></button>` : ''].filter(Boolean).join(' ');
      const personMeta = [text(item.manager_position, ''), text(item.manager_phone, '')].filter(Boolean).join(' - ');
      return `<tr><td>${(state.page - 1) * state.pageSize + index + 1}</td><td>${photo(item)}</td><td><strong>${safe(text(item.asset_code))}</strong></td><td><div class="fw-semibold">${safe(text(item.asset_name))}</div><small class="text-muted">${safe(address(item.address))}</small></td><td>${safe(text(item.type_name))}<br><small class="text-muted">${safe(text(item.category))}</small></td><td>${safe(text(item.area_code))}</td><td>${areaHtml(item)}</td><td>${safe(text(item.managing_unit))}</td><td>${safe(text(item.manager_name))}${personMeta ? `<br><small class="text-muted">${safe(personMeta)}</small>` : ''}</td><td>${statusBadge(item)}</td><td class="text-end">${actions}</td></tr>`;
    }).join('');
    hydratePublicAssetImages(tbody);
  }

  function renderPager(data = {}) {
    const host = $('#publicAssetsPager');
    const totalPages = Number(data.totalPages || 1);
    const page = Number(data.page || state.page || 1);
    if (!host) return;
    state.page = page;
    if (totalPages <= 1) { host.innerHTML = ''; return; }
    const buttons = [`<button class="btn btn-sm btn-outline-secondary" type="button" data-platform-action="publicAssets.page" data-page="${Math.max(1, page - 1)}" ${page <= 1 ? 'disabled' : ''}>Trước</button>`];
    for (let i = Math.max(1, page - 2); i <= Math.min(totalPages, page + 2); i++) buttons.push(`<button class="btn btn-sm ${i === page ? 'btn-primary' : 'btn-outline-secondary'}" type="button" data-platform-action="publicAssets.page" data-page="${i}">${i}</button>`);
    buttons.push(`<button class="btn btn-sm btn-outline-secondary" type="button" data-platform-action="publicAssets.page" data-page="${Math.min(totalPages, page + 1)}" ${page >= totalPages ? 'disabled' : ''}>Sau</button>`);
    host.innerHTML = `<div class="d-flex gap-2 justify-content-end align-items-center mt-3">${buttons.join('')}</div>`;
  }

  function pagerAction(event) { const button = event.target.closest('[data-page]'); if (!button || button.disabled) return; run(() => { state.page = Number(button.dataset.page || 1); return load(); }); }
  function dashboardFilter(card) { if (!card) return; const [key, value] = card.dataset.publicAssetFilter.split(':'); const target = key === 'status' ? $('#publicAssetsStatusFilter') : $('#publicAssetsLocatedFilter'); if (target) target.value = value; run(() => { state.page = 1; readFilters(); return load(); }); }
  async function sortBy(field) { state.direction = state.sort === field && state.direction === 'ASC' ? 'DESC' : 'ASC'; state.sort = field; await load(); }

  async function openDetail(id) {
    await catalogs();
    const item = await request(`${API}/${id}`);
    state.current = item;
    $('#publicAssetDetailTitle') && ($('#publicAssetDetailTitle').textContent = item.asset_name || 'Chi tiết công trình');
    $('#publicAssetDetailSubtitle') && ($('#publicAssetDetailSubtitle').textContent = [item.asset_code, item.type_name, item.status_label].filter(Boolean).join(' · '));
    const body = $('#publicAssetDetailBody');
    if (body) body.innerHTML = detail(item);
    if (body) hydratePublicAssetImages(body);
    $('#publicAssetDetailEditBtn')?.classList.toggle('d-none', !can('update'));
    openModal('publicAssetDetailModal');
    if (inventoryAllowed(item)) run(() => loadInventory(item.id));
  }

  function detail(item) {
    const image = item.cover_photo_url ? imageMarkup(item.cover_photo_url, 'Ảnh công trình', 'class="img-fluid rounded border mb-3" style="max-height:260px;object-fit:cover;width:100%"') : '<div class="bg-light border rounded d-flex align-items-center justify-content-center mb-3" style="height:180px"><i class="fa-solid fa-building-columns fa-3x text-secondary"></i></div>';
    const hasGps = Number.isFinite(Number(item.latitude)) && Number.isFinite(Number(item.longitude));
    const map = hasGps ? `<iframe title="Vị trí công trình" src="https://www.openstreetmap.org/export/embed.html?bbox=${Number(item.longitude) - 0.002}%2C${Number(item.latitude) - 0.002}%2C${Number(item.longitude) + 0.002}%2C${Number(item.latitude) + 0.002}&marker=${item.latitude}%2C${item.longitude}" style="width:100%;height:260px;border:1px solid #d1d5db;border-radius:8px"></iframe>` : '<div class="text-muted border rounded p-4 text-center">Chưa có tọa độ GPS</div>';
    const field = (label, value) => `<div class="col-md-6"><strong>${safe(label)}</strong><div>${safe(text(value))}</div></div>`;
    const overview = `<div class="row g-4"><div class="col-lg-4">${image}${statusBadge(item)}</div><div class="col-lg-8"><div class="row g-3">${field('Mã công trình', item.asset_code)}${field('Loại', item.type_name)}${field('Khu vực', item.area_code)}${field('Địa chỉ', address(item.address))}${field('Diện tích khuôn viên', area(item.campus_area))}${field('Diện tích xây dựng', area(item.building_area))}${field('Năm xây dựng', year(item.construction_year))}${field('Năm đưa vào sử dụng', year(item.operation_year))}${field('GPS', gpsText(item))}${field('Đơn vị quản lý', item.managing_unit)}${field('Người quản lý', item.manager_name)}${field('Chức vụ', item.manager_position)}${field('Điện thoại', item.manager_phone)}<div class="col-12"><strong>Mô tả</strong><p>${safe(text(item.description, NO_DATA))}</p></div><div class="col-12"><strong>Ghi chú</strong><p>${safe(text(item.note, NO_DATA))}</p></div><div class="col-12"><strong>Bản đồ vị trí</strong><div class="mt-2">${map}</div></div></div></div></div>`;
    if (!inventoryAllowed(item)) return overview;
    return `<ul class="nav nav-tabs agri-tabs" role="tablist"><li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#publicAssetOverviewTab" type="button">Tổng quan</button></li><li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#publicAssetInventoryTab" type="button">Kiểm kê tài sản</button></li></ul><div class="tab-content agri-tab-content pt-3"><div id="publicAssetOverviewTab" class="tab-pane fade show active">${overview}</div><div id="publicAssetInventoryTab" class="tab-pane fade"><div id="publicAssetInventoryPanel" data-asset-id="${item.id}"><div class="text-muted py-3">Đang tải kiểm kê tài sản...</div></div></div></div>`;
  }

  function inventoryAllowed(item) { return item?.inventory_enabled !== false && item?.inventory_allowed !== false; }

  async function loadInventory(assetId) {
    await inventoryCatalogs();
    const data = await request(`${API}/${assetId}/inventory`, { cacheTtl: 1000 });
    state.inventoryItems = data.items || [];
    renderInventory(data);
  }

  function renderInventory(data = {}) {
    const host = $('#publicAssetInventoryPanel');
    if (!host) return;
    if (data.enabled === false) {
      host.innerHTML = `<div class="alert alert-light border mb-0">${safe(data.message || 'Không áp dụng kiểm kê tài sản cho loại công trình này.')}</div>`;
      return;
    }
    const summary = data.summary || {};
    const rows = data.items || [];
    const groupBadges = (summary.by_group || []).slice(0, 4).map(row => `<span class="badge bg-light text-dark border me-1 mb-1">${safe(text(row.label, NO_DATA))}: ${number(row.value)}</span>`).join('');
    const conditionBadges = (summary.by_condition || []).slice(0, 4).map(row => `<span class="badge bg-light text-dark border me-1 mb-1">${safe(text(row.label, NO_DATA))}: ${number(row.value)}</span>`).join('');
    const addButton = can('update') ? `<button type="button" class="btn btn-sm btn-success" data-platform-action="publicAssets.inventory.add"><i class="fa-solid fa-plus"></i> Thêm tài sản</button>` : '';
    const body = rows.length ? rows.map((item, index) => {
      const actions = can('update') ? `<button type="button" class="btn btn-sm btn-outline-secondary" data-platform-action="publicAssets.inventory.edit" data-id="${item.id}"><i class="fa-solid fa-pen"></i></button> <button type="button" class="btn btn-sm btn-outline-danger" data-platform-action="publicAssets.inventory.delete" data-id="${item.id}"><i class="fa-solid fa-trash"></i></button>` : '';
      return `<tr><td>${index + 1}</td><td><strong>${safe(text(item.inventory_code))}</strong></td><td>${safe(text(item.item_name))}</td><td>${safe(text(item.group_name))}</td><td>${number(item.quantity)}</td><td>${safe(text(item.unit, ''))}</td><td>${safe(text(item.condition_label || item.condition_status))}</td><td>${safe(text(item.start_use_date))}</td><td class="text-end">${actions}</td></tr>`;
    }).join('') : '<tr><td colspan="9" class="text-center text-muted py-4">Chưa có tài sản kiểm kê.</td></tr>';
    host.innerHTML = `<div class="d-flex flex-wrap justify-content-between gap-2 align-items-start mb-3"><div><div class="fw-semibold">Tổng số tài sản: ${number(summary.total_items || 0)}</div><div class="small text-muted">Tổng số lượng: ${number(summary.total_quantity || 0)}</div></div>${addButton}</div><div class="mb-3">${groupBadges}${conditionBadges}</div><div class="table-responsive"><table class="table module-table align-middle mb-0"><thead><tr><th>STT</th><th>Mã tài sản</th><th>Tên tài sản</th><th>Nhóm tài sản</th><th>Số lượng</th><th>Đơn vị tính</th><th>Tình trạng</th><th>Ngày đưa vào sử dụng</th><th class="text-end">Thao tác</th></tr></thead><tbody>${body}</tbody></table></div>`;
  }

  async function openInventoryForm(id = null) {
    if (!can('update')) return toast('Không có quyền cập nhật kiểm kê tài sản', 'warning');
    if (!state.current?.id) return toast('Chưa chọn công trình', 'warning');
    await inventoryCatalogs();
    const form = $('#publicAssetInventoryForm');
    form?.reset();
    if (!form) return;
    form.elements.public_asset_id.value = state.current.id;
    form.elements.id.value = '';
    $('#publicAssetInventoryPhotoPreview') && ($('#publicAssetInventoryPhotoPreview').innerHTML = '<span class="text-muted small">Chưa có ảnh tài sản</span>');
    if (id) {
      const item = state.inventoryItems.find(row => Number(row.id) === Number(id));
      if (!item) return toast('Không tìm thấy tài sản kiểm kê', 'warning');
      Object.keys(item).forEach(key => { if (form.elements[key]) form.elements[key].value = item[key] ?? ''; });
      form.elements.id.value = item.id;
      if (form.elements.group_id) form.elements.group_id.value = item.group_id || '';
      if (form.elements.condition_status) form.elements.condition_status.value = item.condition_status || 'IN_USE';
      if (item.photo_url && $('#publicAssetInventoryPhotoPreview')) {
        $('#publicAssetInventoryPhotoPreview').innerHTML = imageMarkup(item.photo_url, 'Ảnh tài sản', 'style="width:100%;max-height:160px;object-fit:cover"');
        hydratePublicAssetImages($('#publicAssetInventoryPhotoPreview'));
      }
    } else {
      if (form.elements.quantity) form.elements.quantity.value = '1';
      if (form.elements.condition_status) form.elements.condition_status.value = 'IN_USE';
    }
    openModal('publicAssetInventoryModal');
  }

  async function saveInventory(form) {
    if (!state.current?.id) throw new Error('Chưa chọn công trình');
    const data = Object.fromEntries(new FormData(form).entries());
    const id = data.id;
    delete data.id;
    delete data.public_asset_id;
    const item = await request(id ? `${API}/${state.current.id}/inventory/${id}` : `${API}/${state.current.id}/inventory`, { method: id ? 'PUT' : 'POST', body: data });
    const file = $('#publicAssetInventoryPhotoFile')?.files?.[0];
    if (file) await uploadInventoryPhoto(state.current.id, item.id, file);
    closeModalImmediately('publicAssetInventoryModal');
    toast('Đã lưu tài sản kiểm kê', 'success');
    await loadInventory(state.current.id);
  }

  async function uploadInventoryPhoto(assetId, itemId, file) {
    const body = new FormData();
    body.append('file', file);
    const response = await fetch(`${API}/${assetId}/inventory/${itemId}/photo`, { method: 'POST', headers: authHeaders(), body, cache: 'no-store' });
    const payload = await response.json().catch(() => null);
    if (!response.ok || payload?.ok === false || payload?.success === false) throw new Error(payload?.error?.message || payload?.message || 'Không upload được ảnh tài sản');
    return payload?.data?.item || payload?.item || null;
  }

  async function deleteInventory(id) {
    if (!can('update')) return toast('Không có quyền xóa tài sản kiểm kê', 'warning');
    if (!state.current?.id) return;
    if (!await confirmAction({ title: 'Xác nhận xóa tài sản', message: 'Xóa tài sản kiểm kê này?', confirmLabel: 'Xóa', tone: 'danger' })) return;
    await request(`${API}/${state.current.id}/inventory/${id}`, { method: 'DELETE' });
    toast('Đã xóa tài sản kiểm kê', 'success');
    await loadInventory(state.current.id);
  }

  async function openForm(id = null) {
    if (id && !can('update')) return toast('Không có quyền sửa', 'warning');
    if (!id && !can('create')) return toast('Không có quyền thêm', 'warning');
    await catalogs();
    const form = $('#publicAssetForm');
    form?.reset();
    updatePhoto(null);
    updateGps(null);
    if (id) {
      const item = await request(`${API}/${id}`);
      state.current = item;
      Object.keys(item).forEach(key => { if (form.elements[key]) form.elements[key].value = item[key] ?? ''; });
      if (form.elements.type_id) form.elements.type_id.value = item.type_id || '';
      updatePhoto(item.cover_photo_url);
      updateGps(item);
      renderFormInventoryMount(item);
    } else {
      state.current = null;
      if (form?.elements.status) form.elements.status.value = 'ACTIVE';
      renderFormInventoryMount(null);
    }
    openModal('publicAssetFormModal');
    if (id && inventoryAllowed(state.current)) run(() => loadInventory(state.current.id, '#publicAssetFormInventoryPanel'));
  }

  async function save(form) {
    const data = Object.fromEntries(new FormData(form).entries());
    delete data.asset_code;
    const id = data.id;
    const item = await request(id ? `${API}/${id}` : API, { method: id ? 'PUT' : 'POST', body: data });
    let saved = item;
    const file = $('#publicAssetPhotoFile')?.files?.[0];
    if (file) saved = await uploadPhoto(item.id, file);
    closeModal('publicAssetFormModal');
    toast('Đã lưu công trình', 'success');
    await load();
    run(refreshGisLayer);
    state.current = saved;
  }

  function authHeaders() { const headers = {}; if (window.App?.token) headers.Authorization = `Bearer ${window.App.token}`; if (window.App?.csrfToken) headers['X-CSRF-Token'] = window.App.csrfToken; return headers; }
  async function uploadPhoto(id, file) { const body = new FormData(); body.append('file', file); const response = await fetch(`${API}/${id}/photo`, { method: 'POST', headers: authHeaders(), body, cache: 'no-store' }); const payload = await response.json().catch(() => null); if (!response.ok || payload?.ok === false || payload?.success === false) throw new Error(payload?.error?.message || payload?.message || 'Không upload được ảnh'); return payload?.data?.item || payload?.item || state.current; }
  async function deletePhoto() { const id = $('#publicAssetForm')?.elements.id.value || state.current?.id; if (!id) { updatePhoto(null); return; } if (!await confirmAction({ title: 'Xác nhận xóa ảnh', message: 'Xóa ảnh công trình này?', confirmLabel: 'Xóa ảnh', tone: 'danger' })) return; const response = await fetch(`${API}/${id}/photo`, { method: 'DELETE', headers: authHeaders(), cache: 'no-store' }); const payload = await response.json().catch(() => null); if (!response.ok || payload?.ok === false || payload?.success === false) throw new Error(payload?.error?.message || payload?.message || 'Không xóa được ảnh'); state.current = payload?.data?.item || state.current; updatePhoto(null); const file = $('#publicAssetPhotoFile'); if (file) file.value = ''; await load(); toast('Đã xóa ảnh', 'success'); }
  function previewFile(event) { const file = event.target.files?.[0]; if (file) updatePhoto(URL.createObjectURL(file), true); }
  function updatePhoto(url, temp = false) { const host = $('#publicAssetPhotoPreview'); if (!host) return; host.innerHTML = url ? (temp ? `<img src="${safe(url)}" style="width:100%;max-height:180px;object-fit:cover" alt="Ảnh công trình">` : imageMarkup(url, 'Ảnh công trình', 'style="width:100%;max-height:180px;object-fit:cover"')) : '<span class="text-muted small">Chưa có ảnh công trình</span>'; if (url && !temp) hydratePublicAssetImages(host); $('#publicAssetDeletePhotoBtn')?.classList.toggle('d-none', !url || temp); if (temp) setTimeout(() => URL.revokeObjectURL(url), 5000); }
  function updateGps(item) { const host = $('#publicAssetGpsMeta'); if (!host) return; host.textContent = gpsText(item) !== EMPTY ? `Vị trí: ${gpsText(item)}` : 'Chưa có vị trí GPS'; }
  function useGps() { if (!navigator.geolocation) return toast('Thiết bị không hỗ trợ GPS', 'warning'); navigator.geolocation.getCurrentPosition(position => { const form = $('#publicAssetForm'); if (!form) return; form.elements.latitude.value = position.coords.latitude.toFixed(8); form.elements.longitude.value = position.coords.longitude.toFixed(8); form.elements.gps_accuracy.value = position.coords.accuracy ? position.coords.accuracy.toFixed(2) : ''; updateGps({ latitude: form.elements.latitude.value, longitude: form.elements.longitude.value, gps_updated_at: 'sẽ cập nhật khi lưu' }); }, error => toast(error.message || 'Không lấy được GPS', 'danger'), { enableHighAccuracy: true, timeout: 15000, maximumAge: 30000 }); }
  function pickMap() { const activate = () => { const map = window.App?.gis?.map; if (!map) return toast('Bản đồ GIS chưa sẵn sàng', 'warning'); toast('Click một điểm trên bản đồ để chọn vị trí', 'info'); map.once('click', event => { const form = $('#publicAssetForm'); if (!form) return; form.elements.latitude.value = event.latlng.lat.toFixed(8); form.elements.longitude.value = event.latlng.lng.toFixed(8); updateGps({ latitude: form.elements.latitude.value, longitude: form.elements.longitude.value, gps_updated_at: 'sẽ cập nhật khi lưu' }); window.TenantAppNavigationController?.navigate('publicAssets'); openModal('publicAssetFormModal'); }); }; closeModal('publicAssetFormModal'); window.TenantAppNavigationController?.navigate('gis'); setTimeout(activate, 700); }
  async function remove(id) { if (!can('delete')) return toast('Không có quyền xóa', 'warning'); if (!await confirmAction({ title: 'Xác nhận xóa công trình', message: 'Xóa công trình này?', confirmLabel: 'Xóa', tone: 'danger' })) return; await request(`${API}/${id}`, { method: 'DELETE' }); toast('Đã xóa công trình', 'success'); await load(); run(refreshGisLayer); }
  function wrapGisLoader() { if (window.__publicAssetsGisWrapped) return; window.__publicAssetsGisWrapped = true; const original = window.loadGisMap; if (typeof original === 'function') window.loadGisMap = async function (...args) { const result = await original.apply(this, args); scheduleGisLayer(); return result; }; }
  function scheduleGisLayer() { setTimeout(() => run(refreshGisLayer), 250); }
  async function refreshGisLayer() { const app = window.App; if (!app?.gis?.map || !window.L) return; const map = app.gis.map; if (!app.gis.publicAssetLayer) app.gis.publicAssetLayer = L.layerGroup().addTo(map); const layer = app.gis.publicAssetLayer; layer.clearLayers(); if (!can('read')) return; const data = await request(API + '/gis', { cacheTtl: 15000 }); (data.items || []).forEach(item => { const marker = L.marker([item.latitude, item.longitude], { icon: markerIcon(item) }).bindPopup(gisPopup(item), { maxWidth: 320, closeButton: true, autoPan: true }).addTo(layer); marker.on?.('popupopen', event => hydratePublicAssetImages(event.popup?.getElement?.() || document)); }); }
  function markerIcon(item) { const color = { ACTIVE: '#16a34a', REPAIRING: '#f59e0b', SUSPENDED: '#64748b', INACTIVE: '#374151' }[item.status] || '#1976d2'; return L.divIcon({ className: 'public-asset-gis-icon', html: `<span style="width:34px;height:34px;border-radius:50%;background:${color};color:#fff;display:flex;align-items:center;justify-content:center;box-shadow:0 8px 20px rgba(0,0,0,.25);border:2px solid #fff"><i class="fa-solid ${safe(item.type_icon || 'fa-building-columns')}"></i></span>`, iconSize: [34, 34], iconAnchor: [17, 17], popupAnchor: [0, -18] }); }
  function gisPopup(item) { const image = item.cover_photo_url ? imageMarkup(item.cover_photo_url, 'Ảnh công trình', 'style="width:100%;height:120px;object-fit:cover;border-radius:8px;margin-bottom:8px"') : ''; const directions = Number.isFinite(Number(item.latitude)) && Number.isFinite(Number(item.longitude)) ? `https://www.google.com/maps/dir/?api=1&destination=${encodeURIComponent(Number(item.latitude) + ',' + Number(item.longitude))}` : ''; const manager = managerSummary(item); return `<div style="min-width:240px">${image}<strong>${safe(text(item.asset_name))}</strong><div style="font-size:12px;color:#64748b;margin:4px 0">${safe(text(item.type_name))} · ${safe(text(item.status_label))}</div><div style="font-size:13px;margin-bottom:4px"><i class="fa-solid fa-location-dot"></i> ${safe(address(item.address))}</div><div style="font-size:13px;margin-bottom:4px"><i class="fa-solid fa-ruler-combined"></i> ${area(item.campus_area)}</div><div style="font-size:13px;margin-bottom:8px"><i class="fa-solid fa-building-user"></i> ${safe(manager.primary)}</div><div class="d-flex gap-2"><button type="button" class="btn btn-sm btn-primary" data-platform-action="publicAssets.detail" data-id="${safe(item.id)}">Chi tiết</button>${directions ? `<a class="btn btn-sm btn-outline-primary" target="_blank" rel="noopener" href="${directions}">Chỉ đường</a>` : ''}</div></div>`; }

  function detail(item) {
    const image = item.cover_photo_url ? imageMarkup(item.cover_photo_url, 'Ảnh công trình', 'class="img-fluid rounded border mb-3" style="max-height:260px;object-fit:cover;width:100%"') : '<div class="bg-light border rounded d-flex align-items-center justify-content-center mb-3" style="height:180px"><i class="fa-solid fa-building-columns fa-3x text-secondary"></i></div>';
    const hasGps = Number.isFinite(Number(item.latitude)) && Number.isFinite(Number(item.longitude));
    const map = hasGps ? `<iframe title="Vị trí công trình" src="https://www.openstreetmap.org/export/embed.html?bbox=${Number(item.longitude) - 0.002}%2C${Number(item.latitude) - 0.002}%2C${Number(item.longitude) + 0.002}%2C${Number(item.latitude) + 0.002}&marker=${item.latitude}%2C${item.longitude}" style="width:100%;height:260px;border:1px solid #d1d5db;border-radius:8px"></iframe>` : '<div class="text-muted border rounded p-4 text-center">Chưa có tọa độ GPS</div>';
    const field = (label, value) => `<div class="col-md-6"><strong>${safe(label)}</strong><div>${safe(text(value))}</div></div>`;
    const info = `<div class="row g-4"><div class="col-lg-4">${image}${statusBadge(item)}</div><div class="col-lg-8"><div class="row g-3">${field('Mã công trình', item.asset_code)}${field('Tên công trình', item.asset_name)}${field('Loại', item.type_name)}${field('Trạng thái', item.status_label)}${field('Khu vực', item.area_code)}${field('Địa chỉ', address(item.address))}${field('Diện tích khuôn viên', area(item.campus_area))}${field('Diện tích xây dựng', area(item.building_area))}${field('Năm xây dựng', year(item.construction_year))}${field('Năm đưa vào sử dụng', year(item.operation_year))}${field('GPS', gpsText(item))}<div class="col-12"><strong>Mô tả</strong><p>${safe(text(item.description, NO_DATA))}</p></div><div class="col-12"><strong>Bản đồ vị trí</strong><div class="mt-2">${map}</div></div></div></div></div>`;
    const management = `<div class="row g-3">${field('Đơn vị quản lý', item.managing_unit)}${field('Người phụ trách', item.manager_name)}${field('Chức vụ', item.manager_position)}${field('Điện thoại', item.manager_phone)}<div class="col-12"><strong>Ghi chú</strong><p>${safe(text(item.note, NO_DATA))}</p></div></div>`;
    const history = `<div class="row g-3">${field('Ngày tạo', dateTime(item.created_at))}${field('Cập nhật lần cuối', dateTime(item.updated_at))}</div>`;
    const inventoryTab = inventoryAllowed(item) ? '<li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#publicAssetInventoryTab" type="button">Kiểm kê tài sản</button></li>' : '';
    const inventoryPane = inventoryAllowed(item) ? `<div id="publicAssetInventoryTab" class="tab-pane fade"><div id="publicAssetInventoryPanel" data-asset-id="${item.id}"><div class="text-muted py-3">Đang tải kiểm kê tài sản...</div></div></div>` : '';
    return `<ul class="nav nav-tabs agri-tabs" role="tablist"><li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#publicAssetInfoTab" type="button">Thông tin công trình</button></li><li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#publicAssetManagementTab" type="button">Thông tin quản lý</button></li>${inventoryTab}<li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#publicAssetHistoryTab" type="button">Lịch sử cập nhật</button></li></ul><div class="tab-content agri-tab-content pt-3"><div id="publicAssetInfoTab" class="tab-pane fade show active">${info}</div><div id="publicAssetManagementTab" class="tab-pane fade">${management}</div>${inventoryPane}<div id="publicAssetHistoryTab" class="tab-pane fade">${history}</div></div>`;
  }

  async function loadInventory(assetId, hostSelector = null) {
    await inventoryCatalogs();
    const [data, maintenance] = await Promise.all([
      request(`${API}/${assetId}/inventory`, { cacheTtl: 1000 }),
      request(`${API}/${assetId}/maintenance`, { cacheTtl: 1000 }).catch(() => ({ items: [], summary: {} }))
    ]);
    state.inventoryItems = data.items || [];
    state.maintenanceItems = maintenance.items || [];
    if (hostSelector) {
      renderInventory(data, hostSelector, maintenance);
      return;
    }
    renderInventory(data, '#publicAssetInventoryPanel', maintenance);
    renderInventory(data, '#publicAssetFormInventoryPanel', maintenance);
  }

  function renderInventory(data = {}, hostSelector = '#publicAssetInventoryPanel', maintenance = {}) {
    const host = $(hostSelector);
    if (!host) return;
    if (data.enabled === false) {
      host.innerHTML = `<div class="alert alert-light border mb-0">${safe(data.message || 'Không áp dụng kiểm kê tài sản cho loại công trình này.')}</div>`;
      return;
    }
    const summary = data.summary || {};
    const rows = data.items || [];
    const groupBadges = (summary.by_group || []).slice(0, 4).map(row => `<span class="badge bg-light text-dark border me-1 mb-1">${safe(text(row.label, NO_DATA))}: ${number(row.value)}</span>`).join('');
    const conditionBadges = (summary.by_condition || []).slice(0, 4).map(row => `<span class="badge bg-light text-dark border me-1 mb-1">${safe(text(row.label, NO_DATA))}: ${number(row.value)}</span>`).join('');
    const addButton = can('update') ? `<div class="d-flex gap-2"><button type="button" class="btn btn-sm btn-success" data-platform-action="publicAssets.inventory.add"><i class="fa-solid fa-plus"></i> Thêm tài sản</button><button type="button" class="btn btn-sm btn-outline-primary" data-platform-action="publicAssets.maintenance.add"><i class="fa-solid fa-screwdriver-wrench"></i> Lên lịch bảo trì</button></div>` : '';
    const body = rows.length ? rows.map((item, index) => {
      const actions = can('update') ? `<button type="button" class="btn btn-sm btn-outline-secondary" data-platform-action="publicAssets.inventory.edit" data-id="${item.id}"><i class="fa-solid fa-pen"></i></button> <button type="button" class="btn btn-sm btn-outline-danger" data-platform-action="publicAssets.inventory.delete" data-id="${item.id}"><i class="fa-solid fa-trash"></i></button>` : '';
      return `<tr><td>${index + 1}</td><td><strong>${safe(text(item.inventory_code))}</strong></td><td>${safe(text(item.item_name))}<br><small class="text-muted">${safe(text(item.location_in_asset, ''))}</small></td><td>${safe(text(item.group_name))}</td><td>${number(item.quantity)}</td><td>${item.estimated_value ? number(item.estimated_value) : EMPTY}</td><td>${safe(text(item.condition_label || item.condition_status))}</td><td>${safe(text(item.warranty_until))}</td><td>${safe(text(item.manager_name, ''))}</td><td class="text-end">${actions}</td></tr>`;
    }).join('') : '<tr><td colspan="10" class="text-center text-muted py-4">Chưa có tài sản kiểm kê.</td></tr>';
    host.innerHTML = `<div class="d-flex flex-wrap justify-content-between gap-2 align-items-start mb-3"><div><div class="fw-semibold">Tổng số tài sản: ${number(summary.total_items || 0)}</div><div class="small text-muted">Số lượng: ${number(summary.total_quantity || 0)} · Giá trị: ${number(summary.total_value || 0)} · Sắp hết bảo hành: ${number(summary.warranty_expiring || 0)}</div></div>${addButton}</div><div class="mb-3">${groupBadges}${conditionBadges}</div><div class="table-responsive"><table class="table module-table align-middle mb-0"><thead><tr><th>STT</th><th>Mã tài sản</th><th>Tên tài sản</th><th>Nhóm</th><th>Số lượng</th><th>Giá trị</th><th>Tình trạng</th><th>Bảo hành</th><th>Người quản lý</th><th class="text-end">Thao tác</th></tr></thead><tbody>${body}</tbody></table></div>${renderMaintenance(maintenance)}`;
  }

  function renderMaintenance(data = {}) {
    const rows = data.items || [];
    const summary = data.summary || {};
    const body = rows.length ? rows.map((item, index) => {
      const tone = item.is_overdue ? 'danger' : ({ DONE: 'success', CANCELLED: 'secondary', SCHEDULED: 'warning' }[item.status] || 'secondary');
      const target = [item.inventory_code, item.item_name].filter(Boolean).join(' - ');
      const actions = can('update') ? `<button type="button" class="btn btn-sm btn-outline-secondary" data-platform-action="publicAssets.maintenance.edit" data-id="${item.id}"><i class="fa-solid fa-pen"></i></button> <button type="button" class="btn btn-sm btn-outline-danger" data-platform-action="publicAssets.maintenance.delete" data-id="${item.id}"><i class="fa-solid fa-trash"></i></button>` : '';
      return `<tr><td>${index + 1}</td><td><strong>${safe(text(item.maintenance_code))}</strong></td><td>${safe(text(item.title))}<br><small class="text-muted">${safe(text(target, 'Toàn bộ công trình'))}</small></td><td>${safe(text(item.scheduled_date))}</td><td><span class="badge bg-${tone}">${safe(text(item.status_label))}</span></td><td>${safe(text(item.manager_name, ''))}</td><td>${item.cost ? number(item.cost) : EMPTY}</td><td class="text-end">${actions}</td></tr>`;
    }).join('') : '<tr><td colspan="8" class="text-center text-muted py-4">Chưa có lịch bảo trì.</td></tr>';
    return `<div class="mt-4"><div class="d-flex flex-wrap justify-content-between gap-2 align-items-center mb-2"><div><div class="fw-semibold">Lịch bảo trì</div><div class="small text-muted">Tổng: ${number(summary.total || 0)} · Đến hạn: ${number(summary.scheduled || 0)} · Quá hạn: ${number(summary.overdue || 0)} · Hoàn thành: ${number(summary.done || 0)}</div></div></div><div class="table-responsive"><table class="table module-table align-middle mb-0"><thead><tr><th>STT</th><th>Mã</th><th>Nội dung</th><th>Ngày</th><th>Trạng thái</th><th>Phụ trách</th><th>Chi phí</th><th class="text-end">Thao tác</th></tr></thead><tbody>${body}</tbody></table></div></div>`;
  }

  async function openMaintenanceForm(id = null) {
    if (!can('update')) return toast('Không có quyền cập nhật lịch bảo trì', 'warning');
    if (!state.current?.id) return toast('Chưa chọn công trình', 'warning');
    await inventoryCatalogs();
    fill($('#publicAssetMaintenanceItemSelect'), state.inventoryItems.map(item => ({ value: String(item.id), label: `${item.inventory_code} - ${item.item_name}` })), 'Toàn bộ công trình');
    const form = $('#publicAssetMaintenanceForm');
    form?.reset();
    if (!form) return;
    form.elements.id.value = '';
    if (form.elements.status) form.elements.status.value = 'SCHEDULED';
    if (id) {
      const item = state.maintenanceItems.find(row => Number(row.id) === Number(id));
      if (!item) return toast('Không tìm thấy lịch bảo trì', 'warning');
      Object.keys(item).forEach(key => { if (form.elements[key]) form.elements[key].value = item[key] ?? ''; });
      form.elements.id.value = item.id;
      if (form.elements.inventory_item_id) form.elements.inventory_item_id.value = item.inventory_item_id || '';
      if (form.elements.status) form.elements.status.value = item.status || 'SCHEDULED';
    }
    openModal('publicAssetMaintenanceModal');
  }

  async function saveMaintenance(form) {
    if (!state.current?.id) throw new Error('Chưa chọn công trình');
    const data = Object.fromEntries(new FormData(form).entries());
    const id = data.id;
    delete data.id;
    await request(id ? `${API}/${state.current.id}/maintenance/${id}` : `${API}/${state.current.id}/maintenance`, { method: id ? 'PUT' : 'POST', body: data });
    closeModalImmediately('publicAssetMaintenanceModal');
    toast('Đã lưu lịch bảo trì', 'success');
    await loadInventory(state.current.id);
  }

  async function deleteMaintenance(id) {
    if (!can('update')) return toast('Không có quyền xóa lịch bảo trì', 'warning');
    if (!state.current?.id) return;
    if (!await confirmAction({ title: 'Xác nhận xóa lịch bảo trì', message: 'Xóa lịch bảo trì này?', confirmLabel: 'Xóa', tone: 'danger' })) return;
    await request(`${API}/${state.current.id}/maintenance/${id}`, { method: 'DELETE' });
    toast('Đã xóa lịch bảo trì', 'success');
    await loadInventory(state.current.id);
  }

  function renderFormInventoryMount(item) {
    const body = $('#publicAssetFormModal .modal-body');
    if (!body) return;
    let mount = $('#publicAssetFormInventoryMount');
    if (!mount) {
      mount = document.createElement('div');
      mount.id = 'publicAssetFormInventoryMount';
      mount.className = 'mt-4';
      body.appendChild(mount);
    }
    if (!item?.id) {
      mount.innerHTML = '<div class="alert alert-light border mb-0">Vui lòng lưu công trình trước khi thực hiện kiểm kê tài sản.</div>';
      return;
    }
    if (!inventoryAllowed(item)) {
      mount.innerHTML = '';
      return;
    }
    mount.innerHTML = `<ul class="nav nav-tabs agri-tabs" role="tablist"><li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#publicAssetFormInventoryTab" type="button">Kiểm kê tài sản</button></li><li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#publicAssetFormHistoryTab" type="button">Lịch sử cập nhật</button></li></ul><div class="tab-content agri-tab-content pt-3"><div id="publicAssetFormInventoryTab" class="tab-pane fade show active"><div id="publicAssetFormInventoryPanel" data-asset-id="${item.id}"><div class="text-muted py-3">Đang tải kiểm kê tài sản...</div></div></div><div id="publicAssetFormHistoryTab" class="tab-pane fade"><div class="row g-3"><div class="col-md-6"><strong>Ngày tạo</strong><div>${safe(dateTime(item.created_at))}</div></div><div class="col-md-6"><strong>Cập nhật lần cuối</strong><div>${safe(dateTime(item.updated_at))}</div></div></div></div></div>`;
  }

  window.loadPublicAssets = load;
  window.openPublicAssetDetail = id => run(() => openDetail(id));
  window.openPublicAssetForm = id => run(() => openForm(id));
  window.refreshPublicAssetGisLayer = () => run(refreshGisLayer);
  document.readyState === 'loading' ? document.addEventListener('DOMContentLoaded', init) : init();
})();
