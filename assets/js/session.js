(() => {
  const settings = window.AppSettings || {};
  const configuredTimeoutSeconds = Number(settings.idleTimeoutSeconds);
  const configuredWarningSeconds = Number(settings.idleWarningSeconds);
  if (!Number.isFinite(configuredTimeoutSeconds) || !Number.isFinite(configuredWarningSeconds)) return;
  let timeoutSeconds = Math.max(2, configuredTimeoutSeconds);
  let warningSeconds = Math.min(Math.max(1, configuredWarningSeconds), Math.max(1, Math.floor(timeoutSeconds / 2)), timeoutSeconds - 1);
  let timeoutMs = timeoutSeconds * 1000;
  let warningMs = warningSeconds * 1000;
  let warningLeadMs = sessionWarningLead(timeoutMs, warningMs);
  let keepAliveIntervalMs = Math.max(1000, Math.min(60000, Math.floor(timeoutMs / 2)));
  const activityEvents = ['mousemove', 'mousedown', 'click', 'contextmenu', 'touchstart', 'touchmove', 'scroll', 'keydown', 'pointerdown', 'pointermove'];
  const channelName = tenantEventName('auth-session');
  const activityKey = tenantStorageKey('last_activity_at');
  const logoutKey = tenantStorageKey('logout_at');
  let idleTimer = null;
  let warningTimer = null;
  let countdownTimer = null;
  let lastActivitySentAt = 0;
  let lastKeepAliveAt = 0;
  let keepAliveInFlight = false;
  let isLoggingOut = false;
  let listenersActive = false;
  let logoutClickBound = false;
  let authStateBound = false;
  let storageBound = false;
  let warningModal = null;
  let warningModalEl = null;
  let broadcastChannel = null;

  function applySessionTiming(nextTimeoutSeconds, nextWarningSeconds = configuredWarningSeconds) {
    const nextTimeout = Number(nextTimeoutSeconds);
    if (!Number.isFinite(nextTimeout) || nextTimeout < 2) return;
    timeoutSeconds = Math.max(2, nextTimeout);
    const fallbackWarning = Math.min(Number(nextWarningSeconds) || configuredWarningSeconds, Math.max(1, Math.floor(timeoutSeconds / 2)));
    warningSeconds = Math.min(Math.max(1, Number(fallbackWarning) || 1), timeoutSeconds - 1);
    timeoutMs = timeoutSeconds * 1000;
    warningMs = warningSeconds * 1000;
    warningLeadMs = sessionWarningLead(timeoutMs, warningMs);
    keepAliveIntervalMs = Math.max(1000, Math.min(60000, Math.floor(timeoutMs / 2)));
    syncAuthCookie();
    if (isAuthenticated()) scheduleIdleTimers();
  }

  function sessionWarningLead(nextTimeoutMs, nextWarningMs) {
    const configuredLeadMs = Math.max(0, nextTimeoutMs - nextWarningMs);
    if (nextTimeoutMs <= 10000) {
      return Math.min(Math.max(0, nextTimeoutMs - 1000), Math.max(configuredLeadMs, 2200));
    }
    return configuredLeadMs;
  }

  function bindLoginTimingObserver() {
    if (window.__tenantSessionLoginTimingObserver || typeof window.fetch !== 'function') return;
    const nativeFetch = window.fetch.bind(window);
    window.fetch = function sessionAwareFetch(input, init) {
      const responsePromise = nativeFetch(input, init);
      responsePromise.then(response => {
        try {
          const url = new URL(response.url, location.href);
          if (url.pathname !== '/api/auth/login' || !response.ok) return;
          response.clone().json().then(payload => {
            const data = payload && (payload.data || payload);
            if (data && data.expiresIn) applySessionTiming(data.expiresIn, data.idleWarningSeconds);
          }).catch(() => {});
        } catch (_) {}
      }).catch(() => {});
      return responsePromise;
    };
    window.__tenantSessionLoginTimingObserver = true;
  }

  function authCookieAttributes(maxAge) {
    const secure = location.protocol === 'https:' ? '; Secure' : '';
    return '; path=/; SameSite=Lax; max-age=' + Number(maxAge || 0) + secure;
  }

  function syncAuthCookie() {
    const token = App.token || localStorage.getItem(tenantStorageKey('token')) || '';
    if (!token) return clearAuthCookie();
    document.cookie = tenantStorageKey('token') + '=' + encodeURIComponent(token) + authCookieAttributes(timeoutSeconds);
  }

  function clearAuthCookie() {
    document.cookie = tenantStorageKey('token') + '=' + authCookieAttributes(0);
  }

  window.syncAuthCookie = syncAuthCookie;
  bindLoginTimingObserver();
  syncAuthCookie();

  function postSessionMessage(message) {
    try {
      if (!broadcastChannel && 'BroadcastChannel' in window) {
        broadcastChannel = new BroadcastChannel(channelName);
        broadcastChannel.onmessage = event => handleSessionMessage(event.data);
      }
      if (broadcastChannel) broadcastChannel.postMessage(message);
    } catch (_) {}
  }

  function writeStorageSignal(key, value) {
    try {
      localStorage.setItem(key, String(value));
    } catch (_) {}
  }

  function clearTimers() {
    clearTimeout(idleTimer);
    clearTimeout(warningTimer);
    clearInterval(countdownTimer);
    idleTimer = null;
    warningTimer = null;
    countdownTimer = null;
  }

  function closeBroadcastChannel() {
    if (!broadcastChannel) return;
    try {
      broadcastChannel.onmessage = null;
      broadcastChannel.close();
    } catch (_) {}
    broadcastChannel = null;
  }

  function activityListener() {
    recordActivity(false);
  }

  function storageListener(event) {
    if (event.key === logoutKey && event.newValue) {
      performLogout('manual', { remote: true });
    }
    if (event.key === activityKey && event.newValue) {
      recordActivity(true, { remote: true });
    }
  }

  function logoutClickListener(event) {
    const target = event.target.closest && event.target.closest('#logoutBtn,#sidebarLogoutBtn,.gov-logout');
    if (!target) return;
    event.preventDefault();
    event.stopImmediatePropagation();
    performLogout('manual');
  }

  function authStateListener(event) {
    if (event.detail && event.detail.authenticated === false) {
      stopSessionWatchers();
      return;
    }
    startSessionWatchers();
    recordActivity(true);
  }

  function startSessionWatchers() {
    if (!isAuthenticated()) return;
    if (!listenersActive) {
      activityEvents.forEach(eventName => {
        window.addEventListener(eventName, activityListener, { passive: true, capture: true });
      });
      listenersActive = true;
    }
    if (!storageBound) {
      window.addEventListener('storage', storageListener);
      storageBound = true;
    }
    scheduleIdleTimers();
  }

  function stopSessionWatchers() {
    clearTimers();
    hideIdleWarning();
    if (listenersActive) {
      activityEvents.forEach(eventName => {
        window.removeEventListener(eventName, activityListener, { capture: true });
      });
      listenersActive = false;
    }
    if (storageBound) {
      window.removeEventListener('storage', storageListener);
      storageBound = false;
    }
    closeBroadcastChannel();
  }

  function clearSession(message) {
    stopSessionWatchers();
    const offlineCleanup = window.TenantAppPWA?.clearUserData?.();
    App.token = '';
    App.user = null;
    App.csrfToken = '';
    localStorage.removeItem(tenantStorageKey('token'));
    localStorage.removeItem(tenantStorageKey('user'));
    localStorage.removeItem(tenantStorageKey('csrf'));
    localStorage.removeItem(tenantStorageKey('screen'));
    clearAuthCookie();
    showLogin();
    try {
      history.replaceState(null, document.title, location.pathname + location.search);
    } catch (_) {}
    if (message && typeof showToast === 'function') showToast(message, 'warning');
    return offlineCleanup;
  }

  window.clearClientSession = clearSession;

  async function performLogout(reason, options = {}) {
    if (isLoggingOut) return;
    isLoggingOut = true;
    const token = App.token;
    const csrfToken = App.csrfToken || localStorage.getItem(tenantStorageKey('csrf')) || '';
    const message = reason === 'idle'
      ? 'Phiên làm việc đã hết hạn do không có hoạt động. Vui lòng đăng nhập lại.'
      : '';

    const offlineCleanup = clearSession(message);
    writeStorageSignal(logoutKey, Date.now());
    if (!options.remote) postSessionMessage({ type: 'logout', reason, at: Date.now() });

    if (token && !options.remote) {
      try {
        await fetch('/api/auth/logout', {
          method: 'POST',
          credentials: 'same-origin',
          headers: {
            Accept: 'application/json',
            Authorization: `Bearer ${token}`,
            'X-CSRF-Token': csrfToken,
          },
        });
      } catch (_) {}
    }
    await offlineCleanup;
    isLoggingOut = false;
  }

  window.logout = function logout() {
    return performLogout('manual');
  };

  function isAuthenticated() {
    return Boolean(App.token || localStorage.getItem(tenantStorageKey('token')));
  }

  function keepServerSessionAlive(force = false) {
    const now = Date.now();
    if (!isAuthenticated() || keepAliveInFlight) return;
    if (!force && now - lastKeepAliveAt < keepAliveIntervalMs) return;
    const token = App.token || localStorage.getItem(tenantStorageKey('token')) || '';
    const csrfToken = App.csrfToken || localStorage.getItem(tenantStorageKey('csrf')) || '';
    if (!token || !csrfToken) return;
    lastKeepAliveAt = now;
    keepAliveInFlight = true;
    fetch('/api/auth/keepalive', {
      method: 'POST',
      credentials: 'same-origin',
      headers: {
        Accept: 'application/json',
        Authorization: `Bearer ${token}`,
        'X-CSRF-Token': csrfToken,
      },
      }).then(response => {
        if (response.status === 401) performLogout('idle');
        else if (response.ok) syncAuthCookie();
      }).catch(() => {}).finally(() => {
      keepAliveInFlight = false;
    });
  }

  function ensureIdleWarning() {
    if (warningModalEl) return warningModalEl;
    const wrapper = document.createElement('div');
    wrapper.innerHTML = [
      '<div class="modal fade" id="idleTimeoutWarningModal" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">',
      '<div class="modal-dialog idle-timeout-dialog">',
      '<div class="modal-content">',
      '<div class="modal-header">',
      '<h5 class="modal-title">Cảnh báo phiên đăng nhập</h5>',
      '</div>',
      '<div class="modal-body">',
      '<p>Phiên đăng nhập sắp hết hạn do không có hoạt động.</p>',
      '<p class="mb-0">Hệ thống sẽ tự đăng xuất sau <strong data-idle-countdown>' + String(warningSeconds) + '</strong> giây.</p>',
      '</div>',
      '<div class="modal-footer">',
      '<button type="button" class="btn btn-outline-secondary" data-idle-logout>Đăng xuất ngay</button>',
      '<button type="button" class="btn btn-primary" data-idle-continue>Tiếp tục làm việc</button>',
      '</div>',
      '</div>',
      '</div>',
      '</div>',
    ].join('');
    warningModalEl = wrapper.firstElementChild;
    document.body.appendChild(warningModalEl);
    warningModalEl.querySelector('[data-idle-continue]').addEventListener('click', () => recordActivity(true));
    warningModalEl.querySelector('[data-idle-logout]').addEventListener('click', () => performLogout('manual'));
    warningModal = window.bootstrap ? new bootstrap.Modal(warningModalEl, { backdrop: 'static', keyboard: false }) : null;
    return warningModalEl;
  }

  function showIdleWarning() {
    if (!isAuthenticated()) return;
    const startedAt = Date.now();
    const el = ensureIdleWarning();
    const countdown = el.querySelector('[data-idle-countdown]');
    const tick = () => {
      const remaining = Math.max(0, warningSeconds - Math.floor((Date.now() - startedAt) / 1000));
      countdown.textContent = String(remaining);
    };
    tick();
    clearInterval(countdownTimer);
    countdownTimer = setInterval(tick, 1000);
    if (warningModal) warningModal.show();
    else el.classList.add('show');
  }

  function hideIdleWarning() {
    clearInterval(countdownTimer);
    countdownTimer = null;
    if (!warningModalEl) return;
    if (warningModal) warningModal.hide();
    else warningModalEl.classList.remove('show');
  }

  function scheduleIdleTimers() {
    clearTimeout(idleTimer);
    clearTimeout(warningTimer);
    if (!isAuthenticated()) return;
    warningTimer = setTimeout(showIdleWarning, warningLeadMs);
    idleTimer = setTimeout(() => performLogout('idle'), timeoutMs);
  }

  function recordActivity(force = false, options = {}) {
    if (!isAuthenticated()) return;
    const now = Date.now();
    if (!force && now - lastActivitySentAt < 1000) return;
    lastActivitySentAt = now;
    hideIdleWarning();
    scheduleIdleTimers();
    if (!options.remote) {
      keepServerSessionAlive(force);
      writeStorageSignal(activityKey, now);
      postSessionMessage({ type: 'activity', at: now });
    }
  }

  function handleSessionMessage(message) {
    if (!message || typeof message !== 'object') return;
    if (message.type === 'logout') {
      performLogout(message.reason || 'manual', { remote: true });
    } else if (message.type === 'activity') {
      recordActivity(true, { remote: true });
    }
  }

  if (!logoutClickBound) {
    document.addEventListener('click', logoutClickListener, true);
    logoutClickBound = true;
  }

  if (!authStateBound) {
    document.addEventListener('tenant:auth-state', authStateListener);
    authStateBound = true;
  }

  startSessionWatchers();
})();
