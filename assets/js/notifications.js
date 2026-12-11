(function () {
  'use strict';

  const API = '/api/notifications';
  const state = { ready: false, items: [], unread: 0, pushBusy: false, pushActive: false };
  const PUSH = API + '/push';
  const pushOwnerKey = window.tenantStorageKey('pushOwner');
  const $ = (selector, root = document) => root.querySelector(selector);
  const safe = value => String(value ?? '').replace(/[&<>'"]/g, char => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', "'": '&#039;', '"': '&quot;' }[char]));
  const number = value => new Intl.NumberFormat('vi-VN').format(Number(value || 0));
  const toast = (message, type = 'info') => typeof window.showToast === 'function' ? window.showToast(message, type) : console[type === 'danger' ? 'error' : 'log'](message);

  document.addEventListener('DOMContentLoaded', init);
  document.addEventListener('tenant:auth-state', event => {
    if (event.detail?.authenticated === false) {
      clear();
      localStorage.removeItem(pushOwnerKey);
      currentSubscription().then(subscription => subscription?.unsubscribe()).catch(() => {});
    } else {
      load();
      refreshPushControls();
      openFromPush();
    }
  });

  function init() {
    installShell();
    bind();
    load();
    window.setInterval(load, 60000);
    openFromPush();
  }

  function installShell() {
    if (state.ready) return;
    const button = $('#notificationBtn');
    if (!button) return;
    button.setAttribute('aria-expanded', 'false');
    button.dataset.platformAction = 'notifications.toggle';
    button.insertAdjacentHTML('afterend', '<section id="notificationPanel" class="notification-center-panel d-none" aria-label="Thông báo"><div class="notification-center-head"><strong>Thông báo</strong><button class="btn btn-sm btn-link" type="button" data-platform-action="notifications.readAll">Đọc tất cả</button></div><div id="notificationRows" class="notification-center-list"></div><div class="notification-center-foot flex-wrap"><button class="btn btn-sm btn-outline-primary" type="button" id="notificationPushToggle" data-platform-action="notifications.permission">Bật thông báo đẩy</button><button class="btn btn-sm btn-outline-secondary d-none" type="button" id="notificationPushTest" data-platform-action="notifications.testPush">Gửi thử</button><small id="notificationPushStatus" class="w-100" role="status"></small></div></section>');
    if (!document.getElementById('notification-center-style')) {
      const style = document.createElement('style');
      style.id = 'notification-center-style';
      style.textContent = '.gov-notification-btn{position:relative}.gov-notification-btn span{min-width:18px}.notification-center-panel{position:absolute;right:14px;top:58px;width:min(380px,calc(100vw - 24px));background:#fff;border:1px solid #dbe5ef;border-radius:10px;box-shadow:0 18px 42px rgba(15,23,42,.18);z-index:1060;overflow:hidden}.notification-center-head,.notification-center-foot{display:flex;align-items:center;justify-content:space-between;gap:8px;padding:10px 12px;background:#f8fafc;border-bottom:1px solid #e2e8f0}.notification-center-foot{border-top:1px solid #e2e8f0;border-bottom:0}.notification-center-list{display:grid;max-height:420px;overflow:auto}.notification-center-item{display:grid;grid-template-columns:auto minmax(0,1fr) auto;gap:9px;align-items:start;padding:10px 12px;border-bottom:1px solid #edf2f7;background:#fff;text-align:left}.notification-center-item.unread{background:#f0fdf4}.notification-center-item i{color:#0b6b3a;margin-top:3px}.notification-center-item strong{display:block;color:#172033;font-size:13px}.notification-center-item small{display:block;color:#64748b;font-size:12px}.notification-center-item .badge{align-self:center}.notification-center-actions{display:flex;gap:4px}.notification-center-empty{padding:18px 12px;color:#64748b;text-align:center}@media(max-width:640px){.notification-center-panel{position:fixed;left:12px;right:12px;top:58px;width:auto}.notification-center-list{max-height:70vh}}';
      document.head.appendChild(style);
    }
    state.ready = true;
  }

  function bind() {
    registerActions();
    document.addEventListener('pointerdown', event => {
      if (!event.target.closest('#notificationPanel') && !event.target.closest('#notificationBtn')) closePanel();
    });
  }

  function registerActions() {
    const actions = window.TenantAppPlatform?.actions;
    if (!actions || window.__TenantAppNotificationActionsRegistered) return;
    window.__TenantAppNotificationActionsRegistered = true;
    actions
      .register({ key: 'notifications.toggle', handler: toggle })
      .register({ key: 'notifications.read', handler: ({ dataset }) => markRead(dataset.key || '', true) })
      .register({ key: 'notifications.dismiss', handler: ({ dataset }) => dismiss(dataset.key || '') })
      .register({ key: 'notifications.readAll', handler: readAll })
      .register({ key: 'notifications.permission', handler: togglePush })
      .register({ key: 'notifications.testPush', handler: testPush });
  }

  async function api(path, options = {}) {
    if (typeof window.api === 'function') return window.api(path, options);
    const headers = { Accept: 'application/json' };
    if (window.App?.token) headers.Authorization = `Bearer ${window.App.token}`;
    if (window.App?.csrfToken) headers['X-CSRF-Token'] = window.App.csrfToken;
    if (options.body) headers['Content-Type'] = 'application/json';
    const response = await fetch(path, { method: options.method || 'GET', headers, body: options.body ? JSON.stringify(options.body) : undefined, cache: 'no-store' });
    const payload = await response.json().catch(() => null);
    if (!response.ok || payload?.ok === false) throw new Error(payload?.error?.message || payload?.message || 'Không tải được thông báo');
    return payload?.data ?? payload;
  }

  async function load() {
    if (!$('#notificationBtn') || !window.App?.user) return;
    try {
      const data = await api(API + '?limit=50', { cacheTtl: 15000 });
      state.items = data.items || [];
      state.unread = Number(data.unread || 0);
      render();
    } catch (_) {
      renderBadge(0);
    }
  }

  function render() {
    renderBadge(state.unread);
    const host = $('#notificationRows');
    if (!host) return;
    if (!state.items.length) { host.innerHTML = '<div class="notification-center-empty">Chưa có thông báo</div>'; return; }
    host.innerHTML = state.items.map(item => `<article class="notification-center-item ${item.is_read ? '' : 'unread'}"><i class="fa-solid ${safe(item.icon || 'fa-bell')}"></i><button class="btn btn-link p-0 text-start" type="button" data-platform-action="notifications.read" data-key="${safe(item.key)}"><strong>${safe(item.title)}</strong><small>${safe(item.message)}</small></button><div class="notification-center-actions"><span class="badge bg-${item.priority === 'urgent' ? 'danger' : item.priority === 'high' ? 'warning' : 'secondary'}">${number(item.count)}</span><button class="btn btn-sm btn-link text-danger" type="button" data-platform-action="notifications.dismiss" data-key="${safe(item.key)}" title="An"><i class="fa-solid fa-xmark"></i></button></div></article>`).join('');
  }

  function renderBadge(count) {
    const badge = $('#notificationBtn span');
    if (!badge) return;
    badge.textContent = count > 99 ? '99+' : String(count);
    badge.classList.toggle('d-none', count <= 0);
  }

  function toggle() {
    const panel = $('#notificationPanel');
    const button = $('#notificationBtn');
    if (!panel) return;
    panel.classList.toggle('d-none');
    button?.setAttribute('aria-expanded', String(!panel.classList.contains('d-none')));
    if (!panel.classList.contains('d-none')) {
      load();
      refreshPushControls();
    }
  }

  function openFromPush() {
    if (!window.App?.user) return;
    const url = new URL(window.location.href);
    if (url.searchParams.get('notifications') !== '1') return;
    const key = url.searchParams.get('alert');
    url.searchParams.delete('notifications');
    url.searchParams.delete('alert');
    history.replaceState(history.state, '', url);
    const panel = $('#notificationPanel');
    panel?.classList.remove('d-none');
    $('#notificationBtn')?.setAttribute('aria-expanded', 'true');
    refreshPushControls();
    load().then(() => {
      if (!key || panel?.classList.contains('d-none')) return;
      const item = state.items.find(row => row.key === key);
      if (item) markRead(key, true).catch(error => toast(error.message, 'danger'));
    });
  }

  function closePanel() {
    $('#notificationPanel')?.classList.add('d-none');
    $('#notificationBtn')?.setAttribute('aria-expanded', 'false');
  }

  async function markRead(key, navigate) {
    if (!key) return;
    await api(`${API}/${encodeURIComponent(key)}/read`, { method: 'POST' });
    const item = state.items.find(row => row.key === key);
    if (navigate && item?.screen) {
      closePanel();
      if (item.detail_filters) {
        await openAlertDetails(item);
      } else {
        window.TenantAppNavigationController?.navigate(item.screen);
      }
    }
    await load();
  }

  async function openAlertDetails(item) {
    let dialog = $('#notificationDetails');
    if (!dialog) {
      document.body.insertAdjacentHTML('beforeend',
        '<dialog id="notificationDetails" class="border-0 rounded-4 p-3 shadow" style="width:min(560px, calc(100% - 24px));max-height:85vh" aria-labelledby="notificationDetailsTitle"><div class="d-flex justify-content-between align-items-center gap-2"><h3 id="notificationDetailsTitle" class="h5 mb-0"></h3><form method="dialog"><button class="btn-close" aria-label="Đóng"></button></form></div><div id="notificationDetailRows" class="mt-3" aria-live="polite"></div><div class="d-flex align-items-center justify-content-between gap-2 mt-2"><button type="button" class="btn btn-sm btn-outline-secondary" id="notificationDetailPrevious">Trang trước</button><span id="notificationDetailPage" class="small"></span><button type="button" class="btn btn-sm btn-outline-secondary" id="notificationDetailNext">Trang sau</button></div></dialog>');
      dialog = $('#notificationDetails');
    }
    const rows = $('#notificationDetailRows', dialog);
    const pageLabel = $('#notificationDetailPage', dialog);
    const previous = $('#notificationDetailPrevious', dialog);
    const next = $('#notificationDetailNext', dialog);
    const pageSize = 20;
    const isInsurance = Boolean(item.detail_filters.healthInsuranceExpiry);
    $('#notificationDetailsTitle', dialog).textContent = item.title;
    if (!dialog.open) dialog.showModal();

    const loadPage = async page => {
      previous.disabled = next.disabled = true;
      pageLabel.textContent = '';
      rows.textContent = 'Đang tải danh sách…';
      try {
        const params = new URLSearchParams({ ...item.detail_filters, page, pageSize });
        const data = await api('/api/citizens?' + params);
        const total = Number(data.total || 0);
        const items = data.items || [];
        rows.innerHTML = items.length ? '<ul class="list-group">' + items.map(row => {
          const rawDate = String((isInsurance ? row.health_insurance_end_date : row.date_of_birth) || '');
          const date = /^\d{4}-\d{2}-\d{2}$/.test(rawDate) ? rawDate.split('-').reverse().join('/') : '';
          const description = [row.household_code, date ? (isInsurance ? 'Hạn BHYT ' : 'Ngày sinh ') + date : ''].filter(Boolean).join(' · ');
          return '<li class="list-group-item"><strong>' + safe(row.full_name) + '</strong><div class="small text-muted">' + safe(description) + '</div></li>';
        }).join('') + '</ul>' : 'Không còn hồ sơ cần xử lý.';
        pageLabel.textContent = total ? number((page - 1) * pageSize + 1) + '–' + number((page - 1) * pageSize + items.length) + ' / ' + number(total) : '';
        previous.disabled = page <= 1;
        next.disabled = page * pageSize >= total;
        previous.onclick = () => loadPage(page - 1);
        next.onclick = () => loadPage(page + 1);
      } catch (error) {
        rows.textContent = error.message || 'Không tải được danh sách.';
      }
    };

    await loadPage(1);
  }

  async function dismiss(key) {
    if (!key) return;
    await api(`${API}/${encodeURIComponent(key)}/dismiss`, { method: 'POST' });
    await load();
  }

  async function readAll() {
    await api(API + '/read-all', { method: 'POST' });
    toast('Đã đánh dấu đã đọc', 'success');
    await load();
  }

  function supportsPush() {
    return window.isSecureContext && 'Notification' in window && 'serviceWorker' in navigator && 'PushManager' in window;
  }

  async function currentSubscription() {
    if (!supportsPush()) return null;
    const registration = await navigator.serviceWorker.getRegistration();
    return registration?.pushManager.getSubscription();
  }

  async function refreshPushControls() {
    const supported = supportsPush();
    const subscription = await currentSubscription().catch(() => null);
    state.pushActive = Boolean(subscription && window.App?.user &&
      Notification.permission === 'granted' && localStorage.getItem(pushOwnerKey) === String(window.App.user.id));
    const toggle = $('#notificationPushToggle');
    const test = $('#notificationPushTest');
    if (toggle) {
      toggle.disabled = !supported || state.pushBusy;
      toggle.textContent = state.pushActive ? 'Tắt thông báo đẩy' : 'Bật thông báo đẩy';
    }
    if (state.pushActive && !state.pushBusy) updateExistingPushKeys(subscription);
    if (test) {
      test.classList.toggle('d-none', !state.pushActive);
      test.disabled = state.pushBusy;
    }
    const status = $('#notificationPushStatus');
    if (status && !supported) status.textContent = 'Trên iPhone, hãy mở ứng dụng đã thêm vào Màn hình chính.';
  }

  async function savePushSubscription(subscription) {
    const payload = subscription.toJSON();
    const result = await api(PUSH + '/subscription', { method: 'POST', body: { endpoint: payload.endpoint, keys: payload.keys } });
    if (!result?.active) throw new Error('Không lưu được đăng ký thông báo đẩy.');
  }

  function updateExistingPushKeys(subscription) {
    const storageKey = window.tenantStorageKey('pushPayloadKeys');
    const owner = String(window.App.user.id);
    if (localStorage.getItem(storageKey) === owner || state.pushKeyUpdate) return;
    state.pushKeyUpdate = savePushSubscription(subscription)
      .then(() => localStorage.setItem(storageKey, owner))
      .catch(() => {})
      .finally(() => { state.pushKeyUpdate = null; });
  }

  async function runPushAction(action) {
    if (state.pushBusy || !supportsPush() || !window.App?.user) return;
    state.pushBusy = true;
    const status = $('#notificationPushStatus');
    $('#notificationPushToggle').disabled = true;
    $('#notificationPushTest').disabled = true;
    try {
      status.textContent = await action();
    } catch (error) {
      status.textContent = error.message || 'Không thực hiện được thao tác thông báo đẩy.';
    } finally {
      state.pushBusy = false;
      await refreshPushControls();
    }
  }

  function decodePushKey(publicKey) {
    if (!/^[A-Za-z0-9_-]{87}$/.test(publicKey)) throw new Error('Máy chủ trả về khóa thông báo đẩy không hợp lệ.');
    const binary = atob(publicKey.replace(/-/g, '+').replace(/_/g, '/') + '=');
    const key = Uint8Array.from(binary, char => char.charCodeAt(0));
    if (key.length !== 65 || key[0] !== 4) throw new Error('Máy chủ trả về khóa thông báo đẩy không hợp lệ.');
    return key;
  }

  function togglePush() {
    return runPushAction(async () => {
      if (state.pushActive) {
        const subscription = await currentSubscription();
        if (subscription) {
          const result = await api(PUSH + '/subscription', { method: 'DELETE', body: { endpoint: subscription.endpoint } });
          if (!result || result.active !== false) throw new Error('Không tắt được thông báo đẩy.');
          await subscription.unsubscribe();
        }
        localStorage.removeItem(pushOwnerKey);
        return 'Đã tắt thông báo đẩy trên thiết bị này.';
      }
      const permission = await Notification.requestPermission();
      if (permission !== 'granted') return 'Hãy cấp quyền thông báo trong cài đặt thiết bị hoặc trình duyệt.';
      const userId = String(window.App.user.id);
      const registration = await navigator.serviceWorker.getRegistration();
      if (!registration?.active) return 'Ứng dụng đang chuẩn bị thông báo. Hãy tải lại và thử lại.';
      const config = await api(PUSH + '/key');
      if (!config?.publicKey) throw new Error('Máy chủ chưa thiết lập được thông báo đẩy.');
      const key = decodePushKey(config.publicKey);
      let subscription = await registration.pushManager.getSubscription();
      const previousKey = subscription?.options?.applicationServerKey;
      if (previousKey) {
        const previousBytes = new Uint8Array(previousKey);
        if (previousBytes.length !== key.length || key.some((byte, index) => byte !== previousBytes[index])) {
          await subscription.unsubscribe();
          subscription = null;
        }
      }
      if (!subscription) {
        try {
          subscription = await registration.pushManager.subscribe({
            userVisibleOnly: true,
            applicationServerKey: key.buffer
          });
        } catch (error) {
          if (error.name === 'NotAllowedError') throw new Error('Thiết bị chưa cho phép đăng ký thông báo đẩy.');
          if (error.name === 'InvalidAccessError' || error.name === 'TypeError') {
            throw new Error('Trình duyệt không chấp nhận khóa thông báo. Hãy tải lại ứng dụng rồi thử lại.');
          }
          throw new Error('Chưa kết nối được dịch vụ thông báo trên thiết bị. Hãy thử lại.');
        }
      }
      if (String(window.App?.user?.id) !== userId) {
        await subscription.unsubscribe();
        return 'Phiên đăng nhập đã thay đổi.';
      }
      await savePushSubscription(subscription);
      localStorage.setItem(pushOwnerKey, userId);
      localStorage.setItem(window.tenantStorageKey('pushPayloadKeys'), userId);
      return 'Đã bật thông báo đẩy trên thiết bị này.';
    });
  }

  function testPush() {
    return runPushAction(async () => {
      const subscription = await currentSubscription();
      if (!subscription) return 'Hãy bật thông báo đẩy trước khi gửi thử.';
      if (localStorage.getItem(window.tenantStorageKey('pushPayloadKeys')) !== String(window.App.user.id)) {
        await savePushSubscription(subscription);
        localStorage.setItem(window.tenantStorageKey('pushPayloadKeys'), String(window.App.user.id));
      }
      const result = await api(PUSH + '/test', { method: 'POST', body: { endpoint: subscription.endpoint } });
      if (!result?.sent) throw new Error('Chưa gửi được thông báo thử.');
      return 'Dịch vụ đã nhận yêu cầu gửi thử. Hãy kiểm tra thông báo trên thiết bị.';
    });
  }

  function clear() {
    state.items = [];
    state.unread = 0;
    state.pushActive = false;
    localStorage.removeItem(window.tenantStorageKey('pushPayloadKeys'));
    closePanel();
    const details = $('#notificationDetails');
    if (details?.open) details.close();
    details?.remove();
    renderBadge(0);
    $('#notificationRows') && ($('#notificationRows').innerHTML = '');
  }

  window.loadNotificationsCenter = load;
})();
