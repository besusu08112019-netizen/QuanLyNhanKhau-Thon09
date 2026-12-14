(function () {
  'use strict';

  const API = '/api/data-quality';
  const MISSING_INSURANCE = 'citizen.missing_health_insurance';
  const MISSING_PHONE = 'citizen.missing_phone';
  const MISSING_OCCUPATION = 'citizen.missing_occupation';
  const INVALID_RELATIONSHIP = 'citizen.invalid_relationship';
  const MOBILE_DETAIL_QUERY = '(max-width: 1024px)';
  const state = { summary: null, selectedIssue: '', issuePage: 1, detailRequest: 0, sourceTasks: {}, relationshipReviewFilter: 'ALL_UNRESOLVED' };

  function qs(selector, root) { return (root || document).querySelector(selector); }
  function esc(value) { return String(value == null ? '' : value).replace(/[&<>'"]/g, c => ({ '&':'&amp;', '<':'&lt;', '>':'&gt;', "'":'&#039;', '"':'&quot;' }[c])); }
  function num(value) { return new Intl.NumberFormat('vi-VN').format(Number(value || 0)); }
  function pct(value) { return Number(value || 0).toLocaleString('vi-VN', { maximumFractionDigits: 1 }) + '%'; }
  function toast(message, type) { if (typeof window.showToast === 'function') window.showToast(message, type || 'info'); }
  function unwrap(payload) {
    if (payload && (typeof payload.ok === 'boolean' || typeof payload.success === 'boolean') && Object.hasOwn(payload, 'data')) {
      return payload.data ?? {};
    }
    return payload ?? {};
  }

  function normalizeRelationshipReviewResponse(payload) {
    if (!payload) return {};
    if (Array.isArray(payload.groups) || Array.isArray(payload.items)) return payload;
    const first = unwrap(payload);
    if (first && (Array.isArray(first.groups) || Array.isArray(first.items))) return first;
    if (first && first.data && !Array.isArray(first.groups) && !Array.isArray(first.items)) return unwrap(first);
    return first || {};
  }

  function apiGet(path, params, options) {
    const query = params ? '?' + new URLSearchParams(params).toString() : '';
    const preservePayload = !!(options && options.preservePayload);
    if (typeof window.api === 'function') return window.api(path + query, { cacheTtl: 0 }).then(payload => preservePayload ? (payload || {}) : unwrap(payload));
    const headers = { Accept: 'application/json' };
    if (window.App && window.App.token) headers.Authorization = 'Bearer ' + window.App.token;
    return fetch(path + query, { headers, cache: 'no-store' }).then(response => response.json()).then(payload => {
      if (!payload || payload.ok === false) throw new Error(payload && payload.error && payload.error.message || 'Không tải được dữ liệu');
      return preservePayload ? normalizeRelationshipReviewResponse(payload) : unwrap(payload);
    });
  }

  function apiPost(path, body) {
    if (typeof window.api === 'function') return window.api(path, { method: 'POST', body }).then(unwrap);
    const headers = { Accept: 'application/json', 'Content-Type': 'application/json' };
    if (window.App && window.App.token) headers.Authorization = 'Bearer ' + window.App.token;
    return fetch(path, { method: 'POST', headers, body: JSON.stringify(body || {}), cache: 'no-store' })
      .then(response => response.json())
      .then(payload => {
        if (!payload || payload.ok === false) throw new Error(payload && payload.error && payload.error.message || 'Không lưu được dữ liệu');
        return unwrap(payload);
      });
  }

  function isActive() {
    return qs('#dataQualityScreen')?.classList.contains('active');
  }

  function isDataQualityMobileDetailMode() {
    return !!(window.matchMedia && window.matchMedia(MOBILE_DETAIL_QUERY).matches);
  }

  function dataQualityDetailPanel() {
    return qs('#dataQualityScreen .data-quality-detail-panel');
  }

  function ensureMobileDetailBackControl() {
    const host = qs('#dataQualityIssueDetail');
    if (!host || qs('[data-data-quality-detail-back]', host)) return;
    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'btn btn-sm btn-outline-secondary mb-3';
    button.setAttribute('data-data-quality-detail-back', 'true');
    button.setAttribute('data-platform-action', 'dataQuality.backToIssues');
    button.textContent = 'Quay lại danh sách vấn đề';
    host.insertBefore(button, host.firstChild);
  }

  function showDataQualityDetailPanel() {
    const screen = qs('#dataQualityScreen');
    const panel = dataQualityDetailPanel();
    if (!screen || !panel) return;
    const mobile = isDataQualityMobileDetailMode();
    if (mobile) {
      screen.setAttribute('data-data-quality-detail-state', 'open');
      panel.style.display = 'block';
      ensureMobileDetailBackControl();
    }
    window.requestAnimationFrame(() => {
      if (typeof panel.scrollIntoView === 'function') panel.scrollIntoView({ block: 'start', behavior: 'smooth' });
      if (!mobile) {
        panel.focus({ preventScroll: true });
        return;
      }
      const focusTarget = qs('#relationshipReviewFilter', panel) || qs('button, select, input, a[href]', panel);
      if (focusTarget && typeof focusTarget.focus === 'function') focusTarget.focus({ preventScroll: true });
    });
  }

  function hideDataQualityDetailPanel() {
    const screen = qs('#dataQualityScreen');
    const panel = dataQualityDetailPanel();
    if (screen) screen.removeAttribute('data-data-quality-detail-state');
    if (panel) panel.style.display = '';
    const list = qs('#dataQualityIssues');
    if (list && typeof list.scrollIntoView === 'function') list.scrollIntoView({ block: 'start', behavior: 'smooth' });
  }

  function setLoading() {
    const host = qs('#dataQualityKpis');
    if (host) host.innerHTML = '<div class="data-quality-loading">Đang kiểm tra chất lượng dữ liệu...</div>';
  }

  async function loadDataQuality() {
    if (!qs('#dataQualityScreen')) return;
    setLoading();
    try {
      state.summary = await apiGet(API + '/summary', { includeEmpty: 1 });
      renderSummary();
      renderIssues();
      renderEmptyDetail();
      hydrateIssueTasks();
      return state.summary;
    } catch (error) {
      renderError(error);
      throw error;
    }
  }

  function renderSummary() {
    const data = state.summary || {};
    const totals = data.totals || {};
    const score = data.score || {};
    const completeness = data.completeness || {};

    const kpis = [
      { label: 'Data Quality Score', value: score.value == null ? '--' : score.value + '/100', hint: score.label || 'Chưa đánh giá', tone: scoreTone(score.value) },
      { label: 'Data Completeness', value: pct(completeness.completePercent), hint: 'Thiếu dữ liệu: ' + pct(completeness.missingPercent), tone: 'success' },
      { label: 'Tổng số lỗi', value: num(totals.issues), hint: 'Cần rà soát thủ công', tone: 'neutral' },
      { label: 'Critical', value: num(totals.critical), hint: 'Ảnh hưởng trực tiếp đến thống kê/chính sách', tone: 'critical' },
      { label: 'High', value: num(totals.high), hint: 'Cần xử lý sớm', tone: 'high' },
      { label: 'Medium', value: num(totals.medium), hint: 'Cần bổ sung khi rà soát', tone: 'medium' },
      { label: 'Low', value: num(totals.low), hint: 'Thông tin bổ sung', tone: 'low' }
    ];
    qs('#dataQualityKpis').innerHTML = kpis.map(kpiCard).join('');

    const generatedAt = qs('#dataQualityGeneratedAt');
    if (generatedAt) generatedAt.textContent = data.engine && data.engine.generatedAt ? 'Cập nhật: ' + formatTime(data.engine.generatedAt) : 'Đã kiểm tra';

    renderGroups(data.groups || []);
    syncGroupFilter(data.groups || []);
  }

  function kpiCard(item) {
    return '<article class="data-quality-kpi data-quality-kpi-' + esc(item.tone) + '">' +
      '<span>' + esc(item.label) + '</span>' +
      '<strong>' + esc(item.value) + '</strong>' +
      '<small>' + esc(item.hint) + '</small>' +
      '</article>';
  }

  function renderGroups(groups) {
    const host = qs('#dataQualityGroups');
    if (!host) return;
    if (!groups.length) {
      host.innerHTML = '<div class="data-quality-empty">Không có nhóm lỗi cần xử lý.</div>';
      return;
    }
    host.innerHTML = groups.map(group => (
      '<button class="data-quality-group" type="button" data-platform-action="dataQuality.filterGroup" data-group="' + esc(group.key) + '">' +
      '<span>' + esc(group.label || group.key) + '</span>' +
      '<strong>' + num(group.count) + '</strong>' +
      '<small>Critical ' + num(group.critical) + ' · High ' + num(group.high) + '</small>' +
      '</button>'
    )).join('');
  }

  function syncGroupFilter(groups) {
    const select = qs('#dataQualityGroupFilter');
    if (!select) return;
    const current = select.value;
    select.innerHTML = '<option value="">Tất cả nhóm</option>' + groups.map(group => '<option value="' + esc(group.key) + '">' + esc(group.label || group.key) + '</option>').join('');
    select.value = groups.some(group => group.key === current) ? current : '';
  }

  function renderIssues() {
    const host = qs('#dataQualityIssues');
    if (!host) return;
    const severity = qs('#dataQualitySeverityFilter')?.value || '';
    const group = qs('#dataQualityGroupFilter')?.value || '';
    const issues = (state.summary && state.summary.issues || []).filter(issue => {
      if (severity && issue.severity !== severity) return false;
      if (group && issue.group !== group) return false;
      return true;
    });

    if (!issues.length) {
      host.innerHTML = '<div class="data-quality-empty">Không có lỗi phù hợp bộ lọc.</div>';
      return;
    }

    host.innerHTML = issues.map(issue => (
      '<article class="data-quality-issue data-quality-issue-' + esc(issue.severity.toLowerCase()) + '">' +
      '<div class="data-quality-issue-main">' +
      '<span class="data-quality-severity">' + esc(issue.severity) + '</span>' +
      '<h4>' + esc(issue.name) + '</h4>' +
      '<p>' + esc(issue.description) + '</p>' +
      '<small><strong>Ảnh hưởng:</strong> ' + esc(issue.impact) + '</small>' +
      '</div>' +
      '<div class="data-quality-issue-side">' +
      '<strong>' + num(issue.count) + '</strong>' +
      issueWorkTaskActions(issue) +
      '<button class="btn btn-sm btn-outline-primary" type="button" data-platform-action="dataQuality.issueDetail" data-issue-code="' + esc(issue.code) + '">Xem hồ sơ</button>' +
      '</div>' +
      '</article>'
    )).join('');
  }

  function issueWorkTaskActions(issue) {
    const ref = dataQualitySourceRef(issue);
    const task = state.sourceTasks[ref];
    if (task && task.id) {
      return '<span class="badge bg-success">Đã tạo công việc</span>' +
        '<button class="btn btn-sm btn-success" type="button" data-platform-action="dataQuality.openWorkTask" data-source-ref="' + esc(ref) + '">Mở công việc</button>';
    }
    return '<button class="btn btn-sm btn-outline-success" type="button" data-platform-action="dataQuality.createWorkTask" data-issue-code="' + esc(issue.code) + '"><i class="fa-solid fa-list-check"></i> Tạo công việc</button>';
  }

  function dataQualitySourceRef(issue) {
    return 'data_quality:' + String(issue?.code || '').trim();
  }

  async function hydrateIssueTasks() {
    const issues = state.summary?.issues || [];
    const refs = issues.map(dataQualitySourceRef).filter(Boolean);
    if (!refs.length || !window.WorkTaskQuickCreate?.findBySource) return;
    await Promise.all(refs.map(async ref => {
      try { state.sourceTasks[ref] = await window.WorkTaskQuickCreate.findBySource(ref); }
      catch (_) { state.sourceTasks[ref] = null; }
    }));
    renderIssues();
  }

  function createWorkTaskFromIssue(code) {
    const issue = (state.summary?.issues || []).find(item => item.code === code);
    if (!issue) return toast('Không tìm thấy lỗi cần xử lý', 'warning');
    const ref = dataQualitySourceRef(issue);
    window.WorkTaskQuickCreate?.open({
      sourceType: 'Data Quality',
      sourceId: issue.code,
      sourceModule: 'data_quality',
      sourceTitle: issue.name || issue.code,
      sourceRef: ref,
      sourceUrl: '/data-quality?issue=' + encodeURIComponent(issue.code),
      relatedModule: 'data_quality',
      title: 'Rà soát dữ liệu: ' + (issue.name || issue.code),
      description: [
        issue.description || '',
        issue.impact ? 'Ảnh hưởng: ' + issue.impact : '',
        issue.suggestion ? 'Gợi ý xử lý: ' + issue.suggestion : '',
        'Số hồ sơ liên quan: ' + num(issue.count),
      ].filter(Boolean).join('\n'),
      priority: issue.severity,
      action: issue.suggestion || 'Mở danh sách hồ sơ liên quan và rà soát.',
      citizens: ['citizen', 'identity', 'policy', 'labor', 'student'].includes(issue.group) ? num(issue.count) + ' hồ sơ' : '',
      households: ['household', 'relation', 'gis'].includes(issue.group) ? num(issue.count) + ' hồ sơ' : '',
      categoryCode: 'other',
    });
  }

  async function loadIssueDetail(code, page = 1) {
    if (!code) return;
    state.selectedIssue = code;
    state.issuePage = page;
    const request = ++state.detailRequest;
    const dialog = code === 'citizen.relationship_unresolved' ? null : qs('#dataQualityRecordsDialog');
    const host = dialog ? qs('#dataQualityRecordsBody') : qs('#dataQualityIssueDetail');
    if (host) host.innerHTML = '<div class="data-quality-loading">Đang tải hồ sơ liên quan...</div>';
    if (dialog && !dialog.open) dialog.showModal();
    if (dialog) dialog.scrollTop = 0;
    try {
      if (code === 'citizen.relationship_unresolved') {
        const payload = await apiGet('/api/citizens/relationship-review', { filter: state.relationshipReviewFilter }, { preservePayload: true });
        if (request !== state.detailRequest) return;
        renderRelationshipReview(normalizeRelationshipReviewResponse(payload));
        showDataQualityDetailPanel();
        return;
      }
      const data = await apiGet(API + '/issue', { code, pageSize: 30, ...(page > 1 ? { page } : {}) });
      if (request !== state.detailRequest) return;
      if (Number(data.totalPages) > 0 && page > Number(data.totalPages)) {
        return loadIssueDetail(code, Number(data.totalPages));
      }
      renderIssueDetail(data, host);
      if (!dialog) showDataQualityDetailPanel();
    } catch (error) {
      if (request !== state.detailRequest) return;
      if (host) host.innerHTML = '<div class="data-quality-error">' + esc(error.message || 'Không tải được chi tiết') + '</div>';
      if (!dialog) showDataQualityDetailPanel();
    }
  }

  function renderIssueDetail(data, host) {
    if (!host) return;
    const issue = data.issue || {};
    const rows = Array.isArray(data.items) ? data.items : data.data;
    if (!Array.isArray(rows)) throw new Error('Phản hồi máy chủ thiếu danh sách hồ sơ.');
    if (!rows.length) {
      host.innerHTML = '<div class="data-quality-empty">Không còn hồ sơ liên quan đến lỗi này.</div>';
      return;
    }
    const pager = issuePager(data, rows.length);
    const editCode = window.canAccess?.('citizen', 'update') ? issue.code : '';
    host.innerHTML = '<div class="data-quality-detail-summary">' +
      '<div><span>' + esc(issue.severity || '') + '</span><h4>' + esc(issue.name || issue.code || '') + '</h4><p>' + esc(issue.suggestion || '') + '</p></div>' +
      '<strong>' + num(issue.count) + '</strong>' +
      '</div>' +
      pager + '<div class="table-responsive"><table class="table data-quality-table align-middle mb-0"><thead><tr><th>Hồ sơ</th><th>Mã hộ</th><th>Thông tin</th><th class="text-end">Thao tác</th></tr></thead><tbody>' +
      rows.map(row => detailRow(row, editCode)).join('') +
      '</tbody></table></div>' + (Number(data.totalPages) > 1 ? pager : '');
  }

  function issuePager(data, rowCount) {
    const page = Number(data.page || 1);
    const pageSize = Number(data.pageSize || rowCount);
    const pages = Number(data.totalPages || 1);
    const total = Number(data.total ?? rowCount);
    const first = (page - 1) * pageSize + 1;
    return '<nav class="d-flex flex-wrap align-items-center justify-content-between gap-2 my-2" aria-label="Phân trang hồ sơ">' +
      '<span class="small">Hồ sơ ' + num(first) + '–' + num(first + rowCount - 1) + ' / ' + num(total) + '</span>' +
      (pages > 1 ? '<div class="d-flex align-items-center gap-2">' +
        issuePageButton(page - 1, 'Trang trước', page === 1) +
        '<span class="small">Trang ' + num(page) + ' / ' + num(pages) + '</span>' +
        issuePageButton(page + 1, 'Trang sau', page >= pages) + '</div>' : '') + '</nav>';
  }

  function issuePageButton(page, label, disabled) {
    return '<button class="btn btn-sm btn-outline-secondary" type="button" data-platform-action="dataQuality.issuePage" data-page="' + page + '"' +
      (disabled ? ' disabled' : '') + '>' + label + '</button>';
  }

  function renderRelationshipReview(data) {
    const host = qs('#dataQualityIssueDetail');
    if (!host) return;
    const groups = Array.isArray(data.groups) ? data.groups : [];
    const options = Array.isArray(data.relationshipOptions) ? data.relationshipOptions : [];
    const priorities = data.priorities || {};
    const filter = state.relationshipReviewFilter || 'ALL_UNRESOLVED';
    const isTwoMemberGroup = group => Number(group.current_member_count || 0) === 2 || group.priority === 'TWO_MEMBER_HOUSEHOLD' || group.priority === 'ELDERLY_TWO_MEMBER_HOUSEHOLD';
    const isElderlyTwoMemberGroup = group => (Number(group.current_member_count || 0) === 2 && Number(group.elderly_member_count || 0) === 2) || group.priority === 'ELDERLY_TWO_MEMBER_HOUSEHOLD';
    const filteredGroups = groups.filter(group => {
      if (filter === 'TWO_MEMBER_HOUSEHOLD') return isTwoMemberGroup(group);
      if (filter === 'ELDERLY_TWO_MEMBER_HOUSEHOLD') return isElderlyTwoMemberGroup(group);
      if (filter === 'MULTI_MEMBER_HOUSEHOLD') return Number(group.current_member_count || 0) !== 2;
      return true;
    });
    const filterOptions = [
      ['ALL_UNRESOLVED', 'Tất cả cần rà soát', data.total || groups.length],
      ['TWO_MEMBER_HOUSEHOLD', 'Hộ 2 người', priorities.two_member_household || 0],
      ['ELDERLY_TWO_MEMBER_HOUSEHOLD', 'Hộ 2 người cao tuổi', priorities.elderly_two_member_household || 0],
      ['MULTI_MEMBER_HOUSEHOLD', 'Hộ nhiều người', priorities.multi_member_household || 0]
    ];
    host.innerHTML = '<div class="data-quality-detail-summary relationship-review-summary">' +
      '<div><strong>Quan hệ cần rà soát</strong><span>' + num(data.total || groups.length) + ' nhân khẩu</span></div>' +
      '<div><strong>Ưu tiên hộ 2 người</strong><span>' + num(priorities.two_member_household || 0) + ' hộ</span></div>' +
      '<div><strong>Hộ 2 người cao tuổi</strong><span>' + num(priorities.elderly_two_member_household || 0) + ' hộ</span></div>' +
      '</div>' +
      '<div class="d-flex flex-wrap gap-2 align-items-center mb-3">' +
      '<label class="form-label mb-0" for="relationshipReviewFilter">Bộ lọc</label>' +
      '<select id="relationshipReviewFilter" class="form-select form-select-sm w-auto">' +
      filterOptions.map(row => '<option value="' + esc(row[0]) + '"' + (filter === row[0] ? ' selected' : '') + '>' + esc(row[1]) + ' (' + num(row[2]) + ')</option>').join('') +
      '</select>' +
      '<span class="text-muted small">Chỉ gợi ý thứ tự rà soát, không tự suy luận quan hệ.</span>' +
      '</div>' +
      (filteredGroups.length ? filteredGroups.map(group => relationshipReviewGroup(group, options)).join('') : '<div class="data-quality-empty">Không có hộ phù hợp bộ lọc.</div>');
  }

  function relationshipReviewGroup(group, options) {
    const citizens = Array.isArray(group.citizens) ? group.citizens : [];
    const householdId = Number(group.household_id ?? group.householdId ?? 0);
    const code = group.household_code || group.householdCode || 'Chưa có mã hộ';
    const head = group.head_citizen_name || group.headName || 'Chưa xác định';
    const age = relationshipReviewAge(group.head_age);
    const birthLabel = formatBirthDate(group.head_date_of_birth);
    return '<article class="relationship-review-household border rounded-3 p-3 mb-3" data-relationship-review-household="' + householdId + '">' +
      '<header class="d-flex flex-wrap align-items-start justify-content-between gap-2 mb-3"><div><strong class="d-block">Mã hộ: ' + esc(code) + '</strong>' +
      '<span class="d-block">Chủ hộ: ' + esc(head) + ' · ' + esc(age) + ' · Ngày sinh: ' + esc(birthLabel) + ' · Khu vực: ' + esc(group.area_code || 'Chưa cập nhật') + '</span></div>' +
      '<div class="relationship-review-priority">' + relationshipPriorityLabel(group) + '</div></header>' +
      '<div class="relationship-review-members">' + citizens.map(citizen => relationshipReviewRow(citizen, options, group.area_code)).join('') + '</div>' +
      '</article>';
  }

  function relationshipPriorityLabel(group) {
    if (group.priority === 'ELDERLY_TWO_MEMBER_HOUSEHOLD' || (Number(group.current_member_count || 0) === 2 && Number(group.elderly_member_count || 0) === 2)) return '<span class="badge bg-warning text-dark">Hộ 2 người cao tuổi - ưu tiên rà soát</span>';
    if (group.priority === 'TWO_MEMBER_HOUSEHOLD' || Number(group.current_member_count || 0) === 2) return '<span class="badge bg-info text-dark">Hộ 2 người - cần xác nhận quan hệ</span>';
    return '<span class="badge bg-secondary">Cần rà soát</span>';
  }

  function formatBirthDate(value) {
    const parts = /^(\d{4})-(\d{2})-(\d{2})$/.exec(value || '');
    return parts && Number(parts[1]) && Number(parts[2]) && Number(parts[3])
      ? parts[3] + '/' + parts[2] + '/' + parts[1] : 'Chưa có thông tin';
  }

  function relationshipReviewAge(age) {
    return age == null ? 'Chưa có thông tin tuổi' : num(age) + ' tuổi';
  }

  function relationshipReviewRow(citizen, options, householdArea) {
    const optionHtml = options.map(option => '<option value="' + esc(option) + '">' + esc(option) + '</option>').join('');
    const birthDate = formatBirthDate(citizen.date_of_birth || citizen.dateOfBirth);
    const details = [
      citizen.citizenCode || citizen.citizen_code,
      citizen.gender,
      'Ngày sinh: ' + birthDate,
      relationshipReviewAge(citizen.age),
      'Khu vực: ' + (citizen.area_code || householdArea || 'Chưa cập nhật'),
    ].filter(Boolean);
    return '<div class="relationship-review-member" data-citizen-id="' + Number(citizen.id || 0) + '">' +
      '<div class="mb-2"><strong class="d-block">' + esc(citizen.fullName || citizen.full_name || '') + '</strong>' +
      '<span class="d-block">' + details.map(esc).join(' · ') + '</span>' +
      '<small>Quan hệ hiện tại: ' + esc(citizen.relationship || 'Chưa xác định') + '</small></div>' +
      '<div class="relationship-review-actions d-flex gap-2 mb-3">' +
      '<select class="form-select form-select-sm" data-relationship-select="' + Number(citizen.id || 0) + '"><option value="">Chọn quan hệ</option>' + optionHtml + '</select>' +
      '<button class="btn btn-sm btn-primary text-nowrap" type="button" data-platform-action="dataQuality.confirmRelationship" data-citizen-id="' + Number(citizen.id || 0) + '">Xác nhận</button>' +
      '</div></div>';
  }

  async function confirmRelationship(button) {
    const citizenId = Number(button && button.getAttribute('data-citizen-id') || 0);
    const select = qs('[data-relationship-select="' + citizenId + '"]');
    const relationship = select && select.value;
    if (!citizenId || !relationship) return toast('Vui lòng chọn quan hệ cần xác nhận.', 'warning');
    if (!window.confirm('Xác nhận cập nhật quan hệ nhân khẩu này?')) return;
    button.disabled = true;
    try {
      await apiPost('/api/citizens/' + citizenId + '/relationship-review', { relationship });
      toast('Đã cập nhật quan hệ.', 'success');
      await loadIssueDetail('citizen.relationship_unresolved');
    } catch (error) {
      toast(error.message || 'Không cập nhật được quan hệ.', 'error');
    } finally {
      button.disabled = false;
    }
  }

  function changeRelationshipFilter() {
    const filter = qs('#relationshipReviewFilter');
    state.relationshipReviewFilter = filter && filter.value || 'ALL_UNRESOLVED';
    loadIssueDetail('citizen.relationship_unresolved');
  }

  function detailRow(row, editCode) {
    const title = row.title || row.full_name || row.head_citizen_name || row.household_code || ('#' + row.entity_id);
    const birthDate = Object.hasOwn(row, 'date_of_birth') ? 'Ngày sinh: ' + formatBirthDate(row.date_of_birth) : '';
    const info = [row.identity_number, row.phone, row.relationship, birthDate, row.message, row.duplicate_value].filter(Boolean).join(' · ');
    const action = row.entity_type === 'household' ? 'dataQuality.openHousehold' : 'dataQuality.openCitizen';
    let editor = '';
    if (row.entity_type === 'citizen') {
      if (editCode === MISSING_INSURANCE) editor = insuranceQuickEdit(row.entity_id);
      if (editCode === MISSING_PHONE) editor = phoneQuickEdit(row.entity_id);
      if (editCode === MISSING_OCCUPATION) editor = occupationQuickEdit(row.entity_id);
      if (editCode === INVALID_RELATIONSHIP) editor = relationshipQuickEdit(row.entity_id);
    }
    return '<tr>' +
      '<td><strong>' + esc(title) + '</strong><small class="d-block text-muted">' + esc(row.entity_type || '') + '</small></td>' +
      '<td>' + esc(row.household_code || '') + '</td>' +
      '<td>' + esc(info || row.address || '') + '</td>' +
      '<td class="text-end">' +
      editor +
      '<button class="btn btn-sm btn-light" type="button" data-platform-action="' + action + '" data-id="' + esc(row.entity_id || '') + '" data-search="' + esc(row.citizen_code || row.household_code || title) + '">Mở nhanh</button></td>' +
      '</tr>';
  }

  function insuranceQuickEdit(id) {
    return '<form class="d-flex flex-wrap justify-content-end gap-2 mb-2" data-insurance-quick-edit="' + Number(id) + '">' +
      '<select name="coverage" class="form-select form-select-sm w-auto" aria-label="Tình trạng BHYT" required>' +
      '<option value="">Chọn BHYT</option><option value="1">Có</option><option value="0">Không</option></select>' +
      '<input name="expiry" type="text" inputmode="numeric" placeholder="dd/mm/yyyy" data-vn-date="1" maxlength="10" class="form-control form-control-sm w-auto" aria-label="Ngày hết hạn BHYT" title="Ngày hết hạn BHYT" disabled>' +
      '<button type="submit" class="btn btn-sm btn-primary">Lưu BHYT</button>' +
      '<div class="text-danger small w-100" data-quick-edit-error role="status" hidden></div></form>';
  }

  function phoneQuickEdit(id) {
    return '<form class="d-flex flex-wrap justify-content-end gap-2 mb-2" data-phone-quick-edit="' + Number(id) + '">' +
      '<input name="phone" type="tel" class="form-control form-control-sm w-auto" aria-label="Số điện thoại" placeholder="Số điện thoại" maxlength="24" required>' +
      '<button type="submit" class="btn btn-sm btn-primary">Lưu số điện thoại</button>' +
      '<div class="text-danger small w-100" data-quick-edit-error role="status" hidden></div></form>';
  }

  function occupationQuickEdit(id) {
    const profileSelect = qs('#personForm select[name="occupation"][data-options="occupations"]');
    const choices = Array.from(profileSelect?.options || []).filter(option => option.value && !option.disabled);
    if (!choices.length) return '';
    return '<form class="d-flex flex-wrap justify-content-end gap-2 mb-2" data-occupation-quick-edit="' + Number(id) + '">' +
      '<select name="occupation" class="form-select form-select-sm w-auto" aria-label="Nghề nghiệp" required>' +
      '<option value="">Chọn nghề nghiệp</option>' +
      choices.map(option => '<option value="' + esc(option.value) + '">' + esc(option.text) + '</option>').join('') +
      '</select>' +
      '<button type="submit" class="btn btn-sm btn-primary">Lưu nghề nghiệp</button>' +
      '<div class="text-danger small w-100" data-quick-edit-error role="status" hidden></div></form>';
  }

  function relationshipQuickEdit(id) {
    const options = window.AppSettings?.relationshipOptions;
    if (!Array.isArray(options) || !options.length) return '';
    return '<form class="d-flex flex-wrap justify-content-end gap-2 mb-2" data-relationship-quick-edit="' + Number(id) + '">' +
      '<select name="relationship" class="form-select form-select-sm w-auto" aria-label="Quan hệ với chủ hộ" required>' +
      '<option value="">Chọn quan hệ</option>' +
      options.map(value => '<option value="' + esc(value) + '">' + esc(value) + '</option>').join('') +
      '</select><button type="submit" class="btn btn-sm btn-primary">Lưu quan hệ</button>' +
      '<div class="text-danger small w-100" data-quick-edit-error role="status" hidden></div></form>';
  }

  async function saveInsurance(form) {
    const id = Number(form.dataset.insuranceQuickEdit);
    const { coverage, expiry } = form.elements;
    if (!id || !['0', '1'].includes(coverage.value) || !form.reportValidity()) return;
    const body = { has_health_insurance: Number(coverage.value) };
    if (body.has_health_insurance && expiry.value) body.health_insurance_end_date = dateInputIso(expiry.value);
    await saveRecordField(form, id, 'health-insurance', body,
      body.has_health_insurance ? 'Đã cập nhật BHYT.' : 'Đã lưu tình trạng không có BHYT.',
      body.has_health_insurance ? MISSING_INSURANCE : '');
  }

  function savePhone(form) {
    const id = Number(form.dataset.phoneQuickEdit);
    const phone = form.elements.phone.value.trim();
    if (!id || !phone || !form.reportValidity()) return;
    return saveRecordField(form, id, 'phone', { phone }, 'Đã lưu số điện thoại.', MISSING_PHONE);
  }

  function saveOccupation(form) {
    const id = Number(form.dataset.occupationQuickEdit);
    const occupation = form.elements.occupation.value.trim();
    if (!id || !occupation || !form.reportValidity()) return;
    return saveRecordField(form, id, 'occupation', { occupation }, 'Đã lưu nghề nghiệp.', MISSING_OCCUPATION);
  }

  function saveRelationship(form) {
    const id = Number(form.dataset.relationshipQuickEdit);
    const relationship = form.elements.relationship.value;
    if (!id || !relationship || !form.reportValidity()) return;
    return saveRecordField(form, id, 'relationship-review', { relationship }, 'Đã lưu quan hệ với chủ hộ.', INVALID_RELATIONSHIP);
  }

  async function saveRecordField(form, id, endpoint, body, successMessage, refreshIssue) {
    const button = form.querySelector('[type="submit"]');
    if (button.disabled) return;
    const error = form.querySelector('[data-quick-edit-error]');
    button.disabled = true;
    error.hidden = true;
    try {
      const saved = unwrap(await window.api('/api/citizens/' + id + '/' + endpoint, { method: 'PUT', body }));
      if (Number(saved.id) !== id) throw new Error('Không lưu được. Hãy kiểm tra quyền cập nhật nhân khẩu.');
    } catch (failure) {
      error.textContent = failure.message || 'Không lưu được thông tin.';
      error.hidden = false;
      return;
    } finally {
      button.disabled = false;
    }
    toast(successMessage, 'success');
    const dialog = qs('#dataQualityRecordsDialog');
    if (refreshIssue && state.selectedIssue === refreshIssue && dialog?.open) {
      await loadIssueDetail(refreshIssue, state.issuePage);
      loadDataQuality().catch(() => {});
    }
  }

  function renderEmptyDetail() {
    const host = qs('#dataQualityIssueDetail');
    if (host) host.innerHTML = '<div class="data-quality-empty">Chọn một lỗi để xem danh sách hồ sơ cần rà soát.</div>';
    hideDataQualityDetailPanel();
  }

  function renderError(error) {
    const message = error && error.message ? error.message : 'Không tải được Data Quality Center';
    const kpis = qs('#dataQualityKpis');
    if (kpis) kpis.innerHTML = '<div class="data-quality-error">' + esc(message) + '</div>';
    const issues = qs('#dataQualityIssues');
    if (issues) issues.innerHTML = '<div class="data-quality-error">' + esc(message) + '</div>';
  }

  function openCitizen(context) {
    qs('#dataQualityRecordsDialog')?.close();
    const id = Number(context.dataset.id || 0);
    if (id && typeof window.showPerson === 'function') {
      window.showPerson(id);
      return;
    }
    openScreen('persons', context.dataset.search || '');
  }

  function openHousehold(context) {
    qs('#dataQualityRecordsDialog')?.close();
    const id = Number(context.dataset.id || 0);
    if (id && typeof window.showHousehold === 'function') {
      window.showHousehold(id);
      return;
    }
    openScreen('households', context.dataset.search || '');
  }

  function openScreen(screen, search) {
    if (window.TenantAppNavigationController && typeof window.TenantAppNavigationController.navigate === 'function') {
      window.TenantAppNavigationController.navigate(screen);
    }
    setTimeout(() => {
      const input = screen === 'persons' ? qs('#personSearch') : qs('#householdSearch');
      if (input && search) {
        input.value = search;
        input.dispatchEvent(new Event('input', { bubbles: true }));
      }
    }, 120);
  }

  function registerActions() {
    const actions = window.TenantAppPlatform && window.TenantAppPlatform.actions;
    if (!actions || typeof actions.register !== 'function') return;
    actions
      .register('dataQuality.refresh', () => loadDataQuality().then(() => toast('Đã kiểm tra lại chất lượng dữ liệu', 'success')).catch(() => {}))
      .register('dataQuality.issueDetail', context => loadIssueDetail(context.dataset.issueCode || ''))
      .register('dataQuality.issuePage', context => loadIssueDetail(state.selectedIssue, Number(context.dataset.page)))
      .register('dataQuality.createWorkTask', context => createWorkTaskFromIssue(context.dataset.issueCode || ''))
      .register('dataQuality.openWorkTask', context => window.WorkTaskQuickCreate?.openTaskBySource(context.dataset.sourceRef || ''))
      .register('dataQuality.filterGroup', context => {
        const select = qs('#dataQualityGroupFilter');
        if (select) select.value = context.dataset.group || '';
        renderIssues();
      })
      .register('dataQuality.openCitizen', openCitizen)
      .register('dataQuality.openHousehold', openHousehold)
      .register('dataQuality.confirmRelationship', context => confirmRelationship(context.target))
      .register('dataQuality.backToIssues', hideDataQualityDetailPanel);
  }

  function bindEvents() {
    const records = qs('#dataQualityRecordsDialog');
    records?.addEventListener('change', event => {
      if (event.target.name !== 'coverage') return;
      const expiry = event.target.form?.elements.expiry;
      if (expiry) {
        expiry.disabled = event.target.value !== '1';
        if (expiry.disabled) expiry.value = '';
      }
    });
    records?.addEventListener('submit', event => {
      if (!event.target.matches('[data-insurance-quick-edit], [data-phone-quick-edit], [data-occupation-quick-edit], [data-relationship-quick-edit]')) return;
      event.preventDefault();
      if (event.target.matches('[data-phone-quick-edit]')) savePhone(event.target);
      else if (event.target.matches('[data-occupation-quick-edit]')) saveOccupation(event.target);
      else if (event.target.matches('[data-relationship-quick-edit]')) saveRelationship(event.target);
      else saveInsurance(event.target);
    });
    qs('#dataQualitySeverityFilter')?.addEventListener('change', renderIssues);
    qs('#dataQualityGroupFilter')?.addEventListener('change', renderIssues);
    document.addEventListener('change', event => {
      if (event.target && event.target.id === 'relationshipReviewFilter') changeRelationshipFilter();
    });
    document.addEventListener('tenant:screen-change', event => {
      const screen = event.detail && (event.detail.screenId || event.detail.screen || event.detail.moduleKey);
      if ((screen === 'dataQuality' || isActive()) && !state.summary) loadDataQuality();
    });
    document.addEventListener('tenant:auth-state', event => {
      if (event.detail && event.detail.authenticated && isActive()) loadDataQuality();
    });
    document.addEventListener('work-tasks:changed', () => {
      if (state.summary) hydrateIssueTasks();
    });
  }

  function boot() {
    registerActions();
    bindEvents();
    if (isActive()) loadDataQuality();
  }

  function scoreTone(value) {
    value = Number(value || 0);
    if (value >= 90) return 'success';
    if (value >= 75) return 'medium';
    return 'critical';
  }

  function formatTime(value) {
    if (!value) return '';
    try {
      return new Intl.DateTimeFormat('vi-VN', { hour: '2-digit', minute: '2-digit', day: '2-digit', month: '2-digit', year: 'numeric' }).format(new Date(value));
    } catch (_) {
      return String(value);
    }
  }

  window.loadDataQuality = loadDataQuality;
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot); else boot();
})();
