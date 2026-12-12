(() => {
  function labelForScreen(screen) {
    return window.TenantAppPlatform?.modules?.get(screen)?.label || 'Dashboard';
  }
  function currentScreen() {
    return window.TenantAppPlatform?.navigation?.current?.()?.screenId || window.App?.screen || document.querySelector('.screen.active')?.id?.replace(/Screen$/, '') || 'dashboard';
  }
  const charts = {};
  function registerModal(id) {
    const modal = document.querySelector('#' + id);
    const service = window.TenantAppPlatform?.modals;
    if (modal && service?.registerBootstrap) service.registerBootstrap(id, '#' + id);
    return modal;
  }
  function openModal(id) {
    const service = window.TenantAppPlatform?.modals;
    if (service?.open && service.open(id)) return;
    window.bootstrap?.Modal?.getOrCreateInstance?.(document.querySelector('#' + id))?.show();
  }
  function closeModal(id) {
    const service = window.TenantAppPlatform?.modals;
    if (service?.close && service.close(id)) return;
    window.bootstrap?.Modal?.getOrCreateInstance?.(document.querySelector('#' + id))?.hide();
  }
  function confirmAction(options) {
    const dialog = window.TenantAppPlatform?.confirmDialog;
    if (dialog?.ask) return dialog.ask(options);
    return Promise.resolve(typeof window.confirm === 'function' ? window.confirm(options.message || 'Xác nhận thao tác?') : false);
  }

  document.addEventListener('DOMContentLoaded', () => {
    document.body.classList.add(localStorage.getItem(tenantStorageKey('theme')) || 'theme-light');
    enhanceShell();
    injectScreens();
    renderRoleAwareMenu();
  });
  document.addEventListener('tenant:auth-state', event => {
    if (!event.detail?.authenticated) return;
    enhanceShell();
    renderRoleAwareMenu();
  });

  function cleanDuplicateHeaders(screen) {
    const label = labelForScreen(screen || currentScreen());
    const title = document.querySelector('#screenTitle');
    const breadcrumb = document.querySelector('#breadcrumbTrail');
    if (title) title.textContent = label;
    if (breadcrumb) breadcrumb.textContent = 'Trang chủ / ' + label;
    document.querySelectorAll('.topbar-title-block small:not(#breadcrumbTrail), .topbar-title-block .text-muted:not(#breadcrumbTrail), .topbar > div:first-of-type small:not(#breadcrumbTrail), .topbar > div:first-of-type .text-muted:not(#breadcrumbTrail)').forEach(el => el.remove());
    document.querySelectorAll('.dashboard-hero-row, .module-page-head > div, .person-page-head > div, .report-page-head').forEach(el => el.remove());
  }

  function enhanceShell() {
    const nav = document.querySelector('.sidebar .nav');
    if (nav && !nav.dataset.adminPanel) {
      nav.dataset.adminPanel = '1';
    }
    const topbar = document.querySelector('.topbar');
    cleanDuplicateHeaders(currentScreen());
    if (topbar && !document.querySelector('#breadcrumbTrail')) {
      topbar.querySelector('div:nth-of-type(1)')?.insertAdjacentHTML('beforeend', '<nav id="breadcrumbTrail" class="breadcrumb-trail">Trang chủ / Dashboard</nav>');
      topbar.querySelector('.ms-auto')?.insertAdjacentHTML('beforebegin', '<button id="themeToggle" class="btn btn-outline-secondary btn-sm ms-auto" type="button" data-platform-action="admin.theme.toggle"><i class="fa-solid fa-circle-half-stroke"></i></button>');
    }
  }

  function injectScreens() {
    const main = document.querySelector('.main-area');
    if (!main || document.querySelector('#movementsScreen')) return;
    main.insertAdjacentHTML('beforeend', `
      <section id="temporaryResidenceScreen" class="screen"><div class="admin-heading"><div><h3>Tạm trú</h3><p>Danh sách nhân khẩu có trạng thái cư trú tạm trú.</p></div><button id="temporaryHouseholdRegister" class="btn btn-primary" type="button" data-platform-action="admin.temporary.register">+ Tạm trú cả hộ</button></div><div class="btn-group mb-3" role="group" aria-label="Chế độ xem tạm trú"><button id="temporaryByCitizen" class="btn btn-primary" type="button" data-platform-action="admin.temporary.view" data-view="citizen">Theo nhân khẩu</button><button id="temporaryByHousehold" class="btn btn-outline-primary" type="button" data-platform-action="admin.temporary.view" data-view="household">Theo hộ</button></div><div id="temporaryResidenceRows" class="content-card table-responsive"></div></section>
      <section id="temporaryAbsenceScreen" class="screen"><div class="admin-heading"><div><h3>Tạm vắng</h3></div></div><div id="temporaryAbsenceRows" class="content-card table-responsive"></div></section>
      <section id="movementsScreen" class="screen"><div class="toolbar"><input id="movementSearch" class="form-control" placeholder="Tìm nhân khẩu, CCCD, mã hộ, lý do"><select id="movementType" class="form-select w-auto"><option value="">Tất cả biến động</option><option value="BIRTH">Sinh</option><option value="DEATH">Tử</option><option value="MOVE_IN">Chuyển đến</option><option value="MOVE_OUT">Chuyển đi</option><option value="TEMPORARY_RESIDENCE">Tạm trú</option><option value="TEMPORARY_ABSENCE">Tạm vắng</option></select><button id="movementAddBtn" class="btn btn-primary" data-platform-action="admin.movement.add"><i class="fa-solid fa-plus"></i> Thêm biến động</button></div><div class="content-card table-responsive"><table class="table table-hover data-table mb-0"><thead><tr><th>Ngày</th><th>Loại</th><th>Nhân khẩu</th><th>CCCD</th><th>Mã hộ</th><th>Lý do</th><th></th></tr></thead><tbody id="movementRows"></tbody></table></div><div id="movementPager" class="pager"></div></section>
      <section id="exportExcelScreen" class="screen"><div class="admin-heading"><div><h3>Export Excel</h3><p>Xuất dữ liệu báo cáo, hộ dân và nhân khẩu ra Excel.</p></div></div><div class="content-card action-grid"><button class="btn btn-success" data-platform-action="admin.report.export" data-report-type="summary"><i class="fa-solid fa-file-excel"></i> Báo cáo tổng hợp</button><button class="btn btn-success" data-platform-action="admin.report.export" data-report-type="household"><i class="fa-solid fa-file-excel"></i> Danh sách hộ dân</button><button class="btn btn-success" data-platform-action="admin.report.export" data-report-type="population"><i class="fa-solid fa-file-excel"></i> Danh sách nhân khẩu</button></div></section>
      <section id="printFormsScreen" class="screen"><div class="admin-heading"><div><h3>In biểu mẫu</h3><p>In nhanh các biểu mẫu hành chính khổ A4.</p></div></div><div class="content-card action-grid"><button class="btn btn-outline-secondary" data-platform-action="admin.report.print" data-report-type="summary"><i class="fa-solid fa-print"></i> Báo cáo thống kê</button><button class="btn btn-outline-secondary" data-platform-action="admin.report.print" data-report-type="household"><i class="fa-solid fa-print"></i> Danh sách hộ</button><button class="btn btn-outline-secondary" data-platform-action="admin.report.print" data-report-type="population"><i class="fa-solid fa-print"></i> Danh sách nhân khẩu</button></div></section>
      <section id="permissionsScreen" class="screen"><div class="admin-heading"><div><h3>Phân quyền</h3><p>Thiết lập quyền theo vai trò, module và thao tác.</p></div><button id="permissionSaveBtn" class="btn btn-primary" data-platform-action="admin.permissions.save">Lưu phân quyền</button></div><div id="permissionMatrix" class="content-card table-responsive"></div></section>
      <section id="settingsScreen" class="screen"><form id="settingsForm" class="content-card"><div class="row g-3"><div class="col-md-6"><label class="form-label">Tên hệ thống</label><input name="systemName" class="form-control"></div><div class="col-md-6"><label class="form-label">Logo URL</label><input name="logoUrl" class="form-control"></div><div class="col-md-6"><label class="form-label">Ảnh nền URL</label><input name="backgroundUrl" class="form-control"></div><div class="col-md-6"><label class="form-label">Thông tin thôn</label><input name="hamletName" class="form-control"></div><div class="col-md-6"><label class="form-label">Thông tin xã</label><input name="communeName" class="form-control"></div><div class="col-md-6"><label class="form-label">Đơn vị</label><input name="unitName" class="form-control"></div><div class="col-md-4"><label class="form-label">Số điện thoại</label><input name="phone" class="form-control"></div><div class="col-md-4"><label class="form-label">Email</label><input name="email" type="email" class="form-control"></div><div class="col-md-4"><label class="form-label">Người ký báo cáo</label><input name="reportSigner" class="form-control"></div><div class="col-12"><label class="form-label">Địa chỉ</label><input name="address" class="form-control"></div><div class="col-12 text-end"><button class="btn btn-primary" type="submit">Lưu cấu hình</button></div></div></form></section>

      <section id="appearanceScreen" class="screen"><form id="appearanceForm" class="content-card"><div class="admin-heading"><div><h3>Cấu hình giao diện</h3><p>Quản lý logo, ảnh nền, nội dung giới thiệu và thông tin hiển thị trên trang đăng nhập.</p></div><button class="btn btn-primary" type="submit"><i class="fa-solid fa-floppy-disk"></i> Lưu cấu hình</button></div><div class="row g-4"><div class="col-lg-4"><h4 class="section-title">Logo</h4><div id="appearanceLogoPreview" class="appearance-media-preview mb-2"><span class="text-muted">Logo mặc định</span></div><input name="logoUrl" class="form-control mb-2" placeholder="Logo URL"><input id="appearanceLogoFile" type="file" class="form-control mb-2" accept=".png,.jpg,.jpeg,.svg,.webp,image/png,image/jpeg,image/svg+xml,image/webp"><div class="d-flex gap-2 flex-wrap"><button class="btn btn-outline-primary btn-sm" type="button" data-platform-action="admin.appearance.upload" data-appearance-upload="logo">Tải logo</button><button class="btn btn-outline-danger btn-sm" type="button" data-platform-action="admin.appearance.clear" data-appearance-field="logoUrl">Xóa logo</button><button class="btn btn-outline-secondary btn-sm" type="button" data-platform-action="admin.appearance.default" data-appearance-field="logoUrl">Mặc định</button></div></div><div class="col-lg-8"><h4 class="section-title">Ảnh nền</h4><div id="appearanceBackgroundPreview" class="appearance-background-list mb-2"></div><input name="backgroundImages" class="form-control mb-2" placeholder="URL ảnh nền"><input id="appearanceBackgroundFiles" type="file" class="form-control mb-2" accept=".png,.jpg,.jpeg,.svg,.webp,image/png,image/jpeg,image/svg+xml,image/webp"><div class="row g-2"><div class="col-sm-4"><label class="form-label">Thời gian chuyển ảnh (ms)</label><input name="backgroundInterval" type="number" min="2500" step="500" class="form-control" value="6000"></div><div class="col-sm-8 d-flex align-items-end gap-2 flex-wrap"><button class="btn btn-outline-primary btn-sm" type="button" data-platform-action="admin.appearance.upload" data-appearance-upload="background">Tải ảnh nền</button><button class="btn btn-outline-danger btn-sm" type="button" data-platform-action="admin.appearance.clear" data-appearance-field="backgroundImages">Xóa ảnh nền</button><button class="btn btn-outline-secondary btn-sm" type="button" data-platform-action="admin.appearance.default" data-appearance-field="backgroundImages">Dùng mặc định</button></div></div></div><div class="col-12"><h4 class="section-title">Thông tin hệ thống</h4><div class="row g-3"><div class="col-md-4"><label class="form-label">Tên hệ thống</label><input name="systemName" class="form-control"></div><div class="col-md-4"><label class="form-label">Tên thôn</label><input name="hamletName" class="form-control"></div><div class="col-md-4"><label class="form-label">Tên xã</label><input name="communeName" class="form-control"></div><div class="col-md-8"><label class="form-label">Khẩu hiệu</label><input name="slogan" class="form-control"></div><div class="col-md-4"><label class="form-label">Phiên bản phần mềm</label><input name="softwareVersion" class="form-control"></div><div class="col-md-6"><label class="form-label">Địa chỉ</label><input name="address" class="form-control"></div><div class="col-md-3"><label class="form-label">Điện thoại</label><input name="phone" class="form-control"></div><div class="col-md-3"><label class="form-label">Email</label><input name="email" type="email" class="form-control"></div><div class="col-md-6"><label class="form-label">Website</label><input name="website" class="form-control"></div><div class="col-md-6"><label class="form-label">Copyright</label><input name="copyright" class="form-control"></div></div></div><div class="col-12"><h4 class="section-title">Giới thiệu</h4><div class="row g-3"><div class="col-md-6"><label class="form-label">Tiêu đề giới thiệu</label><input name="introTitle" class="form-control"></div><div class="col-md-6"><label class="form-label">Tiêu đề lịch sử</label><input name="historyTitle" class="form-control"></div><div class="col-12"><label class="form-label">Ảnh minh họa</label><div id="appearanceIntroPreview" class="appearance-media-preview mb-2"><span class="text-muted">Chưa chọn ảnh</span></div><input name="introImageUrl" class="form-control mb-2" placeholder="URL ảnh minh họa"><input id="appearanceIntroFile" type="file" class="form-control mb-2" accept=".png,.jpg,.jpeg,.svg,.webp,image/png,image/jpeg,image/svg+xml,image/webp"><div class="d-flex gap-2 flex-wrap"><button class="btn btn-outline-primary btn-sm" type="button" data-platform-action="admin.appearance.upload" data-appearance-upload="intro">Tải ảnh minh họa</button><button class="btn btn-outline-danger btn-sm" type="button" data-platform-action="admin.appearance.clear" data-appearance-field="introImageUrl">Xóa ảnh</button></div></div><div class="col-12"><label class="form-label">Lịch sử hình thành</label><div class="rich-toolbar"><button class="btn btn-light btn-sm" type="button" data-platform-action="admin.rich.command" data-rich-command="bold"><i class="fa-solid fa-bold"></i></button><button class="btn btn-light btn-sm" type="button" data-platform-action="admin.rich.command" data-rich-command="italic"><i class="fa-solid fa-italic"></i></button><button class="btn btn-light btn-sm" type="button" data-platform-action="admin.rich.command" data-rich-command="insertUnorderedList"><i class="fa-solid fa-list-ul"></i></button></div><div id="hamletHistoryEditor" class="rich-editor" contenteditable="true" data-rich-target="hamletHistory"></div><textarea name="hamletHistory" class="d-none"></textarea></div><div class="col-12"><label class="form-label">Nội dung giới thiệu bổ sung</label><div id="introductionEditor" class="rich-editor" contenteditable="true" data-rich-target="introduction"></div><textarea name="introduction" class="d-none"></textarea></div></div></div></div></form></section>
      <section id="restoreScreen" class="screen"><form id="restoreForm" class="content-card"><label class="form-label">Chọn file SQL cần khôi phục</label><input name="file" type="file" class="form-control mb-3" accept=".sql"><label class="form-label">Hoặc dán nội dung SQL</label><textarea name="sql" class="form-control font-monospace" rows="14"></textarea><div class="text-end mt-3"><button class="btn btn-danger" type="submit"><i class="fa-solid fa-rotate-left"></i> Khôi phục dữ liệu</button></div></form></section>
      <div class="modal fade" id="movementModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-lg"><form id="movementForm" class="modal-content"><div class="modal-header"><h5 class="modal-title">Biến động nhân khẩu</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button></div><div class="modal-body"><input type="hidden" name="id"><input type="hidden" name="citizenId"><div class="row g-3"><div class="col-md-4 position-relative"><label class="form-label" for="movementCitizenSearch">Nh&#226;n kh&#7849;u</label><input id="movementCitizenSearch" class="form-control" autocomplete="off" placeholder="T&#236;m h&#7885; t&#234;n, m&#227; NK, CCCD..." required><div id="movementCitizenSuggestions" class="list-group position-absolute w-100 shadow d-none" style="z-index:1060;max-height:260px;overflow:auto"></div><div id="movementCitizenSelected" class="form-text"></div></div><div class="col-md-4"><label class="form-label">Loại biến động</label><select name="type" class="form-select"><option value="BIRTH">Sinh</option><option value="DEATH">Tử</option><option value="MOVE_IN">Chuyển đến</option><option value="MOVE_OUT">Chuyển đi</option><option value="TEMPORARY_RESIDENCE">Tạm trú</option><option value="TEMPORARY_ABSENCE">Tạm vắng</option><option value="OTHER">Khác</option></select></div><div class="col-md-4"><label class="form-label">Ngày hiệu lực</label><input name="effectiveDate" type="text" inputmode="numeric" placeholder="dd/mm/yyyy" data-vn-date="1" class="form-control" required></div><div class="col-md-6"><label class="form-label">Từ địa chỉ</label><input name="fromAddress" class="form-control"></div><div class="col-md-6"><label class="form-label">Đến địa chỉ</label><input name="toAddress" class="form-control"></div><div class="col-md-6"><label class="form-label">Số giấy tờ</label><input name="documentNumber" class="form-control"></div><div class="col-md-6"><label class="form-label">Lý do</label><input name="reason" class="form-control"></div><div class="col-12"><label class="form-label">Ghi chú</label><textarea name="note" class="form-control" rows="2"></textarea></div></div></div><div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Hủy</button><button class="btn btn-primary" type="submit">Lưu</button></div></form></div></div>`);
    App.movements = { page: 1, pageSize: 20, search: '', type: '' };
    registerModal('movementModal');
    registerMovementPlatformActions();
    document.querySelector('#movementSearch').addEventListener('input', debounce(() => { App.movements.search = document.querySelector('#movementSearch').value.trim(); App.movements.page = 1; loadMovements(); }, 350));
    document.querySelector('#movementType').addEventListener('change', () => { App.movements.type = document.querySelector('#movementType').value; App.movements.page = 1; loadMovements(); });
    document.querySelector('#movementForm').addEventListener('submit', saveMovement);
    bindMovementCitizenPicker();
    bindTemporaryHouseholdUi();
    document.querySelector('#settingsForm').addEventListener('submit', saveSettings);
    document.querySelector('#appearanceForm').addEventListener('submit', saveAppearanceSettings);
    bindAppearanceControls();
    document.querySelector('#restoreForm').addEventListener('submit', restoreSql);
  }

  function loadAdminScreen(screen) {
    cleanDuplicateHeaders(screen);
    if (screen && typeof window.TenantAppCanAccess === 'function' && !window.TenantAppCanAccess(screen, 'read')) {
      const host = document.querySelector('#' + screen + 'Screen');
      if (host && !host.dataset.accessDeniedRendered) {
        host.dataset.accessDeniedRendered = '1';
        const target = host.querySelector('tbody, [id$="Rows"], .content-card') || host;
        if (target.tagName === 'TBODY') target.innerHTML = '<tr><td colspan="12" class="text-center text-muted py-4">Bạn không có quyền truy cập</td></tr>';
        else target.innerHTML = '<div class="empty-state text-muted py-4 text-center">Bạn không có quyền truy cập</div>';
      }
      return;
    }
    if (screen === 'temporaryResidence') loadTemporaryResidenceView();
    if (screen === 'temporaryAbsence') loadPresenceList('AWAY', '#temporaryAbsenceRows');
    if (screen === 'movements') loadMovements();
    if (screen === 'permissions') loadPermissions();
    if (screen === 'settings') loadSettings();
    if (screen === 'appearance') loadAppearanceSettings();
  }

  window.loadTemporaryResidence = () => loadTemporaryResidenceView();
  window.loadTemporaryAbsence = () => loadPresenceList('AWAY', '#temporaryAbsenceRows');
  window.loadMovements = loadMovements;
  window.loadPermissions = loadPermissions;
  window.loadSettings = loadSettings;
  window.loadAppearanceSettings = loadAppearanceSettings;
  document.addEventListener('tenant:screen-change', event => loadAdminScreen(event.detail?.screen));

  function registerMovementPlatformActions() {
    const actions = window.TenantAppPlatform && window.TenantAppPlatform.actions;
    if (!actions || typeof actions.register !== 'function') return;
    actions.register('movements.edit', context => window.openMovementForm(Number(context.dataset.id || context.dataset.movementId || 0)));
    actions.register('movements.delete', context => window.deleteMovement(Number(context.dataset.id || context.dataset.movementId || 0)));
    actions.register('persons.detail', context => openPersonDetailAction(Number(context.dataset.id || context.dataset.personId || 0)));
    actions.register('persons.edit', context => openPersonEditAction(Number(context.dataset.id || context.dataset.personId || 0)));
    actions.register('persons.delete', context => deletePersonAction(Number(context.dataset.id || context.dataset.personId || 0)));
    actions.register('admin.theme.toggle', () => toggleTheme());
    actions.register('admin.movement.add', () => window.openMovementForm());
    actions.register('admin.movement.selectCitizen', context => selectMovementCitizen(context.dataset || {}));
    actions.register('admin.temporary.register', () => openTemporaryHouseholdDialog('register'));
    actions.register('admin.temporary.view', context => setTemporaryResidenceView(context.dataset.view));
    actions.register('admin.temporary.members', context => document.querySelector(`[data-temporary-members="${Number(context.dataset.householdId || 0)}"]`)?.classList.toggle('d-none'));
    actions.register('admin.temporary.extend', context => openTemporaryHouseholdDialog('extend', Number(context.dataset.householdId || 0)));
    actions.register('admin.temporary.edit', context => openTemporaryHouseholdDialog('register', Number(context.dataset.householdId || 0)));
    actions.register('admin.temporary.searchHouseholds', () => searchTemporaryHouseholds());
    actions.register('admin.temporary.selectAll', () => document.querySelectorAll('#temporaryHouseholdForm [name="citizen_ids[]"]').forEach(box => box.checked = true));
    actions.register('admin.temporary.selectNone', () => document.querySelectorAll('#temporaryHouseholdForm [name="citizen_ids[]"]').forEach(box => box.checked = false));
    actions.register('admin.temporary.preview', () => previewTemporaryHousehold());
    actions.register('admin.permissions.save', () => savePermissions());
    actions.register('admin.report.export', context => downloadAdminReport(context.dataset.reportType || context.dataset.export));
    actions.register('admin.report.print', context => printAdminReport(context.dataset.reportType || context.dataset.print));
    actions.register('admin.rich.command', context => {
      document.execCommand(context.dataset.richCommand, false, null);
      syncRichEditors();
    });
    actions.register('admin.appearance.upload', context => uploadAppearanceMedia(context.dataset.appearanceUpload));
    actions.register('admin.appearance.clear', context => clearAppearanceField(context.dataset.appearanceField || context.dataset.appearanceClear, true));
    actions.register('admin.appearance.default', context => clearAppearanceField(context.dataset.appearanceField || context.dataset.appearanceDefault, false));
    if (typeof actions.bind === 'function') actions.bind(document);
  }

  function openPersonDetailAction(id) {
    if (!id) return;
    if (typeof window.showPerson === 'function') {
      window.showPerson(id);
      return;
    }
    const navigation = window.TenantAppPlatform && window.TenantAppPlatform.navigation;
    if (navigation && typeof navigation.navigate === 'function') {
      navigation.navigate({ screenId: 'persons', moduleKey: 'persons', action: 'detail', params: { id } });
    }
  }

  function openPersonEditAction(id) {
    if (!id) return;
    if (typeof window.openPersonForm === 'function') {
      window.openPersonForm(id);
      return;
    }
    const navigation = window.TenantAppPlatform && window.TenantAppPlatform.navigation;
    if (navigation && typeof navigation.navigate === 'function') {
      navigation.navigate({ screenId: 'persons', moduleKey: 'persons', action: 'edit', params: { id } });
    }
  }

  async function deletePersonAction(id) {
    if (!id) return;
    if (typeof window.deletePerson === 'function') {
      await window.deletePerson(id);
    }
  }

  function canCitizen(action) {
    return typeof window.TenantAppCanAccess !== 'function' || window.TenantAppCanAccess('citizen', action) || window.TenantAppCanAccess('persons', action);
  }

  function formatChartPercent(value, total) {
    if (!total) return '0%';
    return (value * 100 / total).toLocaleString('vi-VN', { minimumFractionDigits: 1, maximumFractionDigits: 1 }) + '%';
  }

  const percentLabelPlugin = {
    id: 'percentLabelPlugin',
    afterDatasetsDraw(chart) {
      const dataset = chart.data.datasets[0];
      const values = (dataset?.data || []).map(v => Number(v || 0));
      const total = values.reduce((sum, value) => sum + value, 0);
      if (!total) return;
      const { ctx } = chart;
      ctx.save();
      ctx.font = '700 13px "Segoe UI", Roboto, Arial, "Noto Sans", sans-serif';
      ctx.textAlign = 'center';
      ctx.textBaseline = 'middle';
      const meta = chart.getDatasetMeta(0);
      meta.data.forEach((element, index) => {
        const value = values[index] || 0;
        if (!value) return;
        const label = formatChartPercent(value, total);
        let point;
        if (chart.config.type === 'doughnut') {
          point = element.tooltipPosition();
          ctx.fillStyle = '#fff';
          ctx.strokeStyle = 'rgba(15,23,42,.45)';
          ctx.lineWidth = 3;
          ctx.strokeText(label, point.x, point.y);
          ctx.fillText(label, point.x, point.y);
        } else {
          point = element.tooltipPosition();
          ctx.fillStyle = '#0f172a';
          ctx.fillText(label, point.x, Math.max(14, point.y - 12));
        }
      });
      ctx.restore();
    }
  };

  window.renderChart = function renderChart(selector, items) {
    const canvasId = selector.replace('#', '') + 'Canvas';
    const host = document.querySelector(selector);
    if (!host) return;
    const normalized = (items || []).map(i => ({ label: i.label || 'Khác', value: Number(i.value || 0) }));
    host.innerHTML = '<canvas id="' + canvasId + '" height="180"></canvas>';
    if (!window.Chart) {
      if (typeof window.loadScriptOnce === 'function') {
        window.loadScriptOnce('/assets/vendor/chartjs/chart.umd.min.js', () => Boolean(window.Chart)).then(() => renderChart(selector, items)).catch(() => {});
      }
      return;
    }
    charts[canvasId]?.destroy();
    const isDoughnut = selector.includes('gender') || selector.includes('household') || selector.includes('residency');
    charts[canvasId] = new Chart(document.getElementById(canvasId), {
      type: isDoughnut ? 'doughnut' : 'bar',
      data: {
        labels: normalized.map(i => i.label),
        datasets: [{
          data: normalized.map(i => i.value),
          backgroundColor: ['#2563eb','#16a34a','#f59e0b','#dc2626','#7c3aed','#0891b2']
        }]
      },
      plugins: [percentLabelPlugin],
      options: {
        responsive: true,
        cutout: isDoughnut ? '45%' : undefined,
        plugins: {
          legend: { position: 'bottom' },
          tooltip: {
            callbacks: {
              label(context) {
                const values = context.dataset.data.map(v => Number(v || 0));
                const total = values.reduce((sum, value) => sum + value, 0) || 1;
                const value = Number(context.raw || 0);
                return context.label + ': ' + value.toLocaleString('vi-VN') + ' (' + Math.round(value * 100 / total) + '%)';
              }
            }
          }
        },
        scales: isDoughnut ? {} : { y: { beginAtZero: true } }
      }
    });
  };

  const oldLoadDashboard = window.loadDashboard;
  window.loadDashboard = async function adminLoadDashboard() { return oldLoadDashboard(); };

  function renderAdminDashboard(data) {
    const m = data.metrics || {};
    const cards = [['Tổng số hộ',m.total_households,'fa-house'],['Tổng số nhân khẩu',m.total_citizens,'fa-users'],['Nam',m.male_count,'fa-mars'],['Nữ',m.female_count,'fa-venus'],['Chủ hộ',m.household_head_count,'fa-user-check'],['Trẻ em',m.children_count,'fa-child'],['Người cao tuổi',m.elderly_count,'fa-person-cane'],['Độ tuổi lao động',m.working_age_count,'fa-briefcase'],['Tạm trú',m.temporary_residence_count ?? m.temporary_count,'fa-location-dot'],['Tạm vắng',m.temporary_absence_count ?? m.away_count,'fa-person-walking-arrow-right'],['Hộ nghèo',m.poor_households,'fa-hand-holding-heart'],['Hộ cận nghèo',m.near_poor_households,'fa-scale-balanced']];
    document.querySelector('#dashboardCards').innerHTML = cards.map(([label,value,icon]) => `<div class="col-sm-6 col-xl-3"><div class="metric-card admin-metric"><i class="fa-solid ${icon}"></i><div><div class="metric-label">${label}</div><div class="metric-value">${number(value)}</div></div></div></div>`).join('');
    ensureDashboardChart('hamletChart','Dân số theo thôn');
    ensureDashboardChart('monthlyChart','Tăng giảm dân số theo tháng');
    ensureDashboardChart('povertyChart','Biểu đồ hộ nghèo');
    renderChart('#hamletChart', data.charts?.hamlets || []);
    renderChart('#monthlyChart', data.charts?.monthlyChanges || []);
    renderChart('#povertyChart', data.charts?.poverty || []);
  }

  function ensureDashboardChart(id, title) {
    if (document.querySelector('#' + id)) return;
    document.querySelector('#dashboardScreen .row.g-3.mt-1').insertAdjacentHTML('beforeend', `<div class="col-lg-4"><div class="content-card"><h3 class="section-title">${title}</h3><div id="${id}" class="chart-list"></div></div></div>`);
  }

  let temporaryResidenceView = 'citizen';
  let temporaryHouseholdDraft = null;

  function bindTemporaryHouseholdUi() {
    const screen = document.querySelector('#temporaryResidenceScreen');
    if (!screen || screen.dataset.householdBound === '1') return;
    screen.dataset.householdBound = '1';
  }

  function setTemporaryResidenceView(view) {
    temporaryResidenceView = view === 'household' ? 'household' : 'citizen';
    document.querySelector('#temporaryByCitizen')?.classList.toggle('btn-primary', temporaryResidenceView === 'citizen');
    document.querySelector('#temporaryByCitizen')?.classList.toggle('btn-outline-primary', temporaryResidenceView !== 'citizen');
    document.querySelector('#temporaryByHousehold')?.classList.toggle('btn-primary', temporaryResidenceView === 'household');
    document.querySelector('#temporaryByHousehold')?.classList.toggle('btn-outline-primary', temporaryResidenceView !== 'household');
    loadTemporaryResidenceView();
  }

  function loadTemporaryResidenceView() {
    return temporaryResidenceView === 'household' ? loadTemporaryHouseholds() : loadPresenceList('TEMPORARY', '#temporaryResidenceRows');
  }

  async function loadTemporaryHouseholds() {
    const data = await api('/api/temporary-residence/households?page=1&pageSize=100', { cacheTtl: 0 });
    const rows = (data.items || []).map(row => {
      const range = row.has_mixed_dates ? 'Nhiều thời hạn' : `${temporaryResidenceDate(row.common_start_date)} → ${temporaryResidenceDate(row.common_end_date)}`;
      const members = (row.members || []).map(member => `<div class="d-flex justify-content-between gap-3 py-1"><span>${escapeHtml(member.full_name || '')}</span><span>${escapeHtml(temporaryResidenceDate(member.temporary_residence_start_date))} → ${escapeHtml(temporaryResidenceDate(member.temporary_residence_end_date))}</span></div>`).join('');
      return `<tr><td>${escapeHtml(row.household_code || '')}</td><td>${escapeHtml(row.head_citizen_name || '')}</td><td>${Number(row.temporary_member_count || 0)} người</td><td>${escapeHtml(range)}</td><td>${escapeHtml(temporaryResidenceStatus(row))}</td><td class="text-end"><button class="btn btn-sm btn-outline-primary" data-platform-action="admin.temporary.members" data-household-id="${Number(row.household_id)}">Xem thành viên</button> <button class="btn btn-sm btn-outline-success" data-platform-action="admin.temporary.extend" data-household-id="${Number(row.household_id)}">Gia hạn cả hộ</button> <button class="btn btn-sm btn-outline-secondary" data-platform-action="admin.temporary.edit" data-household-id="${Number(row.household_id)}">Chỉnh sửa</button></td></tr><tr class="d-none" data-temporary-members="${Number(row.household_id)}"><td colspan="6"><div class="temporary-member-stack">${members}</div></td></tr>`;
    }).join('') || '<tr><td colspan="6" class="text-center text-muted py-3">Không có dữ liệu</td></tr>';
    document.querySelector('#temporaryResidenceRows').innerHTML = `<table class="table table-hover data-table mb-0"><thead><tr><th>Mã hộ</th><th>Chủ hộ</th><th>Số người tạm trú</th><th>Thời hạn</th><th>Trạng thái</th><th>Thao tác</th></tr></thead><tbody>${rows}</tbody></table>`;
  }

  async function openTemporaryHouseholdDialog(mode, householdId = 0) {
    if (!document.querySelector('#temporaryHouseholdModal')) {
      document.body.insertAdjacentHTML('beforeend', `<div class="modal fade" id="temporaryHouseholdModal" tabindex="-1"><div class="modal-dialog modal-xl modal-dialog-scrollable"><form id="temporaryHouseholdForm" class="modal-content"><div class="modal-header"><h5 class="modal-title"></h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div><div class="modal-body"><div id="temporaryHouseholdPicker"><label class="form-label">Hộ gia đình</label><div class="input-group mb-3"><input id="temporaryHouseholdSearch" class="form-control" placeholder="Tìm mã hộ hoặc chủ hộ"><button class="btn btn-outline-primary" type="button" id="temporaryHouseholdSearchButton" data-platform-action="admin.temporary.searchHouseholds">Tìm</button></div><select name="household_id" class="form-select mb-3" required></select></div><div class="row g-3 mb-3"><div class="col-md-6 temporary-register-only"><label class="form-label">Ngày bắt đầu tạm trú</label><input name="start_date" class="form-control" placeholder="DD/MM/YYYY"></div><div class="col-md-6"><label class="form-label">Ngày hết hạn mới</label><input name="end_date" class="form-control" placeholder="DD/MM/YYYY"></div></div><div class="d-flex gap-2 mb-2"><button id="temporarySelectAll" type="button" class="btn btn-sm btn-outline-secondary" data-platform-action="admin.temporary.selectAll">Chọn tất cả</button><button id="temporarySelectNone" type="button" class="btn btn-sm btn-outline-secondary" data-platform-action="admin.temporary.selectNone">Bỏ chọn tất cả</button></div><div id="temporaryHouseholdMembers"></div><div id="temporaryHouseholdPreview" class="alert alert-warning d-none mt-3"></div></div><div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Hủy</button><button id="temporaryPreviewButton" type="button" class="btn btn-primary" data-platform-action="admin.temporary.preview">Xem trước</button><button id="temporarySubmitButton" type="submit" class="btn btn-success d-none">Xác nhận</button></div></form></div></div>`);
      bindTemporaryHouseholdModal();
      registerModal('temporaryHouseholdModal');
    }
    const form = document.querySelector('#temporaryHouseholdForm');
    form.reset(); form.dataset.mode = mode; temporaryHouseholdDraft = null;
    form.querySelector('.modal-title').textContent = mode === 'extend' ? 'Gia hạn cả hộ' : 'Đăng ký tạm trú cả hộ';
    form.querySelector('.temporary-register-only').classList.toggle('d-none', mode === 'extend');
    form.querySelector('#temporaryHouseholdPicker').classList.toggle('d-none', mode === 'extend' || Boolean(householdId));
    form.elements.household_id.required = !householdId && mode !== 'extend';
    form.querySelector('#temporarySubmitButton').classList.add('d-none');
    form.querySelector('#temporaryHouseholdPreview').classList.add('d-none');
    if (householdId) await loadTemporaryHouseholdMembers(householdId, mode);
    openModal('temporaryHouseholdModal');
  }

  function bindTemporaryHouseholdModal() {
    const form = document.querySelector('#temporaryHouseholdForm');
    form.elements.household_id.addEventListener('change', () => loadTemporaryHouseholdMembers(Number(form.elements.household_id.value), form.dataset.mode));
    form.addEventListener('submit', submitTemporaryHousehold);
  }

  async function searchTemporaryHouseholds() {
    const form = document.querySelector('#temporaryHouseholdForm');
    const q = form.querySelector('#temporaryHouseholdSearch').value.trim();
    const data = await api('/api/temporary-residence/households?' + new URLSearchParams({ q }), { cacheTtl: 0 });
    form.elements.household_id.innerHTML = '<option value="">Chọn hộ gia đình</option>' + (data.items || []).map(row => `<option value="${Number(row.id)}">${escapeHtml(row.household_code || '')} – ${escapeHtml(row.head_citizen_name || '')}</option>`).join('');
  }

  async function loadTemporaryHouseholdMembers(householdId, mode) {
    const form = document.querySelector('#temporaryHouseholdForm');
    const household = await api(`/api/temporary-residence/household/${householdId}`, { cacheTtl: 0 });
    form.dataset.householdId = String(householdId); form.dataset.householdCode = household.household_code || '';
    const members = (household.members || []).filter(row => mode !== 'extend' || row.residency_status === 'TEMPORARY');
    form.querySelector('#temporaryHouseholdMembers').innerHTML = members.map(row => {
      const existing = row.residency_status === 'TEMPORARY';
      const warning = existing ? `<div class="small text-warning">Nhân khẩu này đã có thông tin tạm trú: ${temporaryResidenceDate(row.temporary_residence_start_date)} → ${temporaryResidenceDate(row.temporary_residence_end_date)}</div>` : '';
      const nullConfirm = mode === 'extend' && !row.temporary_residence_end_date ? '<label class="small"><input type="checkbox" data-null-end-confirm> Xác nhận gán ngày hết hạn đang chưa xác định</label>' : '';
      return `<div class="temporary-member-card border rounded p-2 mb-2"><label class="d-flex gap-2"><input type="checkbox" name="citizen_ids[]" value="${Number(row.id)}" checked><span><strong>${escapeHtml(row.full_name || '')}</strong><br><small>${escapeHtml(row.relationship || '')} · ${escapeHtml(row.residency_status || '')}</small>${warning}${nullConfirm}</span></label><input type="hidden" data-member-json value="${escapeHtml(JSON.stringify(row))}">${existing && mode === 'register' ? '<label class="small mt-1"><input type="checkbox" data-overwrite-confirm> Cho phép cập nhật người này</label>' : ''}</div>`;
    }).join('') || '<div class="text-muted">Không có thành viên đủ điều kiện.</div>';
  }

  function vnDateToIso(value) {
    const match = /^(\d{2})\/(\d{2})\/(\d{4})$/.exec(String(value || '').trim());
    if (!match) return '';
    const iso = `${match[3]}-${match[2]}-${match[1]}`;
    const date = new Date(Number(match[3]), Number(match[2]) - 1, Number(match[1]));
    return date.getFullYear() === Number(match[3]) && date.getMonth() === Number(match[2]) - 1 && date.getDate() === Number(match[1]) ? iso : '';
  }

  function buildTemporaryHouseholdDraft() {
    const form = document.querySelector('#temporaryHouseholdForm');
    const mode = form.dataset.mode; const selected = [...form.querySelectorAll('[name="citizen_ids[]"]:checked')];
    if (!selected.length) throw new Error('Vui lòng chọn ít nhất một nhân khẩu.');
    const cards = selected.map(box => box.closest('.temporary-member-card'));
    const members = cards.map(card => JSON.parse(card.querySelector('[data-member-json]').value));
    const start = mode === 'register' ? vnDateToIso(form.elements.start_date.value) : null;
    const endRaw = form.elements.end_date.value.trim(); const end = endRaw ? vnDateToIso(endRaw) : null;
    if (mode === 'register' && !start) throw new Error('Ngày bắt đầu không hợp lệ.');
    if (endRaw && !end) throw new Error('Ngày hết hạn không hợp lệ.');
    if (start && end && end < start) throw new Error('Ngày hết hạn phải từ ngày bắt đầu trở đi.');
    if (mode === 'extend' && !end) throw new Error('Vui lòng nhập ngày hết hạn mới.');
    const overwriteIds = cards.filter(card => card.querySelector('[data-overwrite-confirm]')?.checked).map(card => Number(card.querySelector('[name="citizen_ids[]"]').value));
    const existingWithoutConfirmation = members.filter(row => row.residency_status === 'TEMPORARY' && mode === 'register' && !overwriteIds.includes(Number(row.id)));
    if (existingWithoutConfirmation.length) throw new Error('Phải xác nhận cập nhật từng nhân khẩu đã có thông tin tạm trú.');
    const assignNull = cards.filter(card => card.querySelector('[data-null-end-confirm]')?.checked).map(card => Number(card.querySelector('[name="citizen_ids[]"]').value));
    if (mode === 'extend' && members.some(row => !row.temporary_residence_end_date && !assignNull.includes(Number(row.id)))) throw new Error('Phải xác nhận rõ việc gán ngày hết hạn cho nhân khẩu đang có thời hạn chưa xác định.');
    return { mode, household_id: Number(form.dataset.householdId || form.elements.household_id.value), citizen_ids: members.map(row => Number(row.id)), start_date: start, end_date: end, overwrite_citizen_ids: overwriteIds, assign_null_end_citizen_ids: assignNull, expected: members.map(row => mode === 'extend' ? { citizen_id: Number(row.id), expected_end_date: row.temporary_residence_end_date || null } : { citizen_id: Number(row.id), expected_residency_status: row.residency_status || null, expected_start_date: row.temporary_residence_start_date || null, expected_end_date: row.temporary_residence_end_date || null }), members };
  }

  function previewTemporaryHousehold() {
    try {
      temporaryHouseholdDraft = buildTemporaryHouseholdDraft();
      const form = document.querySelector('#temporaryHouseholdForm');
      const preview = form.querySelector('#temporaryHouseholdPreview');
      preview.innerHTML = `<strong>Hộ: ${escapeHtml(form.dataset.householdCode || '')}</strong><br>Số người được ${temporaryHouseholdDraft.mode === 'extend' ? 'gia hạn' : 'đăng ký'}: ${temporaryHouseholdDraft.citizen_ids.length}<br>${temporaryHouseholdDraft.start_date ? `Ngày tạm trú: ${temporaryResidenceDate(temporaryHouseholdDraft.start_date)}<br>` : ''}Ngày hết hạn: ${temporaryResidenceDate(temporaryHouseholdDraft.end_date)}<ol class="mb-0 mt-2">${temporaryHouseholdDraft.members.map(row => `<li>${escapeHtml(row.full_name || '')}</li>`).join('')}</ol><strong>Thao tác sẽ cập nhật trạng thái tạm trú cho ${temporaryHouseholdDraft.citizen_ids.length} nhân khẩu.</strong>`;
      preview.classList.remove('d-none'); form.querySelector('#temporarySubmitButton').classList.remove('d-none');
    } catch (error) { window.alert(error.message); }
  }

  async function submitTemporaryHousehold(event) {
    event.preventDefault(); if (!temporaryHouseholdDraft) return previewTemporaryHousehold();
    const draft = temporaryHouseholdDraft; const endpoint = draft.mode === 'extend' ? '/api/temporary-residence/household/extend' : '/api/temporary-residence/household';
    try {
      await api(endpoint, { method: 'POST', body: draft });
      closeModal('temporaryHouseholdModal'); temporaryHouseholdDraft = null; await loadTemporaryResidenceView();
    } catch (error) { window.alert(error.message || 'Không thể cập nhật tạm trú cả hộ. Vui lòng tải lại dữ liệu xem trước.'); }
  }

  async function loadPresenceList(value, selector) {
    const endpoint = value === 'TEMPORARY' ? '/api/temporary-residence' : '/api/temporary-absence';
    const data = await fetchAllPresenceRows(endpoint);
    document.querySelector(selector).innerHTML = personMiniTable(data.items, value);
  }

  async function fetchAllPresenceRows(endpoint) {
    const pageSize = 100;
    let page = 1;
    let total = 0;
    let totalPages = 1;
    let items = [];
    do {
      const data = await api(endpoint + '?' + new URLSearchParams({ page, pageSize }).toString(), { cacheTtl: 12000 });
      const pageItems = data.items || [];
      items = items.concat(pageItems);
      total = Number(data.total ?? items.length);
      totalPages = Number(data.totalPages || Math.ceil(total / pageSize) || 1);
      if (!pageItems.length) break;
      page += 1;
    } while (page <= totalPages && page <= 200);
    return { items, total };
  }

  function temporaryResidenceDate(value) {
    const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(String(value || '').slice(0, 10));
    return match ? `${match[3]}/${match[2]}/${match[1]}` : 'Chưa xác định';
  }

  function temporaryResidenceStatus(row) {
    const status = String(row.status || row.temporary_residence_status || '').toUpperCase();
    if (status === 'EXPIRED') return 'Hết hạn';
    if (status === 'ACTIVE') return 'Còn hiệu lực';
    const endDate = String(row.temporary_residence_end_date || '').slice(0, 10);
    if (!/^\d{4}-\d{2}-\d{2}$/.test(endDate)) return 'Còn hiệu lực';
    const now = new Date();
    const today = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`;
    return endDate < today ? 'Hết hạn' : 'Còn hiệu lực';
  }

  function personMiniTable(items, value) {
    const temporary = value === 'TEMPORARY';
    const rowsWithActions = items.map(row => {
      const id = Number(row.id || 0);
      const buttons = [
        `<button class="btn btn-sm btn-outline-primary" type="button" data-platform-action="persons.detail" data-id="${id}" aria-label="Chi tiet"><i class="fa-solid fa-eye"></i></button>`,
      ].filter(Boolean).join(' ');
      const temporaryCells = temporary
        ? `<td>${escapeHtml(temporaryResidenceDate(row.temporary_residence_start_date))}</td><td>${escapeHtml(temporaryResidenceDate(row.temporary_residence_end_date))}</td><td>${escapeHtml(temporaryResidenceStatus(row))}</td>`
        : '';
      return `<tr><td>${escapeHtml(row.household_code || '')}</td><td>${escapeHtml(row.full_name || '')}</td><td>${formatDate(row.date_of_birth)}</td><td>${escapeHtml(row.identity_number || row.citizen_id_number || '')}</td><td>${escapeHtml(row.phone || '')}</td>${temporaryCells}<td class="text-end">${buttons}</td></tr>`;
    }).join('') || `<tr><td colspan="${temporary ? 9 : 6}" class="text-center text-muted py-3">Kh&#244;ng c&#243; d&#7919; li&#7879;u</td></tr>`;
    const temporaryHeaders = temporary
      ? '<th>Ng&#224;y t&#7841;m tr&#250;</th><th>Ng&#224;y h&#7871;t h&#7841;n</th><th>Tr&#7841;ng th&#225;i</th>'
      : '';
    return `<table class="table table-hover data-table mb-0"><thead><tr><th>M&#227; h&#7897;</th><th>H&#7885; t&#234;n</th><th>Ng&#224;y sinh</th><th>CCCD</th><th>S&#7889; &#273;i&#7879;n tho&#7841;i</th>${temporaryHeaders}<th>Thao t&#225;c</th></tr></thead><tbody>${rowsWithActions}</tbody></table>`;
  }

  function bindMovementCitizenPicker() {
    const input = document.querySelector('#movementCitizenSearch');
    const list = document.querySelector('#movementCitizenSuggestions');
    const form = document.querySelector('#movementForm');
    if (!input || !list || !form || input.dataset.bound === '1') return;
    input.dataset.bound = '1';
    let timer = null;
    input.addEventListener('input', () => {
      form.elements.citizenId.value = '';
      setMovementCitizenSelected('', '');
      clearTimeout(timer);
      timer = setTimeout(() => searchMovementCitizens(input.value), 250);
    });
  }

  async function searchMovementCitizens(query) {
    const list = document.querySelector('#movementCitizenSuggestions');
    const q = String(query || '').trim();
    if (!list) return;
    if (q.length < 2) { list.innerHTML = ''; list.classList.add('d-none'); return; }
    try {
      const data = await api('/api/persons?' + new URLSearchParams({ search: q, page: 1, pageSize: 8 }));
      const items = Array.isArray(data.items) ? data.items : [];
      list.innerHTML = items.length ? items.map(movementCitizenOption).join('') : '<div class="list-group-item text-muted">Kh&#244;ng t&#236;m th&#7845;y nh&#226;n kh&#7849;u ph&#249; h&#7907;p</div>';
      list.classList.remove('d-none');
    } catch (error) {
      list.innerHTML = '<div class="list-group-item text-danger">' + escapeHtml(error.message || 'Kh&#244;ng t&#7843;i &#273;&#432;&#7907;c danh s&#225;ch nh&#226;n kh&#7849;u') + '</div>';
      list.classList.remove('d-none');
    }
  }

  function movementCitizenOption(row) {
    const id = Number(row.id || row.citizen_id || 0);
    const label = [row.citizen_code, row.full_name, row.household_code].filter(Boolean).join(' - ');
    const detail = [formatDate(row.date_of_birth), row.identity_number, row.current_address || row.address].filter(Boolean).join(' - ');
    return '<button type="button" class="list-group-item list-group-item-action" data-platform-action="admin.movement.selectCitizen" data-movement-citizen-id="' + id + '" data-label="' + escapeHtml(label) + '" data-detail="' + escapeHtml(detail) + '"><strong>' + escapeHtml(label || ('#' + id)) + '</strong>' + (detail ? '<br><small class="text-muted">' + escapeHtml(detail) + '</small>' : '') + '</button>';
  }

  function selectMovementCitizen(data) {
    const form = document.querySelector('#movementForm');
    if (!form || !data?.movementCitizenId) return;
    form.elements.citizenId.value = data.movementCitizenId;
    const input = document.querySelector('#movementCitizenSearch');
    if (input) input.value = data.label || '';
    setMovementCitizenSelected(data.label || '', data.detail || '');
    document.querySelector('#movementCitizenSuggestions')?.classList.add('d-none');
  }

  function setMovementCitizenSelected(label, detail) {
    const host = document.querySelector('#movementCitizenSelected');
    if (!host) return;
    host.innerHTML = label ? '<span>' + escapeHtml([label, detail].filter(Boolean).join(' - ')) + '</span>' : '';
  }

  function setMovementCitizenFromRow(row) {
    const form = document.querySelector('#movementForm');
    if (!form) return;
    const id = row.citizen_id || row.citizenId || '';
    const label = [row.citizen_code, row.full_name, row.household_code].filter(Boolean).join(' - ');
    const detail = [formatDate(row.date_of_birth), row.identity_number].filter(Boolean).join(' - ');
    form.elements.citizenId.value = id;
    const input = document.querySelector('#movementCitizenSearch');
    if (input) input.value = label || (id ? String(id) : '');
    setMovementCitizenSelected(label, detail);
  }
  async function loadMovements() {
    const data = await api('/api/movements?' + new URLSearchParams(App.movements));
    document.querySelector('#movementRows').innerHTML = data.items.map(row => `<tr><td>${formatDate(row.effective_date)}</td><td>${movementLabel(row.type)}</td><td>${escapeHtml(row.full_name)}</td><td>${escapeHtml(row.identity_number || '')}</td><td>${escapeHtml(row.household_code || '')}</td><td>${escapeHtml(row.reason || '')}</td><td class="text-end"><button class="btn btn-sm btn-outline-primary" type="button" data-platform-action="movements.edit" data-id="${Number(row.id || 0)}">Sửa</button> <button class="btn btn-sm btn-outline-danger" type="button" data-platform-action="movements.delete" data-id="${Number(row.id || 0)}">Xóa</button></td></tr>`).join('') || emptyRow(7, 'Chưa có biến động');
    renderPager('#movementPager', data, page => { App.movements.page = page; loadMovements(); });
  }

  window.openMovementForm = async function openMovementForm(id = null) {
    const form = document.querySelector('#movementForm');
    form.reset(); form.elements.id.value = ''; form.elements.citizenId.value = ''; const citizenSearch = document.querySelector('#movementCitizenSearch'); if (citizenSearch) citizenSearch.value = ''; setMovementCitizenSelected('', ''); document.querySelector('#movementCitizenSuggestions')?.classList.add('d-none');
    if (id) {
      const row = await api('/api/movements/' + id);
      setForm(form, { id: row.id, citizenId: row.citizen_id, type: row.type, effectiveDate: row.effective_date, fromAddress: row.from_address, toAddress: row.to_address, documentNumber: row.document_number, reason: row.reason, note: row.note });
      setMovementCitizenFromRow(row);
    }
    openModal('movementModal');
  };

  async function saveMovement(event) {
    event.preventDefault();
    const data = formData(event.currentTarget); const id = data.id; delete data.id;
    if (!data.citizenId) { showToast('Vui l\u00f2ng ch\u1ecdn nh\u00e2n kh\u1ea9u t\u1eeb danh s\u00e1ch', 'warning'); document.querySelector('#movementCitizenSearch')?.focus(); return; }
    await api(id ? '/api/movements/' + id : '/api/movements', { method: id ? 'PUT' : 'POST', body: data });
    closeModal('movementModal'); showToast('Đã lưu biến động'); loadMovements(); loadDashboard();
  }

  window.deleteMovement = async function deleteMovement(id) {
    if (!await confirmAction({ title: 'Xác nhận xóa biến động', message: 'Xóa biến động này?', confirmLabel: 'Xóa', tone: 'danger' })) return;
    await api('/api/movements/' + id, { method: 'DELETE' });
    showToast('Đã xóa biến động'); loadMovements(); loadDashboard();
  };

  async function loadPermissions() {
    const data = await api('/api/permissions');
    document.querySelector('#permissionMatrix').innerHTML = permissionTable(data);
  }

  function permissionTable(data) {
    const actionLabels = { read:'Xem', create:'Thêm', update:'Sửa', delete:'Xóa', export:'Xuất', print:'In', restore:'Khôi phục' };
    const actions = Array.isArray(data?.actions) ? data.actions : [];
    const roles = Array.isArray(data?.roles) ? data.roles : [];
    const modules = Array.isArray(data?.modules) ? data.modules : [];
    if (!actions.length || !roles.length || !modules.length) return '<div class="empty-state">Chưa có dữ liệu phân quyền</div>';
    return `<table class="table table-sm table-bordered align-middle data-table"><thead><tr><th>Vai trò</th><th>Module</th>${actions.map(a => `<th>${actionLabels[a] || a}</th>`).join('')}</tr></thead><tbody>${roles.map(role => modules.map(module => `<tr><td>${escapeHtml(role.label)}</td><td>${escapeHtml(module)}</td>${actions.map(action => `<td class="text-center"><input class="form-check-input permission-check" type="checkbox" data-role="${role.role}" data-module="${module}" data-action="${action}" ${role.permissions?.[module]?.[action] ? 'checked' : ''} ${role.role === 'ADMIN' ? 'disabled' : ''}></td>`).join('')}</tr>`).join('')).join('')}</tbody></table>`;
  }

  async function savePermissions() {
    const items = Array.from(document.querySelectorAll('.permission-check:not(:disabled)')).map(input => ({ role: input.dataset.role, module: input.dataset.module, action: input.dataset.action, allowed: input.checked ? 1 : 0 }));
    await api('/api/permissions', { method: 'POST', body: { items } });
    showToast('Đã lưu phân quyền');
  }

  async function loadSettings() {
    const data = await api('/api/settings');
    setForm(document.querySelector('#settingsForm'), data);
  }

  async function loadAppearanceSettings() {
    const data = await api('/api/settings');
    const form = document.querySelector('#appearanceForm');
    if (!form) return;
    setForm(form, data);
    setRichValue('hamletHistory', data.hamletHistory || '');
    setRichValue('introduction', data.introduction || '');
    renderAppearancePreviews();
  }

  function bindAppearanceControls() {
    document.querySelectorAll('.rich-editor').forEach(editor => editor.addEventListener('input', syncRichEditors));
    ['logoUrl','backgroundImages','introImageUrl'].forEach(name => document.querySelector('#appearanceForm [name="' + name + '"]')?.addEventListener('input', renderAppearancePreviews));
  }

  function syncRichEditors() {
    document.querySelectorAll('.rich-editor[data-rich-target]').forEach(editor => {
      const target = document.querySelector('#appearanceForm [name="' + editor.dataset.richTarget + '"]');
      if (target) target.value = editor.innerHTML;
    });
  }

  function setRichValue(name, value) {
    const editor = document.querySelector('.rich-editor[data-rich-target="' + name + '"]');
    const textarea = document.querySelector('#appearanceForm [name="' + name + '"]');
    const markup = document.createElement('template');
    markup.innerHTML = value || '';
    const clean = document.createElement('div');
    const allowed = new Set(['p', 'div', 'b', 'strong', 'i', 'em', 'u', 's', 'ul', 'ol', 'li', 'blockquote', 'h2', 'h3', 'h4', 'br']);
    const rejected = new Set(['script', 'style', 'iframe', 'template', 'svg', 'math', 'object', 'noscript']);
    function copyChildren(source, target) {
      for (const node of source.childNodes) {
        if (node.nodeType === Node.TEXT_NODE) {
          target.append(document.createTextNode(node.nodeValue));
        } else if (node.nodeType === Node.ELEMENT_NODE && !rejected.has(node.localName)) {
          if (allowed.has(node.localName)) {
            const child = document.createElement(node.localName);
            copyChildren(node, child);
            target.append(child);
          } else {
            copyChildren(node, target);
          }
        }
      }
    }
    copyChildren(markup.content, clean);
    if (textarea) textarea.value = clean.innerHTML;
    if (editor) editor.replaceChildren(...clean.childNodes);
  }

  function renderAppearancePreviews() {
    const form = document.querySelector('#appearanceForm');
    if (!form) return;
    const logoUrl = form.elements.logoUrl?.value || '';
    document.querySelector('#appearanceLogoPreview').innerHTML = logoUrl ? '<img src="' + escapeHtml(logoUrl) + '" alt="Logo xem trước">' : '<span class="text-muted">Logo mặc định</span>';
    const images = parseAppearanceImages(form.elements.backgroundImages?.value || '');
    document.querySelector('#appearanceBackgroundPreview').innerHTML = images.length ? images.map(url => '<img src="' + escapeHtml(url) + '" alt="Ảnh nền xem trước">').join('') : '<div class="appearance-media-preview"><span class="text-muted">Ảnh nền mặc định</span></div>';
    const introUrl = form.elements.introImageUrl?.value || '';
    const introPreview = document.querySelector('#appearanceIntroPreview');
    if (introPreview) introPreview.innerHTML = introUrl ? '<img src="' + escapeHtml(introUrl) + '" alt="Ảnh minh họa xem trước">' : '<span class="text-muted">Chưa chọn ảnh</span>';
  }

  function parseAppearanceImages(value) {
    const text = String(value || '').trim();
    if (!text) return [];
    try { const parsed = JSON.parse(text); if (Array.isArray(parsed)) return parsed.filter(Boolean).slice(0, 1); } catch (_) {}
    return text.split(/[\n,]+/).map(item => item.trim()).filter(Boolean).slice(0, 1);
  }

  function normalizeSingleBackgroundImage(form) {
    if (!form?.elements?.backgroundImages) return;
    form.elements.backgroundImages.value = parseAppearanceImages(form.elements.backgroundImages.value)[0] || '';
  }

  async function postAppearanceUpload(data) {
    const headers = { Accept: 'application/json' };
    if (App.token) headers.Authorization = 'Bearer ' + App.token;
    App.csrfToken = App.csrfToken || localStorage.getItem(tenantStorageKey('csrf')) || '';
    if (App.csrfToken) headers['X-CSRF-Token'] = App.csrfToken;
    const response = await fetch('/api/system/interface/upload', { method: 'POST', headers, credentials: 'same-origin', body: data, cache: 'no-store' });
    const payload = await response.json().catch(() => null);
    if (!response.ok || !payload?.ok) throw new Error(payload?.error?.message || 'Không tải được ảnh lên');
    return payload.data;
  }

  async function uploadAppearanceMedia(type, shouldSave = true) {
    const input = document.querySelector(type === 'logo' ? '#appearanceLogoFile' : (type === 'intro' ? '#appearanceIntroFile' : '#appearanceBackgroundFiles'));
    if (!input?.files?.length) return showToast('Vui lòng chọn file cần tải lên', 'warning');
    try {
      const uploaded = [];
      for (const file of Array.from(input.files)) {
        if (file.size > 2 * 1024 * 1024) throw new Error('Ảnh "' + file.name + '" vượt quá giới hạn 2MB');
        const data = new FormData();
        data.append('file', file);
        data.append('type', type === 'logo' ? 'logo' : (type === 'intro' ? 'intro' : 'background'));
        const result = await postAppearanceUpload(data);
        uploaded.push(result.url);
      }
      const form = document.querySelector('#appearanceForm');
      if (type === 'logo') form.elements.logoUrl.value = uploaded[0] || '';
      else if (type === 'intro') form.elements.introImageUrl.value = uploaded[0] || '';
      else {
        form.elements.backgroundImages.value = uploaded[0] || '';
      }
      input.value = '';
      renderAppearancePreviews();
      if (shouldSave) await saveAppearanceSettings(null, { skipPendingUploads: true });
      if (!shouldSave) showToast('Đã tải ảnh lên');
      return uploaded;
    } catch (error) {
      showToast(error.message || 'Không tải được ảnh lên', 'danger');
      throw error;
    }
  }

  async function clearAppearanceField(name, persist) {
    const form = document.querySelector('#appearanceForm');
    if (!form?.elements[name]) return;
    form.elements[name].value = '';
    renderAppearancePreviews();
    if (persist) await api('/api/settings/media/delete', { method: 'POST', body: { key: name } });
    await saveAppearanceSettings();
  }

  async function uploadPendingAppearanceFiles() {
    const jobs = [];
    if (document.querySelector('#appearanceLogoFile')?.files?.length) jobs.push(uploadAppearanceMedia('logo', false));
    if (document.querySelector('#appearanceBackgroundFiles')?.files?.length) jobs.push(uploadAppearanceMedia('background', false));
    if (document.querySelector('#appearanceIntroFile')?.files?.length) jobs.push(uploadAppearanceMedia('intro', false));
    if (jobs.length) await Promise.all(jobs);
  }

  async function saveAppearanceSettings(event, options = {}) {
    if (event) event.preventDefault();
    const form = document.querySelector('#appearanceForm');
    if (!form) return;
    if (!options.skipPendingUploads) await uploadPendingAppearanceFiles();
    syncRichEditors();
    normalizeSingleBackgroundImage(form);
    const payload = formData(form);
    const saved = await api('/api/settings', { method: 'POST', body: payload });
    setForm(form, saved);
    setRichValue('hamletHistory', saved.hamletHistory || '');
    setRichValue('introduction', saved.introduction || '');
    renderAppearancePreviews();
    if (typeof refreshLoginConfig === 'function') refreshLoginConfig();
    showToast('Đã lưu cấu hình giao diện');
  }

  async function saveSettings(event) {
    event.preventDefault();
    const data = formData(event.currentTarget);
    const saved = await api('/api/settings', { method: 'POST', body: data });
    setForm(event.currentTarget, saved);
    showToast('Đã lưu cấu hình');
  }

  async function restoreSql(event) {
    event.preventDefault();
    if (!await confirmAction({ title: 'Xác nhận khôi phục dữ liệu', message: 'Khôi phục dữ liệu sẽ thay đổi database. Tiếp tục?', confirmLabel: 'Khôi phục', tone: 'danger' })) return;
    const form = event.currentTarget;
    const file = form.elements.file?.files?.[0];
    if (file) {
      const data = new FormData(form);
      const response = await fetch('/api/backups/restore', { method: 'POST', headers: { Authorization: `Bearer ${App.token}`, 'X-CSRF-Token': App.csrfToken || '' }, body: data });
      const payload = await response.json().catch(() => null);
      if (!response.ok || !payload?.ok) throw new Error(payload?.error?.message || 'Không khôi phục được dữ liệu');
      showToast('Đã khôi phục dữ liệu');
      return;
    }
    await api('/api/backups/restore', { method: 'POST', body: formData(form) });
    showToast('Đã khôi phục dữ liệu');
  }

  async function downloadAdminReport(type) {
    const response = await fetch('/api/reports/export-excel?' + new URLSearchParams({ type }), { headers: { Authorization: `Bearer ${App.token}` } });
    if (!response.ok) throw new Error('Không xuất được Excel');
    const blob = await response.blob();
    const url = URL.createObjectURL(blob); const a = document.createElement('a');
    a.href = url; a.download = `bao_cao_${type}_${Date.now()}.xls`; document.body.appendChild(a); a.click(); a.remove(); URL.revokeObjectURL(url);
  }

  async function printAdminReport(type) {
    const report = await api('/api/reports/print?' + new URLSearchParams({ type }));
    if (!window.TenantAppPrint) throw new Error('Print Framework is not ready');
    window.TenantAppPrint.render({
      title: report.title || 'Báo cáo',
      type,
      paperSize: 'A4',
      headers: report.headers || [],
      rows: report.rows || [],
      totalRows: report.totalRows,
      filters: report.filters || { type },
      meta: report.meta || {},
      repeatHeader: true,
      showFooter: true,
      showSummary: true,
      showSignature: true
    });
  }

  function reportTableHtml(report) {
    return `<table><thead><tr>${(report.headers || []).map(h => `<th>${escapeHtml(h)}</th>`).join('')}</tr></thead><tbody>${(report.rows || []).map(r => `<tr>${r.map(c => `<td>${escapeHtml(c ?? '')}</td>`).join('')}</tr>`).join('')}</tbody></table>`;
  }

  function renderRoleAwareMenu() {
    document.querySelectorAll('.sidebar .nav-link').forEach(btn => {
      const screen = btn.dataset.screen;
      const canRead = typeof window.TenantAppCanAccess === 'function' ? window.TenantAppCanAccess(screen, 'read') : true;
      btn.classList.toggle('d-none', !canRead);
    });
  }

  function toggleTheme() {
    document.body.classList.toggle('theme-dark');
    document.body.classList.toggle('theme-light');
    localStorage.setItem(tenantStorageKey('theme'), document.body.classList.contains('theme-dark') ? 'theme-dark' : 'theme-light');
  }

  function movementLabel(type) {
    return ({ BIRTH:'Sinh', DEATH:'Tử', MOVE_IN:'Chuyển đến', MOVE_OUT:'Chuyển đi', TEMPORARY_RESIDENCE:'Tạm trú', TEMPORARY_ABSENCE:'Tạm vắng', OTHER:'Khác' })[type] || type;
  }
})();
