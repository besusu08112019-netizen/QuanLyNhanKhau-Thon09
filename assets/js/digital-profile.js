(() => {
  const legacyShowHousehold = window.showHousehold;
  const legacyShowPerson = window.showPerson;
  const sectionOptions = {
    household: [
      ['front_house', 'PHOTO', t('Anh mat tien nha')],
      ['inside_house', 'PHOTO', t('Anh ben trong nha')],
      ['auxiliary_work', 'PHOTO', t('Anh cong trinh phu')],
      ['household_video', 'VIDEO', 'Video'],
      ['household_pdf', 'DOCUMENT', t('Tai lieu PDF')],
      ['household_word', 'WORD', 'File Word'],
      ['household_excel', 'EXCEL', 'File Excel'],
      ['land_use_rights', 'DOCUMENT', t('Ho so quyen su dung dat')],
      ['building_permit', 'DOCUMENT', t('Giay phep xay dung')],
      ['electric_contract', 'DOCUMENT', t('Hop dong dien')],
      ['water_contract', 'DOCUMENT', t('Hop dong nuoc')],
      ['internet_contract', 'DOCUMENT', t('Hop dong Internet')],
      ['meeting_minutes', 'DOCUMENT', t('Bien ban hop')],
      ['household_document', 'DOCUMENT', t('Cac giay to khac')],
    ],
    citizen: [
      ['portrait', 'PHOTO', t('Anh chan dung')],
      ['cccd_front', 'IMAGE', t('CCCD mat truoc')],
      ['cccd_back', 'IMAGE', t('CCCD mat sau')],
      ['birth_certificate', 'DOCUMENT', t('Giay khai sinh')],
      ['passport', 'DOCUMENT', t('Ho chieu')],
      ['driver_license', 'DOCUMENT', t('Giay phep lai xe')],
      ['health_insurance', 'DOCUMENT', t('The BHYT')],
      ['party_profile', 'DOCUMENT', t('Ho so Dang')],
      ['youth_union_profile', 'DOCUMENT', t('Ho so Doan')],
      ['military_profile', 'DOCUMENT', t('Ho so Nghia vu quan su')],
      ['degree_certificate', 'DOCUMENT', t('Van bang, chung chi')],
      ['citizen_pdf', 'DOCUMENT', 'File PDF'],
      ['citizen_word', 'WORD', 'File Word'],
      ['citizen_excel', 'EXCEL', 'File Excel'],
      ['citizen_image', 'IMAGE', t('Hinh anh')],
      ['citizen_video', 'VIDEO', 'Video'],
      ['citizen_document', 'DOCUMENT', t('Giay to lien quan')],
    ],
  };

  function $(selector, root = document) { return root?.querySelector?.(selector) || null; }
  function toList(value) {
    if (!value) return [];
    if (Array.isArray(value)) return value;
    if ((typeof NodeList !== 'undefined' && value instanceof NodeList) || (typeof HTMLCollection !== 'undefined' && value instanceof HTMLCollection)) return Array.from(value);
    if (typeof value[Symbol.iterator] === 'function' && typeof value !== 'string') return Array.from(value);
    if (typeof value === 'object') return Object.values(value);
    return [];
  }
  function $$(selector, root = document) { return root?.querySelectorAll ? toList(root.querySelectorAll(selector)) : []; }
  function dataItems(value) {
    if (Array.isArray(value)) return value;
    if (Array.isArray(value?.items)) return value.items;
    if (Array.isArray(value?.data)) return value.data;
    if (value && typeof value === 'object') return Object.values(value);
    return [];
  }
  function esc(value) { return String(value ?? '').replace(/[&<>"']/g, char => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[char])); }
  function t(value, fallback) { return window.AppI18n && typeof window.AppI18n.text === 'function' ? window.AppI18n.text(value, fallback) : (fallback || String(value || '')); }
  function hasValue(value) { return value !== null && value !== undefined && String(value).trim() !== ''; }
  function hasSummaryData(value) {
    return value && typeof value === 'object' && !Array.isArray(value) && Object.keys(value).length > 0;
  }
  function householdProfileSummary(profile, row) {
    if (hasSummaryData(row?.related_summary)) return row.related_summary;
    if (hasSummaryData(profile?.related_summary)) return profile.related_summary;
    return {};
  }
  function dateText(value) { if (!hasValue(value)) return ''; const date = new Date(String(value).replace(' ', 'T')); return Number.isNaN(date.getTime()) ? String(value) : date.toLocaleString('vi-VN'); }
  function yearText(value) { if (!hasValue(value)) return ''; const date = new Date(String(value).replace(' ', 'T')); return Number.isNaN(date.getTime()) ? String(value) : String(date.getFullYear()); }
  function birthDateText(value) {
    if (!hasValue(value)) return '';
    const raw = String(value);
    const date = new Date(raw.replace(' ', 'T'));
    return Number.isNaN(date.getTime()) ? raw : date.toLocaleDateString('vi-VN', {day:'2-digit',month:'2-digit',year:'numeric'});
  }
  function memberStatusText(row) {
    if (row.life_status === 'DECEASED') return 'Đã mất';
    if (row.presence_status === 'MOVED_OUT' || row.residency_status === 'TRANSFERRED_OUT') return 'Đã chuyển đi';
    const raw = [row?.presence_status, row?.presence_status_label, row?.status, row?.current_status].filter(hasValue).join(' / ');
    const text = String(raw || '').toUpperCase();
    if (text.includes('AWAY') || text.includes('ĐI VẮNG') || text.includes('DI VANG')) return '\u0110i v\u1eafng';
    if (text.includes('AT_HOME') || text.includes('Ở NHÀ') || text.includes('O NHA')) return '\u1ede nh\u00e0';
    return row.presence_status_label || row.presence_status || '';
  }
  function show(message, type = 'success') { if (typeof showToast === 'function') showToast(message, type); }
  function openModal(id) {
    const service = window.TenantAppPlatform?.modals;
    if (service?.open && service.open(id)) return;
    window.bootstrap?.Modal?.getOrCreateInstance?.($('#' + id))?.show();
  }
  function closeModal(id) {
    const service = window.TenantAppPlatform?.modals;
    if (service?.close && service.close(id)) return;
    window.bootstrap?.Modal?.getOrCreateInstance?.($('#' + id))?.hide();
  }
  function hasPlatformPermissionRule(module, action) {
    const service = window.TenantAppPlatform?.permissions;
    if (!service?.list) return false;
    const normalizedModule = service.normalizeModule ? service.normalizeModule(module) : module;
    const normalizedAction = service.normalizeAction ? service.normalizeAction(action) : action;
    const keys = new Set(dataItems(service.list()).map(item => item.key));
    return keys.has(normalizedModule + ':' + normalizedAction) || keys.has(normalizedModule + ':manage') || keys.has(normalizedModule + ':*');
  }
  function can(module, action) {
    const service = window.TenantAppPlatform?.permissions;
    if (service?.can && hasPlatformPermissionRule(module, action)) return service.can(module, action, window.App?.user);
    return typeof window.TenantAppCanAccess === 'function' ? window.TenantAppCanAccess(module, action) : false;
  }
  function requirePermission(module, action) {
    if (can(module, action)) return true;
    show('Tài khoản hiện tại không có quyền thực hiện thao tác này', 'warning');
    return false;
  }
  function registerDigitalProfilePlatformActions() {
    if (window.__TenantAppDigitalProfileActionsRegistered || !window.TenantAppPlatform?.actions) return;
    window.__TenantAppDigitalProfileActionsRegistered = true;
    window.TenantAppPlatform.actions
      .register({ key: 'digitalProfile.file.preview', handler: ({ dataset }) => previewFile(dataset.fileId || dataset.previewFile) })
      .register({ key: 'digitalProfile.file.download', handler: ({ dataset }) => downloadFile(dataset.fileId || dataset.downloadFile) })
      .register({ key: 'digitalProfile.file.edit', handler: ({ target }) => editFileFromAction(target) })
      .register({ key: 'digitalProfile.file.delete', handler: ({ target, dataset }) => deleteFileFromAction(target, dataset.fileId || dataset.deleteFile) })
      .register({ key: 'digitalProfile.profile.refresh', handler: ({ target }) => refreshProfileFromAction(target) })
      .register({ key: 'digitalProfile.profile.print', handler: () => window.TenantAppPrint?.currentScreen({ title: 'Hồ sơ số', orientation: 'portrait', showSummary: false }) || show('Print Framework is not ready', 'warning') })
      .register({ key: 'digitalProfile.citizen.open', handler: ({ dataset }) => window.showPerson?.(dataset.citizenId || dataset.openCitizen) })
      .register({ key: 'digitalProfile.citizen.edit', handler: ({ dataset }) => editCitizenFromAction(dataset.citizenId || dataset.editCitizen) })
      .register({ key: 'digitalProfile.member.presence', handler: ({ target }) => saveMemberPresence(target) })
      .register({ key: 'digitalProfile.profile.link', handler: ({ dataset }) => openLink(dataset.profileSection || dataset.profileLink) })
      .register({ key: 'digitalProfile.note.edit', handler: ({ target }) => editNoteFromAction(target) })
      .register({ key: 'digitalProfile.note.delete', handler: ({ target, dataset }) => deleteNoteFromAction(target, dataset.noteId || dataset.deleteNote) })
      .register({ key: 'digitalProfile.page.go', handler: ({ target, dataset }) => goProfilePage(target, dataset.pageTarget, Number(dataset.page || 1)) })
      .register({ key: 'digitalProfile.citizenTab', handler: ({ target, dataset }) => selectCitizenProfileTab(target, dataset.profileTab || 'info') })
      .register({ key: 'digitalProfile.householdTab', handler: ({ target, dataset }) => selectHouseholdProfileTab(target, dataset.householdTab || 'info') })
      .register({ key: 'digitalProfile.householdFiles.search', handler: ({ target }) => searchHouseholdFilesFromAction(target) })
      .register({ key: 'digitalProfile.gallery.search', handler: ({ target }) => searchHouseholdGalleryFromAction(target) })
      .register({ key: 'digitalProfile.gallery.open', handler: ({ target, dataset }) => openGalleryFromAction(target, Number(dataset.galleryIndex || 0)) })
      .register({ key: 'digitalProfile.lightbox.prev', handler: ({ target }) => runLightboxCommand(target, 'prev') })
      .register({ key: 'digitalProfile.lightbox.next', handler: ({ target }) => runLightboxCommand(target, 'next') })
      .register({ key: 'digitalProfile.lightbox.zoomIn', handler: ({ target }) => runLightboxCommand(target, 'zoomIn') })
      .register({ key: 'digitalProfile.lightbox.zoomOut', handler: ({ target }) => runLightboxCommand(target, 'zoomOut') })
      .register({ key: 'digitalProfile.gps.open', handler: ({ target, dataset }) => {
        const root = target?.closest?.('[data-household-profile]');
        handleGpsAction(dataset.gpsAction || 'gis', { id: Number(root?.dataset.householdProfile || 0) });
      } });
  }
  function normalizeDigitalProfileEditStack() {
    const detail = document.getElementById('detailModal');
    const person = document.getElementById('personModal');
    const visible = [detail, person].filter(modal => modal && modal.classList.contains('show'));
    if (!visible.length) return;
    const backs = Array.from(document.querySelectorAll('.modal-backdrop'));
    document.body.classList.add('modal-open');
    visible.forEach((modal, index) => {
      modal.style.zIndex = String(1055 + index * 20);
    });
    backs.slice(0, visible.length).forEach((backdrop, index) => {
      backdrop.style.zIndex = String(1050 + index * 20);
    });
  }
  function watchDigitalProfileEditStack() {
    const started = Date.now();
    const tick = () => {
      normalizeDigitalProfileEditStack();
      if (Date.now() - started < 5000) window.setTimeout(tick, 120);
    };
    tick();
  }
  function editCitizenFromAction(id) {
    id = Number(id || 0);
    if (!id || !requirePermission('citizen', 'update')) return;
    if (typeof window.openPersonForm === 'function') {
      const personModal = document.getElementById('personModal');
      if (personModal) personModal.addEventListener('hidden.bs.modal', () => window.setTimeout(normalizeDigitalProfileEditStack, 0), { once: true });
      const result = window.openPersonForm(id);
      Promise.resolve(result).then(watchDigitalProfileEditStack, watchDigitalProfileEditStack);
      return result;
    }
    show('Không mở được form sửa nhân khẩu', 'warning');
  }
  function refreshProfileFromAction(target) {
    const root = target?.closest?.('.digital-profile');
    if (!root) return;
    const type = root.dataset.profileType;
    const id = Number(root.dataset.profileId || 0);
    return type === 'household' ? window.showHousehold(id) : window.showPerson(id);
  }
  function getProfileContext(target) {
    const root = target?.closest?.('.digital-profile');
    if (!root) return null;
    return {
      root,
      type: root.dataset.profileType,
      id: Number(root.dataset.profileId || 0)
    };
  }
  function editNoteFromAction(target) {
    const context = getProfileContext(target);
    if (!context) return;
    return editNote(target, context.type, context.id);
  }
  function deleteNoteFromAction(target, noteId) {
    const context = getProfileContext(target);
    if (!context) return;
    return deleteNote(noteId, context.type, context.id);
  }
  function getFileActionContext(target) {
    const citizenRoot = target?.closest?.('[data-citizen-profile]');
    if (citizenRoot) {
      return { mode: 'citizen', root: citizenRoot, id: Number(citizenRoot.dataset.citizenProfile || 0) };
    }
    const profileContext = getProfileContext(target);
    if (profileContext) {
      return { mode: 'profile', ...profileContext };
    }
    const householdRoot = target?.closest?.('[data-household-profile]');
    if (householdRoot) {
      const pane = target.closest('[data-household-pane]');
      return { mode: 'householdPane', root: householdRoot, pane, id: Number(householdRoot.dataset.householdProfile || 0) };
    }
    return null;
  }
  async function reloadHouseholdFilePane(context) {
    if (!context?.pane) return;
    context.pane.dataset.loaded = '0';
    const page = Number(context.pane.dataset.page || 1);
    if (context.pane.dataset.householdPane === 'files') return loadHouseholdFiles(context.id, context.root, page);
    if (context.pane.dataset.householdPane === 'gallery') return loadHouseholdGallery(context.id, context.root, page);
    if (context.pane.dataset.householdPane === 'video') return loadHouseholdVideos(context.id, context.root, page);
  }
  async function editFileFromAction(target) {
    const context = getFileActionContext(target);
    if (!context) return;
    if (context.mode === 'citizen') return editCitizenFile(target, context.id, context.root);
    await editFile(target, context.type || 'household', context.id);
    if (context.mode === 'householdPane') await reloadHouseholdFilePane(context);
  }
  async function deleteFileFromAction(target, fileId) {
    const context = getFileActionContext(target);
    if (!context) return;
    if (context.mode === 'citizen') return deleteCitizenFile(fileId, context.id, context.root);
    await deleteFile(fileId, context.type || 'household', context.id);
    if (context.mode === 'householdPane') await reloadHouseholdFilePane(context);
  }
  function goProfilePage(target, pageTarget, page) {
    const root = target?.closest?.('[data-household-profile]');
    const pane = target?.closest?.('[data-household-pane]');
    if (!root || !pane) return;
    const id = Number(root.dataset.householdProfile || 0);
    pane.dataset.loaded = '0';
    if (pageTarget === 'household-files') return loadHouseholdFiles(id, root, page);
    if (pageTarget === 'household-gallery') return loadHouseholdGallery(id, root, page);
    if (pageTarget === 'household-video') return loadHouseholdVideos(id, root, page);
  }
  function searchHouseholdFilesFromAction(target) {
    const root = target?.closest?.('[data-household-profile]');
    const pane = target?.closest?.('[data-household-pane="files"]');
    if (!root || !pane) return;
    pane.dataset.search = $('[data-household-file-search]', pane)?.value || '';
    pane.dataset.loaded = '0';
    return loadHouseholdFiles(Number(root.dataset.householdProfile || 0), root, 1);
  }
  function searchHouseholdGalleryFromAction(target) {
    const root = target?.closest?.('[data-household-profile]');
    const pane = target?.closest?.('[data-household-pane="gallery"]');
    if (!root || !pane) return;
    pane.dataset.search = $('[data-gallery-search]', pane)?.value || '';
    pane.dataset.loaded = '0';
    return loadHouseholdGallery(Number(root.dataset.householdProfile || 0), root, 1);
  }
  function openGalleryFromAction(target, index) {
    const pane = target?.closest?.('[data-household-pane="gallery"]');
    const items = pane?.__TenantAppGalleryItems || [];
    if (items.length) openMediaLightbox(items, index);
  }
  function runLightboxCommand(target, command) {
    const state = target?.closest?.('.modal')?.__TenantAppLightboxState;
    if (state && typeof state[command] === 'function') state[command]();
  }
  function applyProfilePermissions(root) {
    if (!root) return;
    $$('[data-file-manager-upload],[data-profile-upload]', root).forEach(el => { if (!can('file', 'upload')) el.remove(); });
    $$('[data-platform-action="digitalProfile.file.preview"]', root).forEach(el => { if (!can('file', 'read')) el.remove(); });
    $$('[data-platform-action="digitalProfile.file.download"]', root).forEach(el => { if (!can('file', 'download')) el.remove(); });
    $$('[data-platform-action="digitalProfile.file.edit"]', root).forEach(el => { if (!can('file', 'update')) el.remove(); });
    $$('[data-platform-action="digitalProfile.file.delete"]', root).forEach(el => { if (!can('file', 'delete')) el.remove(); });
    $$('[data-profile-note]', root).forEach(el => { if (!can('profile', 'create')) el.remove(); });
    $$('[data-platform-action="digitalProfile.note.edit"]', root).forEach(el => { if (!can('profile', 'update')) el.remove(); });
    $$('[data-platform-action="digitalProfile.note.delete"]', root).forEach(el => { if (!can('profile', 'delete')) el.remove(); });
  }

  async function loadProfile(type, id) {
    const normalized = type === 'persons' ? 'citizen' : type;
    return api('/api/profiles/' + normalized + '/' + encodeURIComponent(id));
  }

  async function ensureHouseholdProfileMembers(profile, id) {
    profile = profile && typeof profile === 'object' ? profile : {};
    profile.profile = profile.profile && typeof profile.profile === 'object' ? profile.profile : {};
    let householdCode = profile.profile.household_code || profile.household_code || '';
    const needsHouseholdDetail = !!id;
    if (needsHouseholdDetail) {
      try {
        const household = await api('/api/households/' + encodeURIComponent(id));
        if (household && typeof household === 'object') {
          const existing = profile.profile || {};
          profile.profile = Object.assign({}, household, existing);
          if (hasSummaryData(household.related_summary)) {
            profile.profile.related_summary = household.related_summary;
            profile.related_summary = household.related_summary;
          }
          householdCode = profile.profile.household_code || household.household_code || householdCode;
        }
      } catch (error) {
        console.warn('[digital-profile] household summary lookup skipped', error);
      }
    }
    if (dataItems(profile.members).length) return profile;
    if (!householdCode) return profile;
    try {
      const members = await api('/api/persons?' + new URLSearchParams({ householdId: householdCode, pageSize: 1000 }).toString());
      profile.members = dataItems(members);
    } catch (error) {
      console.warn('[digital-profile] household members fallback skipped', error);
      profile.members = profile.members || [];
    }
    return profile;
  }

  window.showHousehold = async function showHouseholdDigitalProfile(id) {
    try {
      const profile = await ensureHouseholdProfileMembers(await loadProfile('household', id), id);
      $('#detailTitle').textContent = 'Hồ sơ số hộ gia đình';
      $('#detailBody').innerHTML = renderProfile(profile);
      bindProfileActions(profile);
      openModal('detailModal');
    } catch (error) {
      if (typeof legacyShowHousehold === 'function') return legacyShowHousehold(id);
      show(error.message, 'danger');
    }
  };

  window.showPerson = async function showPersonDigitalProfile(id) {
    try {
      const row = await api('/api/persons/' + encodeURIComponent(id));
      $('#detailTitle').textContent = 'Chi tiết nhân khẩu';
      $('#detailBody').innerHTML = renderCitizenTabbedProfile(row);
      bindCitizenTabs(Number(row.id || id));
      refreshUiEnhancements($('#detailBody') || document);
      openModal('detailModal');
    } catch (error) {
      if (typeof legacyShowPerson === 'function') return legacyShowPerson(id);
      show(error.message, 'danger');
    }
  };

  function renderCitizenTabbedProfile(row) {
    const id = Number(row?.id || 0);
    const infoHtml = typeof renderDynamicPersonDetail === 'function'
      ? renderDynamicPersonDetail(row)
      : '<div class="text-muted small">Không tải được thông tin nhân khẩu.</div>';
    const mediumPeriods = dataItems(row?.household_health_insurance_periods || row?.medium_health_insurance_periods);
    const mediumHtml = mediumPeriods.length ? '<section class="border rounded p-2 mb-3"><h6>Kỳ thẻ BHYT theo diện hộ</h6>'
      + mediumPeriods.map(period => '<div class="small mb-1"><strong>' + esc(period.health_insurance_group) + '</strong><br>' + esc(period.health_insurance_facility)
        + '<br>Từ ' + esc(birthDateText(period.health_insurance_start_date)) + ' đến ' + esc(birthDateText(period.health_insurance_end_date)) + '</div>').join('')
      + '</section>' : '';
    return '<div class="citizen-profile-tabs" data-citizen-profile="' + id + '">'
      + '<ul class="nav nav-tabs mb-3" role="tablist">'
      + '<li class="nav-item" role="presentation"><button class="nav-link active" type="button" data-platform-action="digitalProfile.citizenTab" data-profile-tab="info">Thông tin</button></li>'
      + '<li class="nav-item" role="presentation"><button class="nav-link" type="button" data-platform-action="digitalProfile.citizenTab" data-profile-tab="files">Hồ sơ số</button></li>'
      + '<li class="nav-item" role="presentation"><button class="nav-link" type="button" data-platform-action="digitalProfile.citizenTab" data-profile-tab="timeline">Timeline</button></li>'
      + '</ul>'
      + '<section data-profile-pane="info">' + mediumHtml + infoHtml + '</section>'
      + '<section data-profile-pane="files" class="d-none"><div class="text-muted small py-3">Chọn tab Hồ sơ số để tải tài liệu.</div></section>'
      + '<section data-profile-pane="timeline" class="d-none"><div class="text-muted small py-3">Chọn tab Timeline để tải lịch sử.</div></section>'
      + '</div>';
  }

  function bindCitizenTabs(id) {
    const root = $('[data-citizen-profile]');
    if (!root) return;
    root.dataset.citizenProfile = String(id || root.dataset.citizenProfile || 0);
  }

  function selectCitizenProfileTab(button, tab) {
    const root = button?.closest?.('[data-citizen-profile]');
    if (!root) return;
    const id = Number(root.dataset.citizenProfile || 0);
    $$('[data-profile-tab]', root).forEach(item => item.classList.toggle('active', item === button));
    $$('[data-profile-pane]', root).forEach(pane => pane.classList.toggle('d-none', pane.dataset.profilePane !== tab));
    if (tab === 'files') loadCitizenFileManager(id, root);
    if (tab === 'timeline') loadCitizenTimeline(id, root);
  }
  async function loadCitizenFileManager(id, root, force = false) {
    const pane = $('[data-profile-pane="files"]', root);
    if (!pane || (pane.dataset.loaded === '1' && !force)) return;
    pane.innerHTML = '<div class="text-muted small py-3">Đang tải hồ sơ số...</div>';
    try {
      const files = await api('/api/files?' + new URLSearchParams({ module: 'citizen', entityId: String(id) }).toString());
      pane.innerHTML = renderCitizenFileManager(dataItems(files));
      pane.dataset.loaded = '1';
      bindFileManagerActions(pane, id, root);
    } catch (error) {
      pane.innerHTML = '<div class="alert alert-danger py-2">' + esc(error.message) + '</div>';
    }
  }

  function renderCitizenFileManager(files) {
    const grouped = groupFiles(files);
    return '<div class="digital-file-manager">'
      + sectionOptions.citizen.map(([section, fileType, label]) => renderFileGroup(section, fileType, label, grouped[section] || [])).join('')
      + '</div>';
  }

  function renderFileGroup(section, fileType, label, files) {
    files = dataItems(files);
    return '<section class="border rounded mb-2 p-2" data-file-group="' + esc(section) + '">'
      + '<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">'
      + '<h6 class="mb-0">' + esc(label) + '</h6>'
      + '<form class="d-flex flex-wrap gap-2 align-items-center" data-file-manager-upload data-section="' + esc(section) + '" data-file-type="' + esc(fileType) + '">'
      + '<input class="form-control form-control-sm" type="file" name="file" multiple required>'
      + '<input class="form-control form-control-sm" type="text" name="description" placeholder="Mô tả">'
      + '<button class="btn btn-sm btn-primary" type="submit"><i class="fa-solid fa-upload"></i> Upload</button>'
      + '</form></div>'
      + (files.length ? '<div class="table-responsive"><table class="table table-sm align-middle mb-0"><thead><tr><th>Tên file</th><th>Dung lượng</th><th>Ngày upload</th><th>Người upload</th><th class="text-end">Thao tác</th></tr></thead><tbody>'
        + files.map(file => '<tr><td>' + esc(file.original_name || file.file_name || 'Tệp đính kèm') + '</td><td>' + esc(formatSize(file.file_size)) + '</td><td>' + esc(dateText(file.created_at)) + '</td><td>' + esc(file.created_by_name || file.created_by_email || file.created_by || '') + '</td><td class="text-end"><div class="btn-group btn-group-sm"><button class="btn btn-outline-primary" type="button" data-platform-action="digitalProfile.file.preview" data-file-id="' + Number(file.id || 0) + '"><i class="fa-solid fa-eye"></i></button><button class="btn btn-outline-secondary" type="button" data-platform-action="digitalProfile.file.download" data-file-id="' + Number(file.id || 0) + '"><i class="fa-solid fa-download"></i></button><button class="btn btn-outline-primary" type="button" data-platform-action="digitalProfile.file.edit" data-file-id="' + Number(file.id || 0) + '" data-file-name="' + esc(file.file_name || file.original_name || '') + '" data-file-description="' + esc(file.description || '') + '"><i class="fa-solid fa-pen"></i></button><button class="btn btn-outline-danger" type="button" data-platform-action="digitalProfile.file.delete" data-file-id="' + Number(file.id || 0) + '"><i class="fa-solid fa-trash"></i></button></div></td></tr>').join('')
        + '</tbody></table></div>' : '<div class="text-muted small">Chưa có file.</div>')
      + '</section>';
  }

  function groupFiles(files) {
    return dataItems(files).reduce((acc, file) => {
      const section = file.profile_section || file.category || file.file_type || 'citizen_document';
      (acc[section] ||= []).push(file);
      return acc;
    }, {});
  }

  function bindFileManagerActions(pane, id, root) {
    applyProfilePermissions(pane);
    $$('[data-file-manager-upload]', pane).forEach(form => form.addEventListener('submit', event => uploadCitizenFile(event, id, root)));
  }

  async function uploadCitizenFile(event, id, root) {
    event.preventDefault();
    if (!requirePermission('file', 'upload')) return;
    const form = event.currentTarget;
    const file = form.elements.file.files[0];
    if (!file) return show('Vui lòng chọn file', 'warning');
    const data = new FormData();
    data.append('module', 'citizen');
    data.append('entityId', id);
    data.append('profileSection', form.dataset.section || 'citizen_document');
    data.append('fileType', form.dataset.fileType || 'DOCUMENT');
    data.append('description', form.elements.description.value || '');
    Array.from(form.elements.file.files || []).forEach(item => data.append('file[]', item));
    await api('/api/files', { method: 'POST', body: data });
    show('Đã tải lên tài liệu');
    await loadCitizenFileManager(id, root, true);
    const timelinePane = $('[data-profile-pane="timeline"]', root);
    if (timelinePane) timelinePane.dataset.loaded = '0';
  }

  async function editCitizenFile(button, id, root) {
    if (!requirePermission('file', 'update')) return;
    const fileName = prompt('Ten file', button.dataset.fileName || '');
    if (fileName === null) return;
    const description = prompt('Mo ta', button.dataset.fileDescription || '');
    if (description === null) return;
    await api('/api/files/' + encodeURIComponent(button.dataset.fileId || button.dataset.editFile), { method: 'PUT', body: { file_name: fileName, original_name: fileName, description } });
    show('Da cap nhat file dinh kem');
    await loadCitizenFileManager(id, root, true);
    const timelinePane = $('[data-profile-pane="timeline"]', root);
    if (timelinePane) timelinePane.dataset.loaded = '0';
  }

  async function editFile(button, type, id) {
    if (!requirePermission('file', 'update')) return;
    const fileName = prompt('Ten file', button.dataset.fileName || '');
    if (fileName === null) return;
    const description = prompt('Mo ta', button.dataset.fileDescription || '');
    if (description === null) return;
    await api('/api/files/' + encodeURIComponent(button.dataset.fileId || button.dataset.editFile), { method: 'PUT', body: { file_name: fileName, original_name: fileName, description } });
    show('Da cap nhat file dinh kem');
    type === 'household' ? window.showHousehold(id) : window.showPerson(id);
  }

  async function deleteCitizenFile(fileId, id, root) {
    if (!requirePermission('file', 'delete')) return;
    if (!confirm('Xóa file đính kèm này?')) return;
    await api('/api/files/' + encodeURIComponent(fileId), { method: 'DELETE' });
    show('Đã xóa file đính kèm');
    await loadCitizenFileManager(id, root, true);
    const timelinePane = $('[data-profile-pane="timeline"]', root);
    if (timelinePane) timelinePane.dataset.loaded = '0';
  }

  async function loadCitizenTimeline(id, root, force = false) {
    const pane = $('[data-profile-pane="timeline"]', root);
    if (!pane || (pane.dataset.loaded === '1' && !force)) return;
    pane.innerHTML = '<div class="text-muted small py-3">Đang tải timeline...</div>';
    try {
      const items = await api('/api/profiles/timeline/citizen/' + encodeURIComponent(id));
      pane.innerHTML = renderTimeline(Array.isArray(items) ? items : []);
      pane.dataset.loaded = '1';
    } catch (error) {
      pane.innerHTML = '<div class="alert alert-danger py-2">' + esc(error.message) + '</div>';
    }
  }

  function renderProfile(profile) {
    const type = profile.type;
    const entityId = Number(profile.profile?.id || 0);
    return '<div class="digital-profile" data-profile-type="' + esc(type) + '" data-profile-id="' + entityId + '">'
      + renderHeader(profile)
      + renderQuickLinks(profile)
      + renderSections(profile.sections || {})
      + (type === 'household' ? renderMembers(profile.members) : renderFamily(profile.family))
      + renderFiles(type, profile.files)
      + renderNotes(profile.notes)
      + renderTimeline(profile.timeline)
      + renderAuditLogs(profile.logs)
      + '</div>';
  }

  function renderHeader(profile) {
    const row = profile.profile || {};
    const title = profile.type === 'household' ? (row.household_code || 'Hộ gia đình') : (row.full_name || 'Nhân khẩu');
    const subtitle = profile.type === 'household' ? (row.head_citizen_name || row.address || '') : [row.citizen_code, row.identity_number].filter(Boolean).join(' - ');
    return '<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3"><div><div class="text-muted small">Hồ sơ số</div><h4 class="mb-1">' + esc(title) + '</h4><div class="text-muted">' + esc(subtitle) + '</div></div><div class="btn-group btn-group-sm" role="group"><button class="btn btn-outline-primary" type="button" data-platform-action="digitalProfile.profile.refresh"><i class="fa-solid fa-rotate-right"></i> Tải lại</button><button class="btn btn-outline-secondary" type="button" data-platform-action="digitalProfile.profile.print"><i class="fa-solid fa-print"></i> In</button></div></div>';
  }

  function renderQuickLinks(profile) {
    const type = profile.type;
    const householdId = Number(profile.household?.id || profile.profile?.household_id || 0);
    const buttons = [];
    if (type === 'household') {
      buttons.push(['gis', 'fa-map-location-dot', 'GIS']);
      buttons.push(['members', 'fa-users', 'Nhân khẩu']);
    } else {
      if (householdId > 0) buttons.push(['household:' + householdId, 'fa-house', 'Hồ sơ hộ']);
      buttons.push(['movements', 'fa-right-left', 'Biến động']);
    }
    buttons.push(['files', 'fa-paperclip', 'File đính kèm']);
    return '<div class="d-flex flex-wrap gap-2 mb-3">' + buttons.map(btn => '<button class="btn btn-sm btn-outline-secondary" type="button" data-platform-action="digitalProfile.profile.link" data-profile-section="' + esc(btn[0]) + '"><i class="fa-solid ' + btn[1] + '"></i> ' + esc(btn[2]) + '</button>').join('') + '</div>';
  }

  function renderSections(sections) {
    return Object.entries(sections && typeof sections === 'object' ? sections : {}).map(([key, rows]) => {
      rows = dataItems(rows);
      if (!rows.length) return '';
      return '<section class="mb-3"><h6 class="border-bottom pb-2 mb-2">' + sectionTitle(key) + '</h6><div class="row g-2">'
        + rows.map(item => '<div class="col-md-6"><div class="border rounded p-2 h-100"><div class="text-muted small">' + esc(item.label) + '</div><div class="fw-semibold">' + esc(item.value) + '</div></div></div>').join('')
        + '</div></section>';
    }).join('');
  }

  function renderMembers(members) {
    members = dataItems(members);
    if (!members.length) return '';
    return '<section class="mb-3" id="digitalProfileMembers"><h6 class="border-bottom pb-2 mb-2">Danh sách nhân khẩu</h6><div class="table-responsive"><table class="table table-sm align-middle"><thead><tr><th>Mã NK</th><th>Họ tên</th><th>Quan hệ</th><th>Ngày sinh</th><th>Giới tính</th><th>Trạng thái</th><th></th></tr></thead><tbody>'
      + members.map(row => '<tr><td>' + esc(row.citizen_code || '') + '</td><td><button class="btn btn-link p-0 fw-semibold" type="button" data-platform-action="digitalProfile.citizen.open" data-citizen-id="' + Number(row.id || 0) + '">' + esc(row.full_name || '') + '</button></td><td>' + esc(row.relationship || row.relationship_to_head || '') + '</td><td>' + esc(birthDateText(row.date_of_birth || row.birth_year || row.year_of_birth)) + '</td><td>' + esc(row.gender || row.gender_label || '') + '</td><td>' + renderMemberPresence(row) + '</td><td class="text-end"><div class="d-flex gap-1 justify-content-end"><button class="btn btn-sm btn-outline-primary" type="button" data-platform-action="digitalProfile.citizen.open" data-citizen-id="' + Number(row.id || 0) + '">Xem</button>' + (can('citizen', 'update') ? '<button class="btn btn-sm btn-outline-secondary" type="button" data-platform-action="digitalProfile.citizen.edit" data-citizen-id="' + Number(row.id || 0) + '">Sửa</button>' : '') + '</div></td></tr>').join('')
      + '</tbody></table></div></section>';
  }

  const memberPresenceLabels = { AT_HOME: 'Ở nhà', AWAY: 'Đi vắng' };

  function renderMemberPresence(row) {
    const label = '<span data-saved-presence-label>' + esc(memberStatusText(row)) + '</span>';
    const id = Number(row.id || 0);
    const presence = String(row.presence_status || '').toUpperCase();
    if (!can('citizen', 'update') || !id || row.is_current_member === false
        || row.life_status === 'DECEASED' || row.residency_status === 'TRANSFERRED_OUT'
        || !Object.hasOwn(memberPresenceLabels, presence)) return label;

    const options = Object.entries(memberPresenceLabels).map(([value, text]) =>
      '<option value="' + value + '"' + (value === presence ? ' selected' : '') + '>' + text + '</option>'
    ).join('');
    return '<div class="d-none d-md-block">' + label + '</div>'
      + '<div class="d-flex d-md-none flex-nowrap align-items-center gap-1" data-member-presence="' + id + '" data-saved-presence="' + presence + '">'
      + '<select class="form-select form-select-sm w-auto flex-grow-1 flex-shrink-0" style="min-width:7rem" aria-label="Trạng thái của ' + esc(row.full_name || 'nhân khẩu') + '">' + options + '</select>'
      + '<button type="button" class="btn btn-sm btn-outline-primary text-nowrap w-auto flex-grow-0 flex-shrink-0 px-2" style="flex-basis:auto" data-platform-action="digitalProfile.member.presence">Lưu</button></div>';
  }

  async function saveMemberPresence(button) {
    const group = button.closest('[data-member-presence]');
    const id = Number(group?.dataset.memberPresence || 0);
    const select = group?.querySelector('select');
    const presence = select?.value;
    if (!id || !(presence === 'AT_HOME' || presence === 'AWAY') || button.disabled
        || group.dataset.savedPresence === presence || !requirePermission('citizen', 'update')) return;
    button.disabled = true;
    select.disabled = true;
    group.setAttribute('aria-busy', 'true');
    try {
      const updated = await api('/api/persons/' + id, { method: 'PUT', body: { presence_status: presence } });
      if (!updated || updated.presence_status !== presence) throw new Error('Chưa xác nhận được trạng thái đã lưu.');
      group.dataset.savedPresence = presence;
      const desktopLabel = group.parentElement.querySelector('[data-saved-presence-label]');
      if (desktopLabel) desktopLabel.textContent = memberPresenceLabels[presence];
      const root = group.closest('[data-household-profile]');
      refreshHouseholdSummary(root);
      const timeline = root?.querySelector('[data-household-pane="timeline"]');
      if (timeline) timeline.dataset.loaded = '0';
      show('Đã lưu trạng thái ' + memberPresenceLabels[presence].toLowerCase() + '.');
      window.loadHouseholds?.({ force: true });
    } catch (error) {
      show(error.message || 'Không lưu được trạng thái nhân khẩu.', 'danger');
    } finally {
      button.disabled = false;
      select.disabled = false;
      group.removeAttribute('aria-busy');
    }
  }

  function renderFamily(family) {
    family = dataItems(family);
    if (!family.length) return '';
    return '<section class="mb-3"><h6 class="border-bottom pb-2 mb-2">Người cùng hộ</h6><div class="table-responsive"><table class="table table-sm align-middle"><tbody>'
      + family.map(row => '<tr><td>' + esc(row.full_name || '') + '</td><td>' + esc(row.relationship || '') + '</td><td class="text-end"><button class="btn btn-sm btn-outline-primary" type="button" data-platform-action="digitalProfile.citizen.open" data-citizen-id="' + Number(row.id || 0) + '">Xem</button></td></tr>').join('')
      + '</tbody></table></div></section>';
  }

  function renderFiles(type, files) {
    files = dataItems(files);
    const options = (sectionOptions[type] || []).map(([section, fileType, label]) => '<option value="' + section + '" data-file-type="' + fileType + '">' + esc(label) + '</option>').join('');
    return '<section class="mb-3" id="digitalProfileFiles"><h6 class="border-bottom pb-2 mb-2">Tài liệu đính kèm</h6>'
      + '<form class="row g-2 align-items-end mb-2" data-profile-upload><div class="col-md-3"><label class="form-label small">Loại tài liệu</label><select name="profileSection" class="form-select form-select-sm">' + options + '</select></div><div class="col-md-4"><label class="form-label small">Mô tả</label><input name="description" class="form-control form-control-sm"></div><div class="col-md-3"><label class="form-label small">File</label><input name="file" type="file" class="form-control form-control-sm" multiple required></div><div class="col-md-2"><button class="btn btn-sm btn-primary w-100" type="submit"><i class="fa-solid fa-upload"></i> Tải lên</button></div></form>'
      + (files.length ? '<div class="list-group list-group-flush border rounded">' + files.map(file => '<div class="list-group-item d-flex justify-content-between gap-2 align-items-start"><div><div class="fw-semibold">' + esc(file.original_name || 'Tệp đính kèm') + '</div><div class="small text-muted">' + esc(file.profile_section || file.file_type || '') + (file.description ? ' - ' + esc(file.description) : '') + '</div></div><div class="btn-group btn-group-sm"><button class="btn btn-outline-primary" type="button" data-platform-action="digitalProfile.file.preview" data-file-id="' + Number(file.id || 0) + '"><i class="fa-solid fa-eye"></i></button><button class="btn btn-outline-secondary" type="button" data-platform-action="digitalProfile.file.download" data-file-id="' + Number(file.id || 0) + '"><i class="fa-solid fa-download"></i></button><button class="btn btn-outline-primary" type="button" data-platform-action="digitalProfile.file.edit" data-file-id="' + Number(file.id || 0) + '" data-file-name="' + esc(file.file_name || file.original_name || '') + '" data-file-description="' + esc(file.description || '') + '"><i class="fa-solid fa-pen"></i></button><button class="btn btn-outline-danger" type="button" data-platform-action="digitalProfile.file.delete" data-file-id="' + Number(file.id || 0) + '"><i class="fa-solid fa-trash"></i></button></div></div>').join('') + '</div>' : '<div class="text-muted small">Chưa có tài liệu đính kèm.</div>')
      + '</section>';
  }

  function renderNotes(notes) {
    notes = dataItems(notes);
    return '<section class="mb-3"><h6 class="border-bottom pb-2 mb-2">Ghi chú nghiệp vụ</h6>'
      + '<form class="row g-2 mb-2" data-profile-note><div class="col-md-3"><input name="title" class="form-control form-control-sm" placeholder="Tiêu đề"></div><div class="col-md-7"><input name="content" class="form-control form-control-sm" placeholder="Nội dung ghi chú" required></div><div class="col-md-2"><button class="btn btn-sm btn-primary w-100" type="submit">Thêm</button></div></form>'
      + (notes.length ? '<div class="list-group list-group-flush border rounded">' + notes.map(note => '<div class="list-group-item d-flex justify-content-between gap-2"><div><div class="fw-semibold">' + esc(note.title || 'Ghi chú') + '</div><div>' + esc(note.content || '') + '</div><div class="small text-muted">' + esc(note.created_by_name || note.created_by_email || '') + ' - ' + dateText(note.created_at) + '</div></div><div class="btn-group btn-group-sm align-self-start"><button class="btn btn-outline-primary" type="button" data-platform-action="digitalProfile.note.edit" data-note-id="' + Number(note.id || 0) + '" data-note-title="' + esc(note.title || '') + '" data-note-content="' + esc(note.content || '') + '"><i class="fa-solid fa-pen"></i></button><button class="btn btn-outline-danger" type="button" data-platform-action="digitalProfile.note.delete" data-note-id="' + Number(note.id || 0) + '"><i class="fa-solid fa-trash"></i></button></div></div>').join('') + '</div>' : '<div class="text-muted small">Chưa có ghi chú nghiệp vụ.</div>')
      + '</section>';
  }

  function renderTimeline(items) {
    items = dataItems(items);
    return '<section class="mb-3"><h6 class="border-bottom pb-2 mb-2">Timeline lịch sử</h6>'
      + (items.length ? '<div class="list-group list-group-flush border rounded">' + items.map(item => '<div class="list-group-item"><div class="d-flex justify-content-between gap-2"><strong>' + esc(item.title || item.type || '') + '</strong><span class="small text-muted">' + dateText(item.time) + '</span></div><div class="small text-muted">' + esc(timelineActor(item)) + '</div>' + (item.description ? '<div>' + esc(item.description) + '</div>' : '') + '</div>').join('') + '</div>' : '<div class="text-muted small">Chưa có lịch sử.</div>')
      + '</section>';
  }

  function renderAuditLogs(logs) {
    logs = dataItems(logs);
    if (!logs.length) return '';
    return '<section class="mb-1"><h6 class="border-bottom pb-2 mb-2">Nhật ký thao tác</h6><div class="table-responsive"><table class="table table-sm"><thead><tr><th>Thời gian</th><th>Người thực hiện</th><th>Thao tác</th><th>Nội dung</th></tr></thead><tbody>'
      + logs.map(log => '<tr><td>' + dateText(log.created_at) + '</td><td>' + esc(log.actor_email || '') + '</td><td>' + esc(log.action || '') + '</td><td>' + esc(log.message || '') + '</td></tr>').join('')
      + '</tbody></table></div></section>';
  }

  function bindProfileActions(profile) {
    const root = $('.digital-profile');
    if (!root) return;
    const type = root.dataset.profileType;
    const id = Number(root.dataset.profileId || 0);
    applyProfilePermissions(root);
    $('[data-profile-upload]', root)?.addEventListener('submit', event => uploadFile(event, type, id));
    $('[data-profile-note]', root)?.addEventListener('submit', event => createNote(event, type, id));
    hydrateAuthPreviews(root);
  }

  async function uploadFile(event, type, id) {
    event.preventDefault();
    if (!requirePermission('file', 'upload')) return;
    const form = event.currentTarget;
    const data = new FormData();
    const section = form.elements.profileSection.value;
    const option = form.elements.profileSection.selectedOptions[0];
    data.append('module', type);
    data.append('entityId', id);
    data.append('profileSection', section);
    data.append('fileType', option?.dataset.fileType || 'OTHER');
    data.append('description', form.elements.description.value || '');
    Array.from(form.elements.file.files || []).forEach(item => data.append('file[]', item));
    await api('/api/files', { method: 'POST', body: data });
    show('Đã tải lên tài liệu');
    type === 'household' ? window.showHousehold(id) : window.showPerson(id);
  }

  async function createNote(event, type, id) {
    event.preventDefault();
    if (!requirePermission('profile', 'create')) return;
    const form = event.currentTarget;
    await api('/api/profiles/' + type + '/' + id + '/notes', { method: 'POST', body: { title: form.elements.title.value, content: form.elements.content.value, section: 'general' } });
    show('Đã thêm ghi chú');
    type === 'household' ? window.showHousehold(id) : window.showPerson(id);
  }

  async function editNote(button, type, id) {
    if (!requirePermission('profile', 'update')) return;
    const title = prompt('Tiêu đề ghi chú', button.dataset.noteTitle || 'Ghi chú nghiệp vụ');
    if (title === null) return;
    const content = prompt('Nội dung ghi chú', button.dataset.noteContent || '');
    if (content === null) return;
    if (!content.trim()) return show('Nội dung ghi chú là bắt buộc', 'warning');
    await api('/api/profiles/notes/' + encodeURIComponent(button.dataset.editNote), { method: 'PUT', body: { title, content, section: 'general' } });
    show('Đã sửa ghi chú');
    type === 'household' ? window.showHousehold(id) : window.showPerson(id);
  }

  async function deleteNote(noteId, type, id) {
    if (!requirePermission('profile', 'delete')) return;
    if (!confirm('Xóa ghi chú này?')) return;
    await api('/api/profiles/notes/' + encodeURIComponent(noteId), { method: 'DELETE' });
    show('Đã xóa ghi chú');
    type === 'household' ? window.showHousehold(id) : window.showPerson(id);
  }

  async function deleteFile(id, type, entityId) {
    if (!requirePermission('file', 'delete')) return;
    if (!confirm('Xóa file đính kèm này?')) return;
    await api('/api/files/' + encodeURIComponent(id), { method: 'DELETE' });
    show('Đã xóa file đính kèm');
    type === 'household' ? window.showHousehold(entityId) : window.showPerson(entityId);
  }

  async function previewFile(id) {
    if (!requirePermission('file', 'read')) return;
    try {
      const url = await loadPreviewBlob(id);
      window.open(url, '_blank', 'noopener');
      setTimeout(() => URL.revokeObjectURL(url), 60000);
    } catch (error) {
      show('Kh\u00F4ng xem tr\u01B0\u1EDBc \u0111\u01B0\u1EE3c file', 'danger');
    }
  }
  window.TenantAppPreviewFile = previewFile;

  async function downloadFile(id) {
    if (!requirePermission('file', 'download')) return;
    const response = await fetch('/api/files/' + encodeURIComponent(id) + '/download', { headers: { Authorization: 'Bearer ' + App.token }, cache: 'no-store' });
    if (!response.ok) return show('Không tải được file', 'danger');
    const blob = await response.blob();
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = url;
    link.download = 'attachment-' + id;
    document.body.appendChild(link);
    link.click();
    link.remove();
    setTimeout(() => URL.revokeObjectURL(url), 30000);
  }

  function openLink(link) {
    if (link === 'gis' && window.TenantAppNavigationController && typeof window.TenantAppNavigationController.navigate === 'function') return window.TenantAppNavigationController.navigate('gis');
    if (link === 'members') return document.getElementById('digitalProfileMembers')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
    if (link === 'files') return document.getElementById('digitalProfileFiles')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
    if (link === 'movements' && window.TenantAppNavigationController && typeof window.TenantAppNavigationController.navigate === 'function') return window.TenantAppNavigationController.navigate('movements');
    if (link.startsWith('household:')) return window.showHousehold(link.split(':')[1]);
  }

  function formatSize(bytes) {
    const size = Number(bytes || 0);
    if (!size) return '';
    if (size < 1024) return size + ' B';
    if (size < 1024 * 1024) return (size / 1024).toFixed(1) + ' KB';
    return (size / 1024 / 1024).toFixed(1) + ' MB';
  }

  function timelineActor(item) {
    const data = item?.data || {};
    return data.actor_email || data.created_by_name || data.created_by_email || data.updated_by_name || data.updated_by_email || item?.description || '';
  }

  function sectionTitle(key) {
    return ({ general: 'Thông tin chung', statistics: 'Thống kê', basic: 'Thông tin cơ bản', residence: 'Cư trú', personal: 'Thông tin cá nhân', administrative: 'Hành chính' })[key] || key;
  }
  window.showHousehold = async function showHouseholdSprint12(id) {
    try {
      const profile = await ensureHouseholdProfileMembers(await loadProfile('household', id), id);
      const entityId = Number(profile.profile?.id || id || 0);
      profile.businessActivities = await loadHouseholdBusinessActivities(entityId);
      $('#detailTitle').textContent = t('Hồ sơ số ho gia dinh');
      $('#detailBody').innerHTML = renderHouseholdTabbedProfile(profile, entityId);
      bindHouseholdTabs(profile, entityId);
      refreshUiEnhancements($('#detailBody') || document);
      openModal('detailModal');
    } catch (error) {
      if (typeof legacyShowHousehold === 'function') return legacyShowHousehold(id);
      show(error.message, 'danger');
    }
  };

  async function loadHouseholdBusinessActivities(id) {
    try {
      const data = await api('/api/household-business/household/' + encodeURIComponent(id));
      return Array.isArray(data?.items) ? data.items : (Array.isArray(data) ? data : []);
    } catch (error) {
      console.warn('[household-business-activities]', error);
      return [];
    }
  }

  function renderHouseholdTabbedProfile(profile, id) {
    return '<div class="household-profile-tabs" data-household-profile="' + id + '">'
      + '<ul class="nav nav-tabs mb-3" role="tablist">'
      + '<li class="nav-item"><button class="nav-link active" type="button" data-platform-action="digitalProfile.householdTab" data-household-tab="info">' + t('Thông tin') + '</button></li>'
      + '<li class="nav-item"><button class="nav-link" type="button" data-platform-action="digitalProfile.householdTab" data-household-tab="files">' + t('Hồ sơ số') + '</button></li>'
      + '<li class="nav-item"><button class="nav-link" type="button" data-platform-action="digitalProfile.householdTab" data-household-tab="gallery">' + t('Thu vien anh') + '</button></li>'
      + '<li class="nav-item"><button class="nav-link" type="button" data-platform-action="digitalProfile.householdTab" data-household-tab="video">Video</button></li>'
      + '<li class="nav-item"><button class="nav-link" type="button" data-platform-action="digitalProfile.householdTab" data-household-tab="gps">GPS</button></li>'
      + '<li class="nav-item"><button class="nav-link" type="button" data-platform-action="digitalProfile.householdTab" data-household-tab="timeline">Timeline</button></li>'
      + '<li class="nav-item"><button class="nav-link" type="button" data-platform-action="digitalProfile.householdTab" data-household-tab="logs">' + t('Nhat ky') + '</button></li>'
      + '</ul>'
      + '<section data-household-pane="info">' + renderHouseholdInfo(profile) + '</section>'
      + '<section data-household-pane="files" class="d-none"><div class="text-muted small py-3">' + t('Chon tab de tai ho so so') + '</div></section>'
      + '<section data-household-pane="gallery" class="d-none"><div class="text-muted small py-3">' + t('Chon tab de tai thu vien anh') + '</div></section>'
      + '<section data-household-pane="video" class="d-none"><div class="text-muted small py-3">' + t('Chon tab de tai video') + '</div></section>'
      + '<section data-household-pane="gps" class="d-none">' + renderHouseholdGps(profile) + '</section>'
      + '<section data-household-pane="timeline" class="d-none"><div class="text-muted small py-3">' + t('Chon tab de tai timeline') + '</div></section>'
      + '<section data-household-pane="logs" class="d-none">' + renderAuditLogs(profile.logs) + '</section>'
      + '</div>';
  }

  function householdPrimaryPhoto(profile) {
    const row = profile?.profile || {};
    const files = dataItems(profile?.files);
    const photo = files.find(file => {
      const type = String(file.file_type || file.fileType || '').toUpperCase();
      const mime = String(file.mime_type || file.mimeType || '').toLowerCase();
      return type === 'PHOTO' || type === 'IMAGE' || mime.startsWith('image/');
    });
    if (photo) {
      const id = Number(photo.id || 0);
      const url = photo.preview_url || photo.previewUrl || photo.thumbnail_url || photo.thumbnailUrl || photo.url || (id > 0 ? '/api/files/' + id + '/preview' : '');
      if (url || id > 0) return { id, url, name: photo.display_name || photo.original_name || photo.file_name || '\u1EA2nh h\u1ED9' };
    }
    const directUrl = row.household_photo_url || row.photo_url || row.thumbnail_url || row.image_url || '';
    const directId = Number(row.photo_file_id || row.thumbnail_file_id || 0);
    return directUrl || directId > 0 ? { id: directId, url: directUrl, name: row.household_code || '\u1EA2nh h\u1ED9' } : null;
  }

  function renderHouseholdPhoto(profile) {
    const photo = householdPrimaryPhoto(profile);
    if (!photo?.url && !photo?.id) return '';
    const image = photo.id ? '<img data-auth-preview="' + Number(photo.id) + '" alt="' + esc(photo.name || '\u1EA2nh h\u1ED9') + '" loading="lazy">' : '<img src="' + esc(photo.url) + '" alt="' + esc(photo.name || '\u1EA2nh h\u1ED9') + '" loading="lazy">';
    const action = photo.id ? '<button class="btn btn-sm btn-outline-primary" type="button" data-platform-action="digitalProfile.file.preview" data-file-id="' + Number(photo.id) + '">' + 'Xem \u1EA3nh' + '</button>' : '<a class="btn btn-sm btn-outline-primary" href="' + esc(photo.url) + '" target="_blank" rel="noopener">' + 'Xem \u1EA3nh' + '</a>';
    return '<div class="household-detail-photo mb-3">'
      + image
      + action
      + '</div>';
  }
  async function refreshHouseholdSummary(root) {
    const summary = root?.querySelector('[data-household-related-summary]');
    if (!summary) return;
    const request = String(Number(summary.dataset.refreshRequest || 0) + 1);
    summary.dataset.refreshRequest = request;
    try {
      const household = await api('/api/households/' + encodeURIComponent(root.dataset.householdProfile));
      if (summary.isConnected && summary.dataset.refreshRequest === request && hasSummaryData(household?.related_summary)) {
        summary.innerHTML = householdRelatedSummaryHtml(household.related_summary);
      }
    } catch (error) {
      console.warn('[digital-profile] household summary refresh skipped', error);
    }
  }

  function renderHouseholdInfo(profile) {
    const row = profile.profile || {};
    const relatedSummary = typeof householdRelatedSummaryHtml === 'function'
      ? '<div data-household-related-summary>' + householdRelatedSummaryHtml(householdProfileSummary(profile, row)) + '</div>' : '';
    if (typeof details === 'function' && typeof memberTable === 'function') {
      return renderHouseholdPhoto(profile) + details([
        [t('Mã hộ'), row.household_code], [t('Chủ hộ'), row.head_citizen_name], [t('Địa chỉ'), row.address], [t('Số điện thoại'), row.phone],
        [t('Ghi chú'), row.note]
      ]) + relatedSummary + renderHouseholdBusinessActivities(profile.businessActivities || []) + renderMembers(profile.members || []);
    }
    return renderHouseholdPhoto(profile) + renderSections(profile.sections || {}) + relatedSummary + renderMembers(profile.members || []);
  }

  function renderHouseholdBusinessActivities(items) {
    if (!Array.isArray(items) || !items.length) return '';
    const rows = items.map((item, index) => '<tr>'
      + '<td>' + (index + 1) + '</td>'
      + '<td>' + esc(item.business_name || '') + '</td>'
      + '<td>' + esc(item.business_type_label || item.business_type || '') + '</td>'
      + '<td>' + esc(item.economic_type || item.sector_label || item.production_sector || item.business_sector || '') + '</td>'
      + '<td>' + esc(item.status_label || item.status || '') + '</td>'
      + '</tr>').join('');
    return '<section class="person-info-section mt-3"><div class="person-info-section-title"><i class="fa-solid fa-briefcase"></i><h4>Hoạt động kinh tế</h4></div>'
      + '<div class="table-responsive"><table class="table table-sm align-middle mb-0"><thead><tr><th>STT</th><th>Tên cơ sở</th><th>Loại hình</th><th>Ngành nghề</th><th>Trạng thái</th></tr></thead><tbody>' + rows + '</tbody></table></div></section>';
  }

  function bindHouseholdTabs(profile, id) {
    const root = $('[data-household-profile]');
    if (!root) return;
    root.dataset.householdProfile = String(id || root.dataset.householdProfile || 0);
    hydrateAuthPreviews(root);
  }

  function selectHouseholdProfileTab(button, tab) {
    const root = button?.closest?.('[data-household-profile]');
    if (!root) return;
    const id = Number(root.dataset.householdProfile || 0);
    $$('[data-household-tab]', root).forEach(item => item.classList.toggle('active', item === button));
    $$('[data-household-pane]', root).forEach(pane => pane.classList.toggle('d-none', pane.dataset.householdPane !== tab));
    if (tab === 'files') loadHouseholdFiles(id, root);
    if (tab === 'gallery') loadHouseholdGallery(id, root);
    if (tab === 'video') loadHouseholdVideos(id, root);
    if (tab === 'timeline') loadHouseholdTimeline(id, root);
  }
  async function fetchHouseholdFiles(id, extra = {}) {
    const params = new URLSearchParams({ module: 'household', entityId: String(id), page: String(extra.page || 1), pageSize: String(extra.pageSize || 24) });
    if (extra.search) params.set('search', extra.search);
    if (extra.fileType) params.set('fileType', extra.fileType);
    if (extra.category) params.set('category', extra.category);
    const result = await api('/api/files?' + params.toString());
    return Array.isArray(result) ? { items: result, total: result.length, page: 1, pageSize: result.length || 24 } : (result && typeof result === 'object' ? result : { items: [], total: 0, page: 1, pageSize: 24 });
  }

  async function loadHouseholdFiles(id, root, page = 1) {
    const pane = $('[data-household-pane="files"]', root);
    if (!pane || (pane.dataset.loaded === '1' && Number(pane.dataset.page || 1) === page)) return;
    pane.innerHTML = '<div class="text-muted small py-3">' + t('Dang tai tai lieu') + '</div>';
    try {
      const search = pane.dataset.search || '';
      const data = await fetchHouseholdFiles(id, { page, pageSize: 20, search });
      pane.innerHTML = renderHouseholdFilesPanel(data, search);
      pane.dataset.loaded = '1';
      pane.dataset.page = String(data.page || page);
      bindHouseholdFilePanel(pane, id, root);
    } catch (error) { pane.innerHTML = '<div class="alert alert-danger py-2">' + esc(error.message) + '</div>'; }
  }

  function renderHouseholdFilesPanel(data, search) {
    data = data && typeof data === 'object' ? data : {};
    const files = dataItems(data.items);
    const options = sectionOptions.household.map(([section, fileType, label]) => '<option value="' + esc(section) + '" data-file-type="' + esc(fileType) + '">' + esc(label) + '</option>').join('');
    return '<section class="mb-3" id="digitalProfileFiles"><div class="d-flex flex-wrap justify-content-between align-items-center gap-2 border-bottom pb-2 mb-2"><h6 class="mb-0">' + t('Tai lieu dinh kem') + '</h6><div class="input-group input-group-sm" style="max-width:280px"><input class="form-control" data-household-file-search value="' + esc(search) + '" placeholder="' + t('Tim theo ten hoac loai') + '"><button class="btn btn-outline-secondary" type="button" data-platform-action="digitalProfile.householdFiles.search" data-household-file-search-btn><i class="fa-solid fa-magnifying-glass"></i></button></div></div>'
      + '<form class="row g-2 align-items-end mb-2" data-profile-upload><div class="col-md-3"><label class="form-label small">' + t('Loai tai lieu') + '</label><select name="profileSection" class="form-select form-select-sm">' + options + '</select></div><div class="col-md-4"><label class="form-label small">' + t('Mo ta') + '</label><input name="description" class="form-control form-control-sm"></div><div class="col-md-3"><label class="form-label small">File</label><input name="file" type="file" class="form-control form-control-sm" multiple required></div><div class="col-md-2"><button class="btn btn-sm btn-primary w-100" type="submit"><i class="fa-solid fa-upload"></i> ' + t('Tai len') + '</button></div></form>'
      + renderFileTable(files)
      + renderSimplePager(data, 'household-files')
      + '</section>';
  }

  function renderFileTable(files) {
    files = dataItems(files);
    if (!files.length) return '<div class="text-muted small">' + t('Chua co tai lieu dinh kem') + '</div>';
    return '<div class="table-responsive"><table class="table table-sm align-middle"><thead><tr><th>' + t('Ten hien thi') + '</th><th>' + t('Loai') + '</th><th>' + t('Mo ta') + '</th><th>' + t('Phien ban') + '</th><th>' + t('Ngay tai len') + '</th><th>' + t('Nguoi tai len') + '</th><th>' + t('Dung luong') + '</th><th class="text-end">' + t('Thao tac') + '</th></tr></thead><tbody>'
      + files.map(file => '<tr><td>' + esc(file.display_name || file.original_name || file.file_name || '') + '</td><td>' + esc(sectionLabel(file.profile_section || file.category || file.file_type)) + '</td><td>' + esc(file.description || '') + '</td><td>' + esc(file.version || '') + '</td><td>' + esc(dateText(file.created_at)) + '</td><td>' + esc(file.created_by_name || file.created_by_email || file.created_by || '') + '</td><td>' + esc(formatSize(file.file_size)) + '</td><td class="text-end"><div class="btn-group btn-group-sm"><button class="btn btn-outline-primary" type="button" data-platform-action="digitalProfile.file.preview" data-file-id="' + Number(file.id || 0) + '"><i class="fa-solid fa-eye"></i></button><button class="btn btn-outline-secondary" type="button" data-platform-action="digitalProfile.file.download" data-file-id="' + Number(file.id || 0) + '"><i class="fa-solid fa-download"></i></button><button class="btn btn-outline-primary" type="button" data-platform-action="digitalProfile.file.edit" data-file-id="' + Number(file.id || 0) + '" data-file-name="' + esc(file.file_name || file.original_name || '') + '" data-file-description="' + esc(file.description || '') + '"><i class="fa-solid fa-pen"></i></button><button class="btn btn-outline-danger" type="button" data-platform-action="digitalProfile.file.delete" data-file-id="' + Number(file.id || 0) + '"><i class="fa-solid fa-trash"></i></button></div></td></tr>').join('')
      + '</tbody></table></div>';
  }

  function bindHouseholdFilePanel(pane, id, root) {
    $('[data-profile-upload]', pane)?.addEventListener('submit', event => uploadHouseholdFile(event, id, root));
    $('[data-household-file-search]', pane)?.addEventListener('keydown', event => { if (event.key === 'Enter') { event.preventDefault(); searchHouseholdFilesFromAction(event.currentTarget); } });
    bindSharedFileButtons(pane, 'household', id, () => { pane.dataset.loaded = '0'; loadHouseholdFiles(id, root, Number(pane.dataset.page || 1)); });
  }

  async function uploadHouseholdFile(event, id, root) {
    event.preventDefault();
    const form = event.currentTarget;
    const data = new FormData();
    const option = form.elements.profileSection.selectedOptions[0];
    data.append('module', 'household');
    data.append('entityId', id);
    data.append('profileSection', form.elements.profileSection.value);
    data.append('fileType', option?.dataset.fileType || 'OTHER');
    data.append('description', form.elements.description.value || '');
    Array.from(form.elements.file.files || []).forEach(item => data.append('file[]', item));
    await api('/api/files', { method: 'POST', body: data });
    show(t('Da tai len tai lieu'));
    ['files','gallery','video','timeline'].forEach(name => { const pane = $('[data-household-pane="' + name + '"]', root); if (pane) pane.dataset.loaded = '0'; });
    loadHouseholdFiles(id, root, 1);
  }

  async function loadHouseholdGallery(id, root, page = 1) {
    const pane = $('[data-household-pane="gallery"]', root);
    if (!pane || (pane.dataset.loaded === '1' && Number(pane.dataset.page || 1) === page)) return;
    pane.innerHTML = '<div class="text-muted small py-3">' + t('Dang tai thu vien anh') + '</div>';
    try {
      const search = pane.dataset.search || '';
      const data = await fetchHouseholdFiles(id, { page, pageSize: 12, search, fileType: 'PHOTO' });
      const imageItems = dataItems(data.items).filter(isImageFile);
      pane.innerHTML = renderGalleryPanel(data, imageItems, search);
      pane.__TenantAppGalleryItems = imageItems;
      pane.dataset.loaded = '1';
      pane.dataset.page = String(data.page || page);
      hydrateAuthPreviews(pane);
      bindSharedFileButtons(pane, 'household', id, () => { pane.dataset.loaded = '0'; loadHouseholdGallery(id, root, Number(pane.dataset.page || 1)); });
    } catch (error) { pane.innerHTML = '<div class="alert alert-danger py-2">' + esc(error.message) + '</div>'; }
  }

  function renderGalleryPanel(data, files, search) {
    data = data && typeof data === 'object' ? data : {};
    files = dataItems(files);
    return '<section class="mb-3"><div class="d-flex flex-wrap justify-content-between align-items-center gap-2 border-bottom pb-2 mb-2"><h6 class="mb-0">' + t('Thu vien anh') + '</h6><div class="input-group input-group-sm" style="max-width:280px"><input class="form-control" data-gallery-search value="' + esc(search) + '" placeholder="' + t('Tim theo ten hoac loai anh') + '"><button class="btn btn-outline-secondary" type="button" data-platform-action="digitalProfile.gallery.search" data-gallery-search-btn><i class="fa-solid fa-magnifying-glass"></i></button></div></div>'
      + (files.length ? '<div class="row g-2">' + files.map((file, index) => '<div class="col-6 col-md-4 col-lg-3"><button class="border rounded p-0 w-100 bg-white text-start" type="button" data-platform-action="digitalProfile.gallery.open" data-gallery-index="' + index + '"><img data-auth-preview="' + Number(file.id || 0) + '" class="img-fluid w-100" style="aspect-ratio:4/3;object-fit:cover" loading="lazy" alt="' + esc(file.display_name || file.original_name || '') + '"><span class="d-block small p-2 text-truncate">' + esc(file.display_name || file.original_name || '') + '</span></button><div class="btn-group btn-group-sm w-100 mt-1"><button class="btn btn-outline-secondary" type="button" data-platform-action="digitalProfile.file.download" data-file-id="' + Number(file.id || 0) + '"><i class="fa-solid fa-download"></i></button><button class="btn btn-outline-danger" type="button" data-platform-action="digitalProfile.file.delete" data-file-id="' + Number(file.id || 0) + '"><i class="fa-solid fa-trash"></i></button></div></div>').join('') + '</div>' : '<div class="text-muted small">' + t('Chua co anh') + '</div>')
      + renderSimplePager(data, 'household-gallery') + '</section>';
  }

  async function loadHouseholdVideos(id, root, page = 1) {
    const pane = $('[data-household-pane="video"]', root);
    if (!pane || (pane.dataset.loaded === '1' && Number(pane.dataset.page || 1) === page)) return;
    pane.innerHTML = '<div class="text-muted small py-3">' + t('Dang tai video') + '</div>';
    try {
      const data = await fetchHouseholdFiles(id, { page, pageSize: 8, fileType: 'VIDEO' });
      const videos = dataItems(data.items);
      pane.innerHTML = '<section class="mb-3"><h6 class="border-bottom pb-2 mb-2">Video</h6>' + (videos.length ? '<div class="row g-2">' + videos.map(file => '<div class="col-md-6"><div class="border rounded p-2"><video class="w-100" controls preload="metadata" data-auth-preview="' + Number(file.id || 0) + '"></video><div class="fw-semibold mt-2">' + esc(file.display_name || file.original_name || '') + '</div><div class="small text-muted">' + t('Dung luong') + ': ' + esc(formatSize(file.file_size)) + ' <span data-video-duration></span></div><div class="btn-group btn-group-sm mt-2"><button class="btn btn-outline-secondary" type="button" data-platform-action="digitalProfile.file.download" data-file-id="' + Number(file.id || 0) + '"><i class="fa-solid fa-download"></i></button><button class="btn btn-outline-danger" type="button" data-platform-action="digitalProfile.file.delete" data-file-id="' + Number(file.id || 0) + '"><i class="fa-solid fa-trash"></i></button></div></div></div>').join('') + '</div>' : '<div class="text-muted small">' + t('Chua co video') + '</div>') + renderSimplePager(data, 'household-video') + '</section>';
      pane.dataset.loaded = '1';
      pane.dataset.page = String(data.page || page);
      hydrateAuthPreviews(pane);
      $$('video', pane).forEach(video => video.addEventListener('loadedmetadata', () => { const host = video.parentElement?.querySelector('[data-video-duration]'); if (host) host.textContent = ' - ' + t('Thoi luong') + ': ' + formatDuration(video.duration); }));
      bindSharedFileButtons(pane, 'household', id, () => { pane.dataset.loaded = '0'; loadHouseholdVideos(id, root, Number(pane.dataset.page || 1)); });
    } catch (error) { pane.innerHTML = '<div class="alert alert-danger py-2">' + esc(error.message) + '</div>'; }
  }

  function renderHouseholdGps(profile) {
    const row = profile.profile || {};
    const hasGps = hasValue(row.latitude) && hasValue(row.longitude);
    const mapUrl = hasGps ? 'https://www.openstreetmap.org/?mlat=' + encodeURIComponent(row.latitude) + '&mlon=' + encodeURIComponent(row.longitude) + '#map=18/' + encodeURIComponent(row.latitude) + '/' + encodeURIComponent(row.longitude) : '';
    const directionUrl = hasGps ? 'https://www.openstreetmap.org/directions?engine=fossgis_osrm_car&route=;' + encodeURIComponent(row.latitude + ',' + row.longitude) : '';
    return '<section class="mb-3"><h6 class="border-bottom pb-2 mb-2">' + t('Thông tin GPS / GIS') + '</h6><div class="row g-2">'
      + '<div class="col-md-6"><div class="border rounded p-2 h-100"><div class="text-muted small">' + t('Toa do hien tai') + '</div><div class="fw-semibold">' + esc(hasGps ? row.latitude + ', ' + row.longitude : t('Chua co toa do GIS')) + '</div></div></div>'
      + '<div class="col-md-3"><div class="border rounded p-2 h-100"><div class="text-muted small">' + t('Nguon') + '</div><div class="fw-semibold">' + esc(row.location_source || '') + '</div></div></div>'
      + '<div class="col-md-3"><div class="border rounded p-2 h-100"><div class="text-muted small">' + t('Cap nhat') + '</div><div class="fw-semibold">' + esc(dateText(row.location_updated_at)) + '</div></div></div>'
      + '</div><div class="d-flex flex-wrap gap-2 mt-2"><button class="btn btn-sm btn-outline-primary" type="button" data-platform-action="digitalProfile.gps.open" data-gps-action="gis"><i class="fa-solid fa-map-location-dot"></i> ' + t('Xem tren GIS') + '</button>'
      + (hasGps ? '<a class="btn btn-sm btn-outline-secondary" target="_blank" rel="noopener" href="' + esc(mapUrl) + '"><i class="fa-solid fa-map"></i> ' + t('Xem ban do') + '</a><a class="btn btn-sm btn-outline-secondary" target="_blank" rel="noopener" href="' + esc(directionUrl) + '"><i class="fa-solid fa-route"></i> ' + t('Chi duong') + '</a>' : '')
      + '</div><div class="text-muted small mt-2">' + t('Toa do duoc doc tu du lieu GIS cua ho khong tao nguon GPS rieng') + '</div></section>';
  }

  async function loadHouseholdTimeline(id, root) {
    const pane = $('[data-household-pane="timeline"]', root);
    if (!pane || pane.dataset.loaded === '1') return;
    pane.innerHTML = '<div class="text-muted small py-3">' + t('Dang tai timeline') + '</div>';
    try {
      const items = await api('/api/profiles/timeline/household/' + encodeURIComponent(id));
      pane.innerHTML = renderTimeline(Array.isArray(items) ? items : []);
      pane.dataset.loaded = '1';
    } catch (error) { pane.innerHTML = '<div class="alert alert-danger py-2">' + esc(error.message) + '</div>'; }
  }

  function bindSharedFileButtons(root, type, id, afterChange) {
    applyProfilePermissions(root);
  }

  function renderSimplePager(data, target) {
    const total = Number(data.total || 0), pageSize = Number(data.pageSize || 24), page = Number(data.page || 1);
    const pages = Math.max(1, Math.ceil(total / pageSize));
    if (pages <= 1) return '';
    return '<div class="d-flex justify-content-end gap-1 mt-2"><button class="btn btn-sm btn-outline-secondary" type="button" data-platform-action="digitalProfile.page.go" data-page-target="' + esc(target) + '" data-page="' + Math.max(1, page - 1) + '" ' + (page <= 1 ? 'disabled' : '') + '>' + t('Truoc') + '</button><span class="small text-muted align-self-center">' + page + '/' + pages + '</span><button class="btn btn-sm btn-outline-secondary" type="button" data-platform-action="digitalProfile.page.go" data-page-target="' + esc(target) + '" data-page="' + Math.min(pages, page + 1) + '" ' + (page >= pages ? 'disabled' : '') + '>' + t('Sau') + '</button></div>';
  }

  function openMediaLightbox(items, index) {
    items = dataItems(items);
    if (!items.length) return;
    let current = Math.max(0, Math.min(index, items.length - 1));
    let zoom = 1;
    const modal = document.createElement('div');
    modal.className = 'modal fade';
    modal.tabIndex = -1;
    modal.innerHTML = '<div class="modal-dialog modal-xl modal-dialog-centered"><div class="modal-content"><div class="modal-header"><h6 class="modal-title"></h6><div class="btn-group btn-group-sm ms-auto me-2"><button class="btn btn-outline-secondary" type="button" data-platform-action="digitalProfile.lightbox.prev"><i class="fa-solid fa-chevron-left"></i></button><button class="btn btn-outline-secondary" type="button" data-platform-action="digitalProfile.lightbox.zoomOut"><i class="fa-solid fa-magnifying-glass-minus"></i></button><button class="btn btn-outline-secondary" type="button" data-platform-action="digitalProfile.lightbox.zoomIn"><i class="fa-solid fa-magnifying-glass-plus"></i></button><button class="btn btn-outline-secondary" type="button" data-platform-action="digitalProfile.lightbox.next"><i class="fa-solid fa-chevron-right"></i></button></div><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div><div class="modal-body text-center overflow-auto" style="max-height:75vh"><img data-lightbox-image class="img-fluid" alt=""></div></div></div>';
    document.body.appendChild(modal);
    const instance = new bootstrap.Modal(modal);
    const render = () => {
      const file = items[current] || {};
      zoom = Math.max(0.5, Math.min(3, zoom));
      $('.modal-title', modal).textContent = file.display_name || file.original_name || '';
      const img = $('[data-lightbox-image]', modal);
      loadPreviewBlob(file.id).then(url => { img.src = url; }).catch(() => { img.alt = t('Không tải được anh'); });
      img.style.transform = 'scale(' + zoom + ')';
      img.style.transformOrigin = 'center center';
    };
    modal.__TenantAppLightboxState = {
      prev: () => { current = (current + items.length - 1) % items.length; zoom = 1; render(); },
      next: () => { current = (current + 1) % items.length; zoom = 1; render(); },
      zoomIn: () => { zoom += 0.25; render(); },
      zoomOut: () => { zoom -= 0.25; render(); }
    };
    modal.addEventListener('hidden.bs.modal', () => modal.remove());
    render();
    instance.show();
  }

  async function loadPreviewBlob(id) {
    const response = await fetch('/api/files/' + encodeURIComponent(id) + '/preview', { headers: { Authorization: 'Bearer ' + App.token }, cache: 'no-store' });
    if (!response.ok) throw new Error('Preview failed');
    return URL.createObjectURL(await response.blob());
  }

  function hydrateAuthPreviews(root) {
    $$('[data-auth-preview]', root).forEach(async element => {
      if (element.dataset.previewLoaded === '1') return;
      element.dataset.previewLoaded = '1';
      try {
        const url = await loadPreviewBlob(element.dataset.authPreview);
        element.src = url;
        if (element.tagName !== 'VIDEO') {
          element.addEventListener('load', () => setTimeout(() => URL.revokeObjectURL(url), 60000), { once: true });
        }
      } catch (error) {
        element.removeAttribute('src');
      }
    });
  }
  function handleGpsAction(action, row) {
    if (action === 'gis' && window.TenantAppNavigationController && typeof window.TenantAppNavigationController.navigate === 'function') {
      closeModal('detailModal');
      window.TenantAppNavigationController.navigate('gis');
      if (window.focusHouseholdMarker) setTimeout(() => window.focusHouseholdMarker(row.id), 400);
    }
  }

  function sectionLabel(value) {
    const found = sectionOptions.household.concat(sectionOptions.citizen).find(item => item[0] === value || item[1] === value);
    return found ? found[2] : t(value);
  }

  function isImageFile(file) {
    const type = String(file.file_type || '').toUpperCase();
    const mime = String(file.mime_type || '').toLowerCase();
    return ['PHOTO', 'IMAGE'].includes(type) || mime.startsWith('image/');
  }

  registerDigitalProfilePlatformActions();

  function formatDuration(value) {
    const seconds = Math.max(0, Math.round(Number(value || 0)));
    const min = Math.floor(seconds / 60);
    const sec = String(seconds % 60).padStart(2, '0');
    return min + ':' + sec;
  }
})();
