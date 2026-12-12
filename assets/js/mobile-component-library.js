(function (window, document) {
  'use strict';

  var mobileQuery = null;
  var scheduled = false;
  var gisDataSyncScheduled = false;
  var moduleShellEnabled = true;
  var filterStates = Object.create(null);
  var adapterReadyPromises = Object.create(null);
  var enabledModuleScreens = [
    'householdsScreen', 'personsScreen', 'temporaryResidenceScreen', 'temporaryAbsenceScreen', 'movementsScreen',
    'partyMembersScreen', 'workTasksScreen', 'workCalendarScreen', 'documentsScreen', 'financeScreen',
    'gisScreen', 'publicAssetsScreen', 'housesScreen', 'vehiclesScreen', 'agriculturalLandScreen',
    'businessHouseholdsScreen', 'contributionsScreen', 'agricultureScreen', 'livestockScreen', 'photoGalleryScreen', 'complaintsScreen', 'dataQualityScreen', 'reportsScreen',
    'operationCenterScreen', 'importScreen', 'exportExcelScreen', 'printFormsScreen',
    'systemAdminScreen', 'usersScreen', 'permissionsScreen', 'logsScreen', 'backupsScreen', 'restoreScreen', 'settingsScreen', 'appearanceScreen'
  ];
  var enabledModuleDashboards = ['dashboardHouseholds', 'dashboardPopulation', 'dashboardBusiness', 'dashboardVehicles', 'dashboardLivestock', 'dashboardGis', 'dashboardReports'];

  function text(value) {
    if (value && value.nodeType) return String(value.textContent || '').replace(/\s+/g, ' ').trim();
    return String(value == null ? '' : value);
  }

  function number(value) {
    var raw = Number(value || 0);
    if (!Number.isFinite(raw)) raw = 0;
    return raw.toLocaleString('vi-VN');
  }

  function normalizeSearchText(value) {
    var normalized = text(value).toLowerCase().replace(/đ/g, 'd').replace(/Đ/g, 'd');
    if (normalized.normalize) normalized = normalized.normalize('NFD').replace(/[\u0300-\u036f]/g, '');
    return normalized.replace(/[^\p{L}\p{N}\s-]/gu, ' ').replace(/\s+/g, ' ').trim();
  }

  function filterFieldKey(field, fallback) {
    if (field && field.key) return field.key;
    if (field && field.name) return field.name;
    if (field && field.type === 'search') return 'search';
    if (field && field.type === 'select') return 'status';
    return fallback || 'field';
  }

  function el(tag, className, attrs) {
    var node = document.createElement(tag);
    if (className) node.className = className;
    Object.keys(attrs || {}).forEach(function (key) {
      if (attrs[key] == null) return;
      node.setAttribute(key, attrs[key]);
    });
    return node;
  }

  function icon(className) {
    var node = el('i', 'fa-solid ' + className, { 'aria-hidden': 'true' });
    return node;
  }

  function append(parent, children) {
    children.forEach(function (child) {
      if (child == null) return;
      parent.appendChild(typeof child === 'string' ? document.createTextNode(child) : child);
    });
    return parent;
  }

  function AppIconButton(options) {
    var button = el('button', 'app-v2-icon-button', {
      type: 'button',
      'aria-label': options.label || options.title || 'Thao tác',
      title: options.title || options.label || ''
    });
    if (options.action) button.setAttribute('data-screen', options.action);
    if (options.proxy) button.setAttribute('data-app-v2-proxy-click', options.proxy);
    append(button, [icon(options.icon || 'fa-ellipsis')]);
    return button;
  }

  function AppButton(options) {
    var button = el('button', 'app-v2-button', { type: 'button' });
    if (options.action) button.setAttribute('data-screen', options.action);
    append(button, [icon(options.icon || 'fa-arrow-right'), el('span', '', null)]);
    button.lastChild.textContent = options.label || 'Mở';
    return button;
  }

  function AppFab(options) {
    var button = el('button', 'app-v2-fab', {
      type: 'button',
      'aria-label': options.label || 'Add new',
      title: options.label || 'Add new'
    });
    if (options.action) button.setAttribute('data-screen', options.action);
    if (options.proxy) button.setAttribute('data-app-v2-proxy-click', options.proxy);
    append(button, [icon(options.icon || 'fa-plus'), el('span', '', null)]);
    button.lastChild.textContent = options.label || 'Add new';
    return button;
  }

  function AppBadge(options) {
    var badge = el('span', 'app-v2-badge', { 'data-tone': options.tone || 'primary' });
    badge.textContent = options.label || '';
    return badge;
  }

  function AppStatusChip(options) {
    return AppBadge({
      label: options && options.label ? options.label : 'Trạng thái',
      tone: options && options.tone ? options.tone : 'neutral'
    });
  }

  function AppToolbar(items) {
    var toolbar = el('div', 'app-v2-toolbar', { role: 'toolbar' });
    (items || []).forEach(function (item) {
      var chip = el(item.action ? 'button' : 'span', 'app-v2-chip', item.action ? { type: 'button', 'data-screen': item.action } : {});
      append(chip, [icon(item.icon || 'fa-circle'), text(item.label || '')]);
      toolbar.appendChild(chip);
    });
    return toolbar;
  }

  function AppInput(options) {
    var field = el('div', 'app-v2-field');
    var id = options.id || 'app-v2-input-' + Math.random().toString(36).slice(2);
    var label = el('label', '', { for: id });
    var input = el('input', 'app-v2-input', {
      id: id,
      type: options.type || 'text',
      placeholder: options.placeholder || '',
      autocomplete: options.autocomplete || 'off',
      'data-app-v2-filter-field': filterFieldKey(options)
    });
    label.textContent = options.label || '';
    if (options.value != null) input.value = options.value;
    append(field, [label, input]);
    return field;
  }

  function AppSelect(options) {
    var field = el('div', 'app-v2-field');
    var id = options.id || 'app-v2-select-' + Math.random().toString(36).slice(2);
    var label = el('label', '', { for: id });
    var select = el('select', 'app-v2-select', { id: id, 'data-app-v2-filter-field': filterFieldKey(options) });
    label.textContent = options.label || '';
    (options.options || []).forEach(function (item) {
      var option = el('option');
      option.value = item.value == null ? item.label : item.value;
      option.textContent = item.label || item.value || '';
      select.appendChild(option);
    });
    if (options.value != null) select.value = options.value;
    append(field, [label, select]);
    return field;
  }

  function readFilterState(root) {
    var state = {};
    Array.from(root.querySelectorAll('[data-app-v2-filter-field]')).forEach(function (control) {
      var key = control.getAttribute('data-app-v2-filter-field') || control.name || 'field';
      state[key] = control.value || '';
    });
    if (state.keyword && !state.search) state.search = state.keyword;
    if (state.searchText && !state.search) state.search = state.searchText;
    return state;
  }

  function emitFilterChange(root) {
    root.dispatchEvent(new CustomEvent('app-v2-filter-change', {
      bubbles: true,
      detail: { state: readFilterState(root) }
    }));
  }

  function resetFilterControls(root) {
    Array.from(root.querySelectorAll('[data-app-v2-filter-field]')).forEach(function (control) {
      control.value = '';
    });
    emitFilterChange(root);
  }

  function applyFilterFieldValues(root, state) {
    Array.from(root.querySelectorAll('[data-app-v2-filter-field]')).forEach(function (control) {
      var key = control.getAttribute('data-app-v2-filter-field') || control.name || '';
      if (!key) return;
      control.value = state && state[key] != null ? state[key] : '';
    });
  }

  function AppTabs(items, selected) {
    var tabs = el('div', 'app-v2-tabs', { role: 'tablist' });
    (items || []).forEach(function (item, index) {
      var key = item.key || String(index);
      var tab = el('button', 'app-v2-tab', {
        type: 'button',
        role: 'tab',
        'aria-selected': key === selected ? 'true' : 'false'
      });
      if (item.action) tab.setAttribute('data-screen', item.action);
      tab.textContent = item.label || '';
      tabs.appendChild(tab);
    });
    return tabs;
  }

  function AppSearchControl(field) {
    var search = el('label', 'app-v2-search', { 'aria-label': field.label || 'Tìm kiếm' });
    var input = el('input', '', {
      type: 'search',
      placeholder: field.placeholder || '',
      autocomplete: 'off',
      inputmode: 'search',
      'data-app-v2-filter-field': filterFieldKey(field)
    });
    if (field.value != null) input.value = field.value;
    append(search, [icon(field.icon || 'fa-magnifying-glass'), input]);
    return search;
  }

  function AppFilterBar(options) {
    var sheet = el('section', 'app-v2-filter-sheet app-v2-filter-bar', { 'aria-label': options.label || 'Bộ lọc' });
    (options.fields || []).forEach(function (field) {
      sheet.appendChild(field.type === 'select' ? AppSelect(field) : (field.type === 'search' ? AppSearchControl(field) : AppInput(field)));
    });
    if (options.actions && options.actions.length) sheet.appendChild(AppToolbar(options.actions));
    var debounceTimer = null;
    sheet.addEventListener('input', function (event) {
      if (!event.target.matches('[data-app-v2-filter-field]')) return;
      window.clearTimeout(debounceTimer);
      debounceTimer = window.setTimeout(function () { emitFilterChange(sheet); }, 120);
    });
    sheet.addEventListener('keyup', function (event) {
      if (!event.target.matches('[data-app-v2-filter-field]')) return;
      window.clearTimeout(debounceTimer);
      debounceTimer = window.setTimeout(function () { emitFilterChange(sheet); }, 120);
    });
    sheet.addEventListener('change', function (event) {
      if (event.target.matches('[data-app-v2-filter-field]')) emitFilterChange(sheet);
    });
    sheet.addEventListener('click', function (event) {
      var button = event.target.closest('button');
      if (!button) return;
      var actionText = normalizeSearchText(button.textContent + ' ' + button.getAttribute('title') + ' ' + button.innerHTML);
      if (/rotate-right|reset|dat lai|lam moi/.test(actionText)) resetFilterControls(sheet);
      else if (/filter|ap dung/.test(actionText)) emitFilterChange(sheet);
    });
    return sheet;
  }

  function AppFilterSheet(options) {
    return AppFilterBar(options);
  }

  function AppMapToolbar(items) {
    var toolbar = el('div', 'app-v2-toolbar app-v2-map-toolbar', { role: 'toolbar', 'aria-label': 'Công cụ bản đồ' });
    (items || []).forEach(function (item) {
      var button = AppIconButton({ icon: item.icon || 'fa-circle', label: item.label || 'Công cụ', action: item.action || null });
      if (item.proxy) button.setAttribute('data-app-v2-proxy-click', item.proxy);
      toolbar.appendChild(button);
    });
    return toolbar;
  }

  function AppBottomSheet(options) {
    var sheet = el('section', 'app-v2-bottom-sheet', {
      'aria-label': options.label || 'Bottom sheet',
      'data-open': options.open ? 'true' : 'false'
    });
    append(sheet, [el('span', 'app-v2-bottom-sheet-handle')]);
    if (options.title) {
      var title = el('h2', 'app-v2-section-title');
      title.textContent = options.title;
      sheet.appendChild(title);
    }
    if (options.body) sheet.appendChild(options.body);
    return sheet;
  }

  function AppHeader(options) {
    var header = el('section', 'app-v2-hero', { 'aria-label': options.aria || options.title || 'Tiêu đề' });
    var row = el('div', 'app-v2-header');
    var group = el('div', 'app-v2-title-group');
    var eyebrow = el('span', 'app-v2-eyebrow');
    var title = el('h1', 'app-v2-title');
    var subtitle = el('p', 'app-v2-subtitle');
    eyebrow.textContent = options.eyebrow || '';
    title.textContent = options.title || '';
    subtitle.textContent = options.subtitle || '';
    append(group, [eyebrow, title, subtitle]);
    append(row, [
      group,
      AppIconButton({ icon: options.icon || 'fa-bell', label: options.iconLabel || 'Thông báo' })
    ]);
    append(header, [row]);
    return header;
  }

  function AppSection(options) {
    var section = el('section', 'app-v2-section', { 'aria-label': options.title || 'Khu vực' });
    var head = el('div', 'app-v2-section-head');
    var title = el('h2', 'app-v2-section-title');
    title.textContent = options.title || '';
    var meta = el('span', 'app-v2-section-meta');
    meta.textContent = options.meta || '';
    append(head, [title, meta]);
    append(section, [head]);
    return section;
  }

  function AppCard(options) {
    var card = el('article', 'app-v2-card');
    if (options.title) {
      var title = el('h3', 'app-v2-section-title');
      title.textContent = options.title;
      append(card, [title]);
    }
    if (options.body) append(card, [options.body]);
    return card;
  }

  function AppStatCard(options) {
    var card = el('article', 'app-v2-stat-card');
    var label = el('span', 'app-v2-stat-label');
    var value = el('strong', 'app-v2-stat-value');
    var meta = el('span', 'app-v2-stat-meta');
    var iconWrap = el('span', 'app-v2-card-icon');
    label.textContent = options.label || '';
    value.textContent = options.value || '0';
    meta.textContent = options.meta || '';
    append(iconWrap, [icon(options.icon || 'fa-chart-simple')]);
    append(card, [label, value, meta, iconWrap]);
    return card;
  }

  function AppSummaryCard(options) {
    var card = el('article', 'app-v2-card app-v2-summary-card');
    var iconWrap = el('span', 'app-v2-card-icon');
    var group = el('div', 'app-v2-title-group');
    var label = el('span', 'app-v2-list-title');
    var value = el('p', 'app-v2-summary-value');
    var note = el('p', 'app-v2-summary-note');
    label.textContent = options.label || '';
    value.textContent = options.value || '';
    note.textContent = options.note || '';
    append(iconWrap, [icon(options.icon || 'fa-chart-simple')]);
    append(group, [label, value, note]);
    append(card, [iconWrap, group]);
    return card;
  }

  function updateListSummary(summary, options, total) {
    if (!summary) return;
    var safeTotal = Number(total || 0);
    if (!Number.isFinite(safeTotal)) safeTotal = 0;
    var label = (options && options.label) || 'Danh sách';
    var unit = (options && options.unit) || 'bản ghi';
    var labelNode = summary.querySelector('.app-v2-list-summary-label');
    var valueNode = summary.querySelector('.app-v2-list-summary-value');
    if (labelNode) labelNode.textContent = label + ':';
    if (valueNode) valueNode.textContent = number(safeTotal) + ' ' + unit;
    summary.setAttribute('data-app-v2-list-count', String(safeTotal));
  }

  function AppListSummary(options) {
    var summary = el('div', 'app-v2-list-summary', { 'data-app-v2-list-summary': 'true', 'aria-live': 'polite' });
    append(summary, [el('span', 'app-v2-list-summary-label'), el('strong', 'app-v2-list-summary-value')]);
    updateListSummary(summary, options || {}, options && options.total);
    return summary;
  }

  function AppPagination(options) {
    var state = options || {};
    var page = Math.max(1, Number(state.page || 1));
    var totalPages = Math.max(1, Number(state.totalPages || 1));
    var total = Math.max(0, Number(state.total || 0));
    var pager = el('nav', 'app-v2-pagination', {
      'aria-label': 'Phan trang danh sach',
      'data-app-v2-pagination': 'true'
    });
    var previous = el('button', 'app-v2-button app-v2-pagination-button', {
      type: 'button',
      'data-app-v2-page': String(Math.max(1, page - 1))
    });
    var next = el('button', 'app-v2-button app-v2-pagination-button', {
      type: 'button',
      'data-app-v2-page': String(Math.min(totalPages, page + 1))
    });
    var status = el('span', 'app-v2-pagination-status');
    var end = el('span', 'app-v2-pagination-end');
    append(previous, [icon('fa-arrow-left'), el('span')]);
    previous.lastChild.textContent = 'Trang truoc';
    append(next, [el('span'), icon('fa-arrow-right')]);
    next.firstChild.textContent = 'Trang sau';
    if (page <= 1) previous.setAttribute('disabled', 'disabled');
    if (page >= totalPages) next.setAttribute('disabled', 'disabled');
    status.textContent = 'Trang ' + page + ' / ' + totalPages;
    end.textContent = totalPages <= 1 || page >= totalPages ? 'Da hien thi het du lieu' : 'Con ' + number(Math.max(0, total - page * Number(state.pageSize || 0))) + ' ban ghi';
    append(pager, [previous, status, next, end]);
    return pager;
  }

  function AppEndState(options) {
    var done = el('div', 'app-v2-end-state', { role: 'status', 'aria-live': 'polite' });
    append(done, [icon(options && options.icon || 'fa-circle-check'), text(options && options.message || 'Da hien thi het du lieu')]);
    return done;
  }

  function AppEmptyState(options) {
    var empty = el('div', 'app-v2-empty');
    append(empty, [icon(options.icon || 'fa-inbox'), text(options.message || 'Chưa có dữ liệu')]);
    return empty;
  }

  function AppLoading(options) {
    var loading = el('div', 'app-v2-loading', { role: 'status', 'aria-live': 'polite' });
    append(loading, [el('span', 'app-v2-spinner'), text(options && options.message ? options.message : 'Đang tải dữ liệu')]);
    return loading;
  }

  function AppBottomNavigation(items, current) {
    var nav = el('nav', 'app-v2-bottom-nav', { 'aria-label': 'Điều hướng Mobile v2' });
    (items || []).slice(0, 5).forEach(function (item) {
      var button = el('button', '', { type: 'button', 'data-screen': item.action || '' });
      if ((item.action || '') === current) button.setAttribute('aria-current', 'page');
      append(button, [icon(item.icon || 'fa-circle'), el('span')]);
      button.lastChild.textContent = item.label || '';
      nav.appendChild(button);
    });
    return nav;
  }

  function AppDrawer(options) {
    var drawer = el('aside', 'app-v2-drawer', {
      'aria-label': options.label || 'Menu',
      'data-open': options.open ? 'true' : 'false'
    });
    var panel = el('div', 'app-v2-drawer-panel');
    append(panel, [options.body || AppEmptyState({ message: 'Chưa có nội dung menu' })]);
    append(drawer, [panel]);
    return drawer;
  }

  function AppModal(options) {
    var modal = el('section', 'app-v2-modal', {
      role: 'dialog',
      'aria-modal': 'true',
      'aria-label': options.title || 'Hộp thoại',
      'data-open': options.open ? 'true' : 'false'
    });
    var panel = el('div', 'app-v2-modal-panel');
    var header = AppSection({ title: options.title || 'Chi tiết', meta: options.meta || '' });
    var body = el('div', 'app-v2-card');
    var footer = el('div', 'app-v2-toolbar');
    append(body, [options.body || AppEmptyState({ message: 'Chưa có nội dung' })]);
    append(footer, [AppButton({ label: options.confirmLabel || 'Xong', icon: 'fa-check' })]);
    append(panel, [header, body, footer]);
    append(modal, [panel]);
    return modal;
  }

  function listItem(options) {
    var item = el('article', 'app-v2-list-item');
    var iconWrap = el('span', 'app-v2-card-icon');
    var textWrap = el('div', 'app-v2-title-group');
    var title = el('span', 'app-v2-list-title');
    var subtitle = el('span', 'app-v2-list-subtitle');
    title.textContent = options.title || '';
    subtitle.textContent = options.subtitle || '';
    append(iconWrap, [icon(options.icon || 'fa-circle')]);
    append(textWrap, [title, subtitle]);
    append(item, [iconWrap, textWrap]);
    if (options.action) append(item, [AppIconButton({ icon: 'fa-arrow-right', label: options.actionLabel || 'Mở', action: options.action })]);
    return item;
  }

  function AppMetricRow(options) {
    var row = el('div', 'app-v2-metric-row');
    var label = el('span');
    var value = el('strong');
    label.textContent = options.label || '';
    value.textContent = options.value || '0';
    append(row, [label, value]);
    return row;
  }

  function AppList(items) {
    var list = el('div', 'app-v2-list');
    (items || []).forEach(function (item) {
      list.appendChild(item && item.nodeType ? item : listItem(item || {}));
    });
    return list;
  }

  function AppRecordCard(options) {
    var cardAttrs = {};
    if (options.primaryProxy) {
      cardAttrs.role = 'button';
      cardAttrs.tabindex = '0';
      cardAttrs['data-app-v2-primary-proxy'] = options.primaryProxy;
    }
    var card = el('article', 'app-v2-card app-v2-record-card', cardAttrs);
    var iconWrap = el('span', 'app-v2-card-icon');
    var textWrap = el('div', 'app-v2-title-group');
    var title = el('h3', 'app-v2-record-title');
    var meta = el('p', 'app-v2-record-meta');
    var summaryFields = options.summaryFields || [];
    var previewNode = null;
    title.textContent = options.title || 'Bản ghi';
    meta.textContent = options.meta || 'Đang cập nhật';
    append(iconWrap, [icon(options.icon || 'fa-file-lines')]);
    append(textWrap, [title]);
    if (options.badgeHistoryButton) {
      var badgeHistory = el('div', 'd-flex align-items-center flex-wrap gap-2 mb-1', { 'data-app-v2-party-badge': 'true' });
      var badgeLabel = el('span', 'small text-muted');
      badgeLabel.textContent = 'Huy hiệu Đảng';
      append(badgeHistory, [badgeLabel, options.badgeHistoryButton.cloneNode(true)]);
      textWrap.appendChild(badgeHistory);
    }
    if (summaryFields.length) {
      var summary = el('div', 'app-v2-record-summary');
      summaryFields.forEach(function (field) {
        var chip = el('span', 'app-v2-record-summary-chip');
        if (field.key) chip.setAttribute('data-app-v2-summary-key', field.key);
        if (field.tone) chip.setAttribute('data-tone', field.tone);
        chip.textContent = field.label ? field.label + ': ' + field.value : field.value;
        summary.appendChild(chip);
      });
      textWrap.appendChild(summary);
      previewNode = summary;
    } else {
      textWrap.appendChild(meta);
      previewNode = meta;
    }
    if (options.badges && options.badges.length) {
      var tags = el('div', 'app-v2-record-tags');
      options.badges.forEach(function (badge) {
        tags.appendChild(AppBadge(badge));
      });
      textWrap.appendChild(tags);
    }
    if (options.details && options.details.length) {
      var extraDetails = options.details.slice(0);
      if (extraDetails.length) {
        var more = el('details', 'app-v2-record-more');
        var summary = el('summary');
        var moreDetails = el('dl', 'app-v2-record-more-details');
        more.addEventListener('toggle', function () {
          if (previewNode) previewNode.hidden = more.open;
        });
        summary.textContent = 'Thêm thông tin';
        extraDetails.forEach(function (field) {
          var item = el('div', 'app-v2-record-field');
          var term = el('dt');
          var value = el('dd');
          term.textContent = field.label || '';
          value.textContent = field.value || '';
          append(item, [term, value]);
          moreDetails.appendChild(item);
        });
        append(more, [summary, moreDetails]);
        textWrap.appendChild(more);
      }
    }
    append(card, [iconWrap, textWrap]);
    if (options.householdPhotoId && typeof window.hydrateAuthenticatedPreviews === 'function') {
      var photo = el('img', 'rounded object-fit-cover', {
        alt: 'Ảnh hộ', width: '100', height: '100', decoding: 'async',
        'data-auth-preview': options.householdPhotoId
      });
      photo.addEventListener('load', function () {
        if (photo.naturalWidth) iconWrap.replaceWith(photo);
      }, { once: true });
      var preview = el('div');
      preview.appendChild(photo);
      window.hydrateAuthenticatedPreviews(preview);
    }
    var actions = el('div', 'app-v2-record-actions');
    (options.actions || []).slice(0, 3).forEach(function (item) {
      actions.appendChild(AppIconButton(item));
    });
    var target = options.householdActionTarget;
    if (target) {
      card.classList.add('app-v2-household-card');
      card.appendChild(householdPhoneField(target));
    }
    if (target && window.TenantAppCanAccess?.('gis', 'update')) {
      var locate = AppIconButton({ icon: 'fa-location-crosshairs', label: 'Định vị' });
      locate.dataset.platformAction = 'householdLocation.gps';
      locate.dataset.householdId = target.id;
      actions.appendChild(locate);
    }
    if (target && window.TenantAppCanAccess?.('file', 'upload')) {
      var capture = AppIconButton({ icon: 'fa-camera', label: 'Chụp ảnh' });
      capture.dataset.platformAction = 'householdPhoto.captureForHousehold';
      capture.dataset.householdId = target.id;
      capture.dataset.householdCode = target.code;
      append(actions, [capture, el('input', 'd-none', {
        type: 'file', accept: 'image/*', capture: 'environment', 'data-household-quick-camera': 'true'
      })]);
    }
    if (actions.childElementCount) {
      card.appendChild(actions);
    } else if (options.action) {
      append(card, [AppIconButton({ icon: 'fa-ellipsis', label: 'Thao tác', action: options.action })]);
    }
    if (options.personPresenceTarget && window.TenantAppCanAccess?.('citizen', 'update')) {
      card.appendChild(personPresenceField(options.personPresenceTarget));
    }
    return card;
  }

  function personPresenceField(target) {
    var form = el('form', 'd-flex align-items-center flex-wrap gap-2');
    form.style.gridColumn = '1 / -1';
    var name = 'person-presence-' + target.id;
    var label = el('label', 'small fw-semibold', { for: name });
    label.textContent = 'Hiện diện';
    var select = el('select', 'form-select form-select-sm w-auto flex-grow-1', { id: name });
    var atHome = el('option', '', { value: 'AT_HOME' });
    atHome.textContent = 'Ở nhà';
    var away = el('option', '', { value: 'AWAY' });
    away.textContent = 'Đi vắng';
    append(select, [atHome, away]);
    select.value = target.status;
    var apply = el('button', 'btn btn-sm btn-outline-primary', { type: 'submit', disabled: '' });
    apply.textContent = 'Áp dụng';
    select.addEventListener('change', function () { apply.disabled = select.value === target.status; });
    form.addEventListener('click', function (event) { event.stopPropagation(); });
    form.addEventListener('submit', async function (event) {
      event.preventDefault();
      if (apply.disabled) return;
      select.disabled = true;
      apply.disabled = true;
      try {
        var updated = await window.api('/api/persons/' + encodeURIComponent(target.id), {
          method: 'PUT', body: { presence_status: select.value }
        });
        if (!updated) return;
        target.status = updated.presence_status;
        window.showToast('Đã cập nhật tình trạng hiện diện.', 'success');
        await window.loadPersons();
      } catch (error) {
        window.showToast(error.message || 'Không cập nhật được tình trạng hiện diện.', 'danger');
      } finally {
        select.disabled = false;
        apply.disabled = select.value === target.status;
      }
    });
    append(form, [label, select, apply]);
    return form;
  }

  function householdPhoneField(target) {
    var canEdit = window.TenantAppCanAccess?.('household', 'update');
    var field = el(canEdit ? 'form' : 'div', 'd-flex align-items-center flex-wrap gap-2');
    field.style.gridColumn = '1 / -1';
    var label = el('label', 'small fw-semibold', { for: 'household-phone-' + target.id });
    label.textContent = 'Số điện thoại chủ hộ';
    field.appendChild(label);
    if (!canEdit) {
      var value = el('span', 'small');
      value.textContent = target.phone || 'Chưa có';
      field.appendChild(value);
      return field;
    }
    field.setAttribute('data-household-phone-editor', '');
    var input = el('input', 'form-control w-auto flex-grow-1', {
      type: 'tel', id: 'household-phone-' + target.id, maxlength: '25', placeholder: 'Nhập số điện thoại'
    });
    input.style.minWidth = '0';
    input.value = target.phone;
    var save = el('button', 'btn btn-sm btn-outline-primary', { type: 'submit', 'aria-label': 'Lưu số điện thoại chủ hộ' });
    save.textContent = 'Lưu';
    field.addEventListener('click', function (event) { event.stopPropagation(); });
    field.addEventListener('focusout', function (event) {
      if (event.relatedTarget && !field.contains(event.relatedTarget)) schedule();
    });
    field.addEventListener('submit', async function (event) {
      event.preventDefault();
      if (save.disabled) return;
      save.disabled = true;
      input.readOnly = true;
      try {
        var updated = await window.api('/api/households/' + encodeURIComponent(target.id), {
          method: 'PUT', body: { phone: input.value.trim() }
        });
        if (!updated) return;
        field.removeAttribute('data-household-phone-editor');
        window.showToast('Đã lưu số điện thoại chủ hộ.', 'success');
        await window.loadHouseholds({ force: true });
      } catch (error) {
        window.showToast(error.message || 'Không lưu được số điện thoại chủ hộ.', 'danger');
      } finally {
        field.setAttribute('data-household-phone-editor', '');
        input.readOnly = false;
        save.disabled = false;
      }
    });
    append(field, [input, save]);
    return field;
  }

  function metricValue(metrics, key) {
    return metrics && Object.prototype.hasOwnProperty.call(metrics, key) ? metrics[key] : 0;
  }

  function metricValueAny(metrics, keys) {
    for (var i = 0; i < (keys || []).length; i += 1) {
      if (metrics && Object.prototype.hasOwnProperty.call(metrics, keys[i])) return metrics[keys[i]];
    }
    return 0;
  }


  function percent(value, total) {
    var denominator = Number(total || 0);
    if (!denominator) return '0%';
    return Math.round(Number(value || 0) * 1000 / denominator) / 10 + '%';
  }

  function normalizeChartItems(items) {
    return (Array.isArray(items) ? items : []).map(function (item) {
      return { label: item.label || 'Khác', value: Number(item.value || 0) };
    }).filter(function (item) {
      return item.label && item.value > 0;
    });
  }

  function AppDashboardChart(options) {
    var items = normalizeChartItems(options.items);
    var max = items.reduce(function (largest, item) { return Math.max(largest, item.value); }, 0);
    if (!items.length || !max) return null;
    var list = el('div', 'app-v2-chart-list');
    items.forEach(function (item) {
      var row = el('div', 'app-v2-chart-row');
      var label = el('span', 'app-v2-chart-label');
      var meter = document.createElement('meter');
      var value = el('strong', 'app-v2-chart-value');
      label.textContent = item.label;
      meter.className = 'app-v2-chart-meter';
      meter.min = 0;
      meter.max = max;
      meter.value = item.value;
      value.textContent = number(item.value);
      append(row, [label, meter, value]);
      list.appendChild(row);
    });
    return AppCard({ title: options.title, body: list });
  }

  function dashboardData() {
    var summary = window.App && window.App.dashboardSummary ? window.App.dashboardSummary : {};
    var metrics = summary.metrics || {};
    var charts = summary.charts || {};
    var generatedAt = summary.generatedAt || text(document.getElementById('dashboardGeneratedAt') && document.getElementById('dashboardGeneratedAt').textContent);
    var alerts = Array.isArray(summary.alerts) ? summary.alerts.slice(0, 4) : [];
    var tasks = Array.isArray(summary.tasks) ? summary.tasks.slice(0, 4) : [];
    var gis = summary.gis || {};
    var profiles = summary.profiles || {};
    var totalCitizens = Number(metricValueAny(metrics, ['total_citizens', 'population', 'citizens']) || 0);
    var totalHouseholds = Number(metricValueAny(metrics, ['total_households', 'households']) || 0);
    var insured = Number(metricValueAny(metrics, ['health_insurance_count', 'insured_count', 'health_insurance']) || 0);
    var male = Number(metricValue(metrics, 'male_count') || 0);
    var female = Number(metricValue(metrics, 'female_count') || 0);
    var temporary = Number(metricValueAny(metrics, ['temporary_count', 'temporary_residence_count']) || 0);
    var away = Number(metricValueAny(metrics, ['away_count', 'temporary_absence_count']) || 0);
    var poor = Number(metricValue(metrics, 'poor_households') || 0);
    var nearPoor = Number(metricValue(metrics, 'near_poor_households') || 0);
    var partyMembers = Number(metricValue(metrics, 'party_member_count') || 0);
    var children = Number(metricValue(metrics, 'children_count') || 0);
    var elderly = Number(metricValue(metrics, 'elderly_count') || 0);
    var workingAge = Number(metricValue(metrics, 'working_age_count') || 0);
    return {
      generatedAt: generatedAt || 'Đang cập nhật dữ liệu',
      stats: [
        { label: 'Hộ gia đình', value: number(totalHouseholds), meta: 'Tổng hộ đang quản lý', icon: 'fa-house-chimney' },
        { label: 'Nhân khẩu', value: number(totalCitizens), meta: 'Tổng nhân khẩu hiện có', icon: 'fa-users' },
        { label: 'Nam', value: number(male), meta: percent(male, totalCitizens) + ' tổng nhân khẩu', icon: 'fa-mars' },
        { label: 'Nữ', value: number(female), meta: percent(female, totalCitizens) + ' tổng nhân khẩu', icon: 'fa-venus' },
        { label: 'Đảng viên', value: number(partyMembers), meta: 'Theo hồ sơ nhân khẩu', icon: 'fa-star' },
        { label: 'Trẻ em', value: number(children), meta: percent(children, totalCitizens) + ' tổng nhân khẩu', icon: 'fa-child-reaching' },
        { label: 'Người cao tuổi', value: number(elderly), meta: percent(elderly, totalCitizens) + ' tổng nhân khẩu', icon: 'fa-person-cane' },
        { label: 'Lao động', value: number(workingAge), meta: percent(workingAge, totalCitizens) + ' tổng nhân khẩu', icon: 'fa-briefcase' },
        { label: 'BHYT', value: number(insured) + ' / ' + number(totalCitizens), meta: percent(insured, totalCitizens) + ' đã tham gia', icon: 'fa-notes-medical' },
        { label: 'Tạm trú', value: number(temporary), icon: 'fa-location-dot' },
        { label: 'Tạm vắng', value: number(away), icon: 'fa-person-walking-arrow-right' },
        { label: 'Hộ nghèo', value: number(poor), meta: 'Theo phân loại hộ', icon: 'fa-hand-holding-heart' },
        { label: 'Hộ cận nghèo', value: number(nearPoor), meta: 'Theo phân loại hộ', icon: 'fa-hands-holding' }
      ],
      charts: [
        { title: 'Cơ cấu Nam / Nữ', items: normalizeChartItems(charts.population).length ? charts.population : [{ label: 'Nam', value: male }, { label: 'Nữ', value: female }] },
        { title: 'Cơ cấu độ tuổi', items: charts.ages || [] },
        { title: 'Bảo hiểm y tế', items: [{ label: 'Có BHYT', value: insured }, { label: 'Chưa có BHYT', value: Math.max(totalCitizens - insured, 0) }] },
        { title: 'Tạm trú / Tạm vắng', items: [{ label: 'Tạm trú', value: temporary }, { label: 'Tạm vắng', value: away }] },
        { title: 'Biến động', items: charts.monthlyChanges || [] },
        { title: 'Hộ nghèo / Cận nghèo', items: normalizeChartItems(charts.poverty).length ? charts.poverty : [{ label: 'Hộ nghèo', value: poor }, { label: 'Hộ cận nghèo', value: nearPoor }] },
        { title: 'Lao động', items: charts.labor || charts.occupations || [] },
        { title: 'Hộ gia đình', items: charts.households || [] }
      ],
      quickActions: [
        { title: 'Hộ gia đình', subtitle: 'Tra cứu và cập nhật hồ sơ hộ', icon: 'fa-house-user', action: 'households' },
        { title: 'Nhân khẩu', subtitle: 'Quản lý thông tin công dân', icon: 'fa-id-card', action: 'persons' },
        { title: 'GIS', subtitle: 'Mở bản đồ và vị trí hộ', icon: 'fa-map-location-dot', action: 'gis' },
        { title: 'Báo cáo', subtitle: 'Tổng hợp và xuất dữ liệu', icon: 'fa-chart-pie', action: 'reports' }
      ],
      health: [
        { label: 'Hồ sơ số', value: number((profiles.citizenComplete && profiles.citizenComplete.done) || metricValue(metrics, 'digital_profiles') || metricValue(metrics, 'profiles')), note: 'Theo dõi hoàn thiện dữ liệu', icon: 'fa-folder-open' },
        { label: 'Định vị GIS', value: number(gis.locatedHouseholds || metricValue(metrics, 'located_households') || metricValue(metrics, 'gis_located')), note: 'Hộ đã có tọa độ', icon: 'fa-location-dot' }
      ],
      alerts: alerts.map(function (item) {
        return {
          title: item.label || 'Cảnh báo',
          subtitle: (item.count != null ? number(item.count) + ' hồ sơ' : 'Cần kiểm tra'),
          icon: item.priority === 'high' ? 'fa-triangle-exclamation' : 'fa-bell',
          action: item.screen || 'dashboard'
        };
      }),
      tasks: tasks.map(function (item) {
        return {
          title: item.label || 'Tác vụ',
          subtitle: item.action || (item.count != null ? number(item.count) + ' việc' : 'Mở để xử lý'),
          icon: 'fa-list-check',
          action: item.screen || 'dashboard'
        };
      })
    };
  }

  var MODULE_DASHBOARD_META = {
    dashboardHouseholds: {
      title: 'Hộ gia đình',
      icon: 'fa-house-user',
      subtitle: 'Theo dõi hồ sơ hộ, GPS và hồ sơ số',
      useAllKpis: true,
      kpis: [
        { key: 'totalHouseholds', label: 'Tổng hộ gia đình', unit: 'hộ', icon: 'fa-house-chimney', meta: 'Hộ đang quản lý' },
        { key: 'locatedHouseholds', label: 'Hộ đã định vị', unit: 'hộ', icon: 'fa-location-dot', meta: 'Có tọa độ GIS' },
        { key: 'digitalProfiles', label: 'Hồ sơ số', unit: 'hồ sơ', icon: 'fa-folder-open', meta: 'Đã hoàn thiện dữ liệu' },
        { key: 'attentionHouseholds', label: 'Cần rà soát', unit: 'hộ', icon: 'fa-triangle-exclamation', meta: 'Hộ cần cập nhật' }
      ],
      actions: [
        { label: 'Danh sách hộ', icon: 'fa-list', action: 'households' },
        { label: 'GIS', icon: 'fa-map-location-dot', action: 'gis' }
      ]
    },
    dashboardPopulation: {
      title: 'Nhân khẩu',
      icon: 'fa-users',
      subtitle: 'Theo dõi nhân khẩu, độ tuổi và cư trú',
      useAllKpis: true,
      kpis: [
        { key: 'totalCitizens', label: 'Tổng nhân khẩu', unit: 'người', icon: 'fa-users', meta: 'Nhân khẩu hiện có' },
        { key: 'maleCitizens', label: 'Nam', unit: 'người', icon: 'fa-mars', meta: 'Nhân khẩu nam' },
        { key: 'femaleCitizens', label: 'Nữ', unit: 'người', icon: 'fa-venus', meta: 'Nhân khẩu nữ' },
        { key: 'children', label: 'Trẻ em', unit: 'người', icon: 'fa-child-reaching', meta: 'Dưới 16 tuổi' },
        { key: 'elderly', label: 'Người cao tuổi', unit: 'người', icon: 'fa-person-cane', meta: 'Từ 60 tuổi' },
        { key: 'temporaryResidents', label: 'Tạm trú', unit: 'người', icon: 'fa-location-dot' },
        { key: 'temporaryAbsences', label: 'Tạm vắng', unit: 'người', icon: 'fa-person-walking-arrow-right' },
        { key: 'insuredCitizens', label: 'BHYT', unit: 'người', icon: 'fa-notes-medical', meta: 'Đã tham gia bảo hiểm' }
      ],
      actions: [
        { label: 'Nhân khẩu', icon: 'fa-id-card', action: 'persons' },
        { label: 'Biến động', icon: 'fa-arrows-rotate', action: 'movements' }
      ]
    },
    dashboardBusiness: {
      title: 'Kinh doanh',
      icon: 'fa-store',
      subtitle: 'Tổng quan cơ sở, ngành nghề và quy mô hoạt động',
      kpis: [
        { key: 'totalBusinesses', label: 'Cơ sở kinh doanh', unit: 'cơ sở', icon: 'fa-store', meta: 'Đang quản lý' },
        { key: 'activeBusinesses', label: 'Đang hoạt động', unit: 'cơ sở', icon: 'fa-circle-check', meta: 'Cơ sở còn hoạt động' },
        { key: 'workers', label: 'Lao động', unit: 'người', icon: 'fa-briefcase', meta: 'Tổng lao động ghi nhận' },
        { key: 'needsReview', label: 'Cần rà soát', unit: 'cơ sở', icon: 'fa-triangle-exclamation', meta: 'Thiếu hoặc cần cập nhật' }
      ],
      actions: [
        { label: 'Cơ sở', icon: 'fa-store', action: 'businessHouseholds' },
        { label: 'Báo cáo', icon: 'fa-chart-pie', action: 'reports' }
      ]
    },
    dashboardVehicles: {
      title: 'Xe cộ',
      icon: 'fa-car',
      subtitle: 'Theo dõi phương tiện theo hộ và khu vực',
      kpis: [
        { key: 'totalVehicles', label: 'Tổng phương tiện', unit: 'xe', icon: 'fa-car', meta: 'Phương tiện đã ghi nhận' },
        { key: 'motorbikes', label: 'Xe máy', unit: 'xe', icon: 'fa-motorcycle', meta: 'Nhóm xe máy' },
        { key: 'cars', label: 'Ô tô', unit: 'xe', icon: 'fa-car-side', meta: 'Nhóm ô tô' },
        { key: 'expired', label: 'Cần kiểm tra', unit: 'xe', icon: 'fa-triangle-exclamation', meta: 'Bảo hiểm/kiểm định' }
      ],
      actions: [
        { label: 'Xe cộ', icon: 'fa-car', action: 'vehicles' },
        { label: 'GIS', icon: 'fa-map-location-dot', action: 'gis' }
      ]
    },
    dashboardLivestock: {
      title: 'Vật nuôi',
      icon: 'fa-paw',
      subtitle: 'Theo dõi đàn vật nuôi, tiêm phòng và quy mô hộ',
      kpis: [
        { key: 'totalAnimals', label: 'Tổng vật nuôi', unit: 'con', icon: 'fa-paw', meta: 'Số lượng vật nuôi' },
        { key: 'households', label: 'Hộ chăn nuôi', unit: 'hộ', icon: 'fa-house-chimney', meta: 'Hộ có vật nuôi' },
        { key: 'vaccinated', label: 'Đã tiêm phòng', unit: 'con', icon: 'fa-syringe', meta: 'Theo hồ sơ tiêm phòng' },
        { key: 'needsCare', label: 'Cần theo dõi', unit: 'con', icon: 'fa-triangle-exclamation', meta: 'Cần cập nhật trạng thái' }
      ],
      actions: [
        { label: 'Vật nuôi', icon: 'fa-paw', action: 'livestock' },
        { label: 'Nông nghiệp', icon: 'fa-seedling', action: 'agriculture' }
      ]
    },
    dashboardGis: {
      title: 'GIS',
      icon: 'fa-map-location-dot',
      subtitle: 'Tiến độ định vị, lớp bản đồ và marker',
      kpis: [
        { key: 'locatedHouseholds', label: 'Hộ đã định vị', unit: 'hộ', icon: 'fa-location-dot', meta: 'Có tọa độ bản đồ' },
        { key: 'missingLocation', label: 'Chưa định vị', unit: 'hộ', icon: 'fa-map-pin', meta: 'Cần bổ sung tọa độ' },
        { key: 'markers', label: 'Marker bản đồ', unit: 'marker', icon: 'fa-location-crosshairs', meta: 'Điểm đang hiển thị' },
        { key: 'coverage', label: 'Tỷ lệ phủ GIS', unit: '%', icon: 'fa-chart-pie', meta: 'Mức hoàn thiện định vị' }
      ],
      actions: [
        { label: 'Mở bản đồ', icon: 'fa-map', action: 'gis' },
        { label: 'Hộ dân', icon: 'fa-house', action: 'households' }
      ]
    },
    dashboardReports: {
      title: 'Báo cáo',
      icon: 'fa-chart-pie',
      subtitle: 'Theo dõi nhóm báo cáo và trạng thái xuất dữ liệu',
      kpis: [
        { key: 'totalReports', label: 'Mẫu báo cáo', unit: 'mẫu', icon: 'fa-file-lines', meta: 'Báo cáo khả dụng' },
        { key: 'exports', label: 'Lượt xuất', unit: 'lượt', icon: 'fa-file-export', meta: 'Excel/PDF/In ấn' },
        { key: 'scheduled', label: 'Lịch báo cáo', unit: 'lịch', icon: 'fa-calendar-check', meta: 'Báo cáo định kỳ' },
        { key: 'attention', label: 'Cần xử lý', unit: 'mục', icon: 'fa-triangle-exclamation', meta: 'Báo cáo cần rà soát' }
      ],
      actions: [
        { label: 'Báo cáo', icon: 'fa-chart-pie', action: 'reports' },
        { label: 'In ấn', icon: 'fa-print', action: 'reports' }
      ]
    }
  };

  var MODULE_SCREEN_META = {
    householdsScreen: {
      title: 'Hộ gia đình',
      showArea: true,
      listKind: 'households',
      overviewMode: 'compact',
      eyebrow: 'Quản lý hộ',
      icon: 'fa-house-user',
      subtitle: 'Tra cứu, cập nhật hồ sơ hộ và định vị GIS',
      search: 'Tìm mã hộ, chủ hộ, địa chỉ...',
      titleLabels: ['Chủ hộ', 'Tên chủ hộ', 'Chu ho', 'Ten chu ho'],
      summaryLabels: ['Mã hộ', 'Ở nhà', 'Đi vắng', 'Trạng thái', 'Loại hộ', 'Ma ho', 'O nha', 'Di vang', 'Trang thai', 'Loai ho'],
      metaLabels: ['Mã hộ', 'Địa chỉ', 'Ở nhà', 'Đi vắng', 'Ma ho', 'Dia chi', 'O nha', 'Di vang'],
      desktopFilter: { searchSelector: '#householdSearch', statusSelector: '#householdStatusFilter', stateKey: 'households', loaderName: 'loadHouseholds' },
      primaryAction: { label: 'Thêm hộ', icon: 'fa-plus', proxy: '#householdAddBtn, [data-platform-action="households.create"]' },
      nav: [{ label: 'Dashboard', icon: 'fa-chart-simple', action: 'dashboardHouseholds' }, { label: 'GIS', icon: 'fa-map-location-dot', action: 'gis' }]
    },
    personsScreen: {
      title: 'Nhân khẩu',
      showArea: true,
      overviewMode: 'full',
      eyebrow: 'Quản lý công dân',
      icon: 'fa-id-card',
      subtitle: 'Hồ sơ nhân khẩu, cư trú và biến động',
      search: 'Tìm họ tên, CCCD, mã hộ...',
      titleLabels: ['Họ và tên', 'Họ tên', 'Ho va ten', 'Ho ten'],
      summaryLabels: ['Chủ hộ', 'Tên chủ hộ', 'Mã hộ', 'Quan hệ', 'Giới tính', 'Tuổi', 'Cư trú', 'Chu ho', 'Ten chu ho', 'Ma ho', 'Quan he', 'Gioi tinh', 'Tuoi', 'Cu tru'],
      metaLabels: ['Chủ hộ', 'Tên chủ hộ', 'Mã hộ', 'Quan hệ', 'Tuổi', 'Giới tính', 'Cư trú', 'Chu ho', 'Ten chu ho', 'Ma ho', 'Quan he', 'Tuoi', 'Gioi tinh', 'Cu tru'],
      desktopFilter: { searchSelector: '#personSearch', statusSelector: '#personLifeStatusFilter', stateKey: 'persons', loaderName: 'loadPersons' },
      primaryAction: { label: 'Thêm nhân khẩu', icon: 'fa-plus', proxy: '#personAddBtn, [data-platform-action="persons.create"]' },
      nav: [{ label: 'Dashboard', icon: 'fa-chart-simple', action: 'dashboardPopulation' }, { label: 'Biến động', icon: 'fa-arrows-rotate', action: 'movements' }],
      scopes: [
        { key: 'temporaryResidence', label: 'Tạm trú', icon: 'fa-location-dot', match: 'Tạm trú', tone: 'warning' },
        { key: 'temporaryAbsence', label: 'Tạm vắng', icon: 'fa-person-walking-arrow-right', match: 'Tạm vắng', tone: 'danger' }
      ]
    },
    partyMembersScreen: {
      title: 'Đảng viên',
      overviewMode: 'full',
      eyebrow: 'Chi bộ',
      icon: 'fa-flag',
      subtitle: 'Hồ sơ Đảng viên, chi bộ, chức vụ và tình trạng sinh hoạt',
      search: 'Tìm họ tên, số thẻ đảng viên, chi bộ...',
      titleLabels: ['Họ tên', 'Họ và tên', 'Ho ten', 'Ho va ten'],
      summaryLabels: ['Số thẻ đảng viên', 'Chi bộ', 'Chức vụ', 'Loại', 'Tình trạng', 'Ngày vào Đảng', 'So the dang vien', 'Chi bo', 'Chuc vu', 'Loai', 'Tinh trang', 'Ngay vao Dang'],
      metaLabels: ['Số thẻ đảng viên', 'Chi bộ', 'Chức vụ', 'Tình trạng', 'So the dang vien', 'Chi bo', 'Chuc vu', 'Tinh trang'],
      primaryAction: { label: 'Thêm Đảng viên', icon: 'fa-plus', proxy: '#partyMemberAddBtn, [data-platform-action="partyMembers.openCreate"]' },
      nav: [{ label: 'Nhân khẩu', icon: 'fa-users', action: 'persons' }, { label: 'Báo cáo', icon: 'fa-chart-pie', action: 'reports' }]
    },
    workTasksScreen: {
      title: 'Công việc',
      overviewMode: 'compact',
      eyebrow: 'Điều hành',
      icon: 'fa-list-check',
      subtitle: 'Giao việc, tiến độ, ưu tiên và trạng thái xử lý',
      search: 'Tìm mã việc, nội dung, người phụ trách...',
      titleLabels: ['Công việc', 'Tiêu đề', 'Nội dung', 'Mã việc', 'Cong viec', 'Tieu de', 'Noi dung', 'Ma viec'],
      summaryLabels: ['Mã', 'Loại', 'Trạng thái', 'Ưu tiên', 'Tiến độ', 'Hạn xử lý', 'Ma', 'Loai', 'Trang thai', 'Uu tien', 'Tien do', 'Han xu ly'],
      metaLabels: ['Mã', 'Trạng thái', 'Ưu tiên', 'Tiến độ', 'Ma', 'Trang thai', 'Uu tien', 'Tien do'],
      primaryAction: { label: 'Thêm công việc', icon: 'fa-plus', proxy: '#workTaskAddBtn, [data-platform-action="workTasks.create"]' },
      nav: [{ label: 'Lịch', icon: 'fa-calendar-days', action: 'workCalendar' }, { label: 'Điều hành', icon: 'fa-tower-broadcast', action: 'operationCenter' }]
    },
    workCalendarScreen: {
      title: 'Lịch',
      overviewMode: 'compact',
      eyebrow: 'Điều hành',
      icon: 'fa-calendar-days',
      subtitle: 'Lịch họp, trực, sự kiện và hoạt động theo thời gian',
      search: 'Tìm lịch, nội dung, địa điểm...',
      titleLabels: ['Lịch', 'Tiêu đề', 'Nội dung', 'Sự kiện', 'Mã lịch', 'Lich', 'Tieu de', 'Noi dung', 'Su kien', 'Ma lich'],
      summaryLabels: ['Mã', 'Thời gian', 'Trạng thái', 'Địa điểm', 'Loại', 'Ma', 'Thoi gian', 'Trang thai', 'Dia diem', 'Loai'],
      metaLabels: ['Mã', 'Thời gian', 'Trạng thái', 'Địa điểm', 'Ma', 'Thoi gian', 'Trang thai', 'Dia diem'],
      primaryAction: { label: 'Thêm lịch', icon: 'fa-plus', proxy: '#workCalendarAddBtn, [data-platform-action="workCalendar.create"]' },
      nav: [{ label: 'Công việc', icon: 'fa-list-check', action: 'workTasks' }, { label: 'Điều hành', icon: 'fa-tower-broadcast', action: 'operationCenter' }]
    },
    documentsScreen: {
      title: 'Văn bản',
      overviewMode: 'compact',
      eyebrow: 'Điều hành',
      icon: 'fa-file-lines',
      subtitle: 'Thông báo, quyết định, công văn, kế hoạch và file đính kèm',
      search: 'Tìm tiêu đề, số văn bản, loại văn bản...',
      titleLabels: ['Tiêu đề', 'Số văn bản', 'Tên văn bản', 'Tieu de', 'So van ban', 'Ten van ban'],
      summaryLabels: ['Số văn bản', 'Loại', 'Trạng thái', 'Ngày ban hành', 'Người tải lên', 'So van ban', 'Loai', 'Trang thai', 'Ngay ban hanh', 'Nguoi tai len'],
      metaLabels: ['Số văn bản', 'Loại', 'Trạng thái', 'Ngày ban hành', 'So van ban', 'Loai', 'Trang thai', 'Ngay ban hanh'],
      primaryAction: { label: 'Thêm văn bản', icon: 'fa-plus', proxy: '#documentAddBtn, [data-platform-action="documents.create"]' },
      nav: [{ label: 'Công việc', icon: 'fa-list-check', action: 'workTasks' }, { label: 'Báo cáo', icon: 'fa-chart-pie', action: 'reports' }]
    },
    financeScreen: {
      title: 'Thu chi',
      overviewMode: 'full',
      eyebrow: 'Tài chính',
      icon: 'fa-coins',
      subtitle: 'Quản lý phiếu thu, phiếu chi, quỹ và chứng từ đính kèm',
      search: 'Tìm mã phiếu, nội dung, người nộp...',
      titleLabels: ['Nội dung', 'Mã phiếu', 'Số chứng từ', 'Noi dung', 'Ma phieu', 'So chung tu'],
      summaryLabels: ['Loại', 'Số tiền', 'Quỹ', 'Danh mục', 'Trạng thái', 'Ngày thu chi', 'Loai', 'So tien', 'Quy', 'Danh muc', 'Trang thai', 'Ngay thu chi'],
      metaLabels: ['Loại', 'Số tiền', 'Quỹ', 'Trạng thái', 'Ngày thu chi', 'Loai', 'So tien', 'Quy', 'Trang thai', 'Ngay thu chi'],
      primaryAction: { label: 'Thêm phiếu', icon: 'fa-plus', proxy: '#financeAddBtn, [data-platform-action="finance.create"]' },
      nav: [{ label: 'Đóng góp', icon: 'fa-hand-holding-dollar', action: 'contributions' }, { label: 'Báo cáo', icon: 'fa-chart-pie', action: 'reports' }]
    },
    photoGalleryScreen: {
      title: 'Kho ảnh',
      overviewMode: 'compact',
      eyebrow: 'Tư liệu',
      icon: 'fa-images',
      subtitle: 'Album, hình ảnh hoạt động, tag và tìm kiếm tư liệu',
      search: 'Tìm album, ảnh, tag...',
      titleLabels: ['Tiêu đề', 'Album', 'Tên ảnh', 'Tieu de', 'Ten anh'],
      summaryLabels: ['Album', 'Ngày chụp', 'Tag', 'Trạng thái', 'Album', 'Ngay chup', 'Trang thai'],
      metaLabels: ['Album', 'Ngày chụp', 'Tag', 'Trạng thái', 'Ngay chup', 'Trang thai'],
      primaryAction: { label: 'Thêm ảnh', icon: 'fa-plus', proxy: '#photoGalleryAddBtn, [data-platform-action="photoGallery.create"]' },
      nav: [{ label: 'Văn bản', icon: 'fa-file-lines', action: 'documents' }, { label: 'Báo cáo', icon: 'fa-chart-pie', action: 'reports' }]
    },
    complaintsScreen: {
      title: 'Phản ánh',
      overviewMode: 'compact',
      eyebrow: 'Tiếp nhận',
      icon: 'fa-comments',
      subtitle: 'Phản ánh, kiến nghị, phân công và trạng thái xử lý',
      search: 'Tìm mã, tiêu đề, người phản ánh...',
      titleLabels: ['Tiêu đề', 'Mã', 'Người phản ánh', 'Tieu de', 'Ma', 'Nguoi phan anh'],
      summaryLabels: ['Mã', 'Loại', 'Ưu tiên', 'Trạng thái', 'Phụ trách', 'Hạn xử lý', 'Ma', 'Loai', 'Uu tien', 'Trang thai', 'Phu trach', 'Han xu ly'],
      metaLabels: ['Mã', 'Loại', 'Ưu tiên', 'Trạng thái', 'Ma', 'Loai', 'Uu tien', 'Trang thai'],
      primaryAction: { label: 'Thêm phản ánh', icon: 'fa-plus', proxy: '#complaintsAddBtn, [data-platform-action="complaints.create"]' },
      nav: [{ label: 'Điều hành', icon: 'fa-tower-broadcast', action: 'operationCenter' }, { label: 'Công việc', icon: 'fa-list-check', action: 'workTasks' }]
    },
    dataQualityScreen: {
      title: 'Chất lượng dữ liệu',
      overviewMode: 'compact',
      eyebrow: 'Dữ liệu',
      icon: 'fa-shield-halved',
      subtitle: 'Phát hiện hồ sơ thiếu, dữ liệu bất thường và việc cần xử lý',
      search: 'Tìm loại lỗi, hồ sơ, mức độ...',
      titleLabels: ['Vấn đề', 'Hồ sơ', 'Loại lỗi', 'Van de', 'Ho so', 'Loai loi'],
      summaryLabels: ['Mức độ', 'Trạng thái', 'Module', 'Ngày phát hiện', 'Muc do', 'Trang thai', 'Ngay phat hien'],
      metaLabels: ['Mức độ', 'Trạng thái', 'Module', 'Muc do', 'Trang thai'],
      primaryAction: { label: 'Làm mới', icon: 'fa-rotate-right', proxy: '[data-platform-action="dataQuality.refresh"]' },
      nav: [{ label: 'Dashboard', icon: 'fa-chart-simple', action: 'dashboard' }, { label: 'Nhân khẩu', icon: 'fa-id-card', action: 'persons' }]
    },
    gisScreen: {
      title: 'GIS',
      overviewMode: 'full',
      eyebrow: 'Bản đồ số',
      icon: 'fa-map-location-dot',
      subtitle: 'Bản đồ hộ dân, marker và lớp dữ liệu',
      search: 'Tìm hộ, địa chỉ, khu vực...',
      primaryAction: { label: 'Mở bản đồ', icon: 'fa-map', action: 'gis' },
      nav: [{ label: 'Hộ dân', icon: 'fa-house', action: 'households' }, { label: 'Báo cáo', icon: 'fa-chart-pie', action: 'reports' }]
    },
    businessHouseholdsScreen: {
      title: 'Kinh doanh',
      overviewMode: 'compact',
      eyebrow: 'Hộ kinh doanh',
      icon: 'fa-store',
      subtitle: 'Cơ sở, ngành nghề và trạng thái hoạt động',
      search: 'Tìm cơ sở, chủ hộ, ngành nghề...',
      primaryAction: { label: 'Thêm cơ sở', icon: 'fa-plus', proxy: '#businessHouseholdAddBtn, [data-platform-action="businessHouseholds.openCreate"]' },
      nav: [{ label: 'Dashboard', icon: 'fa-chart-simple', action: 'dashboardBusiness' }, { label: 'Báo cáo', icon: 'fa-chart-pie', action: 'reports' }]
    },
    agriculturalLandScreen: {
      title: 'Quỹ đất',
      overviewMode: 'compact',
      eyebrow: 'Quỹ đất nông nghiệp',
      icon: 'fa-map',
      subtitle: 'Quản lý tổng diện tích đất nông nghiệp theo từng khu',
      search: 'Tìm mã khu, tên khu, ghi chú...',
      primaryAction: { label: 'Thêm khu đất', icon: 'fa-plus', proxy: '#agriculturalLandListAddBtn, #agriculturalLandAddBtn, [data-platform-action="agriculturalLand.create"]' },
      nav: [{ label: 'Nông nghiệp', icon: 'fa-seedling', action: 'agriculture' }, { label: 'Báo cáo', icon: 'fa-chart-pie', action: 'reports' }]
    },
    vehiclesScreen: {
      title: 'Xe cộ',
      overviewMode: 'compact',
      eyebrow: 'Phương tiện',
      icon: 'fa-car',
      subtitle: 'Quản lý phương tiện theo hộ dân',
      search: 'Tìm biển số, chủ xe, loại xe...',
      primaryAction: { label: 'Thêm xe', icon: 'fa-plus', proxy: '#vehicleAddBtn, [data-platform-action="vehicles.create"]' },
      nav: [{ label: 'Dashboard', icon: 'fa-chart-simple', action: 'dashboardVehicles' }]
    },
    contributionsScreen: {
      title: 'Đóng góp',
      overviewMode: 'full',
      eyebrow: 'Thu đóng góp',
      icon: 'fa-hand-holding-dollar',
      subtitle: 'Theo dõi khoản thu và tiến độ đóng góp',
      search: 'Tìm hộ, khoản thu, trạng thái...',
      primaryAction: { label: 'Thêm khoản thu', icon: 'fa-plus', proxy: '#contributionCreateCampaignBtn, [data-platform-action="contributions.create"]' },
      nav: [{ label: 'Báo cáo', icon: 'fa-chart-pie', action: 'reports' }]
    },
    agricultureScreen: {
      title: 'Nông nghiệp',
      overviewMode: 'full',
      eyebrow: 'Sản xuất',
      icon: 'fa-seedling',
      subtitle: 'Thửa đất, cây trồng và sản xuất nông nghiệp',
      search: 'Tìm thửa, chủ sử dụng, cây trồng...',
      primaryAction: { label: 'Thêm thửa', icon: 'fa-plus', proxy: '#agriAddBtn, [data-platform-action="agriculture.create"]' },
      nav: [{ label: 'Vật nuôi', icon: 'fa-paw', action: 'livestock' }]
    },
    housesScreen: {
      title: 'Nhà ở',
      overviewMode: 'compact',
      eyebrow: 'Công trình hộ',
      icon: 'fa-house-chimney-window',
      subtitle: 'Nhà ở, công trình phụ và tình trạng sử dụng',
      search: 'Tìm nhà, hộ gia đình, địa chỉ...',
      primaryAction: { label: 'Thêm nhà', icon: 'fa-plus', proxy: '#housesAddBtn, [data-platform-action="houses.create"]' },
      nav: [{ label: 'Hộ dân', icon: 'fa-house-user', action: 'households' }]
    },
    publicAssetsScreen: {
      title: 'Công trình',
      overviewMode: 'compact',
      eyebrow: 'Tài sản công',
      icon: 'fa-building-columns',
      subtitle: 'Công trình công cộng, tài sản và kiểm kê',
      search: 'Tìm mã, tên công trình, đơn vị...',
      primaryAction: { label: 'Thêm công trình', icon: 'fa-plus', proxy: '#publicAssetsAddBtn, [data-platform-action="publicAssets.create"]' },
      nav: [{ label: 'GIS', icon: 'fa-map-location-dot', action: 'gis' }]
    },
    livestockScreen: {
      title: 'Vật nuôi',
      overviewMode: 'compact',
      eyebrow: 'Chăn nuôi',
      icon: 'fa-paw',
      subtitle: 'Đàn vật nuôi, tiêm phòng và dịch bệnh',
      search: 'Tìm hộ, loại vật nuôi, trạng thái...',
      primaryAction: { label: 'Thêm vật nuôi', icon: 'fa-plus', proxy: '#livestockAddBtn, [data-platform-action="livestock.create"]' },
      nav: [{ label: 'Dashboard', icon: 'fa-chart-simple', action: 'dashboardLivestock' }, { label: 'Nông nghiệp', icon: 'fa-seedling', action: 'agriculture' }]
    },
    reportsScreen: {
      title: 'Báo cáo',
      overviewMode: 'full',
      eyebrow: 'Tổng hợp',
      icon: 'fa-chart-pie',
      subtitle: 'Biểu mẫu, xuất PDF/Excel và thống kê',
      search: 'Tìm báo cáo, biểu mẫu...',
      primaryAction: { label: 'Xuất báo cáo', icon: 'fa-file-export', proxy: '#reportExportBtn, [data-platform-action="reports.export"]' },
      nav: [{ label: 'Dashboard', icon: 'fa-chart-simple', action: 'dashboardReports' }]
    },
    operationCenterScreen: {
      title: 'Điều hành',
      eyebrow: 'Trung tâm',
      icon: 'fa-tower-broadcast',
      subtitle: 'Theo dõi vận hành và tác vụ cần xử lý',
      search: 'Tìm tác vụ, khu vực...',
      primaryAction: { label: 'Dashboard', icon: 'fa-chart-simple', action: 'dashboard' },
      nav: [{ label: 'Báo cáo', icon: 'fa-chart-pie', action: 'reports' }]
    },
    temporaryResidenceScreen: {
      title: 'Tạm trú',
      overviewMode: 'none',
      eyebrow: 'Cu tru',
      icon: 'fa-location-dot',
      subtitle: 'Danh sach nhan khau co trang thai tam tru',
      search: 'Tim nhan khau, CCCD, ma ho...',
      primaryAction: { label: 'Nhân khẩu', icon: 'fa-id-card', action: 'persons' },
      nav: [{ label: 'Nhân khẩu', icon: 'fa-users', action: 'persons' }, { label: 'Tạm vắng', icon: 'fa-person-walking-arrow-right', action: 'temporaryAbsence' }]
    },
    temporaryAbsenceScreen: {
      title: 'Tạm vắng',
      overviewMode: 'none',
      icon: 'fa-person-walking-arrow-right',
      primaryAction: { label: 'Nhân khẩu', icon: 'fa-id-card', action: 'persons' },
      nav: [{ label: 'Nhân khẩu', icon: 'fa-users', action: 'persons' }, { label: 'Tạm trú', icon: 'fa-location-dot', action: 'temporaryResidence' }]
    },
    movementsScreen: {
      title: 'Bien dong',
      overviewMode: 'compact',
      eyebrow: 'Nhân khẩu',
      icon: 'fa-arrows-rotate',
      subtitle: 'Sinh, tu, chuyen den, chuyen di, tam tru va tam vang',
      search: 'Tim nhan khau, CCCD, ma ho, ly do...',
      primaryAction: { label: 'Thêm biến động', icon: 'fa-plus', proxy: '#movementAddBtn, [data-platform-action="admin.movement.add"]' },
      nav: [{ label: 'Nhân khẩu', icon: 'fa-id-card', action: 'persons' }, { label: 'Báo cáo', icon: 'fa-chart-pie', action: 'reports' }]
    },
    importScreen: {
      title: 'Import',
      eyebrow: 'Dữ liệu',
      icon: 'fa-file-import',
      subtitle: 'Nhap du lieu vao he thong theo quy trinh hien co',
      search: 'Tim tac vu import...',
      primaryAction: { label: 'Import du lieu', icon: 'fa-file-import', action: 'import' },
      nav: [{ label: 'Xuất Excel', icon: 'fa-file-export', action: 'exportExcel' }, { label: 'Báo cáo', icon: 'fa-chart-pie', action: 'reports' }]
    },
    exportExcelScreen: {
      title: 'Xuất Excel',
      eyebrow: 'Dữ liệu',
      icon: 'fa-file-excel',
      subtitle: 'Xuat du lieu bao cao, ho dan va nhan khau ra Excel',
      search: 'Tim bao cao xuat Excel...',
      primaryAction: { label: 'Báo cáo tổng hợp', icon: 'fa-file-excel', proxy: '[data-platform-action="admin.report.export"]' },
      nav: [{ label: 'Import', icon: 'fa-file-import', action: 'import' }, { label: 'In an', icon: 'fa-print', action: 'printForms' }]
    },
    printFormsScreen: {
      title: 'In an',
      eyebrow: 'Bieu mau',
      icon: 'fa-print',
      subtitle: 'In nhanh cac bieu mau hanh chinh kho A4',
      search: 'Tim bieu mau...',
      primaryAction: { label: 'In bao cao', icon: 'fa-print', proxy: '[data-platform-action="admin.report.print"]' },
      nav: [{ label: 'Xuất Excel', icon: 'fa-file-excel', action: 'exportExcel' }, { label: 'Báo cáo', icon: 'fa-chart-pie', action: 'reports' }]
    },
    systemAdminScreen: {
      title: 'Quan tri he thong',
      eyebrow: 'Quan tri',
      icon: 'fa-screwdriver-wrench',
      subtitle: 'Theo doi suc khoe, phien dang nhap, hieu nang va cau hinh he thong',
      search: 'Tim tac vu quan tri...',
      primaryAction: { label: 'Làm mới', icon: 'fa-rotate-right', proxy: '[data-system-refresh], [data-platform-action="systemAdmin.refresh"]' },
      nav: [{ label: 'Tài khoản', icon: 'fa-user-shield', action: 'users' }, { label: 'Sao luu', icon: 'fa-database', action: 'backups' }]
    },
    usersScreen: {
      title: 'Tài khoản',
      eyebrow: 'Quan tri',
      icon: 'fa-user-shield',
      subtitle: 'Quản lý người dùng, vai trò và trạng thái tài khoản',
      search: 'Tim email, ten hien thi, vai tro...',
      primaryAction: { label: 'Thêm tài khoản', icon: 'fa-user-plus', proxy: '#userAddBtn, [data-platform-action="users.create"]' },
      nav: [{ label: 'Phan quyen', icon: 'fa-key', action: 'permissions' }, { label: 'Nhat ky', icon: 'fa-clock-rotate-left', action: 'logs' }]
    },
    permissionsScreen: {
      title: 'Phan quyen',
      eyebrow: 'Quan tri',
      icon: 'fa-key',
      subtitle: 'Thiet lap quyen theo vai tro, module va thao tac',
      search: 'Tim vai tro hoac quyen...',
      primaryAction: { label: 'Luu phan quyen', icon: 'fa-floppy-disk', proxy: '#permissionSaveBtn, [data-platform-action="admin.permissions.save"]' },
      nav: [{ label: 'Tài khoản', icon: 'fa-user-shield', action: 'users' }, { label: 'Cấu hình', icon: 'fa-gear', action: 'settings' }]
    },
    logsScreen: {
      title: 'Nhat ky',
      eyebrow: 'Quan tri',
      icon: 'fa-clock-rotate-left',
      subtitle: 'Theo doi nhat ky thao tac va hoat dong he thong',
      search: 'Tim nguoi dung, hanh dong, thoi gian...',
      primaryAction: { label: 'Làm mới', icon: 'fa-rotate-right', action: 'logs' },
      nav: [{ label: 'Dieu hanh', icon: 'fa-tower-broadcast', action: 'operationCenter' }, { label: 'Quan tri', icon: 'fa-screwdriver-wrench', action: 'systemAdmin' }]
    },
    backupsScreen: {
      title: 'Sao luu',
      eyebrow: 'Quan tri',
      icon: 'fa-database',
      subtitle: 'Theo doi ban sao luu va trang thai du lieu',
      search: 'Tim ban sao luu...',
      primaryAction: { label: 'Backup Database', icon: 'fa-database', proxy: '[data-system-backup="database"], [data-platform-action="systemAdmin.backup"]' },
      nav: [{ label: 'Khoi phuc', icon: 'fa-rotate-left', action: 'restore' }, { label: 'Quan tri', icon: 'fa-screwdriver-wrench', action: 'systemAdmin' }]
    },
    restoreScreen: {
      title: 'Khoi phuc',
      eyebrow: 'Quan tri',
      icon: 'fa-rotate-left',
      subtitle: 'Khoi phuc du lieu tu file SQL theo quy trinh hien co',
      search: 'Tim tac vu khoi phuc...',
      primaryAction: { label: 'Khoi phuc du lieu', icon: 'fa-rotate-left', proxy: '#restoreForm button[type="submit"]' },
      nav: [{ label: 'Sao luu', icon: 'fa-database', action: 'backups' }, { label: 'Quan tri', icon: 'fa-screwdriver-wrench', action: 'systemAdmin' }]
    },
    settingsScreen: {
      title: 'Cai dat',
      eyebrow: 'Quan tri',
      icon: 'fa-gear',
      subtitle: 'Cấu hình thong tin he thong, don vi va bao cao',
      search: 'Tim truong cau hinh...',
      primaryAction: { label: 'Luu cau hinh', icon: 'fa-floppy-disk', proxy: '#settingsForm button[type="submit"]' },
      nav: [{ label: 'Giao dien', icon: 'fa-palette', action: 'appearance' }, { label: 'Quan tri', icon: 'fa-screwdriver-wrench', action: 'systemAdmin' }]
    },
    appearanceScreen: {
      title: 'Giao dien',
      eyebrow: 'Quan tri',
      icon: 'fa-palette',
      subtitle: 'Quản lý logo, ảnh nền và nội dung hiển thị',
      search: 'Tim cau hinh giao dien...',
      primaryAction: { label: 'Luu giao dien', icon: 'fa-floppy-disk', proxy: '#appearanceForm button[type="submit"]' },
      nav: [{ label: 'Cai dat', icon: 'fa-gear', action: 'settings' }, { label: 'Quan tri', icon: 'fa-screwdriver-wrench', action: 'systemAdmin' }]
    }
  };

  var MODULE_LIST_META = {
    partyMembersScreen: { label: 'Danh sách Đảng viên', unit: 'hồ sơ', totalSelector: '#partyMemberTotalCount' },
    workTasksScreen: { label: 'Danh sách công việc', unit: 'công việc' },
    workCalendarScreen: { label: 'Danh sách lịch', unit: 'lịch' },
    documentsScreen: { label: 'Danh sách văn bản', unit: 'văn bản', totalSelector: '#documentsTotalCount' },
    financeScreen: { label: 'Danh sách thu chi', unit: 'phiếu', totalSelector: '#financeTotalCount' },
    photoGalleryScreen: { label: 'Danh sách ảnh', unit: 'ảnh', totalSelector: '#photoGalleryTotalCount' },
    complaintsScreen: { label: 'Danh sách phản ánh', unit: 'phản ánh', totalSelector: '#complaintsTotalCount' },
    dataQualityScreen: { label: 'Danh sách vấn đề', unit: 'vấn đề', totalSelector: '#dataQualityIssueCount' },
    householdsScreen: { label: 'Danh sách hộ', unit: 'hộ', totalSelector: '#householdTotalCount' },
    personsScreen: { label: 'Danh sách nhân khẩu', unit: 'nhân khẩu', totalSelector: '#personTotalCount' },
    temporaryResidenceScreen: { label: 'Danh sách tạm trú', unit: 'nhân khẩu' },
    temporaryAbsenceScreen: { label: 'Tạm vắng', unit: 'nhân khẩu' },
    movementsScreen: { label: 'Danh sách biến động', unit: 'biến động' },
    gisScreen: { label: 'Danh sách GIS', unit: 'điểm' },
    publicAssetsScreen: { label: 'Danh sách công trình', unit: 'công trình', totalSelector: '#publicAssetsTotalCount' },
    housesScreen: { label: 'Danh sách nhà', unit: 'nhà', totalSelector: '#housesTotalCount' },
    vehiclesScreen: { label: 'Danh sách xe', unit: 'xe', totalSelector: '#vehiclesTotal' },
    livestockScreen: { label: 'Danh sách cơ sở chăn nuôi', unit: 'cơ sở', totalSelector: '#livestockTotalCount' },
    agricultureScreen: { label: 'Danh sách thửa', unit: 'thửa', totalSelector: '#agriTotalCount' },
    agriculturalLandScreen: { label: 'Danh sách khu đất', unit: 'khu', totalSelector: '#agriculturalLandTotal' },
    businessHouseholdsScreen: { label: 'Danh sách hộ kinh doanh', unit: 'hộ', totalSelector: '#businessHouseholdTotalCount' },
    contributionsScreen: { label: 'Danh sách khoản thu', unit: 'khoản' },
    reportsScreen: { label: 'Danh sách báo cáo', unit: 'báo cáo', totalSelector: '#reportCount' },
    operationCenterScreen: { label: 'Danh sách tác vụ', unit: 'tác vụ' },
    importScreen: { label: 'Danh sách tác vụ', unit: 'tác vụ' },
    exportExcelScreen: { label: 'Danh sách báo cáo', unit: 'báo cáo' },
    printFormsScreen: { label: 'Danh sách biểu mẫu', unit: 'biểu mẫu' },
    systemAdminScreen: { label: 'Danh sách tác vụ', unit: 'tác vụ' },
    usersScreen: { label: 'Danh sách tài khoản', unit: 'tài khoản', totalSelector: '#userPager' },
    permissionsScreen: { label: 'Danh sách quyền', unit: 'quyền' },
    logsScreen: { label: 'Danh sách nhật ký', unit: 'dòng', totalSelector: '#logPager' },
    backupsScreen: { label: 'Danh sách sao lưu', unit: 'bản sao', totalSelector: '#backupPager' },
    restoreScreen: { label: 'Danh sách khôi phục', unit: 'tác vụ' },
    settingsScreen: { label: 'Danh sách cấu hình', unit: 'mục' },
    appearanceScreen: { label: 'Danh sách giao diện', unit: 'mục' }
  };

  function moduleMeta(key) {
    return MODULE_DASHBOARD_META[key] || {
      title: 'Dashboard',
      icon: 'fa-chart-simple',
      subtitle: 'Tổng quan module',
      actions: [{ label: 'Báo cáo', icon: 'fa-chart-pie', action: 'reports' }]
    };
  }

  function moduleGeneratedAt(screen) {
    var node = screen.querySelector('[id$="GeneratedAt"]');
    return text(node && node.textContent) || 'Đang cập nhật dữ liệu';
  }

  function firstFaIcon(node, fallback) {
    var iconNode = node && node.querySelector('i');
    if (!iconNode) return fallback || 'fa-chart-simple';
    return Array.from(iconNode.classList).filter(function (name) {
      return name.indexOf('fa-') === 0 && name !== 'fa-solid' && name !== 'fa-regular' && name !== 'fa-brands';
    })[0] || fallback || 'fa-chart-simple';
  }

  function numericOnlyValue(value) {
    return /^[\d.,\s/%]+$/.test(cleanLabel(value));
  }

  function withKpiUnit(value, unit) {
    var cleanValue = cleanLabel(value) || '0';
    if (!unit || !numericOnlyValue(cleanValue)) return cleanValue;
    if (unit === '%') return cleanValue.indexOf('%') >= 0 ? cleanValue : cleanValue + '%';
    if (cleanValue.indexOf('%') >= 0) return cleanValue;
    return cleanValue + ' ' + unit;
  }

  function readKpis(screen, moduleMeta) {
    var source = screen.querySelector('.dashboard-kpi-grid');
    var allCards = source ? Array.from(source.children) : [];
    var useAllKpis = !!(moduleMeta && moduleMeta.useAllKpis);
    var limit = useAllKpis ? allCards.length : Number(moduleMeta && moduleMeta.kpiLimit || 4);
    if (!Number.isFinite(limit) || limit < 1) limit = 4;
    var cards = useAllKpis ? allCards : allCards.slice(0, limit);
    var metadata = (moduleMeta && moduleMeta.kpis) || [];
    var kpis = cards.map(function (card, index) {
      var kpiMeta = metadata[index] || {};
      var label = text(card.getAttribute('data-kpi-label') || (card.querySelector('.dashboard-kpi-label') && card.querySelector('.dashboard-kpi-label').textContent));
      var value = text(card.getAttribute('data-kpi-value') || (card.querySelector('.dashboard-kpi-value strong') && card.querySelector('.dashboard-kpi-value strong').textContent));
      var note = text(card.getAttribute('data-kpi-unit') || (card.querySelector('.dashboard-kpi-unit') && card.querySelector('.dashboard-kpi-unit').textContent));
      return {
        label: label || kpiMeta.label || 'T?ng quan ' + (index + 1),
        value: withKpiUnit(value || '0', note || kpiMeta.unit),
        meta: kpiMeta.meta || note || 'Theo d? li?u ' + ((screen && screen.getAttribute('data-module-dashboard')) || 'dashboard'),
        icon: firstFaIcon(card, kpiMeta.icon || (moduleMeta && moduleMeta.icon)),
        platformAction: card.getAttribute('data-kpi-action') || card.getAttribute('data-platform-action') || '',
        type: card.getAttribute('data-kpi-alert-type') || card.getAttribute('data-type') || '',
        status: card.getAttribute('data-kpi-alert-status') || card.getAttribute('data-status') || ''
      };
    });
    if (screen && screen.id === 'dashboardGisScreen') kpis = mergeGisDashboardKpis(kpis, moduleMeta);
    return kpis.slice(0, limit);
  }

  function gisMarkerRecords() {
    var cache = window.App && window.App.gis && window.App.gis.markerCache;
    if (!cache || typeof cache.forEach !== 'function') return [];
    var records = [];
    cache.forEach(function (entry, id) {
      var row = (entry && entry.data) || (entry && entry.row) || {};
      var lat = Number(row.latitude);
      var lng = Number(row.longitude);
      if (!Number.isFinite(lat) || !Number.isFinite(lng)) return;
      var code = cleanLabel(row.household_code || row.householdCode || ('GIS #' + id));
      var head = cleanLabel(row.head_citizen_name || row.headCitizenName || '');
      var area = cleanLabel(row.area_code || row.areaCode || '');
      var accuracy = row.location_accuracy == null || row.location_accuracy === '' ? '' : cleanLabel(row.location_accuracy) + 'm';
      records.push({
        title: code,
        meta: head || 'Hộ đã định vị GIS',
        summaryFields: [
          { label: 'Chủ hộ', value: head },
          { label: 'Khu vực', value: area },
          { label: 'Tọa độ', value: lat.toFixed(8) + ', ' + lng.toFixed(8) },
          { label: 'Độ chính xác', value: accuracy }
        ].filter(function (field) { return field.value; }),
        searchFields: [
          { label: 'Mã hộ', value: code },
          { label: 'Chủ hộ', value: head },
          { label: 'Khu vực', value: area }
        ].filter(function (field) { return field.value; }),
        searchText: [code, head, area, lat, lng].join(' '),
        icon: 'fa-location-dot',
        action: 'gis',
        badges: [{ label: 'Đã định vị', tone: 'success' }],
        details: [
          { label: 'Latitude', value: lat.toFixed(8) },
          { label: 'Longitude', value: lng.toFixed(8) }
        ],
        primaryProxy: ''
      });
    });
    return records;
  }

  function gisSummaryValue(labelPattern) {
    var cards = Array.from(document.querySelectorAll('#gisSummaryCards > *'));
    for (var i = 0; i < cards.length; i += 1) {
      var label = normalizeSearchText(text(cards[i].querySelector('span')));
      if (labelPattern.test(label)) {
        var value = parseCountText(text(cards[i].querySelector('b, strong')));
        return value == null ? 0 : value;
      }
    }
    return 0;
  }

  function mergeGisDashboardKpis(kpis, moduleMeta) {
    var markerCount = gisMarkerRecords().length;
    if (!markerCount) return kpis;
    var totalHouseholds = gisSummaryValue(/tong ho/) || markerCount;
    var located = gisSummaryValue(/da dinh vi/) || markerCount;
    var unlocated = gisSummaryValue(/chua dinh vi/);
    var coverage = totalHouseholds > 0 ? Math.round((located * 1000) / totalHouseholds) / 10 : 0;
    var fallback = [
      { label: 'Hộ đã định vị', value: number(located) + ' hộ', meta: 'Có tọa độ bản đồ', icon: 'fa-location-dot' },
      { label: 'Chưa định vị', value: number(unlocated) + ' hộ', meta: 'Cần bổ sung tọa độ', icon: 'fa-map-pin' },
      { label: 'Marker bản đồ', value: number(markerCount) + ' marker', meta: 'Điểm đang hiển thị', icon: 'fa-location-crosshairs' },
      { label: 'Tỷ lệ phủ GIS', value: number(coverage) + '%', meta: 'Mức hoàn thiện định vị', icon: 'fa-chart-pie' }
    ];
    if (!kpis.length || !kpis.some(function (item) { return parseCountText(item.value) > 0; })) return fallback;
    var normalized = kpis.slice();
    fallback.forEach(function (item, index) {
      if (!normalized[index] || !parseCountText(normalized[index].value)) normalized[index] = item;
    });
    return normalized.length ? normalized : ((moduleMeta && moduleMeta.kpis) || fallback).map(function (item, index) { return fallback[index] || item; });
  }

  function readSummaryItems(screen) {
    var items = [];
    var seen = {};
    function add(label, value) {
      label = cleanLabel(label);
      value = cleanLabel(value);
      if (!label || !value || value === '0') return;
      var id = label.toLowerCase() + '|' + value.toLowerCase();
      if (seen[id]) return;
      seen[id] = true;
      items.push({ label: label, value: value });
    }
    Array.from(screen.querySelectorAll('.dashboard-chart-grid .chart-line, .dashboard-chart-grid .dashboard-metric-line')).forEach(function (row) {
      add(text(row.querySelector('span')), text(row.querySelector('strong, b')));
    });
    Array.from(screen.querySelectorAll('.dashboard-chart-grid table tbody tr')).forEach(function (row) {
      var cells = Array.from(row.children).map(function (cell) { return cleanLabel(cell); }).filter(Boolean);
      if (cells.length >= 2) add(cells[0], cells[cells.length - 1]);
    });
    return items.slice(0, 6);
  }

  function readPanels(screen) {
    return Array.from(screen.querySelectorAll('.dashboard-chart-grid .dashboard-panel')).slice(0, 4).map(function (panel) {
      return {
        label: text(panel.querySelector('.dashboard-panel-head h3')) || 'Biểu đồ',
        value: text(panel.querySelector('.dashboard-filter-pill')) || 'Chi tiết'
      };
    });
  }

  function renderModuleDashboard(screen) {
    var key = screen.getAttribute('data-module-dashboard') || '';
    if (!key) return;
    var meta = moduleMeta(key);
    var hostId = 'appV2' + key.charAt(0).toUpperCase() + key.slice(1);
    var host = document.getElementById(hostId);
    if (!host) {
      host = el('section', 'app-v2-page app-v2-module-dashboard', { id: hostId, 'aria-label': 'Dashboard ' + meta.title });
      screen.insertBefore(host, screen.firstChild);
    }
    var filterState = filterStates[hostId] || {};
    host.textContent = '';
    var kpis = readKpis(screen, meta);
    var summaryItems = readSummaryItems(screen);
    var filteredKpis = filterItems(kpis, filterState);

    var primary = el('div', 'app-v2-flow');
    var secondary = el('div', 'app-v2-flow');
    var layout = el('div', 'app-v2-two-pane');
    var statSection = AppSection({ title: 'Chỉ số', meta: 'Realtime' });
    var statGrid = el('div', 'app-v2-grid app-v2-dashboard-kpis');
    filteredKpis.forEach(function (item) { statGrid.appendChild(AppStatCard(item)); });
    append(statSection, [filteredKpis.length ? statGrid : AppEmptyState({ message: filterState.search || filterState.status ? 'Không tìm thấy chỉ số phù hợp' : 'Đang tải chỉ số Dashboard', icon: 'fa-chart-simple' })]);

    var actionSection = AppSection({ title: 'Truy cập nhanh', meta: 'Module' });
    append(actionSection, [AppList((meta.actions || []).map(function (item) {
      return { title: item.label, subtitle: 'Mở ' + item.label.toLowerCase(), icon: item.icon, action: item.action };
    }))]);

    var metricSection = null;
    if (summaryItems.length) {
      metricSection = AppSection({ title: 'Tóm tắt', meta: 'Dữ liệu bổ sung' });
      append(metricSection, [AppCard({ body: AppList(filterItems(summaryItems, filterState).map(function (item) { return AppMetricRow(item); })) })]);
    }

    var filterSection = AppSection({ title: 'Bộ lọc nhanh', meta: 'Adaptive' });
    var filterSheet = AppFilterSheet({
      label: 'Bộ lọc nhanh ' + meta.title,
      fields: [
        { label: 'Từ khóa', type: 'search', placeholder: 'Tìm trong ' + meta.title.toLowerCase() },
        { label: 'Trạng thái', type: 'select', options: [{ label: 'Tất cả', value: '' }, { label: 'Cần xử lý', value: 'todo' }, { label: 'Hoàn tất', value: 'done' }] }
      ],
      actions: [{ label: 'Áp dụng', icon: 'fa-filter' }, { label: 'Làm mới', icon: 'fa-rotate-right' }]
    });
    applyFilterFieldValues(filterSheet, filterState);
    filterSheet.addEventListener('app-v2-filter-change', function (event) {
      filterStates[hostId] = event.detail.state || {};
      renderFilteredStats(statSection, kpis, filterStates[hostId], 'Không tìm thấy chỉ số phù hợp');
      if (metricSection) {
        var filteredSummaryItems = filterItems(summaryItems, filterStates[hostId]);
        setSectionBody(metricSection, filteredSummaryItems.length ? AppCard({ body: AppList(filteredSummaryItems.map(function (item) { return AppMetricRow(item); })) }) : AppEmptyState({ message: 'Không tìm thấy tóm tắt phù hợp', icon: 'fa-magnifying-glass' }));
      }
    });
    append(filterSection, [filterSheet]);

    append(primary, [statSection, filterSection, actionSection]);
    if (metricSection) append(secondary, [metricSection]);
    append(layout, [primary, secondary]);
    append(host, [
      AppHeader({
        eyebrow: 'Dashboard module',
        title: meta.title,
        subtitle: meta.subtitle + ' - ' + moduleGeneratedAt(screen),
        icon: meta.icon,
        iconLabel: meta.title
      }),
      AppTabs([
        { key: 'overview', label: 'Tổng quan' },
        { key: 'data', label: 'Dữ liệu' },
        { key: 'report', label: 'Báo cáo', action: 'reports' }
      ], 'overview'),
      layout
    ]);
  }

  function moduleScreenMeta(screen) {
    return MODULE_SCREEN_META[screen.id] || null;
  }

  function moduleKeyFromScreen(screen) {
    return screen && screen.id ? screen.id.replace(/Screen$/, '') : '';
  }

  function mobileFilterAdapter(screen, meta) {
    var registry = window.TenantAppMobileFilterAdapters || window.TenantAppModuleFilterAdapters || {};
    var keys = [
      screen && screen.id,
      meta && meta.filterAdapter,
      moduleKeyFromScreen(screen)
    ].filter(Boolean);
    for (var i = 0; i < keys.length; i += 1) {
      if (registry[keys[i]]) return registry[keys[i]];
    }
    return null;
  }

  function adapterDefinition(adapter) {
    if (!adapter || typeof adapter.getDefinition !== 'function') return null;
    var definition = adapter.getDefinition() || {};
    if (Array.isArray(definition)) definition = { fields: definition };
    definition.fields = Array.isArray(definition.fields) ? definition.fields : [];
    return definition;
  }

  function adapterFilterState(adapter) {
    if (!adapter || typeof adapter.getState !== 'function') return {};
    return adapter.getState() || {};
  }

  function ensureAdapterReady(screen, adapter) {
    if (!adapter || typeof adapter.ensureReady !== 'function') return;
    if (typeof adapter.isReady === 'function' && adapter.isReady()) return;
    var key = (screen && screen.id) || 'module';
    if (adapterReadyPromises[key]) return;
    var result = adapter.ensureReady();
    if (!result || typeof result.then !== 'function') return;
    adapterReadyPromises[key] = result.catch(function () {
      return null;
    }).finally(function () {
      delete adapterReadyPromises[key];
      schedule();
    });
  }

  function applyAdapterFilter(adapter, state, host, done) {
    if (!adapter) return false;
    if (host) host.setAttribute('data-app-v2-adapter-filtering', 'true');
    var result;
    if (typeof adapter.applyFilters === 'function') {
      result = adapter.applyFilters(state || {});
    } else {
      Object.keys(state || {}).forEach(function (key) {
        if (typeof adapter.setFilter === 'function') adapter.setFilter(key, state[key]);
      });
      result = typeof adapter.reload === 'function' ? adapter.reload() : null;
    }
    Promise.resolve(result).finally(function () {
      if (host) host.removeAttribute('data-app-v2-adapter-filtering');
      if (typeof done === 'function') done();
      schedule();
    });
    return true;
  }

  function adapterGoToPage(adapter, page, host) {
    if (!adapter || typeof adapter.setPage !== 'function') return false;
    if (host) host.setAttribute('data-app-v2-list-loading', 'true');
    Promise.resolve(adapter.setPage(page)).finally(function () {
      if (host) host.removeAttribute('data-app-v2-list-loading');
      schedule();
    });
    return true;
  }

  function countRecords(screen) {
    if (screen && screen.id === 'gisScreen') return gisMarkerRecords().length;
    var rows = sourceRows(screen);
    if (rows.length) return rows.length;
    var cards = screen.querySelectorAll('.houses-card-grid > *, .livestock-card-grid > *, .agri-card-grid > *, [id$="Grid"] > *');
    if (cards.length) return cards.length;
    return 0;
  }

  function listSummaryMeta(screen, meta) {
    return Object.assign({ label: 'Danh sách ' + ((meta && meta.title) || 'dữ liệu'), unit: 'bản ghi' }, MODULE_LIST_META[screen.id] || {});
  }

  function parseCountText(value) {
    var normalized = text(value).replace(/\./g, '');
    var match = normalized.match(/(\d[\d,\s]*)/);
    if (!match) return null;
    var parsed = Number(match[1].replace(/[^\d]/g, ''));
    return Number.isFinite(parsed) ? parsed : null;
  }

  function desktopListTotal(screen, options, fallback) {
    var node = options && options.totalSelector ? screen.querySelector(options.totalSelector) || document.querySelector(options.totalSelector) : null;
    if (!node) node = screen.querySelector('[id$="TotalCount"], [id$="Total"], [id$="Count"]');
    var parsed = parseCountText(node && (node.dataset.listTotal ?? node.textContent));
    return parsed == null ? Number(fallback || 0) : parsed;
  }

  function listPager(screen, options) {
    var configured = options && options.pagerSelector ? screen.querySelector(options.pagerSelector) || document.querySelector(options.pagerSelector) : null;
    if (configured) return configured;
    return Array.from(screen.querySelectorAll('.pager, [id$="Pager"]')).find(function (node) {
      return node && node.querySelector && (node.querySelector('button') || cleanLabel(node.textContent));
    }) || null;
  }

  function appListState(meta) {
    var config = meta && meta.desktopFilter;
    return config && config.stateKey && window.App ? (window.App[config.stateKey] || null) : null;
  }

  function pagerInfo(pager) {
    var result = { page: null, totalPages: null };
    if (!pager) return result;
    var label = cleanLabel(pager.textContent);
    var match = label.match(/(?:Trang\s*)?(\d+)\s*\/\s*(\d+)/i);
    if (match) {
      result.page = Number(match[1]);
      result.totalPages = Number(match[2]);
      return result;
    }
    var active = pager.querySelector('.btn-primary, [aria-current="page"]');
    if (active) result.page = Number(cleanLabel(active.textContent) || active.getAttribute('data-page') || 1);
    var pages = Array.from(pager.querySelectorAll('[data-page], button')).map(function (button) {
      return Number(button.getAttribute('data-page') || cleanLabel(button.textContent));
    }).filter(function (value) {
      return Number.isFinite(value) && value > 0;
    });
    if (pages.length) result.totalPages = Math.max.apply(Math, pages);
    return result;
  }

  function paginationState(screen, meta, listMeta, total, renderedCount) {
    var state = appListState(meta) || {};
    var pager = listPager(screen, listMeta);
    var info = pagerInfo(pager);
    var pageSize = Math.max(1, Number(state.pageSize || renderedCount || 20));
    var totalItems = Math.max(0, Number(total || renderedCount || 0));
    var totalPages = Math.max(1, Number(info.totalPages || Math.ceil(totalItems / pageSize) || 1));
    var page = Math.min(totalPages, Math.max(1, Number(info.page || state.page || 1)));
    return {
      page: page,
      pageSize: pageSize,
      total: totalItems,
      totalPages: totalPages,
      hasNext: page < totalPages,
      hasPrevious: page > 1,
      pager: pager
    };
  }

  function clickPagerButton(pager, page, direction) {
    if (!pager) return false;
    var exact = Array.from(pager.querySelectorAll('button[data-page], a[data-page]')).find(function (button) {
      return Number(button.getAttribute('data-page')) === page && !button.disabled;
    });
    if (exact) {
      exact.click();
      return true;
    }
    var buttons = Array.from(pager.querySelectorAll('button, a')).filter(function (button) {
      return !button.disabled && button.getAttribute('aria-disabled') !== 'true';
    });
    var pattern = direction < 0 ? /(truoc|trước|prev|previous)/i : /(sau|next)/i;
    var directional = buttons.find(function (button) {
      return pattern.test(cleanLabel(button.textContent + ' ' + button.getAttribute('aria-label') + ' ' + button.getAttribute('title')));
    });
    if (directional) {
      directional.click();
      return true;
    }
    return false;
  }

  function goToPage(screen, meta, listMeta, current, page, host) {
    var nextPage = Math.max(1, Math.min(Number(current.totalPages || 1), Number(page || 1)));
    if (nextPage === current.page) return;
    if (host) host.setAttribute('data-app-v2-list-loading', 'true');
    if (clickPagerButton(current.pager || listPager(screen, listMeta), nextPage, nextPage < current.page ? -1 : 1)) {
      window.setTimeout(schedule, 80);
      window.setTimeout(schedule, 240);
      return;
    }
    var config = meta && meta.desktopFilter;
    var state = appListState(meta);
    var loader = config && config.loaderName && window[config.loaderName];
    if (state && typeof loader === 'function') {
      state.page = nextPage;
      Promise.resolve(loader()).catch(function () {
        if (host) host.setAttribute('data-app-v2-list-error', 'true');
      }).finally(function () {
        if (host) host.removeAttribute('data-app-v2-list-loading');
        schedule();
      });
    }
  }

  function AppBackToTop() {
    var button = el('button', 'app-v2-icon-button app-v2-back-to-top', {
      type: 'button',
      'aria-label': 'Quay ve dau danh sach',
      title: 'Quay ve dau danh sach',
      'data-app-v2-back-to-top': 'true'
    });
    append(button, [icon('fa-arrow-up')]);
    return button;
  }

  function cleanLabel(value) {
    return text(value).replace(/\s+/g, ' ').replace(/[:：]+$/, '').trim();
  }

  function foldedText(value) {
    var normalized = cleanLabel(value).toLowerCase();
    if (normalized.normalize) normalized = normalized.normalize('NFD').replace(/[\u0300-\u036f]/g, '');
    return normalized.replace(/\u0111/g, 'd').replace(/\u0110/g, 'd');
  }

  function isActionLabel(label) {
    return /^(thao tác|actions?|chọn|checkbox)$/i.test(cleanLabel(label));
  }

  function isAddressLabel(label) {
    return /\b(address|dia chi)\b/.test(foldedText(label));
  }

  function isAddressValue(value) {
    var folded = foldedText(value);
    if (!folded || /^(active|inactive|pending|done|completed|bh|kd|gps)\b/.test(folded)) return false;
    return /\b(thon|xom|ap|xa|phuong|huyen|quan|tinh|tp|thanh pho|duong|pho|ngo|ngach|hem|to dan pho|khu|so nha|sn)\b/.test(folded) || (folded.indexOf(',') >= 0 && /\b(thon|xa|huyen|tinh|khu)\b/.test(folded));
  }

  function isActionNode(node) {
    return node && node.nodeType === 1 && node.matches && node.matches('button, a, input, select, textarea, [data-platform-action], [data-edit], [data-del]');
  }

  function directCellParts(cell) {
    var parts = [];
    Array.from(cell.childNodes || []).forEach(function (node) {
      if (!node) return;
      if (node.nodeType === 3) {
        var inlineText = cleanLabel(node.textContent);
        if (inlineText) parts.push(inlineText);
        return;
      }
      if (node.nodeType !== 1 || isActionNode(node) || (node.closest && node.closest('button, a, [data-platform-action]'))) return;
      if (node.tagName === 'BR') return;
      var value = cleanLabel(node.textContent);
      if (value) parts.push(value);
    });
    var seen = {};
    return parts.filter(function (part) {
      var key = foldedText(part);
      if (!key || seen[key]) return false;
      seen[key] = true;
      return true;
    });
  }

  function splitCellFields(cell, label, value) {
    var parts = directCellParts(cell);
    if (parts.length < 2) return [{ label: label, value: value }];
    var addressParts = parts.slice(1).filter(isAddressValue);
    if (!isAddressLabel(label) && !addressParts.length) return [{ label: label, value: value }];
    var fields = [{ label: label, value: parts[0] || value }];
    addressParts.forEach(function (part) {
      fields.push({ label: 'Địa chỉ', value: part });
    });
    return fields;
  }

  function isDataRow(row) {
    if (!row || !row.children || row.children.length <= 1) return false;
    var joined = text(row);
    if (!joined) return false;
    return true;
  }

  function tableHeaders(row) {
    var table = row && row.closest ? row.closest('table') : null;
    if (!table) return [];
    return Array.from(table.querySelectorAll('thead th')).map(cleanLabel);
  }

  function rowFields(row) {
    var headers = tableHeaders(row);
    return Array.from(row.children).reduce(function (list, cell, index) {
      var label = cleanLabel(cell.getAttribute('data-label') || headers[index] || '');
      var value = text(cell);
      splitCellFields(cell, label, value).forEach(function (field) {
        list.push(field);
      });
      return list;
    }, []).filter(function (field) {
      return field.value && !isActionLabel(field.label);
    });
  }

  function rowActionButtons(row) {
    var headers = tableHeaders(row);
    var cells = Array.from(row.children || []);
    var actionCells = cells.filter(function (cell, index) {
      var label = cleanLabel(cell.getAttribute('data-label') || headers[index] || '');
      return isActionLabel(label);
    });
    var roots = actionCells.length ? actionCells : [row];
    return roots.reduce(function (list, root) {
      return list.concat(Array.from(root.querySelectorAll('button[data-platform-action], a[data-platform-action], button[data-edit], button[data-del]')));
    }, []);
  }

  function sourceRows(screen) {
    var tableRows = Array.from(screen.querySelectorAll('tbody tr'));
    var directRows = Array.from(screen.querySelectorAll('[id$="Rows"] > *')).filter(function (node) {
      return node.tagName !== 'TR' && !(node.closest && node.closest('tbody'));
    });
    return tableRows.concat(directRows).filter(isDataRow);
  }

  function sourceActionSelector(button) {
    if (!button) return '';
    if (!button.getAttribute('data-app-v2-source-action')) {
      sourceActionSelector.next = (sourceActionSelector.next || 0) + 1;
      button.setAttribute('data-app-v2-source-action', 'a' + sourceActionSelector.next);
    }
    return '[data-app-v2-source-action="' + button.getAttribute('data-app-v2-source-action') + '"]';
  }

  function actionIcon(button) {
    var action = String(button.getAttribute('data-platform-action') || '').toLowerCase();
    var label = cleanLabel(button.getAttribute('title') || button.getAttribute('aria-label') || text(button)).toLowerCase();
    if (/delete|xóa|xoa/.test(action + ' ' + label)) return 'fa-trash';
    if (/edit|sửa|sua/.test(action + ' ' + label)) return 'fa-pen';
    if (/print|in\b/.test(action + ' ' + label)) return 'fa-print';
    if (/pdf/.test(action + ' ' + label)) return 'fa-file-pdf';
    if (/excel/.test(action + ' ' + label)) return 'fa-file-excel';
    if (/map|gis|định vị|dinh vi|location/.test(action + ' ' + label)) return 'fa-location-dot';
    return 'fa-eye';
  }

  function actionLabel(button) {
    var label = cleanLabel(button.getAttribute('title') || button.getAttribute('aria-label') || text(button));
    var action = String(button.getAttribute('data-platform-action') || '');
    if (/detail|xem chi|chi tiet|chi tiết/i.test(action + ' ' + label)) return 'Xem';
    if (label) return label;
    if (/delete/i.test(action)) return 'Xóa';
    if (/edit/i.test(action)) return 'Sửa';
    return 'Xem';
  }

  function actionIdentity(button) {
    var data = button.dataset || {};
    var action = data.platformAction || (button.hasAttribute('data-edit') ? 'edit' : '') || (button.hasAttribute('data-del') ? 'delete' : '');
    var detailAction = /detail/i.test(action);
    var id = detailAction ? (data.householdId || data.id || data.citizenId || data.personId || data.publicAssetId || data.vehicleId || data.target || '') : (data.id || data.householdId || data.citizenId || data.personId || data.publicAssetId || data.vehicleId || data.target || '');
    if (action || id) return [action, id].join(':');
    return cleanLabel(actionLabel(button)).toLowerCase();
  }

  function rowActions(row, meta) {
    var buttons = rowActionButtons(row).filter(function (button) {
      return !button.matches('input, [disabled]');
    });
    if (meta && meta.actionMode === 'detailOnly') {
      buttons = buttons.filter(function (button) {
        return /detail|xem|chi ti/i.test(String(button.getAttribute('data-platform-action') || '') + ' ' + String(button.getAttribute('title') || button.getAttribute('aria-label') || text(button)));
      });
    }
    var seen = {};
    return buttons.map(function (button) {
      var identity = actionIdentity(button);
      if (seen[identity]) return null;
      seen[identity] = true;
      var proxy = sourceActionSelector(button);
      return { label: actionLabel(button), icon: actionIcon(button), proxy: proxy };
    }).filter(Boolean).slice(0, 3);
  }

  function primaryProxy(actions) {
    var detail = (actions || []).find(function (item) {
      return /xem|chi tiết|chi tiet/i.test(item.label || '') || /fa-eye/.test(item.icon || '');
    });
    return (detail || actions[0] || {}).proxy || '';
  }

  function matchesAny(value, patterns) {
    var normalized = cleanLabel(value).toLowerCase();
    var folded = normalized.normalize ? normalized.normalize('NFD').replace(/[\u0300-\u036f]/g, '') : normalized;
    return (patterns || []).some(function (pattern) {
      var normalizedPattern = cleanLabel(pattern).toLowerCase();
      var foldedPattern = normalizedPattern.normalize ? normalizedPattern.normalize('NFD').replace(/[\u0300-\u036f]/g, '') : normalizedPattern;
      return normalized.indexOf(normalizedPattern) >= 0 || folded.indexOf(foldedPattern) >= 0;
    });
  }

  function foldedLabel(value) {
    var normalized = cleanLabel(value).toLowerCase();
    return normalized.normalize ? normalized.normalize('NFD').replace(/[\u0300-\u036f]/g, '') : normalized;
  }

  function isExactLabel(value, patterns) {
    var folded = foldedLabel(value);
    return (patterns || []).some(function (pattern) {
      return folded === foldedLabel(pattern);
    });
  }

  function pickField(fields, labels) {
    var source = fields || [];
    for (var i = 0; i < (labels || []).length; i += 1) {
      var match = source.find(function (field) {
        return matchesAny(field.label, [labels[i]]);
      });
      if (match) return match;
    }
    return null;
  }

  function pickExactField(fields, labels) {
    var source = fields || [];
    for (var i = 0; i < (labels || []).length; i += 1) {
      var match = source.find(function (field) {
        return isExactLabel(field.label, [labels[i]]);
      });
      if (match) return match;
    }
    return null;
  }

  function recordTitle(fields, meta, index) {
    var titleLabels = (meta.titleLabels || []).concat(['Họ tên', 'Họ và tên', 'Tên', 'Chủ hộ', 'Tên hộ', 'Tên công trình', 'Tên tài sản', 'Cơ sở', 'Mã hộ', 'Mã nhân khẩu', 'Mã thửa', 'Biển số']);
    var titleField = pickField(fields, titleLabels);
    if (titleField && titleField.value) return titleField.value;
    var fallback = fields.find(function (field) {
      return field.value.length > 2 && !/^\d+$/.test(field.value);
    });
    return fallback ? fallback.value : meta.title + ' #' + (index + 1);
  }

  function recordMeta(fields, title, meta) {
    var metaLabels = (meta.metaLabels || []).concat(['Địa chỉ', 'Mã hộ', 'CCCD', 'Khu', 'Khu vực', 'Trạng thái', 'Loại', 'Diện tích']);
    var selected = fields.filter(function (field) {
      return field.value !== title && !isAddressLabel(field.label) && matchesAny(field.label, metaLabels);
    }).slice(0, 4);
    if (!selected.length) {
      selected = fields.filter(function (field) {
        return field.value !== title && !isAddressLabel(field.label) && !/^(stt|#)$/i.test(cleanLabel(field.label));
      }).slice(0, 4);
    }
    return selected.map(function (field) {
      return field.label ? field.label + ': ' + field.value : field.value;
    }).join(' - ') || meta.subtitle;
  }

  function fieldIdentity(field) {
    var label = isAddressLabel(field && field.label) ? 'dia chi' : foldedText(field && field.label);
    return label + ':' + foldedText(field && field.value);
  }

  function householdCode(value) {
    var match = cleanLabel(value).match(/H\d{2}-\d+/i);
    return match ? match[0] : '';
  }

  function derivedHouseholdOwner(fields, title) {
    var source = (fields || []).find(function (field) {
      return householdCode(field.value) && cleanLabel(field.value).replace(householdCode(field.value), '').trim();
    });
    if (!source) return null;
    var owner = cleanLabel(source.value).replace(householdCode(source.value), '').trim();
    var separatorIndex = owner.indexOf(':');
    var fullSeparatorIndex = owner.indexOf('：');
    if (separatorIndex < 0 || (fullSeparatorIndex >= 0 && fullSeparatorIndex < separatorIndex)) separatorIndex = fullSeparatorIndex;
    if (separatorIndex > 0 && isExactLabel(owner.slice(0, separatorIndex), ['Chủ hộ', 'Tên chủ hộ', 'Chu ho', 'Ten chu ho'])) {
      owner = owner.slice(separatorIndex + 1).trim();
    }
    return owner && owner !== title ? { label: 'Chủ hộ', value: owner } : null;
  }

  function normalizedSummaryField(field, requestedLabel, title) {
    if (!field) return null;
    var label = cleanLabel(requestedLabel || field.label);
    var value = cleanLabel(field.value);
    var foldedValue = foldedLabel(value);
    var foldedRequested = foldedLabel(label);
    if (foldedValue.indexOf(foldedRequested + ':') === 0 || foldedValue.indexOf(foldedRequested + ' ') === 0) {
      value = value.slice(label.length).replace(/^[:：\s]+/, '').trim();
    }
    if (matchesAny(label, ['Mã hộ', 'Ma ho'])) value = householdCode(value) || value;
    if (matchesAny(label, ['Chủ hộ', 'Tên chủ hộ', 'Chu ho', 'Ten chu ho'])) {
      var separatorIndex = value.indexOf(':');
      var fullSeparatorIndex = value.indexOf('：');
      if (separatorIndex < 0 || (fullSeparatorIndex >= 0 && fullSeparatorIndex < separatorIndex)) separatorIndex = fullSeparatorIndex;
      if (separatorIndex > 0 && isExactLabel(value.slice(0, separatorIndex), ['Chủ hộ', 'Tên chủ hộ', 'Chu ho', 'Ten chu ho'])) {
        value = value.slice(separatorIndex + 1).trim();
      }
      value = value.replace(householdCode(value), '').trim();
    }
    if (!value || value === title || (title && title.indexOf(value) >= 0)) return null;
    return { label: label, value: value };
  }

  function numericFieldValue(fields, labels) {
    var field = pickField(fields, labels);
    if (!field) return null;
    var normalized = cleanLabel(field.value).replace(/\./g, '').replace(',', '.');
    var parsed = Number(normalized.replace(/[^\d.-]/g, ''));
    return Number.isFinite(parsed) ? parsed : null;
  }

  function householdMemberSummaryField(fields, meta) {
    if (!meta || meta.listKind !== 'households') return null;
    var explicitTotal = numericFieldValue(fields, [
      'Nhân khẩu', 'Số nhân khẩu', 'Thành viên', 'Số thành viên',
      'Nhân khẩu', 'Số nhân khẩu', 'Thành viên', 'Số thành viên',
      'member_count', 'member_count_real', 'total_members'
    ]);
    var atHome = numericFieldValue(fields, ['Ở nhà', 'O nha', 'at_home_count']);
    var away = numericFieldValue(fields, ['Đi vắng', 'Di vang', 'away_count']);
    var total = explicitTotal != null ? explicitTotal : null;
    if (total == null && (atHome != null || away != null)) total = Number(atHome || 0) + Number(away || 0);
    if (total == null) return null;
    return { key: 'household-members', label: 'Nhân khẩu', value: number(total) + ' nhân khẩu', tone: 'population' };
  }

  function recordSummaryFields(fields, title, meta) {
    var labels = meta.summaryLabels || meta.metaLabels || [];
    var selected = [];
    var memberSummaryField = householdMemberSummaryField(fields, meta);
    if (memberSummaryField) selected.push(memberSummaryField);
    (labels || []).forEach(function (label) {
      var isOwnerLabel = matchesAny(label, ['Chủ hộ', 'Tên chủ hộ', 'Chu ho', 'Ten chu ho']);
      var match = isOwnerLabel ? pickExactField(fields, [label]) : pickField(fields, [label]);
      var summaryField = match ? normalizedSummaryField(match, label, title) : null;
      if (!summaryField && isOwnerLabel) summaryField = derivedHouseholdOwner(fields, title);
      if (!summaryField || isActionLabel(summaryField.label)) return;
      if (selected.some(function (field) { return fieldIdentity(field) === fieldIdentity(summaryField); })) return;
      if (selected.some(function (field) { return cleanLabel(field.value).toLowerCase() === cleanLabel(summaryField.value).toLowerCase(); })) return;
      selected.push(summaryField);
    });
    return selected.slice(0, 4);
  }

  function recordDetails(fields, title, summaryFields, meta) {
    var summaryIds = {};
    var summaryLabels = meta.summaryLabels || [];
    var summaryValues = (summaryFields || []).filter(function (field) { return field.key !== 'resident-area'; })
      .map(function (field) { return cleanLabel(field.value); }).filter(Boolean);
    (summaryFields || []).forEach(function (field) {
      summaryIds[fieldIdentity(field)] = true;
    });
    var seen = {};
    return (fields || []).filter(function (field) {
      var label = cleanLabel(field.label);
      var value = cleanLabel(field.value);
      var repeatsSummary = summaryValues.some(function (summaryValue) {
        return summaryValue && value.indexOf(summaryValue) >= 0;
      });
      var identity = fieldIdentity(field);
      if (!field.value || field.value === title || repeatsSummary || summaryIds[identity] || matchesAny(label, summaryLabels) || /^(stt|#)$/i.test(label) || isActionLabel(label) || seen[identity]) return false;
      seen[identity] = true;
      return true;
    });
  }

  function sourceRecords(screen, meta) {
    if (screen && screen.id === 'gisScreen') return gisMarkerRecords();
    var rows = sourceRows(screen);
    if (rows.length) {
      return rows.map(function (row, index) {
        var fields = rowFields(row);
        var joined = fields.map(function (field) { return field.value; }).join(' ');
        var badges = [];
        if (/Tạm trú/i.test(joined)) badges.push({ label: 'Tạm trú', tone: 'warning' });
        if (/Tạm vắng|Đi vắng/i.test(joined)) badges.push({ label: 'Tạm vắng', tone: 'danger' });
        if (/Thường trú|Ở nhà/i.test(joined) && !badges.length) badges.push({ label: 'Thường trú', tone: 'success' });
        var title = recordTitle(fields, meta, index);
        var actions = rowActions(row, meta);
        var summaryFields = recordSummaryFields(fields, title, meta);
        var householdTarget = screen.id === 'householdsScreen'
          ? row.querySelector('[data-platform-action="households.detail"][data-id]')
          : null;
        var personPresence = screen.id === 'personsScreen' && row.getAttribute('data-person-presence');
        var personTarget = personPresence ? row.querySelector('[data-platform-action="persons.detail"][data-id]') : null;
        var badgeHistoryButton = screen.id === 'partyMembersScreen'
          ? row.querySelector('[data-platform-action="partyMembers.badgeHistory"]')
          : null;
        if (meta.showArea) {
          var areaField = pickExactField(fields, ['Khu vực', 'Khu']);
          var areaCode = cleanLabel(row.getAttribute('data-area-code') || (areaField && areaField.value) || '');
          if (areaCode) {
            var areaSummary = { key: 'resident-area', label: 'Khu vực', value: areaCode };
            summaryFields.unshift(areaSummary);
            if (!areaField) fields.push(areaSummary);
          }
        }
        return {
          title: title,
          meta: recordMeta(fields, title, meta),
          summaryFields: summaryFields,
          searchFields: fields,
          searchText: text(row),
          icon: meta.icon,
          action: screen.id.replace(/Screen$/, ''),
          badges: badges,
          actions: actions,
          primaryProxy: primaryProxy(actions),
          householdPhotoId: householdTarget ? Number(row.getAttribute('data-household-photo-id')) : 0,
          householdActionTarget: householdTarget ? { id: householdTarget.dataset.id, code: text(householdTarget), phone: row.getAttribute('data-household-phone') || '' } : null,
          personPresenceTarget: personTarget ? { id: personTarget.dataset.id, status: personPresence } : null,
          badgeHistoryButton: badgeHistoryButton,
          details: recordDetails(fields.filter(function (field) {
            if (meta.showArea && isExactLabel(field.label, ['Khu vực', 'Khu'])) return false;
            return !badgeHistoryButton || !isExactLabel(field.label, ['Huy hiệu Đảng']);
          }), title, summaryFields, meta)
        };
      });
    }
    var cards = Array.from(screen.querySelectorAll('.houses-card-grid > *, .livestock-card-grid > *, .agri-card-grid > *, [id$="Grid"] > *'));
    if (cards.length) {
      return cards.map(function (card, index) {
        var title = text(card.querySelector('h3, h4, strong, .card-title')) || meta.title + ' #' + (index + 1);
        var body = text(card).replace(title, '').trim();
        return {
          title: title,
          meta: body.slice(0, 120) || meta.subtitle,
          searchText: text(card),
          icon: meta.icon,
          action: screen.id.replace(/Screen$/, ''),
          badges: [],
          details: body ? [{ label: 'Nội dung', value: body }] : []
        };
      });
    }
    return [];
  }

  function itemSearchText(item) {
    var parts = [
      item && item.title,
      item && item.label,
      item && item.value,
      item && item.meta,
      item && item.subtitle,
      item && item.unit,
      item && item.searchText
    ];
    (item && item.searchFields || []).forEach(function (field) {
      parts.push(field.label, field.value);
    });
    (item && item.summaryFields || []).forEach(function (field) {
      parts.push(field.label, field.value);
    });
    (item && item.badges || []).forEach(function (badge) {
      parts.push(badge.label, badge.tone);
    });
    (item && item.details || []).forEach(function (field) {
      parts.push(field.label, field.value);
    });
    (item && item.items || []).forEach(function (child) {
      parts.push(child.label, child.value);
    });
    return normalizeSearchText(parts.filter(Boolean).join(' '));
  }

  function itemMatchesSearch(item, query) {
    var needle = normalizeSearchText(query);
    if (!needle) return true;
    return itemSearchText(item).indexOf(needle) >= 0;
  }

  function itemMatchesStatus(item, status) {
    var value = normalizeSearchText(status);
    if (!value) return true;
    var haystack = itemSearchText(item);
    if (haystack.indexOf(value) >= 0) return true;
    if (value === 'todo') return /(can xu ly|chua|thieu|het han|qua han|cho|pending|inactive|suspended)/.test(haystack);
    if (value === 'done') return /(hoan tat|hoan thanh|da thu|da dong|da dinh vi|done|completed)/.test(haystack);
    if (value === 'active') return /(dang quan ly|dang hoat dong|dang su dung|active|co du lieu)/.test(haystack);
    return true;
  }

  function filterItems(items, state) {
    var search = state && (state.search || state.searchText || state.keyword) || '';
    var status = state && state.status || '';
    return (items || []).filter(function (item) {
      return itemMatchesSearch(item, search) && itemMatchesStatus(item, status);
    });
  }

  function replaceChildren(node, children) {
    if (!node) return;
    node.textContent = '';
    (children || []).forEach(function (child) {
      node.appendChild(child);
    });
  }

  function setSectionBody(section, body) {
    if (!section) return;
    while (section.children.length > 1) section.removeChild(section.lastChild);
    section.appendChild(body);
  }

  function renderFilteredRecords(recordList, records, state) {
    var filteredRecords = filterItems(records, state);
    if (filteredRecords.length) {
      replaceChildren(recordList, filteredRecords.map(function (record) { return AppRecordCard(record); }));
    } else {
      replaceChildren(recordList, [AppEmptyState({ message: 'Không tìm thấy bản ghi phù hợp', icon: 'fa-magnifying-glass' })]);
    }
    return filteredRecords;
  }

  function renderFilteredStats(section, items, state, emptyMessage) {
    var filteredItems = filterItems(items, state);
    var grid = el('div', 'app-v2-grid app-v2-dashboard-kpis');
    filteredItems.forEach(function (item) { grid.appendChild(AppStatCard(item)); });
    setSectionBody(section, filteredItems.length ? grid : AppEmptyState({ message: emptyMessage, icon: 'fa-magnifying-glass' }));
    return filteredItems;
  }

  function renderFilteredSummaryList(list, items, state) {
    var filteredItems = filterItems(items, state);
    if (filteredItems.length) {
      replaceChildren(list, filteredItems.map(function (item) { return AppSummaryCard(item); }));
    } else {
      replaceChildren(list, [AppEmptyState({ message: 'Không tìm thấy tóm tắt phù hợp', icon: 'fa-magnifying-glass' })]);
    }
    return filteredItems;
  }

  function desktopFilterState(meta) {
    var config = meta && meta.desktopFilter;
    if (!config) return {};
    var appState = window.App && window.App[config.stateKey] ? window.App[config.stateKey] : {};
    var searchControl = config.searchSelector ? document.querySelector(config.searchSelector) : null;
    var statusControl = config.statusSelector ? document.querySelector(config.statusSelector) : null;
    return {
      search: searchControl ? searchControl.value : (appState.search || ''),
      status: statusControl ? statusControl.value : (appState.status || '')
    };
  }

  function moduleFilterHasFocus(host) {
    var filter = host && host.querySelector('.app-v2-filter-bar');
    return !!(filter && document.activeElement && filter.contains(document.activeElement));
  }

  function renderDesktopFilteredRecords(screen, meta, host, state) {
    var recordList = host && host.querySelector('[data-app-v2-record-list]');
    if (!recordList) return false;
    var clientState = meta && meta.desktopFilter ? { status: state && state.status && !meta.desktopFilter.statusSelector ? state.status : '' } : state;
    var renderedCount = renderFilteredRecords(recordList, sourceRecords(screen, meta), clientState || {});
    var listMeta = listSummaryMeta(screen, meta);
    var total = desktopListTotal(screen, listMeta, renderedCount.length);
    updateListSummary(host.querySelector('[data-app-v2-list-summary]'), listMeta, total);
    var pagerHost = host.querySelector('[data-app-v2-pagination-host]');
    if (pagerHost) {
      var pagination = paginationState(screen, meta, listMeta, total, renderedCount.length);
      replaceChildren(pagerHost, pagination.totalPages > 1 ? [AppPagination(pagination)] : [AppEndState()]);
    }
    return true;
  }

  function applyDesktopFilter(screen, meta, host, state, done) {
    var config = meta && meta.desktopFilter;
    if (!config) return false;
    var search = state && (state.search || state.searchText || state.keyword) || '';
    var status = state && state.status || '';
    var appState = window.App && config.stateKey ? (window.App[config.stateKey] = window.App[config.stateKey] || {}) : null;
    var searchControl = config.searchSelector ? document.querySelector(config.searchSelector) : null;
    var statusControl = config.statusSelector ? document.querySelector(config.statusSelector) : null;
    if (searchControl && searchControl.value !== search) searchControl.value = search;
    if (statusControl && statusControl.value !== status) statusControl.value = status;
    if (appState) {
      appState.search = search;
      appState.page = 1;
      if (config.statusSelector) appState.status = status;
    }
    if (host) host.setAttribute('data-app-v2-desktop-filtering', 'true');
    var loader = config.loaderName && window[config.loaderName];
    if (typeof loader !== 'function') {
      if (typeof done === 'function') done();
      return true;
    }
    Promise.resolve(loader()).finally(function () {
      if (host) host.removeAttribute('data-app-v2-desktop-filtering');
      if (typeof done === 'function') done();
      renderDesktopFilteredRecords(screen, meta, host, state);
    });
    return true;
  }

  function personScopeMetricKeys(scope) {
    if (!scope || !scope.key) return null;
    if (scope.key === 'temporaryResidence') return ['temporary_residence_count', 'temporary_count'];
    if (scope.key === 'temporaryAbsence') return ['temporary_absence_count', 'away_count'];
    return null;
  }

  function scopeMetricValue(screen, scope) {
    if (!screen || screen.id !== 'personsScreen') return null;
    var keys = personScopeMetricKeys(scope);
    var metrics = window.App && window.App.persons && window.App.persons.metrics;
    if (!keys || !metrics) return null;
    for (var i = 0; i < keys.length; i += 1) {
      if (Object.prototype.hasOwnProperty.call(metrics, keys[i])) return Number(metrics[keys[i]] || 0);
    }
    return null;
  }

  function scopedCount(screen, scope) {
    var metricValue = scopeMetricValue(screen, scope);
    if (metricValue !== null) return metricValue;
    if (!scope || !scope.match) return 0;
    return sourceRows(screen).filter(function (row) {
      return text(row).indexOf(scope.match) >= 0;
    }).length;
  }

  function overviewMode(meta) {
    return meta && meta.overviewMode ? meta.overviewMode : 'compact';
  }

  function overviewTotalLabel(listMeta, meta) {
    var base = cleanLabel(listMeta && listMeta.label);
    if (base) base = base.replace(/^Danh sách\s+/i, '');
    return 'Tổng ' + (base || cleanLabel(meta && meta.title) || 'bản ghi');
  }

  function buildModuleOverview(screen, meta, listMeta, total) {
    if (screen && screen.id === 'livestockScreen') return buildLivestockOverview(screen, meta);
    var sectionTitle = meta && meta.overviewMode === 'compact' ? 'Tóm tắt' : 'Tổng quan';
    var section = AppSection({ title: sectionTitle, meta: total ? number(total) + ' ' + ((listMeta && listMeta.unit) || 'bản ghi') : '0 ' + ((listMeta && listMeta.unit) || 'bản ghi') });
    var grid = el('div', 'app-v2-grid app-v2-module-overview-grid');
    grid.appendChild(AppSummaryCard({
      label: overviewTotalLabel(listMeta, meta),
      value: number(total),
      note: meta.subtitle,
      icon: meta.icon
    }));
    (meta.scopes || []).forEach(function (scope) {
      if (!scope || !scope.label) return;
      var usesMetric = scopeMetricValue(screen, scope) !== null;
      var scopeCard = AppSummaryCard({
        label: scope.label,
        value: number(scopedCount(screen, scope)),
        note: 'Theo dữ liệu đang hiển thị',
        icon: scope.icon || meta.icon
      });
      if (usesMetric) {
        var scopeNote = scopeCard.querySelector('.app-v2-summary-note');
        if (scopeNote) scopeNote.textContent = 'Theo th\u1ed1ng k\u00ea to\u00e0n h\u1ec7 th\u1ed1ng';
      }
      scopeCard.setAttribute('data-app-v2-scope', scope.key || scope.label);
      grid.appendChild(scopeCard);
    });
    append(section, [grid]);
    return section;
  }

  function livestockDashboardMetric(filter, fallback) {
    var cards = Array.from(document.querySelectorAll('#livestockMiniDashboard [data-filter]'));
    var card = cards.find(function (item) {
      return item.getAttribute('data-filter') === filter;
    });
    var value = parseCountText(card && text(card.querySelector('strong')));
    var unit = cleanLabel(card && text(card.querySelector('em')));
    return {
      label: fallback.label,
      value: value == null ? 0 : value,
      unit: unit || fallback.unit,
      icon: fallback.icon,
      note: fallback.note
    };
  }

  function buildLivestockOverview(screen, meta) {
    var section = AppSection({ title: 'Tóm tắt', meta: 'Theo KPI desktop' });
    var grid = el('div', 'app-v2-grid app-v2-module-overview-grid');
    [
      livestockDashboardMetric('all', { label: 'Tổng vật nuôi', unit: 'con', icon: 'fa-paw', note: 'SUM(quantity) bản ghi hợp lệ' }),
      livestockDashboardMetric('facilities', { label: 'Cơ sở chăn nuôi', unit: 'cơ sở', icon: 'fa-warehouse', note: 'COUNT(DISTINCT facility)' }),
      livestockDashboardMetric('households', { label: 'Hộ chăn nuôi', unit: 'hộ', icon: 'fa-house-chimney', note: 'COUNT(DISTINCT household)' }),
      livestockDashboardMetric('pig', { label: 'Tổng đàn lợn', unit: 'con', icon: 'fa-bacon', note: 'SUM(quantity) nhóm lợn' })
    ].forEach(function (item) {
      grid.appendChild(AppSummaryCard({
        label: item.label,
        value: number(item.value) + (item.unit ? ' ' + item.unit : ''),
        note: item.note,
        icon: item.icon || (meta && meta.icon)
      }));
    });
    append(section, [grid]);
    return section;
  }

  function renderModuleScreen(screen) {
    var meta = moduleScreenMeta(screen);
    if (!meta) return;
    var hostId = 'appV2' + screen.id.charAt(0).toUpperCase() + screen.id.slice(1);
    var host = document.getElementById(hostId);
    var phoneEditor = document.activeElement?.closest('[data-household-phone-editor]');
    if (host && phoneEditor && host.contains(phoneEditor)) return;
    if (!host) {
      host = el('section', 'app-v2-page app-v2-module-screen', { id: hostId, 'aria-label': meta.title });
      screen.insertBefore(host, screen.firstChild);
    }
    host.removeAttribute('data-app-v2-list-loading');
    host.removeAttribute('data-app-v2-list-error');
    var adapter = mobileFilterAdapter(screen, meta);
    ensureAdapterReady(screen, adapter);
    var definition = adapterDefinition(adapter);
    var adapterBacked = !!(adapter && definition && definition.fields.length);
    var filterState = adapterBacked ? adapterFilterState(adapter) : (filterStates[hostId] || desktopFilterState(meta));
    if (moduleFilterHasFocus(host) && renderDesktopFilteredRecords(screen, meta, host, filterState)) return;
    host.textContent = '';
    var total = countRecords(screen);
    var records = sourceRecords(screen, meta);
    var listMeta = listSummaryMeta(screen, meta);
    var primary = el('div', 'app-v2-flow');
    var secondary = el('div', 'app-v2-flow');
    var layout = el('div', 'app-v2-two-pane');

    var summary = meta.overviewMode !== 'none'
      ? buildModuleOverview(screen, meta, listMeta, desktopListTotal(screen, listMeta, total))
      : null;

    var list = AppSection({ title: 'Danh sách', meta: 'Card List' });
    var recordList = el('div', 'app-v2-list');
    recordList.setAttribute('data-app-v2-record-list', 'true');
    var activeClientState = adapterBacked ? {} : (meta.desktopFilter ? { status: filterState.status && !meta.desktopFilter.statusSelector ? filterState.status : '' } : filterState);
    var filteredRecords = renderFilteredRecords(recordList, records, activeClientState);
    var listTotal = desktopListTotal(screen, listMeta, filteredRecords.length);
    var listSummary = AppListSummary(Object.assign({}, listMeta, { total: listTotal }));
    var paginationHost = el('div', 'app-v2-pagination-host', { 'data-app-v2-pagination-host': 'true' });
    var listPagination = paginationState(screen, meta, listMeta, listTotal, filteredRecords.length);
    paginationHost.appendChild(listPagination.totalPages > 1 ? AppPagination(listPagination) : AppEndState());
    paginationHost.addEventListener('click', function (event) {
      var button = event.target.closest('[data-app-v2-page]');
      if (!button || button.disabled) return;
      var latestRecords = sourceRecords(screen, meta);
      var latestTotal = desktopListTotal(screen, listMeta, latestRecords.length);
      var latestPagination = paginationState(screen, meta, listMeta, latestTotal, latestRecords.length);
      if (adapterGoToPage(adapter, Number(button.getAttribute('data-app-v2-page')), host)) return;
      goToPage(screen, meta, listMeta, latestPagination, Number(button.getAttribute('data-app-v2-page')), host);
    });
    append(list, [recordList]);

    var filters = AppSection({ title: 'Bộ lọc', meta: 'Bottom Sheet ready' });
    var filterSheet = AppFilterSheet({
      label: 'Bộ lọc ' + meta.title,
      fields: adapterBacked ? definition.fields : [
        { label: 'Từ khóa', type: 'search', placeholder: meta.search || 'Tìm kiếm...' },
        { label: 'Trạng thái', type: 'select', options: [{ label: 'Tất cả', value: '' }, { label: 'Đang quản lý', value: 'active' }, { label: 'Cần xử lý', value: 'todo' }] }
      ],
      actions: [{ label: 'Áp dụng', icon: 'fa-filter' }, { label: 'Đặt lại', icon: 'fa-rotate-right' }]
    });
    applyFilterFieldValues(filterSheet, filterState);
    filterSheet.addEventListener('app-v2-filter-change', function (event) {
      filterStates[hostId] = event.detail.state || {};
      if (applyAdapterFilter(adapter, filterStates[hostId], host, function () {
        records = sourceRecords(screen, meta);
      })) return;
      if (applyDesktopFilter(screen, meta, host, filterStates[hostId], function () {
        records = sourceRecords(screen, meta);
      })) return;
      var nextRecords = renderFilteredRecords(recordList, records, filterStates[hostId]);
      updateListSummary(listSummary, listMeta, nextRecords.length);
      replaceChildren(paginationHost, [AppEndState()]);
    });
    append(filters, [filterSheet]);

    var actions = AppSection({ title: 'Thao tác', meta: 'Touch target 44px' });
    var actionRow = el('div', 'app-v2-action-row');
    var primaryAction = meta.primaryAction || {};
    var actionButton = AppButton({ label: primaryAction.label || 'Thêm mới', icon: primaryAction.icon || 'fa-plus', action: primaryAction.action || null });
    if (primaryAction.proxy) actionButton.setAttribute('data-app-v2-proxy-click', primaryAction.proxy);
    actionRow.appendChild(actionButton);
    (meta.nav || []).forEach(function (item) {
      actionRow.appendChild(AppButton({ label: item.label, icon: item.icon, action: item.action }));
    });
    append(actions, [actionRow]);

    append(primary, summary ? [summary, filters, listSummary, list, paginationHost, AppBackToTop()] : [filters, listSummary, list, paginationHost, AppBackToTop()]);
    append(layout, [primary, secondary]);
    append(host, [
      AppHeader({
        eyebrow: meta.eyebrow,
        title: meta.title,
        subtitle: meta.subtitle,
        icon: meta.icon,
        iconLabel: meta.title
      }),
      AppToolbar((meta.nav || []).concat((meta.scopes || []).map(function (scope) {
        return { label: scope.label, icon: scope.icon || meta.icon };
      })).concat([{ label: 'Làm mới', icon: 'fa-rotate-right' }])),
      layout
    ]);
    if (screen.id === 'gisScreen') {
      host.appendChild(AppMapToolbar([
        { label: 'Làm mới', icon: 'fa-rotate-right', proxy: '#gisRefreshBtn' },
        { label: 'GPS', icon: 'fa-location-crosshairs', proxy: '#gisCurrentLocationBtn' },
        { label: 'Lưu ranh giới', icon: 'fa-floppy-disk', proxy: '#gisSaveBtn' },
        { label: 'Hoàn tác điểm', icon: 'fa-rotate-left', proxy: '#gisUndoPointBtn' },
        { label: 'Vẽ lại', icon: 'fa-rotate', proxy: '#gisRedoDrawBtn' },
        { label: 'Hủy vẽ', icon: 'fa-ban', proxy: '#gisCancelDrawBtn' },
        { label: 'Xóa khu vực', icon: 'fa-trash', proxy: '#gisDeleteAreaBtn' },
        { label: 'Vẽ ranh giới', icon: 'fa-draw-polygon', proxy: '#gisDrawBtn' },
        { label: 'Xuất PDF', icon: 'fa-file-pdf', proxy: '#gisPdfBtn' }
      ]));
      if (false) host.appendChild(AppBottomSheet({
        label: 'Thông tin bản đồ GIS',
        title: 'Bản đồ GIS',
        body: AppList([
          { title: 'Leaflet vẫn giữ nguyên', subtitle: 'Map, marker, polygon, GPS và API dùng runtime hiện tại.', icon: 'fa-map-location-dot' },
          { title: 'Công cụ bản đồ', subtitle: 'Toolbar mới proxy về các nút nghiệp vụ cũ.', icon: 'fa-screwdriver-wrench' }
        ])
      }));
    }
  }

  function activeScreen() {
    return document.querySelector('.screen.active');
  }

  function isCreatePrimaryAction(action) {
    if (!action) return false;
    var textValue = [action.label, action.icon, action.proxy, action.action].join(' ').toLowerCase();
    return /fa-plus|user-plus|create|opencreate|\\.add|add|thêm|them|tạo|tao/.test(textValue);
  }

  function ensurePrimaryProxy(screen, action) {
    if (!screen || !action || !action.proxy || document.querySelector(action.proxy)) return;
    var fallback = null;
    if (screen.id === 'vehiclesScreen' && typeof window.openVehicleForm === 'function') {
      fallback = { id: 'vehicleAddBtn', handler: window.openVehicleForm };
    } else if (screen.id === 'contributionsScreen' && typeof window.openContributionCampaign === 'function') {
      fallback = { id: 'contributionCreateCampaignBtn', handler: function () { window.openContributionCampaign(); } };
    }
    if (!fallback) return;
    var button = el('button', 'd-none', {
      id: fallback.id,
      type: 'button',
      'aria-hidden': 'true',
      tabindex: '-1'
    });
    button.addEventListener('click', fallback.handler);
    screen.insertBefore(button, screen.firstChild);
  }

  function syncGlobalFab() {
    var fab = document.querySelector('[data-app-v2-global-fab]');
    var screen = activeScreen();
    var meta = screen && moduleScreenMeta(screen);
    var primaryAction = meta && meta.primaryAction;
    if (!document.body.classList.contains('app-authenticated') || !screen || !isCreatePrimaryAction(primaryAction)) {
      if (fab) fab.remove();
      return;
    }
    ensurePrimaryProxy(screen, primaryAction);
    if (!fab) {
      fab = AppFab(primaryAction);
      fab.setAttribute('data-app-v2-global-fab', 'true');
      document.body.appendChild(fab);
    }
    fab.className = 'app-v2-fab app-v2-global-fab';
    fab.setAttribute('aria-label', primaryAction.label || 'Add new');
    fab.setAttribute('title', primaryAction.label || 'Add new');
    fab.removeAttribute('data-screen');
    fab.removeAttribute('data-app-v2-proxy-click');
    if (primaryAction.action) fab.setAttribute('data-screen', primaryAction.action);
    if (primaryAction.proxy) fab.setAttribute('data-app-v2-proxy-click', primaryAction.proxy);
    var iconNode = fab.querySelector('i');
    if (iconNode) iconNode.className = 'fa-solid ' + (primaryAction.icon || 'fa-plus');
    var label = fab.querySelector('span');
    if (label) label.textContent = primaryAction.label || 'Add new';
  }

  function renderDashboard() {
    var screen = document.getElementById('dashboardScreen');
    if (!screen) return;
    var host = document.getElementById('appMobileDashboard');
    if (!host) {
      host = el('section', 'app-v2-page app-v2-dashboard', { id: 'appMobileDashboard', 'aria-label': 'Dashboard Mobile' });
      screen.insertBefore(host, screen.firstChild);
    }
    var hostId = 'appMobileDashboard';
    var filterState = filterStates[hostId] || {};
    var data = dashboardData();
    var filteredStats = filterItems(data.stats, filterState);
    var filteredCharts = filterItems(data.charts || [], filterState);
    var filteredQuickActions = filterItems(data.quickActions || [], filterState);
    var filteredHealth = filterItems(data.health || [], filterState);
    var filteredAlerts = filterItems(data.alerts || [], filterState);
    var filteredTasks = filterItems(data.tasks || [], filterState);
    host.textContent = '';
    append(host, [
      AppHeader({
        eyebrow: window.AppSettings?.unitName || 'Đơn vị hành chính',
        title: 'Dashboard',
        subtitle: data.generatedAt,
        icon: 'fa-bell',
        iconLabel: 'Thông báo'
      })
    ]);

    var toolbar = AppToolbar([
      { label: 'Hôm nay', icon: 'fa-calendar-day' },
      { label: 'Cảnh báo', icon: 'fa-bell', action: 'dashboard' },
      { label: 'GIS', icon: 'fa-map-location-dot', action: 'gis' },
      { label: 'Báo cáo', icon: 'fa-chart-pie', action: 'reports' }
    ]);
    host.appendChild(toolbar);
    var dashboardFilterBar = AppFilterBar({
      label: 'Tìm kiếm Dashboard',
      fields: [{ label: 'Từ khóa', type: 'search', placeholder: 'Tìm hộ, nhân khẩu, CCCD, địa chỉ...' }]
    });

    var statSection = AppSection({ title: 'Chỉ số nhanh', meta: 'Mobile UI v2' });
    var statGrid = el('div', 'app-v2-grid app-v2-dashboard-kpis');
    var dashboardSearchControl = dashboardFilterBar.querySelector('[data-app-v2-filter-field="search"]');
    if (dashboardSearchControl) dashboardSearchControl.value = filterState.search || '';
    dashboardFilterBar.addEventListener('app-v2-filter-change', function (event) {
      filterStates[hostId] = event.detail.state || {};
      var nextState = filterStates[hostId];
      renderFilteredStats(statSection, data.stats, nextState, 'Không tìm thấy chỉ số phù hợp');
      if (chartSection) {
        var nextChartCards = filterItems(data.charts || [], nextState).map(function (item) {
          return AppDashboardChart(item);
        }).filter(Boolean);
        var nextChartGrid = el('div', 'app-v2-grid app-v2-dashboard-charts');
        nextChartCards.forEach(function (card) { nextChartGrid.appendChild(card); });
        setSectionBody(chartSection, nextChartCards.length ? nextChartGrid : AppEmptyState({ message: 'Không tìm thấy biểu đồ phù hợp', icon: 'fa-magnifying-glass' }));
      }
      var nextActions = filterItems(data.quickActions || [], nextState);
      replaceChildren(actionList, nextActions.length ? nextActions.map(function (item) { return listItem(item); }) : [AppEmptyState({ message: 'Không tìm thấy thao tác phù hợp', icon: 'fa-magnifying-glass' })]);
      renderFilteredSummaryList(summaryList, data.health || [], nextState);
      var nextAlerts = filterItems(data.alerts || [], nextState);
      var nextTasks = filterItems(data.tasks || [], nextState);
      setSectionBody(alertSection, AppList((nextAlerts.length ? nextAlerts : [{ title: 'Không có cảnh báo nổi bật', subtitle: 'Dashboard đang ổn định', icon: 'fa-circle-check', action: 'dashboard' }]).concat(nextTasks)));
    });
    filteredStats.forEach(function (item) { statGrid.appendChild(AppStatCard(item)); });
    append(statSection, [filteredStats.length ? statGrid : AppEmptyState({ message: 'Không tìm thấy chỉ số phù hợp', icon: 'fa-magnifying-glass' })]);

    var chartCards = filteredCharts.map(function (item) {
      return AppDashboardChart(item);
    }).filter(Boolean);
    var chartSection = null;
    if (chartCards.length) {
      chartSection = AppSection({ title: 'Biểu đồ', meta: number(chartCards.length) + ' nhóm dữ liệu' });
      var chartGrid = el('div', 'app-v2-grid app-v2-dashboard-charts');
      chartCards.forEach(function (card) { chartGrid.appendChild(card); });
      append(chartSection, [chartGrid]);
    }

    var actionSection = AppSection({ title: 'Thao tác nhanh', meta: '4 mục chính' });
    var actionList = el('div', 'app-v2-list');
    filteredQuickActions.forEach(function (item) { actionList.appendChild(listItem(item)); });
    if (!filteredQuickActions.length) actionList.appendChild(AppEmptyState({ message: 'Không tìm thấy thao tác phù hợp', icon: 'fa-magnifying-glass' }));
    append(actionSection, [actionList]);

    var layout = el('div', 'app-v2-dashboard-layout');
    var primary = el('div', 'app-v2-section');
    var secondary = el('div', 'app-v2-section');
    append(primary, chartSection ? [statSection, dashboardFilterBar, chartSection, actionSection] : [statSection, dashboardFilterBar, actionSection]);

    var panelSection = AppSection({ title: 'Theo dõi', meta: 'Tóm tắt vận hành' });
    var panels = el('div', 'app-v2-grid app-v2-dashboard-panels');
    append(panels, [
      AppCard({ title: 'Biến động gần đây', body: listItem({ title: 'Theo dõi tạm trú, tạm vắng', subtitle: 'Mở module biến động để xử lý hồ sơ mới', icon: 'fa-arrows-rotate', action: 'movements' }) }),
      AppCard({ title: 'Dữ liệu bản đồ', body: listItem({ title: 'Tiến độ định vị GIS', subtitle: 'Kiểm tra hộ chưa có tọa độ', icon: 'fa-location-crosshairs', action: 'gis' }) })
    ]);
    append(panelSection, [panels]);
    var summarySection = AppSection({ title: 'Tóm tắt', meta: 'Adaptive' });
    var summaryList = el('div', 'app-v2-list');
    filteredHealth.forEach(function (item) { summaryList.appendChild(AppSummaryCard(item)); });
    if (!filteredHealth.length) summaryList.appendChild(AppEmptyState({ message: 'Không tìm thấy tóm tắt phù hợp', icon: 'fa-magnifying-glass' }));
    append(summarySection, [summaryList]);
    var alertSection = AppSection({ title: 'Cảnh báo và tác vụ', meta: filteredAlerts.length + filteredTasks.length ? 'Dữ liệu thật' : 'Fallback' });
    append(alertSection, [AppList((filteredAlerts.length ? filteredAlerts : [{ title: 'Không có cảnh báo nổi bật', subtitle: 'Dashboard đang ổn định', icon: 'fa-circle-check', action: 'dashboard' }]).concat(filteredTasks))]);
    append(secondary, [summarySection, alertSection, panelSection]);
    append(layout, [primary, secondary]);
    append(host, [layout]);
  }

  function isMobileOrTablet() {
    var layout = window.TenantAppPlatform && window.TenantAppPlatform.layout;
    var device = layout && typeof layout.device === 'function' ? layout.device() : (window.TenantRuntime && window.TenantRuntime.device);
    return !!(device && (device.isMobile || device.isTablet));
  }

  function removeMobileShell() {
    document.documentElement.classList.remove('app-v2-adaptive');
    var dashboard = document.getElementById('appMobileDashboard');
    if (dashboard) dashboard.remove();
    document.querySelectorAll('.app-v2-module-dashboard, .app-v2-module-screen, [data-app-v2-global-fab]').forEach(function (node) {
      node.remove();
    });
  }

  function enhance() {
    if (!isMobileOrTablet()) {
      removeMobileShell();
      return;
    }
    document.documentElement.classList.add('app-v2-adaptive');
    renderDashboard();
    if (moduleShellEnabled) {
      document.querySelectorAll('.module-dashboard-screen[data-module-dashboard]').forEach(function (screen) {
        if (enabledModuleDashboards.indexOf(screen.getAttribute('data-module-dashboard')) >= 0) renderModuleDashboard(screen);
      });
      enabledModuleScreens.forEach(function (id) {
        var screen = document.getElementById(id);
        if (screen) renderModuleScreen(screen);
      });
    }
    syncGlobalFab();
  }

  function schedule() {
    if (scheduled) return;
    scheduled = true;
    window.requestAnimationFrame(function () {
      scheduled = false;
      enhance();
    });
  }

  function isGisDataUrl(url) {
    var value = String(url || '');
    return /\/api\/gis\/households(?:[?#]|$)/.test(value) || /\/api\/dashboard\/gis(?:[?#]|$)/.test(value);
  }

  function renderGisAdaptiveViews() {
    var active = activeScreen();
    if (active && active.id === 'gisScreen') renderModuleScreen(active);
    if (active && active.id === 'dashboardGisScreen') renderModuleDashboard(active);
  }

  function requestGisDataSync(url) {
    if (gisDataSyncScheduled) return;
    gisDataSyncScheduled = true;
    window.setTimeout(function () {
      gisDataSyncScheduled = false;
      document.dispatchEvent(new CustomEvent('tenant:gis-data-updated', { detail: { url: String(url || '') } }));
    }, 0);
  }

  function syncAfterGisApiRequests() {
    if (typeof window.api !== 'function' || window.api.__appV2GisSynced) return;
    var baseApi = window.api;
    var syncedApi = function (url) {
      var result = baseApi.apply(this, arguments);
      if (!isGisDataUrl(url) || !result || typeof result.then !== 'function') return result;
      return result.then(function (data) {
        requestGisDataSync(url);
        return data;
      });
    };
    syncedApi.__appV2GisSynced = true;
    window.api = syncedApi;
  }

  function syncAfterDataRequests() {
    if (typeof window.request !== 'function' || window.request.__appV2Synced) return;
    var baseRequest = window.request;
    var syncedRequest = function () {
      var result = baseRequest.apply(this, arguments);
      if (result && typeof result.finally === 'function') {
        return result.finally(function () { schedule(); });
      }
      schedule();
      return result;
    };
    syncedRequest.__appV2Synced = true;
    window.request = syncedRequest;
  }

  function scheduleDataSync() {
    schedule();
    window.setTimeout(schedule, 80);
    window.setTimeout(schedule, 240);
  }

  function dispatchProxy(selector) {
    var proxyTarget = document.querySelector(selector);
    if (proxyTarget && typeof proxyTarget.dispatchEvent === 'function') {
      var actionKey = proxyTarget.getAttribute('data-platform-action') || '';
      var actions = window.TenantAppPlatform && window.TenantAppPlatform.actions;
      if (actionKey && actions && typeof actions.dispatch === 'function') {
        actions.dispatch(actionKey, {
          target: proxyTarget,
          key: actionKey,
          dataset: Object.assign({}, proxyTarget.dataset || {})
        });
        return true;
      }
      proxyTarget.dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true, view: window }));
      return true;
    }
    return false;
  }

  document.addEventListener('click', function (event) {
    var target = event.target.closest('.app-v2-button[data-screen], .app-v2-icon-button[data-screen], .app-v2-chip[data-screen], .app-v2-tab[data-screen], .app-v2-bottom-nav button[data-screen]');
    var proxy = event.target.closest('[data-app-v2-proxy-click]');
    var primary = event.target.closest('[data-app-v2-primary-proxy]');
    var backToTop = event.target.closest('[data-app-v2-back-to-top]');
    if (backToTop) {
      var page = backToTop.closest('.app-v2-page');
      if (page && typeof page.scrollIntoView === 'function') page.scrollIntoView({ behavior: 'smooth', block: 'start' });
      else window.scrollTo({ top: 0, behavior: 'smooth' });
      return;
    }
    if (proxy) {
      if (dispatchProxy(proxy.getAttribute('data-app-v2-proxy-click'))) return;
    }
    if (primary && !event.target.closest('button, a, input, select, textarea, summary, details')) {
      if (dispatchProxy(primary.getAttribute('data-app-v2-primary-proxy'))) return;
    }
    if (!target) return;
    var screen = target.getAttribute('data-screen');
    if (!screen) return;
    if (window.TenantAppNavigationController && typeof window.TenantAppNavigationController.navigate === 'function') {
      window.TenantAppNavigationController.navigate(screen);
    }
  });

  document.addEventListener('keydown', function (event) {
    if (event.key !== 'Enter' && event.key !== ' ') return;
    var primary = event.target.closest('[data-app-v2-primary-proxy]');
    if (!primary) return;
    if (event.target.closest('button, a, input, select, textarea, summary, details')) return;
    if (dispatchProxy(primary.getAttribute('data-app-v2-primary-proxy'))) event.preventDefault();
  });

  window.addEventListener('resize', schedule, { passive: true });

  syncAfterDataRequests();
  syncAfterGisApiRequests();
  document.addEventListener('tenant:screen-change', scheduleDataSync);
  document.addEventListener('tenant:module-state-change', schedule);
  document.addEventListener('tenant:app-state-change', schedule);
  document.addEventListener('tenant:gis-data-updated', renderGisAdaptiveViews);

  if (window.MutationObserver) {
    new MutationObserver(function (mutations) {
      var shouldRender = mutations.some(function (mutation) {
        if (mutation.target && mutation.target.closest && mutation.target.closest('.app-v2-page')) return false;
        if (mutation.target && mutation.target.id === 'dashboardKpis') return true;
        if (mutation.target && mutation.target.matches && mutation.target.matches('tbody, [id$="Rows"], [id$="Grid"]')) return true;
        return Array.from(mutation.addedNodes || []).some(function (node) {
          if (!node || node.nodeType !== 1) return false;
          if (node.closest && node.closest('.app-v2-page')) return false;
          if (node.matches && node.matches('.screen, .module-dashboard-screen, tbody, tbody tr, tr, [id$="Rows"], [id$="Grid"]')) return true;
          return node.querySelector && Boolean(node.querySelector('.screen, .module-dashboard-screen, tbody tr, [id$="Rows"], [id$="Grid"]'));
        });
      });
      if (shouldRender) schedule();
    }).observe(document.documentElement, { childList: true, subtree: true });
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', schedule);
  else schedule();

  window.TenantAppMobileComponents = {
    AppButton: AppButton,
    AppBadge: AppBadge,
    AppStatusChip: AppStatusChip,
    AppBottomSheet: AppBottomSheet,
    AppBottomNavigation: AppBottomNavigation,
    AppCard: AppCard,
    AppDrawer: AppDrawer,
    AppEmptyState: AppEmptyState,
    AppFilterBar: AppFilterBar,
    AppFilterSheet: AppFilterSheet,
    AppHeader: AppHeader,
    AppIconButton: AppIconButton,
    AppInput: AppInput,
    AppList: AppList,
    AppListSummary: AppListSummary,
    AppLoading: AppLoading,
    AppMapToolbar: AppMapToolbar,
    AppMetricRow: AppMetricRow,
    AppModal: AppModal,
    AppRecordCard: AppRecordCard,
    AppSection: AppSection,
    AppSelect: AppSelect,
    AppStatCard: AppStatCard,
    AppSummaryCard: AppSummaryCard,
    AppTabs: AppTabs,
    AppToolbar: AppToolbar,
    enableModuleShells: function () {
      moduleShellEnabled = true;
      schedule();
    },
    disableModuleShells: function () {
      moduleShellEnabled = false;
      schedule();
    },
    setModuleShellScope: function (ids) {
      enabledModuleScreens = Array.isArray(ids) ? ids.slice() : enabledModuleScreens;
      moduleShellEnabled = true;
      schedule();
    },
    setModuleDashboardScope: function (keys) {
      enabledModuleDashboards = Array.isArray(keys) ? keys.slice() : enabledModuleDashboards;
      moduleShellEnabled = true;
      schedule();
    },
    renderModuleDashboard: renderModuleDashboard,
    renderModuleScreen: renderModuleScreen,
    renderDashboard: renderDashboard,
    schedule: schedule
  };
})(window, document);
