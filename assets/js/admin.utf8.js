(() => {
  installPersonTableRenderFix();

  function installPersonTableRenderFix() {
    if (window.__tenantAppPersonTableRenderFixInstalled) return;
    window.__tenantAppPersonTableRenderFixInstalled = true;

    const text = value => value === null || value === undefined ? '' : String(value).trim();
    const safe = value => typeof escapeHtml === 'function' ? escapeHtml(value) : text(value).replace(/[&<>"']/g, char => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[char]));
    const fmtDate = value => typeof formatDate === 'function' ? formatDate(value) : text(value);
    const normalize = value => typeof normalizeSearchText === 'function' ? normalizeSearchText(value) : text(value).toLowerCase();
    const hasPlatformPermissionRule = (moduleKey, action) => {
      const service = window.TenantAppPlatform?.permissions;
      if (!service?.list) return false;
      const normalizedModule = service.normalizeModule ? service.normalizeModule(moduleKey) : moduleKey;
      const normalizedAction = service.normalizeAction ? service.normalizeAction(action) : action;
      const keys = new Set(service.list().map(item => item.key));
      return keys.has(normalizedModule + ':' + normalizedAction) || keys.has(normalizedModule + ':manage') || keys.has(normalizedModule + ':*');
    };
    const canAccess = (moduleKey, action) => {
      const service = window.TenantAppPlatform?.permissions;
      if (service?.can && hasPlatformPermissionRule(moduleKey, action)) return service.can(moduleKey, action, window.App?.user);
      return typeof window.TenantAppCanAccess === 'function' && window.TenantAppCanAccess(moduleKey, action);
    };
    const registerPersonTableActions = () => {
      const actions = window.TenantAppPlatform?.actions;
      if (window.__tenantAppPersonTableActionsRegistered || !actions?.register) return;
      window.__tenantAppPersonTableActionsRegistered = true;
      actions
        .register({ key: 'persons.edit', handler: ({ dataset }) => {
          const id = Number(dataset.id || dataset.personId || 0);
          if (id && typeof window.openPersonForm === 'function') window.openPersonForm(id);
        } })
        .register({ key: 'persons.delete', handler: ({ dataset }) => {
          const id = Number(dataset.id || dataset.personId || 0);
          if (id && typeof window.deletePerson === 'function') window.deletePerson(id);
        } });
    };
    const ageExact = value => {
      const raw = text(value);
      if (!raw) return null;
      let birth = null;
      const iso = raw.match(/^(\d{4})-(\d{2})-(\d{2})/);
      if (iso) birth = new Date(Number(iso[1]), Number(iso[2]) - 1, Number(iso[3]));
      const vn = !birth && raw.match(/^(\d{2})\/(\d{2})\/(\d{4})/);
      if (vn) birth = new Date(Number(vn[3]), Number(vn[2]) - 1, Number(vn[1]));
      if (!birth || Number.isNaN(birth.getTime())) return null;
      const today = new Date();
      let age = today.getFullYear() - birth.getFullYear();
      const birthdayPassed = today.getMonth() > birth.getMonth() || (today.getMonth() === birth.getMonth() && today.getDate() >= birth.getDate());
      if (!birthdayPassed) age -= 1;
      return age >= 0 ? age : null;
    };
    const relationshipOf = row => text(row.relationship || row.relationship_to_head || row.relationshipToHead || row.relation_to_head || row.household_relationship);

    window.personRow = function personRow(row = {}) {
      const party = Number(row.party_member || row.partyMember || 0) === 1;
      const bhyt = typeof window.healthInsuranceStatus === 'function' ? window.healthInsuranceStatus(row) : { label: '', className: 'person-badge-muted', tooltip: '' };
      const residenceClass = row.presence_status === 'MOVED_OUT' || row.residency_status === 'TRANSFERRED_OUT' ? 'person-badge-muted' : (row.presence_status === 'AWAY' ? 'person-badge-away' : (row.residency_status === 'TEMPORARY' ? 'person-badge-temp' : 'person-badge-home'));
      const residenceText = row.presence_status === 'MOVED_OUT' || row.residency_status === 'TRANSFERRED_OUT' ? 'Đã chuyển đi' : (row.presence_status === 'AWAY' ? 'Tạm vắng' : (typeof residencyLabel === 'function' ? residencyLabel(row.residency_status) : (row.residency_status || 'Thường trú')));
      const age = ageExact(row.date_of_birth);
      const area = text(row.area_code || row.areaCode || '');
      const bhytGroup = text(row.health_insurance_category_label === 'Người cao tuổi' ? row.health_insurance_category_label : row.health_insurance_group || row.healthInsuranceGroup || '');
      const bhytEnd = fmtDate(row.health_insurance_end_date ?? row.healthInsuranceEndDate ?? '');
      const hasBhyt = Number(row.has_health_insurance ?? row.hasHealthInsurance ?? row.health_insurance ?? row.healthInsurance ?? 0) === 1;
      const canDeleteCitizen = canAccess('citizen', 'delete');
      const canUpdateCitizen = canAccess('citizen', 'update');
      const bhytLine1 = hasBhyt && bhytGroup ? safe(bhytGroup) : '';
      let bhytLine2 = '';
      let bhytLine2Class = 'person-bhyt-compact-status';
      if (!hasBhyt && !['school_pending', 'pending', 'effective', 'expired'].includes(bhyt.key)) {
        bhytLine2 = 'Ch\u01b0a tham gia';
        bhytLine2Class += ' person-badge person-bhyt-neutral';
      } else if (bhyt.key === 'normal' || bhyt.key === 'valid') {
        bhytLine2 = bhytEnd ? 'H\u1ea1n ' + bhytEnd : (bhyt.detailLabel || bhyt.label || 'Thi\u1ebfu ng\u00e0y h\u1ebft h\u1ea1n');
        bhytLine2Class += bhytEnd ? ' person-bhyt-compact-date' : ' person-badge person-bhyt-warning person-badge-bhyt-missing';
      } else {
        bhytLine2 = bhyt.detailLabel || bhyt.label || (bhytEnd ? 'H\u1ea1n ' + bhytEnd : 'Thi\u1ebfu ng\u00e0y h\u1ebft h\u1ea1n');
        bhytLine2Class += ' person-badge ' + bhyt.className;
      }
      const bhytCell = '<div class="person-bhyt-compact">' + (bhytLine1 ? '<span class="person-bhyt-compact-main">' + bhytLine1 + '</span>' : '') + '<span class="' + bhytLine2Class + '" title="' + safe(bhyt.tooltip || bhytLine2) + '">' + safe(bhytLine2) + '</span></div>';
      const actionMenu = '<td class="text-end"><div class="dropdown person-action-menu"><button class="btn btn-sm person-action-toggle" type="button" aria-expanded="false" aria-haspopup="menu" aria-label="Thao tác">&#8942;</button><div class="dropdown-menu person-action-popover" role="menu"><button class="dropdown-item" type="button" data-platform-action="persons.detail" data-id="' + Number(row.id || 0) + '">Xem</button>' + (canUpdateCitizen ? '<button class="dropdown-item" type="button" data-platform-action="persons.edit" data-id="' + Number(row.id || 0) + '">S\u1eeda</button>' : '') + (canDeleteCitizen ? '<button class="dropdown-item text-danger" type="button" data-platform-action="persons.delete" data-id="' + Number(row.id || 0) + '">X\u00f3a</button>' : '') + '</div></div></td>';
      return '<tr data-person-presence="' + currentPersonPresence(row) + '">'
        + '<td>' + (canDeleteCitizen || canUpdateCitizen ? '<input type="checkbox" class="person-check" value="' + safe(row.id || '') + '">' : '') + '</td>'
        + '<td>' + safe(row.household_code || '') + '</td>'
        + '<td>' + safe(area || '—') + '</td>'
        + '<td>' + safe(row.person_code || row.citizen_code || '') + '</td>'
        + '<td><button class="btn btn-link person-name-link" type="button" data-platform-action="persons.detail" data-id="' + Number(row.id || 0) + '">' + safe(row.full_name || '') + '</button></td>'
        + '<td>' + safe(relationshipOf(row)) + '</td>'
        + '<td>' + fmtDate(row.date_of_birth) + '</td>'
        + '<td>' + (age === null ? '' : safe(age + ' tuổi')) + '</td>'
        + '<td>' + safe(row.gender || '') + '</td>'
        + '<td>' + safe(row.identity_number || '') + '</td>'
        + '<td><span class="person-badge ' + residenceClass + '">' + safe(residenceText) + '</span></td>'
        + '<td><span class="person-badge ' + (party ? 'person-badge-party' : 'person-badge-muted') + '">' + (party ? 'Có' : 'Không') + '</span></td>'
        + '<td>' + bhytCell + '</td>'
        + actionMenu
        + '</tr>';
    };
    registerPersonTableActions();

    window.loadPersons = async function loadPersons() {
      try {
        const searchText = normalize(App.persons.search || '');
        const householdText = (App.persons.householdId || '').trim();
        let items = [];
        let total = 0;
        const params = new URLSearchParams({ page: App.persons.page, pageSize: App.persons.pageSize });
        if (householdText) params.set('householdId', householdText);
        if (App.persons.search) params.set('search', App.persons.search);
        document.querySelectorAll('[data-person-filter]').forEach(control => { const key = control.name; const value = control.value; if (key && value) params.set(key, value); });
        if (App.persons.healthInsuranceExpiry) params.set('healthInsuranceExpiry', App.persons.healthInsuranceExpiry);
        if (typeof window.closePersonActionMenu === 'function') window.closePersonActionMenu();
        const data = await api('/api/persons?' + params.toString(), { cacheTtl: 12000 });
        items = data.items || [];
        total = data.total || 0;
        const rows = document.querySelector('#personRows');
        if (rows) rows.innerHTML = renderPersonRows(items);
        updateBulkDeleteButtons();
        renderPager('#personPager', { total, page: App.persons.page, pageSize: App.persons.pageSize }, page => { App.persons.page = page; window.loadPersons(); });
      } catch (error) {
        showToast('Không tải được danh sách nhân khẩu: ' + error.message, 'danger');
      }
    };
  }

  const start = () => {
    if (!isAdminUser()) return;
    registerUserPlatformActions();
    injectAdminScreens();
    bindAdminLoaders();
  };
  window.ensureAdminScreens = start;
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start); else start();

  function isAdminUser() {
    const role = window.App?.user?.role;
    return role === 'SUPER_ADMIN';
  }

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

  function injectAdminScreens() {
    const main = document.querySelector('.main-area');
    if (!main || document.querySelector('#usersScreen')) return;
    main.insertAdjacentHTML('beforeend', `<section id="usersScreen" class="screen"><div class="toolbar"><input id="userSearch" class="form-control" placeholder="Tìm email, tên người dùng"><button id="userAddBtn" class="btn btn-primary" type="button" data-platform-action="users.create">Thêm người dùng</button></div><div class="content-card table-responsive"><table class="table table-hover align-middle mb-0"><thead><tr><th>Email</th><th>Họ tên</th><th>Vai trò</th><th>Trạng thái</th><th>Đăng nhập cuối</th><th></th></tr></thead><tbody id="userRows"></tbody></table></div><div id="userPager" class="pager"></div></section><section id="logsScreen" class="screen"><div class="toolbar"><input id="logSearch" class="form-control" placeholder="Tìm người thực hiện, nội dung, mã dữ liệu"><select id="logPageSize" class="form-select w-auto"><option>50</option><option>100</option></select></div><div class="content-card table-responsive"><table class="table table-hover align-middle mb-0"><thead><tr><th>Thời gian</th><th>Người thực hiện</th><th>Module</th><th>Thao tác</th><th>Nội dung</th></tr></thead><tbody id="logRows"></tbody></table></div><div id="logPager" class="pager"></div></section><section id="backupsScreen" class="screen"><div class="toolbar"><button id="backupCreateBtn" class="btn btn-primary" type="button" data-platform-action="backups.create">Tạo và tải bản sao lưu SQL</button></div><div class="content-card table-responsive"><table class="table table-hover align-middle mb-0"><thead><tr><th>Thời gian</th><th>Tên file</th><th>Dung lượng</th><th>Trạng thái</th><th>Người tạo</th></tr></thead><tbody id="backupRows"></tbody></table></div><div id="backupPager" class="pager"></div></section><div class="modal fade" id="userModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog"><form class="modal-content" id="userForm"><div class="modal-header"><h5 class="modal-title">Người dùng</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button></div><div class="modal-body"><input type="hidden" name="id"><div class="mb-3"><label class="form-label">Email</label><input name="email" type="email" class="form-control" required></div><div class="mb-3"><label class="form-label">Họ tên</label><input name="displayName" class="form-control" required></div><div class="mb-3"><label class="form-label">Vai trò</label><select name="role" class="form-select"><option value="ADMIN">Quản trị</option><option value="OFFICER">Cán bộ</option><option value="VIEWER">Chỉ xem</option></select></div><div class="mb-3"><label class="form-label">Mật khẩu</label><input name="password" type="password" class="form-control" minlength="8"><div class="form-text">Bắt buộc khi tạo mới, để trống nếu không đổi.</div></div></div><div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Hủy</button><button class="btn btn-primary" type="submit">Lưu</button></div></form></div></div>`);
    App.users = { page: 1, pageSize: 20, search: '' }; App.logs = { page: 1, pageSize: 50, search: '' }; App.backups = { page: 1, pageSize: 20 };
    registerModal('userModal');
    document.querySelector('#userSearch').addEventListener('input', debounce(() => { App.users.search = document.querySelector('#userSearch').value.trim(); App.users.page = 1; loadUsers(); }, 350));
    document.querySelector('#logSearch').addEventListener('input', debounce(() => { App.logs.search = document.querySelector('#logSearch').value.trim(); App.logs.page = 1; loadLogs(); }, 350));
    document.querySelector('#logPageSize').addEventListener('change', () => { App.logs.pageSize = Number(document.querySelector('#logPageSize').value); App.logs.page = 1; loadLogs(); });
    document.querySelector('#userForm').addEventListener('submit', saveUser);
  }

  function bindAdminLoaders() { document.addEventListener('tenant:screen-change', event => { const screen = event.detail?.screen; if (screen === 'users') loadUsers(); if (screen === 'logs') loadLogs(); if (screen === 'backups') loadBackups(); }); }

  function registerUserPlatformActions() {
    if (window.__tenantAppUserActionsRegistered || !window.TenantAppPlatform?.actions) return;
    window.__tenantAppUserActionsRegistered = true;
    window.TenantAppPlatform.actions
      .register({ key: 'users.create', handler: () => window.openUserForm?.() })
      .register({ key: 'users.edit', handler: ({ dataset }) => window.openUserForm?.(Number(dataset.id || 0)) })
      .register({ key: 'users.toggle', handler: ({ dataset }) => window.toggleUser?.(Number(dataset.id || 0), dataset.action) })
      .register({ key: 'users.resetPassword', handler: ({ dataset }) => window.resetUserPassword?.(Number(dataset.id || 0)) })
      .register({ key: 'users.delete', handler: ({ dataset }) => window.deleteUser?.(Number(dataset.id || 0)) })
      .register({ key: 'backups.create', handler: () => createBackup() });
  }

  async function loadUsers() { try { const data = await api('/api/users?' + new URLSearchParams(App.users).toString()); if (typeof window.renderUserRowsSprint8 === 'function') window.renderUserRowsSprint8(data); else document.querySelector('#userRows').innerHTML = data.items.map(row => `<tr><td>${escapeHtml(row.email)}</td><td>${escapeHtml(row.display_name)}</td><td>${roleLabel(row.role)}</td><td>${statusLabel(row.status)}</td><td>${escapeHtml(row.last_login_at || '')}</td><td class="text-end"><button class="btn btn-sm btn-outline-primary" type="button" data-platform-action="users.edit" data-id="${row.id}">Sửa</button> <button class="btn btn-sm btn-outline-warning" type="button" data-platform-action="users.toggle" data-id="${row.id}" data-action="${row.status === 'ACTIVE' ? 'lock' : 'unlock'}">${row.status === 'ACTIVE' ? 'Khóa' : 'Mở khóa'}</button> <button class="btn btn-sm btn-outline-danger" type="button" data-platform-action="users.delete" data-id="${row.id}">Xóa</button></td></tr>`).join('') || emptyRow(6, 'Chưa có người dùng'); renderPager('#userPager', data, page => { App.users.page = page; loadUsers(); }); } catch (error) { showToast(error.message, 'danger'); } }

  window.openUserForm = async function openUserForm(id = null) { const form = document.querySelector('#userForm'); form.reset(); form.elements.id.value = ''; form.elements.email.disabled = false; if (form.elements.username) form.elements.username.disabled = false; if (id) { const row = await api('/api/users/' + id); setForm(form, { id: row.id, username: row.username, email: row.email, displayName: row.displayName, phone: row.phone, position: row.position, role: row.role === 'SUPER_ADMIN' ? 'ADMIN' : row.role }); form.elements.email.disabled = true; if (form.elements.username) form.elements.username.disabled = true; } openModal('userModal'); };
  async function saveUser(event) { event.preventDefault(); const data = formData(event.currentTarget); const id = data.id; delete data.id; try { await api(id ? '/api/users/' + id : '/api/users', { method: id ? 'PUT' : 'POST', body: data }); closeModal('userModal'); showToast('Đã lưu người dùng'); loadUsers(); } catch (error) { showToast(error.message, 'danger'); } }
  window.toggleUser = async function toggleUser(id, action) { try { await api(`/api/users/${id}/${action}`, { method: 'POST' }); showToast(action === 'lock' ? 'Đã khóa người dùng' : 'Đã mở khóa người dùng'); loadUsers(); } catch (error) { showToast(error.message, 'danger'); } };
  window.deleteUser = async function deleteUser(id) { if (!confirm('Xóa người dùng này?')) return; try { await api('/api/users/' + id, { method: 'DELETE' }); showToast('Đã xóa người dùng'); loadUsers(); } catch (error) { showToast(error.message, 'danger'); } };
  async function loadLogs() { try { const data = await api('/api/logs?' + new URLSearchParams(App.logs).toString()); document.querySelector('#logRows').innerHTML = data.items.map(row => `<tr><td>${escapeHtml(row.created_at)}</td><td>${escapeHtml(row.actor_email || '')}</td><td>${escapeHtml(row.module)}</td><td>${escapeHtml(row.action)}</td><td>${escapeHtml(row.message)}</td></tr>`).join('') || emptyRow(5, 'Chưa có nhật ký'); renderPager('#logPager', data, page => { App.logs.page = page; loadLogs(); }); } catch (error) { showToast(error.message, 'danger'); } }
  async function loadBackups() { try { const data = await api('/api/backups?' + new URLSearchParams(App.backups).toString()); document.querySelector('#backupRows').innerHTML = data.items.map(row => `<tr><td>${escapeHtml(row.created_at)}</td><td>${escapeHtml(row.file_name)}</td><td>${number(row.file_size || 0)} byte</td><td>${escapeHtml(row.status)}</td><td>${escapeHtml(row.created_by_email || '')}</td></tr>`).join('') || emptyRow(5, 'Chưa có bản sao lưu'); renderPager('#backupPager', data, page => { App.backups.page = page; loadBackups(); }); } catch (error) { showToast(error.message, 'danger'); } }
  window.loadAdminUsers = loadUsers; window.loadAdminLogs = loadLogs; window.loadAdminBackups = loadBackups;
  async function createBackup() { try { const response = await fetch('/api/backups', { method: 'POST', headers: { Authorization: `Bearer ${App.token}`, 'X-CSRF-Token': App.csrfToken || '' } }); if (!response.ok) { const payload = await response.json().catch(() => null); throw new Error(payload?.error?.message || 'Không tạo được bản sao lưu'); } const blob = await response.blob(); const name = /filename="?([^";]+)"?/i.exec(response.headers.get('Content-Disposition') || '')?.[1] || `backup_tenant_${Date.now()}.sql`; const url = URL.createObjectURL(blob); const link = document.createElement('a'); link.href = url; link.download = name; document.body.appendChild(link); link.click(); link.remove(); URL.revokeObjectURL(url); showToast('Đã tạo bản sao lưu'); loadBackups(); } catch (error) { showToast(error.message, 'danger'); } }
  function statusLabel(status) { return status === 'ACTIVE' ? 'Hoạt động' : status === 'INACTIVE' ? 'Đã khóa' : status; }
})();
