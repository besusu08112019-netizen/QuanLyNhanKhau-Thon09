(function () {
  'use strict';

  const state = {
    markers: new Map(),
    layer: null,
    loading: false,
    picker: null,
    lastSearch: '',
    thumbnailCache: new Map(),
    lastRows: [],
    lastLocatedRows: [],
    openPopupId: '',
    renderingMarkers: false,
    lastMarkerTouchAt: 0,
    mapDraggingWasEnabled: null,
    gpsSession: null
  };

  function $(selector, root) { return (root || document).querySelector(selector); }
  function escapeHtml(value) {
    return String(value == null ? '' : value).replace(/[&<>"']/g, ch => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[ch]));
  }
  function toast(message, type) {
    if (typeof window.showToast === 'function') window.showToast(message, type || 'info');
    else console[type === 'danger' ? 'error' : 'log'](message);
  }
  function confirmAction(options) {
    const service = window.TenantAppPlatform && window.TenantAppPlatform.confirmDialog;
    if (service && typeof service.ask === 'function') return service.ask(options);
    return Promise.resolve(typeof window.confirm === 'function' ? window.confirm(options.message || 'Xác nhận thao tác?') : false);
  }
  function isFullAccessRole() {
    const role = String(window.App?.user?.role || '').toUpperCase();
    return role === 'SUPER_ADMIN' || role === 'ADMIN';
  }
  function hasPlatformPermissionRule(module, action) {
    const service = window.TenantAppPlatform?.permissions;
    if (!service?.list) return false;
    const normalizedModule = service.normalizeModule ? service.normalizeModule(module) : module;
    const normalizedAction = service.normalizeAction ? service.normalizeAction(action) : action;
    const keys = new Set(service.list().map(item => item.key));
    return keys.has(normalizedModule + ':' + normalizedAction) || keys.has(normalizedModule + ':manage') || keys.has(normalizedModule + ':*');
  }
  function legacyCanAccess(module, action) {
    const fn = window.TenantAppCanAccess || window.tenantAppCanAccess;
    return typeof fn === 'function' ? fn(module, action) : false;
  }
  function can(module, action) {
    if (isFullAccessRole()) return true;
    const service = window.TenantAppPlatform?.permissions;
    if (service?.can) {
      const allowed = service.can(module, action, window.App?.user);
      if (allowed || hasPlatformPermissionRule(module, action)) return allowed;
    }
    return legacyCanAccess(module, action);
  }
  async function request(path, options) {
    if (typeof window.api === 'function') return window.api(path, options || {});
    const token = localStorage.getItem(tenantStorageKey('token')) || (window.App && window.App.token) || '';
    if (!isAuthenticated()) throw new Error('Phiên đăng nhập đã hết hạn, vui lòng đăng nhập lại');
    const headers = Object.assign({ Accept: 'application/json' }, (options && options.headers) || {});
    if (token) headers.Authorization = 'Bearer ' + token;
    if (options && options.body && !headers['Content-Type']) headers['Content-Type'] = 'application/json';
    const fetchOptions = Object.assign({}, options || {}, { headers });
    if (fetchOptions.body && typeof fetchOptions.body !== 'string' && !(typeof FormData !== 'undefined' && fetchOptions.body instanceof FormData)) {
      fetchOptions.body = JSON.stringify(fetchOptions.body);
    }
    const response = await fetch(path, fetchOptions);
    const json = await response.json().catch(() => null);
    if (!response.ok || !json || json.ok === false) throw new Error((json && json.error && json.error.message) || 'Không tải được dữ liệu.');
    return json.data || json;
  }
  function resolveAssetUrl(path) {
    const value = String(path || '').replace(/^\/+/, '');
    if (/^(?:https?:)?\/\//i.test(value) || value.startsWith('data:') || value.startsWith('blob:')) return path;
    const script = document.currentScript || Array.from(document.scripts || []).find(item => /\/assets\/js\/gis-household-location(?:\.min)?\.js(?:[?#].*)?$/.test(item.src || ''));
    const baseSource = script?.src || document.baseURI || location.href;
    let basePath = '/';
    try {
      const parsed = new URL(baseSource, location.href);
      const marker = '/assets/js/';
      const index = parsed.pathname.indexOf(marker);
      basePath = index >= 0 ? parsed.pathname.slice(0, index + 1) : parsed.pathname.replace(/[^/]*$/, '');
    } catch (_) {}
    return new URL(value, location.origin + basePath).href;
  }

  function loadAssetOnce(kind, url, test) {
    if (typeof test === 'function' && test()) return Promise.resolve(true);
    const resolvedUrl = resolveAssetUrl(url);
    const attr = 'data-gis-leaflet-asset';
    if (document.querySelector('[' + attr + '="' + url + '"],[' + attr + '="' + resolvedUrl + '"]')) return Promise.resolve(true);
    return new Promise(resolve => {
      const el = kind === 'style' ? document.createElement('link') : document.createElement('script');
      el.setAttribute(attr, url);
      if (kind === 'style') { el.rel = 'stylesheet'; el.href = resolvedUrl; } else { el.src = resolvedUrl; el.async = true; }
      el.onload = () => resolve(true);
      el.onerror = () => resolve(false);
      document.head.appendChild(el);
    });
  }

  function ensureMarkerCluster() {
    if (!window.L || window.L.markerClusterGroup) return Promise.resolve(Boolean(window.L && window.L.markerClusterGroup));
    return Promise.all([
      loadAssetOnce('style', '/assets/vendor/leaflet.markercluster/MarkerCluster.css'),
      loadAssetOnce('style', '/assets/vendor/leaflet.markercluster/MarkerCluster.Default.css'),
      loadAssetOnce('script', '/assets/vendor/leaflet.markercluster/leaflet.markercluster.js', () => Boolean(window.L && window.L.markerClusterGroup))
    ]).then(() => Boolean(window.L && window.L.markerClusterGroup));
  }

  function gisDebugState(extra) {
    return Object.assign({ openPopupId: state.openPopupId || '', activeMarkerId: state.activeMarkerId || '', markerCount: state.markers.size, loading: state.loading, renderingMarkers: state.renderingMarkers, popupInteractionUntil: state.popupInteractionUntil || 0 }, extra || {});
  }
  function gisDebugTrace(label, extra) {
    console.trace(label, gisDebugState(extra));
  }

  function debounce(fn, wait) {
    let timer;
    return function () {
      clearTimeout(timer);
      const args = arguments;
      timer = setTimeout(() => fn.apply(this, args), wait);
    };
  }
  function map() { return window.App && window.App.gis && window.App.gis.map ? window.App.gis.map : null; }
  function isAuthenticated() { return Boolean(window.App && window.App.token); }


  function ensureLocationFields() {
    const form = $('#householdForm');
    if (!form || form.querySelector('.household-location-section')) return;
    const row = form.querySelector('.modal-body .row');
    if (!row) return;
    const section = document.createElement('div');
    section.className = 'col-12 household-location-section';
    section.innerHTML =
      '<h6><i class="fa-solid fa-location-crosshairs"></i> Vị trí hộ gia đình</h6>' +
      '<div class="row g-2">' +
        '<div class="col-md-3"><label class="form-label">Latitude</label><input name="latitude" class="form-control" readonly></div>' +
        '<div class="col-md-3"><label class="form-label">Longitude</label><input name="longitude" class="form-control" readonly></div>' +
        '<div class="col-md-3"><label class="form-label">Nguồn</label><input name="locationSource" class="form-control" readonly></div>' +
        '<div class="col-md-3"><label class="form-label">Độ chính xác</label><input name="locationAccuracy" class="form-control" readonly></div>' +
      '</div>' +
      '<div class="household-location-actions">' +
        '<button class="btn btn-outline-success" type="button" data-household-location-action="pick" data-platform-action="householdLocation.pick"><i class="fa-solid fa-map-location-dot"></i> Chọn trên bản đồ</button>' +
        '<button class="btn btn-outline-primary" type="button" data-household-location-action="gps" data-platform-action="householdLocation.gps"><i class="fa-solid fa-satellite-dish"></i> Lấy GPS</button>' +
        '<button class="btn btn-outline-danger" type="button" data-household-location-action="clear" data-platform-action="householdLocation.clear"><i class="fa-solid fa-trash"></i> Xóa vị trí</button>' +
      '</div>';
    row.appendChild(section);
  }

  function setLocationFields(row) {
    const form = $('#householdForm');
    if (!form) return;
    ensureLocationFields();
    const lat = form.elements.latitude;
    const lng = form.elements.longitude;
    const source = form.elements.locationSource;
    const accuracy = form.elements.locationAccuracy;
    const accuracyValue = row ? (row.location_accuracy != null ? row.location_accuracy : row.accuracy) : '';
    if (lat) lat.value = row && row.latitude != null ? row.latitude : '';
    if (lng) lng.value = row && row.longitude != null ? row.longitude : '';
    if (source) source.value = row && row.location_source ? row.location_source : '';
    if (accuracy) accuracy.value = accuracyValue !== '' && accuracyValue != null ? '±' + accuracyValue + ' m' : '';
  }

  async function hydrateHouseholdLocation(id) {
    if (!id) { setLocationFields(null); return; }
    try {
      const row = await request('/api/households/' + encodeURIComponent(id));
      setLocationFields(row || null);
    } catch (error) {
      console.warn('Cannot hydrate household location', error);
    }
  }

  function currentHouseholdId() {
    const form = $('#householdForm');
    return form && form.elements.id ? String(form.elements.id.value || '').trim() : '';
  }

  function wrapHouseholdForm() {
    if (window.__TenantAppGisHouseholdFormWrapped) return;
    window.__TenantAppGisHouseholdFormWrapped = true;
    const original = typeof window.openHouseholdForm === 'function' ? window.openHouseholdForm : null;
    if (original) {
      window.openHouseholdForm = async function (id) {
        const result = await original.apply(this, arguments);
        ensureLocationFields();
        await hydrateHouseholdLocation(id || currentHouseholdId());
        return result;
      };
    }
    document.addEventListener('shown.bs.modal', event => {
      if (event.target && event.target.id === 'householdModal') {
        ensureLocationFields();
        hydrateHouseholdLocation(currentHouseholdId());
      }
    });
    document.addEventListener('hidden.bs.modal', event => {
      if (event.target && event.target.id === 'householdModal') stopHouseholdGps(true);
    });
  }

  async function saveLocation(householdId, lat, lng, source, accuracy) {
    if (!can('gis', 'update')) { toast('Tài khoản hiện tại không có quyền cập nhật GIS.', 'warning'); return null; }
    const marker = await request('/api/gis/households/' + encodeURIComponent(householdId) + '/location', {
      method: 'PUT',
      body: { latitude: lat, longitude: lng, source: source || 'MANUAL', accuracy: accuracy || null }
    });
    if (Number(currentHouseholdId()) === Number(householdId)) setLocationFields(marker);
    await refreshAfterLocationChange();
    toast('Đã lưu vị trí hộ gia đình.', 'success');
    return marker;
  }

  async function clearLocation(householdId) {
    if (!can('gis', 'update')) { toast('Tài khoản hiện tại không có quyền cập nhật GIS.', 'warning'); return; }
    await request('/api/gis/households/' + encodeURIComponent(householdId) + '/location', { method: 'DELETE' });
    setLocationFields(null);
    await refreshAfterLocationChange();
    toast('Đã xóa vị trí hộ gia đình.', 'success');
  }

  async function refreshAfterLocationChange() {
    await refreshMainGisHouseholdMarkers(true);
    if (typeof window.loadDashboard === 'function') setTimeout(() => window.loadDashboard(), 160);
    if (typeof window.loadHouseholds === 'function') setTimeout(() => window.loadHouseholds(), 180);
  }

  function closeHouseholdModal() {
    const service = window.TenantAppPlatform?.modals;
    if (service?.close && service.close('householdModal')) return;
    window.bootstrap?.Modal?.getOrCreateInstance?.($('#householdModal'))?.hide();
  }

  function getMapWhenReady(callback, tries) {
    const m = map();
    if (m) { callback(m); return; }
    if ((tries || 0) > 30) { toast('Bản đồ chưa sẵn sàng. Vui lòng mở lại màn hình bản đồ.', 'warning'); return; }
    setTimeout(() => getMapWhenReady(callback, (tries || 0) + 1), 120);
  }

  function startPicker(householdId) {
    if (!can('gis', 'update')) { toast('Tài khoản hiện tại không có quyền cập nhật GIS.', 'warning'); return; }
    if (!householdId) { toast('Vui lòng lưu hộ gia đình trước khi định vị.', 'warning'); return; }
    closeHouseholdModal();
    if (window.TenantAppNavigationController && typeof window.TenantAppNavigationController.navigate === 'function') window.TenantAppNavigationController.navigate('gis');
    getMapWhenReady(m => {
      state.picker = { householdId: String(householdId) };
      document.body.classList.add('gis-location-picking');
      showPickBanner('Bấm vào vị trí ngôi nhà trên bản đồ để lưu tọa độ.');
      m.once('click', async event => {
        const ok = await confirmAction({
          title: 'Xác nhận lưu vị trí',
          message: 'Lưu vị trí này cho hộ gia đình?\nLatitude: ' + event.latlng.lat.toFixed(8) + '\nLongitude: ' + event.latlng.lng.toFixed(8),
          confirmLabel: 'Lưu vị trí'
        });
        hidePickBanner();
        document.body.classList.remove('gis-location-picking');
        if (!ok) return;
        try {
          await saveLocation(householdId, event.latlng.lat, event.latlng.lng, 'MANUAL');
        } catch (error) {
          toast(error.message || 'Không lưu được vị trí hộ gia đình.', 'danger');
        } finally {
          state.picker = null;
        }
      });
    });
  }

  function showPickBanner(text) {
    hidePickBanner();
    const mapEl = $('#gisMap');
    if (!mapEl || !mapEl.parentElement) return;
    const banner = document.createElement('div');
    banner.className = 'gis-location-pick-banner';
    banner.textContent = text;
    mapEl.parentElement.style.position = mapEl.parentElement.style.position || 'relative';
    mapEl.parentElement.appendChild(banner);
  }

  function hidePickBanner() {
    document.querySelectorAll('.gis-location-pick-banner').forEach(el => el.remove());
  }

  function gpsErrorMessage(error) {
    const rawMessage = String(error && error.message ? error.message : '').trim();
    const message = rawMessage.toLowerCase();
    if (message.includes('permission') && message.includes('policy')) {
      return 'GPS đang bị chặn bởi Permissions-Policy của hosting. Vui lòng kiểm tra header geolocation=(self).';
    }
    if (error && error.code === error.PERMISSION_DENIED) {
      return 'Bạn đã từ chối quyền vị trí. Vui lòng mở Site Settings của trình duyệt và cho phép Location.';
    }
    if (error && error.code === error.POSITION_UNAVAILABLE) {
      return 'Thiết bị không cung cấp được vị trí hiện tại. Vui lòng bật GPS hoặc thử lại ngoài trời.';
    }
    if (error && error.code === error.TIMEOUT) {
      return 'Quá thời gian lấy GPS. Vui lòng kiểm tra tín hiệu vị trí và thử lại.';
    }
    return rawMessage || 'Không lấy được vị trí GPS.';
  }

  const GPS_MAX_ACCEPTABLE_ACCURACY = 10;
  const GPS_CONFIRM_AFTER_MS = 8000;
  const GPS_TIMEOUT_MS = 30000;
  function stopHouseholdGps(refreshStored) {
    const session = state.gpsSession;
    if (!session) return;
    if (session.watchId != null && navigator.geolocation?.clearWatch) navigator.geolocation.clearWatch(session.watchId);
    if (session.confirmTimer) clearTimeout(session.confirmTimer);
    if (session.timeoutTimer) clearTimeout(session.timeoutTimer);
    if (session.button) { session.button.disabled = false; session.button.innerHTML = session.originalHtml; }
    state.gpsSession = null;
    if (refreshStored && Number(currentHouseholdId()) === Number(session.householdId)) hydrateHouseholdLocation(session.householdId);
  }

  function useGps(householdId, triggerButton) {
    if (!householdId) { toast('Vui lòng lưu hộ gia đình trước khi lấy GPS.', 'warning'); return; }
    if (!window.isSecureContext) { toast('GPS chỉ hoạt động trên HTTPS hoặc localhost. Vui lòng truy cập bằng HTTPS.', 'danger'); return; }
    if (!navigator.geolocation || typeof navigator.geolocation.watchPosition !== 'function') { toast('Thiết bị không hỗ trợ GPS.', 'warning'); return; }

    const button = triggerButton || $('[data-household-location-action="gps"]');
    const originalHtml = button ? button.innerHTML : '';
    const originalTitle = button?.title || '';
    stopHouseholdGps(true);
    let best = null, saving = false, prompting = false, firstShown = false;

    const setStatus = (status, accuracy) => {
      if (!button) return;
      if (button.classList.contains('app-v2-icon-button')) {
        const title = Number.isFinite(accuracy) ? status + ' (±' + accuracy.toFixed(1) + ' m)' : status;
        button.title = title;
        button.setAttribute('aria-label', title);
        return;
      }
      const accuracyText = Number.isFinite(Number(accuracy)) ? '<small>Sai số: ' + Number(accuracy).toFixed(1) + ' m</small>' : '<small>Đang chờ...</small>';
      button.innerHTML = '<i class="fa-solid fa-satellite-dish"></i> ' + escapeHtml(status) + '<br>' + accuracyText;
    };
    const restoreButton = () => {
      if (!button) return;
      button.disabled = false;
      button.innerHTML = originalHtml;
      if (button.classList.contains('app-v2-icon-button')) {
        button.title = originalTitle;
        button.setAttribute('aria-label', originalTitle);
      }
    };
    const stopWatch = refreshStored => stopHouseholdGps(Boolean(refreshStored));
    const saveBest = async confirmed => {
      if (saving || !best || (!confirmed && best.accuracy > GPS_MAX_ACCEPTABLE_ACCURACY)) return;
      saving = true;
      stopWatch(false);
      setStatus('GPS chính xác - đang lưu...', best.accuracy);
      try {
        const saved = await saveLocation(householdId, best.latitude, best.longitude, 'GPS', Math.round(best.accuracy));
        const verified = await request('/api/gis/households/' + encodeURIComponent(householdId) + '/detail').catch(() => null);
        const row = verified && verified.household ? verified.household : saved;
        const lat = Number(row && row.latitude);
        const lng = Number(row && row.longitude);
        if (!Number.isFinite(lat) || !Number.isFinite(lng)) throw new Error('Dữ liệu GPS chưa được ghi vào database.');
        if (typeof window.TenantAppGisFocusHouseholdMarker === 'function') {
          window.TenantAppGisFocusHouseholdMarker(Object.assign({}, row, { id: householdId, latitude: lat, longitude: lng }));
        }
        toast('Định vị thành công', 'success');
      } catch (error) {
        toast(error.message || 'Không lưu được vị trí GPS.', 'danger');
      } finally {
        restoreButton();
      }
    };

    const previewBest = () => {
      if (!best) return;
      if (Number(currentHouseholdId()) === Number(householdId)) setLocationFields({ latitude: best.latitude, longitude: best.longitude, location_source: 'GPS tạm - chưa lưu', location_accuracy: Number(best.accuracy).toFixed(1) });
      setStatus(best.accuracy <= GPS_MAX_ACCEPTABLE_ACCURACY ? 'Vị trí tạm - đủ chính xác' : 'Vị trí tạm - đang cải thiện', best.accuracy);
    };
    const askUseBest = async finalAttempt => {
      if (prompting || saving || !best) return;
      if (best.accuracy <= GPS_MAX_ACCEPTABLE_ACCURACY) { saveBest(false); return; }
      prompting = true;
      const accepted = await confirmAction({
        title: finalAttempt ? 'GPS yếu - xác nhận vị trí' : 'Vị trí tạm thời',
        message: 'Vị trí hiện tại có sai số ±' + Number(best.accuracy).toFixed(1) + ' m và chưa được lưu.\n' + (finalAttempt ? 'Bạn có muốn dùng vị trí này không?' : 'Chọn Xác nhận để dùng vị trí này, hoặc Hủy để tiếp tục chờ GPS chính xác hơn.'),
        confirmLabel: 'Dùng vị trí hiện tại', cancelLabel: finalAttempt ? 'Không lưu' : 'Tiếp tục chờ'
      });
      prompting = false;
      if (accepted) { saveBest(true); return; }
      if (finalAttempt) { stopWatch(true); restoreButton(); toast('Đã dừng GPS. Vị trí tạm không được lưu.', 'warning'); }
      else previewBest();
    };
    if (button) button.disabled = true;
    setStatus('Đang lấy tín hiệu GPS...', null);

    const session = state.gpsSession = { householdId, button, originalHtml, watchId: null, confirmTimer: null, timeoutTimer: null };
    session.confirmTimer = setTimeout(() => { if (!saving && best && best.accuracy > GPS_MAX_ACCEPTABLE_ACCURACY) askUseBest(false); }, GPS_CONFIRM_AFTER_MS);
    session.timeoutTimer = setTimeout(() => {
      if (saving) return;
      if (!best) { stopWatch(true); restoreButton(); toast('Hết thời gian chờ GPS. Chưa nhận được tọa độ hợp lệ.', 'warning'); return; }
      askUseBest(true);
    }, GPS_TIMEOUT_MS);

    session.watchId = navigator.geolocation.watchPosition(position => {
      const accuracy = Number(position && position.coords ? position.coords.accuracy : Infinity);
      const latitude = Number(position?.coords?.latitude), longitude = Number(position?.coords?.longitude);
      if (!Number.isFinite(accuracy) || !Number.isFinite(latitude) || !Number.isFinite(longitude)) return;
      if (best && accuracy >= best.accuracy) return;
      best = { latitude, longitude, accuracy, receivedAt: Date.now() };
      previewBest();
      if (!firstShown) { firstShown = true; toast('Đã có vị trí tạm. GPS vẫn đang cải thiện độ chính xác.', 'info'); }
      if (best.accuracy <= GPS_MAX_ACCEPTABLE_ACCURACY) saveBest(false);
    }, error => {
      stopWatch(true);
      restoreButton();
      toast(gpsErrorMessage(error), 'danger');
    }, { enableHighAccuracy: true, timeout: GPS_TIMEOUT_MS, maximumAge: 0 });
  }

  function prepareLocationButtons(root) {
    (root || document).querySelectorAll('[data-household-location-action]').forEach(button => {
      if (!button.dataset.platformAction) button.dataset.platformAction = 'householdLocation.' + button.dataset.householdLocationAction;
    });
  }

  function registerLocationActions() {
    const actions = window.TenantAppPlatform && window.TenantAppPlatform.actions;
    if (window.__TenantAppHouseholdLocationActionsRegistered || !actions || typeof actions.register !== 'function') return;
    window.__TenantAppHouseholdLocationActionsRegistered = true;
    actions
      .register('householdLocation.pick', () => startPicker(currentHouseholdId()))
      .register('householdLocation.gps', context => {
        if (!can('gis', 'update')) {
          toast('Tài khoản hiện tại không có quyền cập nhật GIS.', 'warning');
          return;
        }
        useGps(Number(context.dataset.householdId) || currentHouseholdId(), context.target);
      })
      .register('householdLocation.clear', async () => {
        const householdId = currentHouseholdId();
        if (!householdId) return;
        if (!(await confirmAction({ title: 'Xác nhận xóa vị trí', message: 'Xóa vị trí hiện tại của hộ gia đình này?', confirmLabel: 'Xóa vị trí', tone: 'danger' }))) return;
        try { await clearLocation(householdId); } catch (error) { toast(error.message || 'Không xóa được vị trí.', 'danger'); }
      });
  }

  function bindLocationButtons() {
    registerLocationActions();
    prepareLocationButtons();
  }

  function previewUrl(id) { return id ? '/api/files/' + encodeURIComponent(id) + '/preview' : ''; }

  async function loadPreviewBlobUrl(fileId) {
    if (!fileId) return '';
    const key = String(fileId);
    if (state.thumbnailCache.has(key)) return state.thumbnailCache.get(key);
    const headers = {};
    if (window.App && window.App.token) headers.Authorization = 'Bearer ' + window.App.token;
    const response = await fetch(previewUrl(fileId), { headers, cache: 'force-cache' });
    if (!response.ok) throw new Error('Không tải được ảnh hộ');
    const url = URL.createObjectURL(await response.blob());
    state.thumbnailCache.set(key, url);
    return url;
  }

  function markerIcon(active, thumbnailUrl) {
    const html = thumbnailUrl
      ? '<span class="gis-household-marker-thumb"><img src="' + escapeHtml(thumbnailUrl) + '" alt=""></span>'
      : '<span class="gis-household-marker-default"><i class="fa-solid fa-house-chimney"></i></span>';
    return L.divIcon({ className: 'gis-household-marker' + (active ? ' is-active' : '') + (thumbnailUrl ? ' has-photo' : ''), html, iconSize: [44, 44], iconAnchor: [22, 38], popupAnchor: [0, -36] });
  }

  function hydrateMarkerThumbnail(marker, row) {
    if (!row.thumbnail_file_id || marker.__TenantAppThumbLoading) return;
    marker.__TenantAppThumbLoading = true;
    loadPreviewBlobUrl(row.thumbnail_file_id).then(url => {
      row.__thumbnailObjectUrl = url;
      marker.__TenantAppHouseholdRow = row;
      const rowId = normalizeHouseholdId(row);
      const popupIsOpen = state.openPopupId === rowId && marker.isPopupOpen && marker.isPopupOpen();
      if (!popupIsOpen) marker.setIcon(markerIcon(state.activeMarkerId === rowId, url));
      if (popupIsOpen) {
        const popup = marker.getPopup && marker.getPopup();
        const el = popup && popup.getElement && popup.getElement();
        const photo = el && el.querySelector('[data-gis-popup-photo="' + Number(row.thumbnail_file_id || 0) + '"]');
        if (photo) photo.innerHTML = popupImageHtml(row);
        protectPopupElement(popup);
        bindPopupActions(popup, row);
      } else {
        marker.setPopupContent(popupHtml(row));
      }
    }).catch(() => {});
  }

  function isTouchViewport() {
    return Boolean(
      (navigator && navigator.maxTouchPoints > 0) ||
      (window.matchMedia && window.matchMedia('(pointer: coarse)').matches) ||
      window.innerWidth <= 1024
    );
  }

  function markPopupInteraction(id) {
    state.popupInteractionUntil = Date.now() + (isTouchViewport() ? 3000 : 900);
    if (id != null && id !== '') state.openPopupId = String(id);
  }

  function inPopupInteractionWindow() {
    return Boolean(state.popupInteractionUntil && Date.now() < state.popupInteractionUntil);
  }

  function shouldDeferMarkerReload(search, options) {
    if (search || (options && options.force)) return false;
    if (state.openPopupId || inPopupInteractionWindow()) return true;
    return isTouchViewport() && state.markers.size > 0;
  }

  function stopLeafletPropagation(event) {
    const original = event && event.originalEvent ? event.originalEvent : event;
    if (!original || !window.L || !L.DomEvent) return;
    L.DomEvent.stopPropagation(original);
  }

  function stopNativeEvent(event, preventDefault) {
    if (!event) return;
    if (preventDefault && typeof event.preventDefault === 'function') event.preventDefault();
    if (typeof event.stopPropagation === 'function') event.stopPropagation();
  }

  function disableMapDraggingForPopup() {
    const m = map();
    if (!m || !m.dragging) return;
    if (state.mapDraggingWasEnabled === null) {
      state.mapDraggingWasEnabled = typeof m.dragging.enabled === 'function' ? m.dragging.enabled() : true;
    }
    if (typeof m.dragging.disable === 'function') m.dragging.disable();
  }

  function restoreMapDraggingAfterPopup() {
    const m = map();
    if (!m || !m.dragging) return;
    const shouldEnable = state.mapDraggingWasEnabled !== false;
    state.mapDraggingWasEnabled = null;
    if (shouldEnable && typeof m.dragging.enable === 'function') m.dragging.enable();
  }

  function protectPopupElement(popup) {
    if (!popup || !window.L || !L.DomEvent || typeof popup.getElement !== 'function') return;
    const el = popup.getElement();
    if (!el || el.__TenantAppPopupPropagationLocked) return;
    el.__TenantAppPopupPropagationLocked = true;
    el.style.pointerEvents = 'auto';
    el.style.touchAction = 'manipulation';
    L.DomEvent.disableClickPropagation(el);
    L.DomEvent.disableScrollPropagation(el);
    ['touchstart', 'touchend'].forEach(type => {
      el.addEventListener(type, event => stopNativeEvent(event, false), { passive: false });
    });
    ['pointerdown', 'pointerup'].forEach(type => {
      el.addEventListener(type, event => stopNativeEvent(event, false));
    });
  }

  function normalizeHouseholdId(row) {
    if (!row) return '';
    const raw = row.id != null && row.id !== '' ? row.id : (row.household_id != null && row.household_id !== '' ? row.household_id : row.householdId);
    return raw == null ? '' : String(raw).trim();
  }

  function normalizeHouseholdRow(row) {
    if (!row) return null;
    const id = normalizeHouseholdId(row);
    return id && String(row.id || '') !== id ? Object.assign({}, row, { id }) : row;
  }

  function popupActionElement(event) {
    if (!event) return null;
    const current = event.currentTarget;
    if (current && current.dataset && current.dataset.gisPopupAction) return current;
    const target = event.target;
    return target && typeof target.closest === 'function' ? target.closest('[data-gis-popup-action]') : null;
  }
  function popupRowById(id, fallbackRow) {
    const fallback = normalizeHouseholdRow(fallbackRow);
    const key = String(id || normalizeHouseholdId(fallback) || '').trim();
    if (fallback && (!key || normalizeHouseholdId(fallback) === key)) return fallback;
    if (key && typeof window.TenantAppGisGetHouseholdMarkerRow === 'function') {
      const row = normalizeHouseholdRow(window.TenantAppGisGetHouseholdMarkerRow(key));
      if (row) return row;
    }
    return fallback || null;
  }

  function hasDirectionsCoordinates(row) {
    if (!row || row.latitude == null || row.longitude == null) return '';
    const lat = Number(row.latitude);
    const lng = Number(row.longitude);
    return Number.isFinite(lat) && Number.isFinite(lng);
  }

  function googleMapsDirectionsUrl(row) {
    if (!hasDirectionsCoordinates(row)) return '';
    const lat = Number(row.latitude);
    const lng = Number(row.longitude);
    return 'https://www.google.com/maps/dir/?api=1&destination=' + encodeURIComponent(lat + ',' + lng);
  }

  function openHouseholdTab(id, tab) {
    if (!id || typeof window.showHousehold !== 'function') {
      toast('Không mở được hồ sơ hộ.', 'warning');
      return;
    }
    Promise.resolve(window.showHousehold(id)).then(() => {
      if (!tab) return;
      setTimeout(() => {
        const button = document.querySelector('[data-household-tab="' + tab + '"]');
        if (button) button.click();
      }, 80);
    }).catch(error => toast(error.message || 'Không mở được hồ sơ hộ.', 'danger'));
  }

  function openGoogleMapsDirections(row) {
    const url = googleMapsDirectionsUrl(row);
    if (!url) {
      toast('Chưa có tọa độ GPS để dẫn đường.', 'warning');
      return;
    }
    window.open(url, '_blank', 'noopener');
  }

  function closeOpenHouseholdPopup(exceptId) {
    const except = String(exceptId || '').trim();
    state.markers.forEach((marker, id) => {
      if (except && String(id) === except) return;
      if (marker && marker.isPopupOpen && marker.isPopupOpen() && marker.closePopup) marker.closePopup();
    });
    const m = map();
    if (m && typeof m.closePopup === 'function' && (!except || state.openPopupId !== except)) m.closePopup();
    if (!except || state.openPopupId !== except) state.openPopupId = '';
  }
  function runPopupAction(action, row, event) {
    if (event) {
      event.preventDefault();
      event.stopPropagation();
    }
    const target = popupActionElement(event);
    const targetDataset = target && target.dataset ? target.dataset : {};
    const id = String(targetDataset.householdId || normalizeHouseholdId(row) || '').trim();
    const activeRow = popupRowById(id, row);
    const householdId = id || normalizeHouseholdId(activeRow);
    if (!householdId) {
      toast('Không xác định được hộ gia đình.', 'warning');
      return;
    }
    if (action === 'open') window.TenantAppGisOpenHousehold(householdId);
    if (action === 'route') openGoogleMapsDirections(activeRow);
    if (action === 'gallery') window.TenantAppGisOpenHouseholdGallery(householdId);
    if (action === 'relocate') window.TenantAppGisRelocateHousehold(householdId, target);
    if (action === 'phone') {
      const phone = targetDataset.phone || '';
      if (phone) window.location.href = 'tel:' + phone;
    }
  }

  function registerPopupActions() {
    const actions = window.TenantAppPlatform && window.TenantAppPlatform.actions;
    if (window.__TenantAppGisPopupActionsRegistered || !actions || typeof actions.register !== 'function') return;
    window.__TenantAppGisPopupActionsRegistered = true;
    actions.register('gis.popup.action', context => {
      const action = context.dataset.gisPopupAction || context.dataset.action || '';
      const householdId = context.dataset.householdId || '';
      return runPopupAction(action, popupRowById(householdId), context.event);
    });
  }

  function dispatchPopupAction(action, row, event) {
    const actions = window.TenantAppPlatform && window.TenantAppPlatform.actions;
    if (actions && typeof actions.dispatch === 'function') {
      const target = popupActionElement(event);
      return actions.dispatch('gis.popup.action', {
        event,
        target,
        dataset: Object.assign({}, target?.dataset || {}, { gisPopupAction: action })
      });
    }
    return runPopupAction(action, row, event);
  }

  function bindPopupDelegation() {
    registerPopupActions();
    if (document.__TenantAppGisPopupDelegationBound) return;
    document.__TenantAppGisPopupDelegationBound = true;
    document.addEventListener('click', event => {
      const button = event.target && event.target.closest ? event.target.closest('.leaflet-popup [data-gis-popup-action]') : null;
      if (!button || button.__TenantAppPopupActionBound) return;
      const householdId = button.getAttribute('data-household-id') || '';
      dispatchPopupAction(button.dataset.gisPopupAction, popupRowById(householdId), event);
    });
  }

  function prepareDirectionsAction(el, row) {
    const routeButton = el.querySelector('[data-gis-popup-action="route"]');
    if (!routeButton) return;
    const url = googleMapsDirectionsUrl(row);
    if (!url) {
      const message = document.createElement('div');
      message.className = 'gis-popup-no-directions';
      message.textContent = 'Chưa có tọa độ GPS để dẫn đường.';
      routeButton.replaceWith(message);
      return;
    }
    routeButton.innerHTML = '<i class="fa-brands fa-google"></i> Chỉ đường bằng Google Maps';
    routeButton.setAttribute('data-google-maps-url', url);
    routeButton.setAttribute('aria-label', 'Chỉ đường bằng Google Maps');
  }

  function bindPopupActions(popup, row) {
    if (!popup || typeof popup.getElement !== 'function') return;
    const el = popup.getElement();
    if (!el) return;
    prepareDirectionsAction(el, row);
    el.querySelectorAll('[data-gis-popup-action]').forEach(button => {
      if (button.__TenantAppPopupActionBound) return;
      button.__TenantAppPopupActionBound = true;
      button.style.pointerEvents = 'auto';
      button.style.touchAction = 'manipulation';
      ['touchstart', 'pointerdown', 'pointerup'].forEach(type => {
        button.addEventListener(type, event => stopNativeEvent(event, false), { passive: false });
      });
      button.addEventListener('touchend', event => {
        button.__TenantAppLastTouchActionAt = Date.now();
        dispatchPopupAction(button.dataset.gisPopupAction, row, event);
      }, { passive: false });
      button.addEventListener('click', event => {
        if (button.__TenantAppLastTouchActionAt && Date.now() - button.__TenantAppLastTouchActionAt < 700) {
          stopNativeEvent(event, true);
          return;
        }
        dispatchPopupAction(button.dataset.gisPopupAction, row, event);
      });
    });
  }

  function bindHouseholdPopup(marker, row) {
    row = normalizeHouseholdRow(row) || {};
    const rowId = normalizeHouseholdId(row);
    const popup = L.popup({ closeButton: true, autoClose: true, closeOnClick: false, bubblingMouseEvents: false, autoPan: !isTouchViewport(), keepInView: !isTouchViewport() }).setContent(popupHtml(row));
    popup.on('add', () => {
      protectPopupElement(popup);
      bindPopupActions(popup, row);
    });
    marker.bindPopup(popup);
    marker.on('click', event => {
      markPopupInteraction(rowId);
      gisDebugTrace('marker click', { rowId });
      state.lastMarkerTouchAt = Date.now();
      stopLeafletPropagation(event);
      closeOpenHouseholdPopup(rowId);
      state.openPopupId = rowId;
      marker.openPopup();
      activateMarker(marker, row);
    });
    marker.on('popupopen', event => {
      markPopupInteraction(rowId);
      state.openPopupId = rowId;
      disableMapDraggingForPopup();
      window.TenantAppGisEnsureHouseholdMarkerLayerVisible && window.TenantAppGisEnsureHouseholdMarkerLayerVisible();
      protectPopupElement(event && event.popup ? event.popup : marker.getPopup && marker.getPopup());
      bindPopupActions(event && event.popup ? event.popup : marker.getPopup && marker.getPopup(), row);
      activateMarker(marker, row);
    });
    marker.on('popupclose', () => {
      console.trace('popupclose');
      if (state.renderingMarkers || inPopupInteractionWindow()) return;
      if (state.openPopupId !== rowId) return;
      state.openPopupId = '';
      restoreMapDraggingAfterPopup();
    });
    ['touchstart', 'touchend', 'pointerdown', 'pointerup'].forEach(type => {
      marker.on(type, event => {
        markPopupInteraction(rowId);
        gisDebugTrace('marker ' + type, { rowId });
        state.lastMarkerTouchAt = Date.now();
        stopLeafletPropagation(event);
      });
    });
  }

  function activateMarker(marker, row) {
    state.activeMarkerId = normalizeHouseholdId(row);
    state.markers.forEach(item => {
      const element = item.getElement && item.getElement();
      if (element) element.classList.remove('is-active');
    });
    const element = marker.getElement && marker.getElement();
    if (element) element.classList.add('is-active');
  }

  function gpsText(row) {
    row = row || {};
    if (row.latitude == null || row.longitude == null) return 'Chưa có GPS';
    return Number(row.latitude).toFixed(6) + ', ' + Number(row.longitude).toFixed(6);
  }

  function popupImageHtml(row) {
    row = row || {};
    const url = row.__thumbnailObjectUrl || '';
    if (url) return '<img src="' + escapeHtml(url) + '" alt="Ảnh hộ" loading="lazy">';
    return '<div class="gis-household-popup-photo-empty"><i class="fa-solid fa-house-chimney"></i></div>';
  }


  function businessPopupRows(row) {
    const activities = Array.isArray(row?.business_activities) ? row.business_activities : [];
    if (activities.length) {
      return '<dt>Hoạt động kinh tế</dt><dd><ul class="mb-0 ps-3">' + activities.map(item => {
        const title = item.business_name || item.sector || 'Chưa đặt tên';
        const meta = [item.business_type_label, item.sector, item.owner_name, item.phone].filter(Boolean).join(' - ');
        return '<li><strong>' + escapeHtml(title) + '</strong>' + (meta ? '<br><small>' + escapeHtml(meta) + '</small>' : '') + '</li>';
      }).join('') + '</ul></dd>';
    }
    if (!row || !row.business_name) return '';
    return '<dt>Hoạt động kinh tế</dt><dd>' + escapeHtml(row.business_name || '') + '</dd>';
  }
  function popupHtml(row) {
    row = normalizeHouseholdRow(row) || {};
    const phone = String(row.phone || '').trim();
    const householdId = escapeHtml(normalizeHouseholdId(row));
    return '<div class="gis-household-popup gis-leaflet-popup">' +
      '<div class="gis-leaflet-popup-head"><div class="gis-leaflet-popup-photo" data-gis-popup-photo="' + Number(row.thumbnail_file_id || 0) + '">' + popupImageHtml(row) + '</div>' +
      '<div><h4>' + escapeHtml(row.household_code || 'Hộ gia đình') + '</h4><p>' + escapeHtml(row.head_citizen_name || 'Chưa có chủ hộ') + '</p><span>' + escapeHtml(row.household_type || 'Hộ bình thường') + '</span></div></div>' +
      '<dl>' +
        '<dt>Mã hộ</dt><dd>' + escapeHtml(row.household_code) + '</dd>' +
        '<dt>Chủ hộ</dt><dd>' + escapeHtml(row.head_citizen_name) + '</dd>' +
        '<dt>Địa chỉ</dt><dd>' + escapeHtml(row.address) + '</dd>' +
        '<dt>Số nhân khẩu</dt><dd>' + Number(row.total_members || 0).toLocaleString('vi-VN') + '</dd>' +
        '<dt>Đang cư trú</dt><dd>' + Number(row.at_home_count || 0).toLocaleString('vi-VN') + '</dd>' +
        '<dt>GPS</dt><dd>' + escapeHtml(gpsText(row)) + '</dd>' +
        businessPopupRows(row) +
      '</dl>' +
      '<div class="gis-leaflet-popup-actions">' +
        '<button class="btn btn-sm btn-primary" type="button" data-gis-popup-action="open" data-household-id="' + householdId + '"><i class="fa-solid fa-folder-open"></i> Hồ sơ số</button>' +
        '<button class="btn btn-sm btn-success" type="button" data-gis-popup-action="route" data-household-id="' + householdId + '"><i class="fa-solid fa-route"></i> Chỉ đường</button>' +
        '<button class="btn btn-sm btn-outline-secondary" type="button" data-gis-popup-action="gallery" data-household-id="' + householdId + '"><i class="fa-solid fa-images"></i> Xem ảnh</button>' +
        (phone ? '<a class="btn btn-sm btn-outline-primary" href="tel:' + escapeHtml(phone) + '" data-gis-popup-action="phone" data-household-id="' + householdId + '" data-phone="' + escapeHtml(phone) + '"><i class="fa-solid fa-phone"></i> Gọi điện</a>' : '') +
        (can('gis', 'update') ? '<button class="btn btn-sm btn-outline-success" type="button" data-gis-popup-action="relocate" data-household-id="' + householdId + '"><i class="fa-solid fa-location-crosshairs"></i> GPS</button>' : '') +
      '</div>' +
    '</div>';
  }

  function markerParams(search) {
    const params = new URLSearchParams();
    if (search) {
      params.set('q', search);
      return params;
    }
    const m = map();
    if (!m || !m.getBounds) return params;
    const bounds = m.getBounds();
    params.set('north', bounds.getNorth());
    params.set('south', bounds.getSouth());
    params.set('east', bounds.getEast());
    params.set('west', bounds.getWest());
    return params;
  }

  function markerClusterOptions() {
    const m = map();
    const maxZoom = Number(m && typeof m.getMaxZoom === 'function' ? m.getMaxZoom() : m?.options?.maxZoom);
    const bottomZoom = Number.isFinite(maxZoom) ? maxZoom : 20;
    return {
      disableClusteringAtZoom: Math.max(0, bottomZoom - 1),
      chunkedLoading: true,
      animate: true,
      animateAddingMarkers: true,
      showCoverageOnHover: false,
      zoomToBoundsOnClick: true,
      removeOutsideVisibleBounds: true,
      singleMarkerMode: false,
      spiderfyOnMaxZoom: true,
      spiderfyDistanceMultiplier: 1.8,
      maxClusterRadius: zoom => Number(zoom) >= bottomZoom - 1 ? 0 : 46
    };
  }

  function refreshMarkerClusters() {
    gisDebugTrace('cluster.refreshClusters()/refreshMarkerClusters()');
    if (state.openPopupId || inPopupInteractionWindow()) return;
    if (state.layer && typeof state.layer.refreshClusters === 'function') state.layer.refreshClusters();
  }

  function createHouseholdMarkerLayer() {
    return window.L && L.markerClusterGroup
      ? L.markerClusterGroup(markerClusterOptions())
      : L.layerGroup();
  }

  function locatedRowsFromResponse(rows) {
    return (rows || []).map(normalizeHouseholdRow).filter(row => row && row.latitude != null && row.longitude != null);
  }

  function renderLocatedMarkers(rows) {
    gisDebugTrace('renderMarkers/renderLocatedMarkers()', { rowCount: (rows || []).length });
    if (!state.layer || state.openPopupId || inPopupInteractionWindow()) return;
    const nextMarkers = [];
    state.markers.clear();
    rows.forEach(row => {
      const marker = L.marker([row.latitude, row.longitude], { icon: markerIcon(false, row.__thumbnailObjectUrl || ''), title: row.head_citizen_name || row.household_code, bubblingMouseEvents: false });
      marker.__TenantAppHouseholdRow = row;
      bindHouseholdPopup(marker, row);
      nextMarkers.push(marker);
      state.markers.set(normalizeHouseholdId(row), marker);
      hydrateMarkerThumbnail(marker, row);
    });
    gisDebugTrace('cluster.clearLayers()', { nextMarkerCount: nextMarkers.length });
    state.layer.clearLayers();
    if (typeof state.layer.addLayers === 'function') { gisDebugTrace('cluster.addLayers()', { nextMarkerCount: nextMarkers.length }); state.layer.addLayers(nextMarkers); }
    else nextMarkers.forEach(marker => marker.addTo(state.layer));
    refreshMarkerClusters();
  }

  function restoreMarkersIfMissing() {
    gisDebugTrace('refreshMarkers/restoreMarkersIfMissing()');
    const m = map();
    if (!m || !window.L || !state.layer || !isTouchViewport() || !state.lastLocatedRows.length) return;
    if (typeof m.hasLayer === 'function' && !m.hasLayer(state.layer)) state.layer.addTo(m);
    const layerHasMarkers = typeof state.layer.getLayers === 'function' ? state.layer.getLayers().length > 0 : state.markers.size > 0;
    if (state.markers.size > 0 && layerHasMarkers) return;
    renderLocatedMarkers(state.lastLocatedRows);
    document.dispatchEvent(new CustomEvent('tenant:gis-markers-loaded', { detail: { rows: state.lastRows, layer: state.layer, restored: true } }));
  }

  async function loadHouseholdMarkers(search, options) {
    gisDebugTrace('loadMarkers/loadHouseholdMarkers()', { search: search || '', force: Boolean(options && options.force) });
    // Marker rendering is owned by the main GIS marker cluster manager. Keep this
    // legacy entrypoint as a delegate so older integrations cannot create a
    // second MarkerClusterGroup.
    return refreshMainGisHouseholdMarkers(Boolean(options && options.force));
    if (!isAuthenticated()) return;
    if (shouldDeferMarkerReload(search, options)) return;
    const m = map();
    if (!m || !window.L || state.loading) return;
    state.loading = true;
    state.renderingMarkers = true;
    try {
      if (!state.layer) {
        await ensureMarkerCluster();
        state.layer = createHouseholdMarkerLayer();
        state.layer.addTo(m);
      }
      const popupIdBeforeRender = state.openPopupId;
      const markerUrl = '/api/gis/households?' + markerParams(search || '').toString();
      gisDebugTrace('GET /api/gis/households helper', { url: markerUrl });
      const data = await request(markerUrl);
      const popupOpenedDuringRequest = !popupIdBeforeRender && state.openPopupId && !search && !(options && options.force);
      if (popupOpenedDuringRequest) {
        document.dispatchEvent(new CustomEvent('tenant:gis-markers-loaded', { detail: { rows: state.lastRows, layer: state.layer, keptExisting: true, skippedStaleReload: true } }));
        return;
      }
      const rows = data.items || [];
      const locatedRows = locatedRowsFromResponse(rows);
      const keepExistingMarkers = !search && !(options && options.force) && locatedRows.length === 0 && state.markers.size > 0;
      if (keepExistingMarkers) {
        document.dispatchEvent(new CustomEvent('tenant:gis-markers-loaded', { detail: { rows: state.lastRows, layer: state.layer, keptExisting: true } }));
        return;
      }
      state.openPopupId = popupIdBeforeRender;
      if (locatedRows.length > 0) state.lastLocatedRows = locatedRows;
      renderLocatedMarkers(locatedRows);
      state.lastRows = rows;
      document.dispatchEvent(new CustomEvent('tenant:gis-markers-loaded', { detail: { rows: state.lastRows, layer: state.layer } }));
      if (search && state.markers.size) {
        const first = state.markers.values().next().value;
        const firstId = String((first.__TenantAppHouseholdRow || {}).id || '');
        gisDebugTrace('map.setView() search result', { firstId });
        m.setView(first.getLatLng(), Math.max(m.getZoom(), 17));
        closeOpenHouseholdPopup(firstId);
        state.openPopupId = firstId;
        first.openPopup();
      }
    } catch (error) {
      console.warn('GIS household markers failed', error);
    } finally {
      state.renderingMarkers = false;
      state.loading = false;
    }
  }

  function bindGisMapHooks() {
    return;
  }

  window.TenantAppGisHasOpenHouseholdPopup = function () {
    return Boolean(state.openPopupId || window.App?.gis?.openPopupId);
  };

  window.TenantAppGisEnsureHouseholdMarkerLayerVisible = function () {
    const m = map();
    const layer = window.App?.gis?.markerGroup || null;
    if (!m || !layer) return false;
    if (typeof m.hasLayer === 'function' && !m.hasLayer(layer)) layer.addTo(m);
    return true;
  };

  window.TenantAppGisGetHouseholdMarkerRow = function (id) {
    const cached = window.App?.gis?.markerCache?.get(String(id || ''));
    if (cached?.data) return cached.data;
    const marker = state.markers.get(String(id || ''));
    return marker ? marker.__TenantAppHouseholdRow || null : null;
  };

  window.TenantAppGisFocusHouseholdMarker = function (row) {
    const m = map();
    if (!m || !row) return false;
    const id = normalizeHouseholdId(row);
    const mainFocus = window.App?.gis?.manager?.markers?.focus;
    if (typeof mainFocus === 'function' && id) {
      mainFocus(id);
      return Boolean(window.App?.gis?.markerCache?.get(id)?.marker);
    }
    const marker = id ? window.App?.gis?.markerCache?.get(id)?.marker : null;
    if (!marker) return false;
    state.activeMarkerId = id;
    activateMarker(marker, row || { id });
    gisDebugTrace('map.setView() focus household marker', { id });
    m.setView(marker.getLatLng(), Math.max(m.getZoom(), 17), { animate: true });
    closeOpenHouseholdPopup(id);
    state.openPopupId = id;
    marker.openPopup();
    return true;
  };

  window.TenantAppGisOpenHousehold = function (id) { openHouseholdTab(id, 'files'); };
  window.TenantAppGisOpenHouseholdGallery = function (id) { openHouseholdTab(id, 'gallery'); };
  window.TenantAppGisDirectionsUrl = function (row) { return googleMapsDirectionsUrl(normalizeHouseholdRow(row)); };
  window.TenantAppGisOpenDirectionsForRow = function (row) { openGoogleMapsDirections(normalizeHouseholdRow(row)); };
  if (typeof window.TenantAppGisRouteToHousehold !== 'function') {
    window.TenantAppGisRouteToHousehold = function (id) { openGoogleMapsDirections(popupRowById(id)); };
    window.TenantAppGisRouteToHousehold.__TenantAppFallback = true;
  }
  window.TenantAppGisEditHousehold = function (id) {
    if (typeof window.openHouseholdForm === 'function') window.openHouseholdForm(id);
  };
  window.TenantAppGisRelocateHousehold = function (id, triggerButton) { useGps(id, triggerButton); };
  async function refreshMainGisHouseholdMarkers(force) {
    const loader = window.App?.gis?.manager?.markers?.loadViewport;
    if (typeof loader === 'function') return loader(Boolean(force));
    if (typeof window.loadGisMap === 'function') return window.loadGisMap();
    return null;
  }
  window.TenantAppLoadGisHouseholdMarkers = function (search, options) {
    return refreshMainGisHouseholdMarkers(Boolean(options && options.force));
  };

  function start() {
    ensureLocationFields();
    wrapHouseholdForm();
    bindLocationButtons();
    bindPopupDelegation();
    // Household location helpers stay active, but marker loading is owned by the main Leaflet GIS module.

  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
  else start();
})();
