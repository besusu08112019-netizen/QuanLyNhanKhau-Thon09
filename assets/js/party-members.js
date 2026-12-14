(function () {
'use strict';
const $ = (s, r = document) => r.querySelector(s);
const API = '/api/party-members';
const state = { page: 1, pageSize: 20, search: '', branch_name: '', member_type: '', party_status: '', party_position: '', gender: '', age_from: '', age_to: '', badgeDue: false, sort: 'full_name', direction: 'ASC', catalogs: null, suggestions: [] };
const labels = { total: 'Tổng số', records: 'hồ sơ', loading: 'Đang tải...', noData: 'Chưa có hồ sơ Đảng viên', permission: 'Tài khoản hiện tại không có quyền thực hiện thao tác này' };
let platformRegistered = false;
let listRequest = 0;
registerPlatform();
document.addEventListener('DOMContentLoaded', init);
document.addEventListener('tenant:screen-change', e => { if (e.detail?.screen === 'partyMembers') load(); });
function init() {
registerPlatform();
registerModal('partyMemberModal');
registerModal('partyMemberDetailModal');
$('#partyMemberForm')?.addEventListener('submit', save);
$('#partyMemberRows')?.addEventListener('submit', saveBadgeReceipt);
$('#partyBadgeHistory')?.addEventListener('submit', saveBadgeReceipt);
$('#partyMemberSource')?.addEventListener('change', () => {
const form = $('#partyMemberForm');
form.elements.citizen_id.value = '';
$('#partyCitizenAutocomplete').value = '';
$('#partyCitizenSelected').textContent = '';
for (const field of ['citizen_code','full_name','date_of_birth','gender','identity_number','phone_display','address']) form.elements[field].value = '';
showMemberSource(form);
hideSuggestions();
});
$('#partyMemberSearch')?.addEventListener('input', debounce(() => { state.search = $('#partyMemberSearch').value.trim(); state.page = 1; load(); }, 300));
enhanceStatusForm();
enhanceDateInputs(document.querySelector('#partyMemberForm') || document);
[['partyMemberBranchFilter', 'branch_name'], ['partyMemberTypeFilter', 'member_type'], ['partyMemberStatusFilter', 'party_status'], ['partyMemberPositionFilter', 'party_position'], ['partyMemberGenderFilter', 'gender']].forEach(([id, key]) => $('#' + id)?.addEventListener('change', e => { state[key] = e.target.value; state.page = 1; load(); }));
[['partyMemberAgeFrom', 'age_from'], ['partyMemberAgeTo', 'age_to']].forEach(([id, key]) => $('#' + id)?.addEventListener('input', debounce(e => { state[key] = e.target.value; state.page = 1; load(); }, 350)));
$('#partyMemberPageSize')?.addEventListener('change', e => { state.pageSize = Number(e.target.value || 20); state.page = 1; load(); });
$('#partyCitizenAutocomplete')?.addEventListener('input', debounce(searchCitizens, 250));
document.addEventListener('pointerdown', e => { if (!e.target.closest('#partyCitizenSuggestions') && e.target.id !== 'partyCitizenAutocomplete') hideSuggestions(); });
registerActions();
if ($('#partyMembersScreen')?.classList.contains('active')) load();
}
function registerPlatform() {
if (platformRegistered) return;
const p = window.TenantAppPlatform;
if (!p) return;
platformRegistered = true;
if (!p.modules?.get?.('partyMembers')) {
p.modules?.register?.({ moduleKey: 'partyMembers', screenId: 'partyMembers', path: '/party-members', label: 'Quản lý Đảng viên', mobileLabel: 'Đảng viên', icon: 'fa-flag', permissionScope: 'party_members', loaderName: 'loadPartyMembers' });
}
if (!p.routes?.match?.('/party-members')) {
p.routes?.register?.({ path: '/party-members', moduleKey: 'partyMembers', screenId: 'partyMembers', action: 'list' });
}
const population = p.menus?.get?.('population');
if (population && !String(population.items || '').includes('partyMembers')) {
p.menus.upsert?.(Object.assign({}, population, { items: [...(population.items || []), 'partyMembers'] }));
}
p.menuRenderer?.renderAll?.();
}
function registerActions() {
const actions = window.TenantAppPlatform?.actions;
if (!actions?.register) return;
actions.register('partyMembers.openCreate', () => openForm());
actions.register('partyMembers.search', () => { collectFilters(); state.page = 1; load(); });
actions.register('partyMembers.reset', resetFilters);
actions.register('partyMembers.badgeDue', async () => {
state.badgeDue = !state.badgeDue;
state.page = 1;
const status = $('#partyMemberStatusFilter');
if (status) status.disabled = state.badgeDue;
await load();
if (state.badgeDue) $('#partyMemberListTitle')?.scrollIntoView({ block: 'start', behavior: 'smooth' });
});
actions.register('partyMembers.sort', context => sortBy(context.dataset.partySort));
actions.register('partyMembers.page', context => { state.page = Number(context.dataset.page || 1); load(); });
actions.register('partyMembers.detail', context => openDetail(Number(context.dataset.id || 0)));
actions.register('partyMembers.badgeHistory', context => openBadgeHistory(Number(context.dataset.id || 0)));
actions.register('partyMembers.edit', context => openForm(Number(context.dataset.id || 0)));
actions.register('partyMembers.delete', context => remove(Number(context.dataset.id || 0)));
actions.register('partyMembers.selectCitizen', context => selectCitizen(state.suggestions.find(x => String(x.id) === context.dataset.id)));
actions.register('partyMembers.export', context => exportReport(context.dataset.format || 'excel'));
actions.register('partyMembers.print', () => printReport());
actions.bind?.(document);
}
function enhanceStatusForm() {
const statusTab = $('#partyTabStatus .row');
if (!statusTab || statusTab.dataset.partyLifecycleEnhanced === '1') return;
statusTab.dataset.partyLifecycleEnhanced = '1';
statusTab.insertAdjacentHTML('beforeend',
'<div class="col-md-4"><label class="form-label">Ngày đổi trạng thái</label><input name="status_changed_at" type="text" inputmode="numeric" placeholder="dd/mm/yyyy" class="form-control party-date-input"></div>' +
'<div class="col-md-4"><label class="form-label">Số quyết định</label><input name="decision_number" class="form-control"></div>' +
'<div class="col-md-4"><label class="form-label">Ngày quyết định</label><input name="decision_date" type="text" inputmode="numeric" placeholder="dd/mm/yyyy" class="form-control party-date-input"></div>' +
'<div class="col-md-6"><label class="form-label">Nơi chuyển sinh hoạt</label><input name="transfer_to" class="form-control"></div>' +
'<div class="col-md-6"><label class="form-label">Lý do thay đổi</label><textarea name="status_reason" class="form-control" rows="2"></textarea></div>'
);
}
function enhanceDateInputs(root) {
['joined_party_date', 'official_party_date', 'status_changed_at', 'decision_date'].forEach(name => {
const input = root?.querySelector?.('[name="' + name + '"]');
if (!input) return;
input.type = 'text';
input.inputMode = 'numeric';
input.placeholder = 'dd/mm/yyyy';
input.classList.add('party-date-input');
});
}
async function load() {
const requestId = ++listRequest;
if (!can('read')) return;
await ensureCatalogs();
collectFilters();
try {
const data = await request(API + '?' + params().toString(), { cacheTtl: 3000 });
if (requestId !== listRequest) return;
renderRows(data);
renderPager(data);
renderDashboard();
} catch (e) {
if (requestId === listRequest) toast(e.message, 'danger');
}
}
async function ensureCatalogs() {
if (state.catalogs) return state.catalogs;
state.catalogs = await request(API + '/catalogs', { cacheTtl: 60000 });
fill('#partyMemberTypeFilter', state.catalogs.member_types, 'Tất cả');
fill('#partyMemberTypeSelect', state.catalogs.member_types, 'Chọn loại');
fill('#partyMemberStatusFilter', [{ value: 'ALL', label: 'Tất cả trạng thái' }].concat(state.catalogs.statuses || []), 'Đang sinh hoạt');
fill('#partyMemberActivityStatusSelect', state.catalogs.statuses, 'Chọn tình trạng');
fill('#partyMemberBranchFilter', state.catalogs.branches, 'Tất cả');
fill('#partyMemberPositionFilter', state.catalogs.positions, 'Tất cả');
return state.catalogs;
}
async function renderDashboard() {
const host = $('#partyMembersDashboard');
if (!host) return;
try {
const query = params();
query.delete('badge_due');
const data = await request(API + '/dashboard?' + query.toString(), { cacheTtl: 5000 });
const m = data.metrics || {};
const cards = [
['Tổng Đảng viên', m.total, 'fa-flag', 'red'],
['Chính thức', m.official, 'fa-id-badge', 'green'],
['Dự bị', m.probationary, 'fa-user-clock', 'orange'],
['Nam', m.male, 'fa-mars', 'blue'],
['Nữ', m.female, 'fa-venus', 'pink'],
['Đi làm ăn xa', m.away, 'fa-person-walking-luggage', 'gray'],
['Miễn sinh hoạt', m.exempt, 'fa-circle-pause', 'orange'],
['Chuyển sinh hoạt', m.transferred, 'fa-right-left', 'blue'],
['Đến kỳ Huy hiệu', m.badge_due, 'fa-award', 'green', 'partyMembers.badgeDue']
];
host.innerHTML = cards.map(([label, count, icon, tone, action]) => {
const content = '<span class="app-v2-card-icon party-kpi-icon"><i class="fa-solid ' + icon + '"></i></span><div><p>' + esc(label) + '</p><strong>' + num(count) + '</strong></div>';
const classes = 'party-kpi-card tone-' + tone;
return action
? '<button type="button" class="' + classes + ' text-start" data-platform-action="' + action + '" aria-pressed="' + state.badgeDue + '">' + content + '</button>'
: '<article class="' + classes + '">' + content + '</article>';
}).join('');
} catch (_) {
host.innerHTML = '';
}
}
function renderRows(data) {
const host = $('#partyMemberRows');
if (!host) return;
const items = data.items || [];
const title = $('#partyMemberListTitle');
if (title) title.textContent = state.badgeDue ? 'Đảng viên đến kỳ Huy hiệu' : 'Danh sách Đảng viên';
$('#partyMemberTotalCount') && ($('#partyMemberTotalCount').textContent = labels.total + ': ' + num(data.total || 0) + ' ' + labels.records);
const typeSummary = $('#partyMemberTypeCounts');
if (typeSummary) {
const counts = data.memberTypeCounts;
typeSummary.textContent = counts
? ' · Đảng viên chính thức: ' + num(counts.official) + ' · Đảng viên dự bị: ' + num(counts.probationary)
: '';
}
host.innerHTML = items.length ? items.map(rowHtml).join('') : '<tr><td colspan="10" class="text-center text-muted py-4">' + labels.noData + '</td></tr>';
if (typeof window.TenantAppSyncResponsiveTableLabels === 'function') window.TenantAppSyncResponsiveTableLabels($('#partyMembersScreen') || document);
}
function rowHtml(r) {
const id = Number(r.id);
const partyYears = Number.isInteger(r.party_years)
? '<div class="small text-muted">' + num(r.party_years) + ' năm tuổi Đảng</div>'
: '<div class="small text-muted">Chưa xác định tuổi Đảng</div>';
const badgeYears = state.badgeDue && r.party_years != null
? badgeReceiptHtml(r) : '';
return '<tr><td data-label="Ảnh">' + avatar(r) + '</td><td data-label="Họ tên"><strong>' + esc(r.full_name) + '</strong><div class="text-muted small">' + esc(r.citizen_code || '') + ' - ' + esc(r.gender || '') + ', ' + esc(r.age || '') + ' tuổi</div><div class="text-muted small">' + esc(r.address || '') + '</div></td><td data-label="Số thẻ đảng viên">' + esc(r.party_card_number || '') + '</td><td data-label="Chi bộ">' + esc(r.branch_name || '') + '</td><td data-label="Chức vụ">' + esc(r.party_position || '') + '</td><td data-label="Loại"><span class="badge-soft">' + esc(r.member_type_label || '') + '</span></td><td data-label="Tình trạng"><span class="badge-soft">' + esc(r.party_status_label || r.activity_status_label || '') + '</span></td><td data-label="Ngày vào Đảng">' + esc(date(r.joined_party_date)) + partyYears + badgeYears + '</td><td data-label="Huy hiệu Đảng">' + badgeAwardCount(r.badge_award_count, id) + '</td><td data-label="Thao tác" class="text-end"><div class="party-row-actions"><button class="btn btn-sm btn-outline-secondary" type="button" title="Xem" aria-label="Xem chi tiết" data-platform-action="partyMembers.detail" data-id="' + id + '"><i class="fa-solid fa-eye"></i></button>' + (can('update') ? '<button class="btn btn-sm btn-outline-primary" type="button" title="Sửa" aria-label="Sửa" data-platform-action="partyMembers.edit" data-id="' + id + '"><i class="fa-solid fa-pen"></i></button>' : '') + '</div></td></tr>';
}
function badgeAwardCount(value, id) {
const count = Number(value) || 0;
const description = count ? 'Đã ghi nhận ' + num(count) + ' lần' : 'Chưa ghi nhận Huy hiệu';
const icons = count ? '<i class="fa-solid fa-award text-warning" aria-hidden="true"></i>'.repeat(count) : '<span aria-hidden="true">—</span>';
return '<button type="button" class="btn btn-sm btn-outline-secondary d-inline-flex flex-wrap gap-1" data-platform-action="partyMembers.badgeHistory" data-id="' + Number(id) + '" title="' + esc(description) + '">' +
icons + '<span class="visually-hidden">' + esc(description) + '. Xem các mốc Huy hiệu</span></button>';
}

async function openBadgeHistory(id) {
if (!id) return;
const dialog = $('#partyBadgeHistory');
const host = $('#partyBadgeHistoryBody');
dialog.dataset.memberId = String(id);
host.textContent = labels.loading;
if (!dialog.open) dialog.showModal();
try {
const data = await request(API + '/' + id + '/badge-receipt');
if (!dialog.open || dialog.dataset.memberId !== String(id)) return;
const items = Array.isArray(data.items) ? data.items : [];
host.innerHTML = '<h4 class="h6">' + esc(data.full_name) + '</h4>' +
(data.party_years == null ? '' : '<p class="small text-muted">' + num(data.party_years) + ' năm tuổi Đảng</p>') +
(items.length ? items.map(badgeHistoryRow.bind(null, id)).join('') : '<p class="text-muted mb-0">Chưa có mốc Huy hiệu đến hạn.</p>');
} catch (error) {
if (dialog.open && dialog.dataset.memberId === String(id)) host.textContent = error.message;
}
}

function badgeHistoryRow(id, item) {
const received = Boolean(item.award_date);
const years = Number(item.medal_years);
const status = received ? (item.automatic ? 'Tự ghi theo ngày tròn mốc · ' : item.early ? 'Đã nhận trước hạn · ' : 'Đã nhận · ') + esc(date(item.award_date)) : 'Chưa ghi nhận';
return '<section class="border rounded p-2 mb-2"><div class="fw-semibold">Huy hiệu ' + num(years) + ' năm</div>' +
'<div class="small">' + status + '</div>' +
(item.early_from ? '<div class="small text-muted">Tròn mốc ' + esc(date(item.eligible_date)) + ' · Có thể ghi nhận tặng sớm từ ' + esc(date(item.early_from)) + ' nếu đã được quyết định tặng</div>' : '') +
(can('update') ? '<form class="d-flex flex-wrap gap-1 mt-1" data-badge-member="' + id + '" data-badge-years="' + years + '" data-received="false">' +
'<input class="form-control form-control-sm w-auto" name="award_date" type="text" inputmode="numeric" placeholder="dd/mm/yyyy" data-vn-date="1" maxlength="10" aria-label="Ngày nhận Huy hiệu ' + years + ' năm" value="' + esc(item.award_date || '') + '"' + (item.early_from ? ' min="' + esc(item.early_from) + '"' : '') + ' required>' +
'<button class="btn btn-sm btn-outline-success" type="submit">' + (item.early_from && !received ? 'Ghi nhận tặng sớm' : 'Lưu ngày nhận') + '</button>' +
(received ? '<button class="btn btn-sm btn-outline-secondary" type="submit" data-receipt-clear formnovalidate>Đánh dấu chưa nhận</button>' : '') +
'</form>' : '') + '</section>';
}

function badgeReceiptHtml(row) {
const received = Boolean(row.badge_award_date);
const label = received ? (row.badge_award_automatic ? 'Tự ghi theo ngày tròn mốc · ' : 'Đã nhận · ') + date(row.badge_award_date) : 'Chưa nhận';
return '<div class="small fw-semibold text-success">Huy hiệu ' + num(row.party_years) + ' năm</div>' +
'<div class="small">' + esc(label) + '</div>' + (can('update') ?
'<form class="d-flex flex-wrap gap-1 mt-1" data-badge-member="' + Number(row.id) + '" data-badge-years="' + Number(row.party_years) + '" data-received="' + received + '">' +
(received ? '' : '<input class="form-control form-control-sm w-auto" name="award_date" type="text" inputmode="numeric" placeholder="dd/mm/yyyy" data-vn-date="1" maxlength="10" aria-label="Ngày nhận Huy hiệu" title="Ngày nhận Huy hiệu" required>') +
'<button class="btn btn-sm btn-outline-success text-nowrap" type="submit">' + (received ? 'Đánh dấu chưa nhận' : 'Lưu đã nhận') + '</button></form>' : '');
}

async function saveBadgeReceipt(event) {
const form = event.target.closest('form[data-badge-member]');
if (!form) return;
event.preventDefault();
const received = form.dataset.received !== 'true' && !event.submitter?.hasAttribute('data-receipt-clear');
if (received ? !form.reportValidity() : !window.confirm('Đánh dấu mốc Huy hiệu này là chưa nhận?')) return;
if (form.dataset.saving) return;
form.dataset.saving = 'true';
const button = event.submitter || form.querySelector('button[type="submit"]');
button.disabled = true;
try {
const id = Number(form.dataset.badgeMember);
const payload = { medal_years: Number(form.dataset.badgeYears), received };
if (received) payload.award_date = dateInputIso(form.elements.award_date.value);
const saved = await request(API + '/' + id + '/badge-receipt', { method: 'PUT', body: payload });
if (Number(saved?.id) !== id) throw new Error(labels.permission);
toast(received ? 'Đã lưu ngày nhận Huy hiệu.' : 'Đã đánh dấu chưa nhận Huy hiệu.', 'success');
const dialog = $('#partyBadgeHistory');
if (dialog?.open && dialog.dataset.memberId === String(id)) await openBadgeHistory(id);
await load();
} catch (error) {
toast(error.message, 'danger');
} finally {
button.disabled = false;
delete form.dataset.saving;
}
}

function renderPager(data) {
const host = $('#partyMemberPager');
if (!host) return;
const page = Number(data.page || 1), totalPages = Number(data.totalPages || 1);
const pages = [];
for (let i = Math.max(1, page - 2); i <= Math.min(totalPages, page + 2); i++) pages.push(i);
host.innerHTML = '<button class="btn btn-sm btn-outline-secondary" ' + (page <= 1 ? 'disabled' : '') + ' data-platform-action="partyMembers.page" data-page="' + (page - 1) + '">Trước</button>' + pages.map(p => '<button class="btn btn-sm ' + (p === page ? 'btn-primary' : 'btn-outline-secondary') + '" data-platform-action="partyMembers.page" data-page="' + p + '">' + p + '</button>').join('') + '<button class="btn btn-sm btn-outline-secondary" ' + (page >= totalPages ? 'disabled' : '') + ' data-platform-action="partyMembers.page" data-page="' + (page + 1) + '">Sau</button>';
}
async function openForm(id = null) {
if (!can(id ? 'update' : 'create')) return toast(labels.permission, 'warning');
await ensureCatalogs();
const form = $('#partyMemberForm');
if (!form) return;
form.reset();
form.classList.remove('was-validated');
form.elements.id.value = '';
form.elements.citizen_id.value = '';
form.elements.member_source.disabled = Boolean(id);
$('#partyCitizenAutocomplete').disabled = false;
$('#partyCitizenAutocomplete').value = '';
$('#partyCitizenSelected').textContent = '';
hideSuggestions();
if (id) {
const row = await request(API + '/' + encodeURIComponent(id));
form.elements.member_source.value = row.member_source === 'external' ? 'external' : 'resident';
setForm(row);
$('#partyCitizenAutocomplete').disabled = true;
} else if (form.elements.activity_status) {
form.elements.activity_status.value = 'ACTIVE';
}
showMemberSource(form);
openModal('partyMemberModal');
}
function showMemberSource(form) {
const external = form.elements.member_source.value === 'external';
$('#partyCitizenField')?.classList.toggle('d-none', external);
$('#partyCitizenCodeField')?.classList.toggle('d-none', external);
for (const field of ['full_name','date_of_birth','gender','identity_number','phone_display','address']) {
form.elements[field].readOnly = !external;
}
}
function setForm(row) {
const form = $('#partyMemberForm');
const map = { id: 'id', citizen_id: 'citizen_id', citizen_code: 'citizen_code', full_name: 'full_name', date_of_birth: 'date_of_birth', gender: 'gender', identity_number: 'identity_number', address: 'address', party_card_number: 'party_card_number', joined_party_date: 'joined_party_date', official_party_date: 'official_party_date', branch_name: 'branch_name', parent_party_org: 'parent_party_org', party_position: 'party_position', government_position: 'government_position', education_level: 'education_level', professional_level: 'professional_level', political_theory_level: 'political_theory_level', member_type: 'member_type', party_status: 'activity_status', status_changed_at: 'status_changed_at', status_reason: 'status_reason', decision_number: 'decision_number', decision_date: 'decision_date', transfer_to: 'transfer_to', note: 'note' };
Object.entries(map).forEach(([key, name]) => { if (form.elements[name]) form.elements[name].value = dateInputValue(row[key] ?? ''); });
if (form.elements.phone_display) form.elements.phone_display.value = row.phone || '';
$('#partyCitizenAutocomplete').value = (row.citizen_code || '') + ' - ' + (row.full_name || '');
$('#partyCitizenSelected').textContent = row.address || '';
}
async function openDetail(id) {
if (!can('read')) return toast(labels.permission, 'warning');
if (!id) return;
try {
const row = await request(API + '/' + encodeURIComponent(id));
renderDetail(row);
openModal('partyMemberDetailModal');
} catch (e) {
toast(e.message, 'danger');
}
}
function renderDetail(row) {
const body = $('#partyMemberDetailBody');
if (!body) return;
const title = $('#partyMemberDetailTitle');
const subtitle = $('#partyMemberDetailSubtitle');
if (title) title.textContent = row.full_name || 'Chi tiết Đảng viên';
if (subtitle) subtitle.textContent = [row.member_source === 'external' ? 'Đảng viên ngoài thôn' : row.citizen_code, row.party_card_number, row.branch_name].filter(Boolean).join(' - ');
body.innerHTML =
'<section class="party-detail-hero">' + avatar(row) + '<div><h3>' + esc(row.full_name || '') + '</h3><p>' + esc([row.citizen_code, row.gender, row.age ? row.age + ' tuổi' : ''].filter(Boolean).join(' - ')) + '</p></div></section>' +
'<div class="party-detail-grid">' +
detailCard('Thông tin nhân khẩu', 'fa-id-card', [
['Mã nhân khẩu', row.citizen_code], ['Số thẻ đảng viên', row.party_card_number], ['Ngày sinh', date(row.date_of_birth)], ['Giới tính', row.gender], ['CCCD', row.identity_number], ['Địa chỉ', row.address], ['Điện thoại', row.phone]
]) +
detailCard('Thông tin Đảng', 'fa-flag', [
['Chi bộ', row.branch_name], ['Đảng bộ', row.parent_party_org], ['Ngày vào Đảng', date(row.joined_party_date)], ['Ngày chính thức', date(row.official_party_date)], ['Loại đảng viên', row.member_type_label], ['Tình trạng', row.party_status_label || row.activity_status_label], ['Ngày đổi trạng thái', date(row.status_changed_at)], ['Lý do', row.status_reason], ['Số quyết định', row.decision_number], ['Ngày quyết định', date(row.decision_date)], ['Nơi chuyển sinh hoạt', row.transfer_to], ['Chức vụ Đảng', row.party_position], ['Chức vụ chính quyền', row.government_position]
]) +
detailCard('Trình độ', 'fa-graduation-cap', [
['Học vấn', row.education_level || row.citizen_education_level], ['Chuyên môn', row.professional_level], ['Lý luận chính trị', row.political_theory_level]
]) +
detailCard('Thông tin khác', 'fa-note-sticky', [
['Ghi chú', row.note]
], true) +
'</div>';
}
function detailCard(title, icon, items, wide = false) {
return '<article class="party-detail-card' + (wide ? ' party-detail-wide' : '') + '"><h4><i class="fa-solid ' + esc(icon) + '"></i>' + esc(title) + '</h4>' + items.map(item => '<div class="party-detail-row"><span>' + esc(item[0]) + '</span><strong>' + esc(value(item[1])) + '</strong></div>').join('') + '</article>';
}
async function searchCitizens() {
const input = $('#partyCitizenAutocomplete'), host = $('#partyCitizenSuggestions'), form = $('#partyMemberForm');
if (!input || !host || !form) return;
const q = input.value.trim();
form.elements.citizen_id.value = '';
state.suggestions = [];
if (q.length < 2) { hideSuggestions(); return; }
const data = await request(API + '/citizen-search?q=' + encodeURIComponent(q), { cacheTtl: 3000 });
const items = data.items || [];
state.suggestions = items;
host.innerHTML = items.length ? items.map(item => '<button type="button" class="list-group-item list-group-item-action" data-platform-action="partyMembers.selectCitizen" data-id="' + Number(item.id) + '"><strong>' + esc(item.full_name) + '</strong><div class="small text-muted">' + esc(item.citizen_code) + ' - ' + esc(item.identity_number || '') + '</div><div class="small text-muted">' + esc(item.address || '') + '</div></button>').join('') : '<div class="list-group-item text-muted">Không tìm thấy nhân khẩu phù hợp hoặc nhân khẩu đã có hồ sơ Đảng viên</div>';
host.classList.remove('d-none');
}
function selectCitizen(item) {
if (!item) return;
const form = $('#partyMemberForm');
form.elements.citizen_id.value = item.id;
form.elements.citizen_code.value = item.citizen_code || '';
form.elements.full_name.value = item.full_name || '';
form.elements.date_of_birth.value = dateInputValue(item.date_of_birth || '');
form.elements.gender.value = item.gender || '';
form.elements.identity_number.value = item.identity_number || '';
form.elements.phone_display.value = item.phone || '';
form.elements.address.value = item.address || '';
$('#partyCitizenAutocomplete').value = (item.citizen_code || '') + ' - ' + (item.full_name || '');
$('#partyCitizenSelected').textContent = item.address || '';
hideSuggestions();
}
async function save(e) {
e.preventDefault();
const form = e.currentTarget;
const id = form.elements.id.value;
const external = form.elements.member_source.value === 'external';
if (!external && !form.elements.citizen_id.value) return toast('Vui lòng chọn nhân khẩu', 'warning');
if (external && !form.elements.full_name.value.trim()) return toast('Vui lòng nhập họ tên đảng viên ngoài thôn', 'warning');
const payload = Object.fromEntries(new FormData(form).entries());
payload.party_status = payload.activity_status || payload.party_status || 'ACTIVE';
normalizePayloadDates(payload);
delete payload.id;
delete payload.citizen_code;
if (external) {
payload.member_source = 'external';
payload.phone = payload.phone_display;
delete payload.citizen_id;
} else {
for (const field of ['full_name','date_of_birth','gender','identity_number','address']) delete payload[field];
}
delete payload.phone_display;
try {
await request(id ? API + '/' + encodeURIComponent(id) : API, { method: id ? 'PUT' : 'POST', body: payload });
closeModal('partyMemberModal');
toast('Đã lưu hồ sơ Đảng viên');
state.catalogs = null;
load();
if (typeof window.loadDashboard === 'function') window.loadDashboard();
} catch (err) {
toast(err.message, 'danger');
}
}
async function remove(id) {
if (!can('delete')) return toast(labels.permission, 'warning');
const ok = await confirmAction({ title: 'Xác nhận xóa', message: 'Xóa hồ sơ Đảng viên này?', confirmLabel: 'Xóa', tone: 'danger' });
if (!ok) return;
try {
await request(API + '/' + encodeURIComponent(id), { method: 'DELETE' });
toast('Đã xóa hồ sơ Đảng viên');
load();
if (typeof window.loadDashboard === 'function') window.loadDashboard();
} catch (e) {
toast(e.message, 'danger');
}
}
async function exportReport(format) {
const q = params();
q.set('type', 'party-members');
const endpoint = format === 'pdf' ? '/api/reports/export-pdf' : '/api/reports/export-excel';
try {
await downloadFile(endpoint + '?' + q.toString(), format === 'pdf' ? 'pdf' : 'xlsx');
toast(format === 'pdf' ? 'Đã tải file PDF' : 'Đã tải file Excel');
} catch (e) {
toast(e.message, 'danger');
}
}
async function printReport() {
const q = params();
q.set('type', 'party-members');
try {
const data = await request('/api/reports/print?' + q.toString());
const printer = window.TenantAppPrint;
if (!printer?.render) return toast('Không tải được mẫu in báo cáo', 'warning');
const popup = printer.render(Object.assign({}, data, { type: 'party-members', filters: Object.assign({}, data.filters || {}, Object.fromEntries(q.entries())), orientation: 'portrait', paperSize: 'A4' }));
if (!popup) toast('Trình duyệt đang chặn cửa sổ in', 'warning');
} catch (e) {
toast(e.message, 'danger');
}
}
function collectFilters() {
state.search = $('#partyMemberSearch')?.value.trim() || '';
state.branch_name = $('#partyMemberBranchFilter')?.value || '';
state.member_type = $('#partyMemberTypeFilter')?.value || '';
state.party_status = $('#partyMemberStatusFilter')?.value || '';
state.party_position = $('#partyMemberPositionFilter')?.value || '';
state.gender = $('#partyMemberGenderFilter')?.value || '';
state.age_from = $('#partyMemberAgeFrom')?.value || '';
state.age_to = $('#partyMemberAgeTo')?.value || '';
}
function resetFilters() {
Object.assign(state, { page: 1, search: '', branch_name: '', member_type: '', party_status: '', party_position: '', gender: '', age_from: '', age_to: '', badgeDue: false });
const status = $('#partyMemberStatusFilter');
if (status) status.disabled = false;
['partyMemberSearch','partyMemberBranchFilter','partyMemberTypeFilter','partyMemberStatusFilter','partyMemberPositionFilter','partyMemberGenderFilter','partyMemberAgeFrom','partyMemberAgeTo'].forEach(id => { const el = $('#' + id); if (el) el.value = ''; });
load();
}
function params() {
const p = new URLSearchParams({ page: state.page, pageSize: state.pageSize, sort: state.sort, direction: state.direction });
['search','branch_name','member_type','party_status','party_position','gender','age_from','age_to'].forEach(k => { if (state[k]) p.set(k, state[k]); });
if (state.badgeDue) p.set('badge_due', '1');
return p;
}
function sortBy(key) {
if (!key) return;
if (state.sort === key) state.direction = state.direction === 'ASC' ? 'DESC' : 'ASC';
else { state.sort = key; state.direction = 'ASC'; }
load();
}
function fill(selector, items, first) {
const el = $(selector);
if (!el) return;
const value = el.value;
el.innerHTML = '<option value="">' + esc(first || 'Chọn') + '</option>' + (items || []).map(i => '<option value="' + esc(i.value) + '">' + esc(i.label || i.value) + '</option>').join('');
el.value = value;
}
async function request(url, options = {}) {
if (typeof window.api === 'function') return window.api(url, options);
const token = window.App?.token || localStorage.getItem(tenantStorageKey('token')) || '';
const init = { method: options.method || 'GET', headers: { Accept: 'application/json', Authorization: token ? 'Bearer ' + token : '' } };
if (options.body) { init.headers['Content-Type'] = 'application/json'; init.body = JSON.stringify(options.body); }
const res = await fetch(url, init);
const json = await res.json().catch(() => null);
if (!res.ok || json?.ok === false) throw new Error(json?.error?.message || 'Không tải được dữ liệu');
return json?.data ?? json;
}
function downloadFile(url, extension) {
if (window.TenantAppExport?.download) return window.TenantAppExport.download(url, { extension });
const token = window.App?.token || localStorage.getItem(tenantStorageKey('token')) || '';
return fetch(url, { headers: { Authorization: 'Bearer ' + token }, cache: 'no-store' }).then(async res => {
const type = res.headers.get('Content-Type') || '';
if (!res.ok || type.includes('application/json')) {
const json = type.includes('application/json') ? await res.json().catch(() => null) : null;
throw new Error(json?.error?.message || json?.message || 'Không xuất được file báo cáo');
}
const blob = await res.blob();
const link = document.createElement('a');
link.href = URL.createObjectURL(blob);
link.download = 'danh_sach_dang_vien_' + Date.now() + '.' + extension;
document.body.appendChild(link);
link.click();
setTimeout(() => URL.revokeObjectURL(link.href), 30000);
link.remove();
});
}
function can(action) {
if (typeof window.TenantAppCanAccess === 'function') return window.TenantAppCanAccess('party_members', action);
const role = String(window.App?.user?.role || '').toUpperCase();
if (['SUPER_ADMIN','ADMIN'].includes(role)) return true;
if (role === 'VIEWER') return action === 'read';
return ['read','create','update','delete','export','print'].includes(action);
}
function registerModal(id) { window.TenantAppPlatform?.modals?.registerBootstrap?.(id, '#' + id); }
function openModal(id) { return window.TenantAppPlatform?.modals?.open?.(id) || window.bootstrap?.Modal?.getOrCreateInstance?.($('#' + id))?.show(); }
function closeModal(id) { return window.TenantAppPlatform?.modals?.close?.(id) || window.bootstrap?.Modal?.getOrCreateInstance?.($('#' + id))?.hide(); }
function confirmAction(options) { const dialog = window.TenantAppPlatform?.confirmDialog; if (dialog?.ask) return dialog.ask(options); return Promise.resolve(window.confirm(options.message || 'Xác nhận?')); }
function hideSuggestions() { $('#partyCitizenSuggestions')?.classList.add('d-none'); }
function avatar(row) { const initials = String(row.full_name || '?').trim().split(/\s+/).slice(-2).map(x => x[0] || '').join('').toUpperCase(); return row.photo_url ? '<img class="party-avatar" src="' + esc(row.photo_url) + '" alt="">' : '<span class="party-avatar">' + esc(initials || '?') + '</span>'; }
function date(v) { return formatDate(v); }
function dateInputValue(v) { const text = String(v || '').trim(); const m = text.match(/^(\d{4})-(\d{2})-(\d{2})/); return m ? m[3] + '/' + m[2] + '/' + m[1] : text; }
function isoDateValue(v) { const text = String(v || '').trim(); if (!text) return ''; if (/^\d{4}-\d{2}-\d{2}$/.test(text)) return text; const m = text.match(/^(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{4})$/); return m ? m[3] + '-' + m[2].padStart(2, '0') + '-' + m[1].padStart(2, '0') : text; }
function normalizePayloadDates(payload) { ['date_of_birth', 'joined_party_date', 'official_party_date', 'status_changed_at', 'decision_date'].forEach(key => { if (key in payload) payload[key] = isoDateValue(payload[key]); }); }
function num(v) { return new Intl.NumberFormat('vi-VN').format(Number(v || 0)); }
function value(v) { return v == null || String(v).trim() === '' ? 'Chưa cập nhật' : v; }
function esc(v) { return String(v == null ? '' : v).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[c])); }
function toast(message, type = 'success') { if (typeof window.showToast === 'function') window.showToast(message, type); else console[type === 'danger' ? 'error' : 'log'](message); }
function debounce(fn, ms) { let t; return function () { clearTimeout(t); t = setTimeout(() => fn.apply(this, arguments), ms); }; }
window.loadPartyMembers = load;
window.openPartyMemberForm = openForm;
})();
