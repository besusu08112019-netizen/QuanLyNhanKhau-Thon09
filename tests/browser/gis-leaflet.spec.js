const { useDeviceLayout } = require('../helpers/playwright-device-layout');
const { test, expect } = require('@playwright/test');

const loginConfig = {
  ok: true,
  data: {
    settings: { systemName: 'Test', hamletName: 'Hamlet 09', communeName: 'Xa mau', version: 'v2' },
    metrics: {}
  }
};

const area = {
  id: 11,
  name: 'Khu A',
  area_code: 'A',
  color: '#2563eb',
  note: 'old',
  geometry: {
    type: 'Polygon',
    coordinates: [[
      [105.97, 20.25],
      [105.97, 20.26],
      [105.98, 20.26],
      [105.97, 20.25]
    ]]
  },
  stats: { households: 1, citizens: 3, area_m2: 1200 }
};

const marker = {
  id: 7,
  household_code: 'HK001',
  head_citizen_name: 'Nguyen Van A',
  latitude: 20.255,
  longitude: 105.976,
  located: 1,
  location_accuracy: 8,
  location_source: 'GPS',
  thumbnail_file_id: 44
};

const detail = {
  household: {
    id: 7,
    household_code: 'HK001',
    head_citizen_name: 'Nguyen Van A',
    address: 'Thon mau',
    phone: '0900000000',
    total_members: 3,
    at_home_count: 2,
    away_count: 1,
    latitude: 20.255,
    longitude: 105.976,
    location_accuracy: 8,
    temporary_count: 1,
    thumbnail_file_id: 44,
    photo_file_id: 44,
    thumbnail_url: '/api/files/44/preview'
  },
  members: [{ full_name: 'Nguyen Van A', relationship: 'Chu ho' }],
  business: [{ business_name: 'Cua hang vat tu', economic_type: 'Thuong mai', sector: 'Ban le' }],
  livestock: [{ animal_type: 'Ga', breed: 'Ri', quantity: 30 }],
  vehicles: [],
  contributions: [],
  timeline: [{ message: 'Cap nhat GPS', created_at: '2026-07-09' }]
};

const publicAssetFeature = {
  id: 31,
  asset_code: 'CT001',
  asset_name: 'Nhà văn hóa thôn',
  type_name: 'Công trình công cộng',
  category: 'Văn hóa',
  area_code: 'A',
  latitude: 20.256,
  longitude: 105.977,
  status: 'ACTIVE'
};

function leafletStub() {
  return `
    (function(){
      function evented(target){
        target._events = {};
        target.on = function(names, cb){ String(names).split(/\\s+/).forEach(name => { (this._events[name] ||= []).push(cb); }); return this; };
        target.once = target.on;
        target.fire = function(name, payload){ (this._events[name] || []).forEach(cb => cb(payload || {})); return this; };
        return target;
      }
      function layerGroup(opts){
        const group = evented({ layers: new Set(), options: opts || {}, refreshCount: 0 });
        group.addTo = function(map){ this.map = map; this._map = map; map && map.addLayer && map.addLayer(this); this.fire('add', { target: this }); return this; };
        group.addLayer = function(layer){ this.layers.add(layer); layer._parent = this; return this; };
        group.addLayers = function(layers){ (layers || []).forEach(layer => this.addLayer(layer)); return this; };
        group.removeLayer = function(layer){ this.layers.delete(layer); return this; };
        group.clearLayers = function(){ this.layers.clear(); return this; };
        group.hasLayer = function(layer){ return this.layers.has(layer); };
        group.getLayers = function(){ return Array.from(this.layers); };
        group.refreshClusters = function(){ this.refreshCount += 1; return this; };
        return group;
      }
      function makePopup(opts){
        const popup = evented({ options: opts || {}, content: '', element: null });
        popup.setContent = function(html){ this.content = html; return this; };
        popup.getElement = function(){ return this.element || document.querySelector('[data-test-popup]'); };
        return popup;
      }
      function makeMarker(latlng, opts){
        const marker = evented({ latlng: Array.isArray(latlng) ? { lat: latlng[0], lng: latlng[1] } : latlng, options: opts || {}, opts: opts || {}, popup: '', opened: false });
        marker.bindPopup = function(html){ this.popup = html; return this; };
        marker.getPopup = function(){ return this.popup; };
        marker.setPopupContent = function(html){ if (this.popup && typeof this.popup.setContent === 'function') this.popup.setContent(html); else this.popup = html; if (this.opened) this.openPopup(); return this; };
        marker.openPopup = function(){ this.opened = true; let el = document.querySelector('[data-test-popup]'); if (!el) { el = document.createElement('div'); el.setAttribute('data-test-popup', '1'); document.body.appendChild(el); } const html = this.popup && typeof this.popup.setContent === 'function' ? this.popup.content : this.popup; el.innerHTML = html || ''; if (this.popup && typeof this.popup.getElement === 'function') this.popup.element = el; this.fire('popupopen', { popup: this.popup }); return this; };
        marker.closePopup = function(){ this.opened = false; this.fire('popupclose', { popup: this.popup }); return this; };
        marker.isPopupOpen = function(){ return this.opened; };
        marker.getLatLng = function(){ return this.latlng; };
        marker.setLatLng = function(v){ this.latlng = Array.isArray(v) ? { lat: v[0], lng: v[1] } : v; return this; };
        marker.addTo = function(group){ group && group.addLayer && group.addLayer(this); return this; };
        marker.remove = function(){ this._parent && this._parent.removeLayer(this); return this; };
        marker.getElement = function(){ if (!this.el) this.el = document.createElement('div'); return this.el; };
        marker.setIcon = function(icon){ this.icon = icon; this.options.icon = icon; return this; };
        return marker;
      }
      function makeMap(id, opts){
        const el = typeof id === 'string' ? document.getElementById(id) : id;
        if (el) el.classList.add('leaflet-container');
        const map = evented({ el, options: opts || {}, zoom: 14, center: { lat: 20.2506, lng: 105.9748 }, layers: new Set(), panes: new Map() });
        map.setView = function(center, zoom){ if (center) this.center = Array.isArray(center) ? { lat: center[0], lng: center[1] } : center; if (zoom) this.zoom = zoom; return this; };
        map.getZoom = function(){ return this.zoom; };
        map.getMaxZoom = function(){ return this.options && this.options.maxZoom ? this.options.maxZoom : 20; };
        map.getSize = function(){ return { x: 1200, y: 800 }; };
        map.createPane = function(name){ const pane = document.createElement('div'); pane.className = 'leaflet-pane ' + name; pane.dataset.pane = name; this.panes.set(name, pane); this.el && this.el.appendChild(pane); return pane; };
        map.getPane = function(name){ return this.panes.get(name) || null; };
        map.getBounds = function(){ const b = { getSouth: () => 20.20, getWest: () => 105.90, getNorth: () => 20.30, getEast: () => 106.00 }; b.pad = function(){ return b; }; return b; };
        map.addLayer = function(layer){ this.layers.add(layer); return this; };
        map.removeLayer = function(layer){ this.layers.delete(layer); return this; };
        map.hasLayer = function(layer){ return this.layers.has(layer); };
        map.fitBounds = function(bounds, options){ this.lastFitBounds = { bounds, options: options || {} }; return this; };
        map.invalidateSize = function(){ return this; };
        map.addControl = function(){ return this; };
        map.panTo = function(center){ this.center = Array.isArray(center) ? { lat: center[0], lng: center[1] } : center; return this; };
        map.closePopup = function(){ return this; };
        return map;
      }
      function tileLayer(url, opts){ return { url, opts: opts || {}, events: {}, on(name, cb){ this.events[name] = cb; return this; }, addTo(map){ this.map = map; map && map.addLayer && map.addLayer(this); return this; } }; }
      function imageOverlay(url, bounds, opts){ const overlay = evented({ url, bounds, opts: opts || {} }); overlay.addTo = function(group){ group && group.addLayer && group.addLayer(this); setTimeout(() => this.fire('load'), 0); return this; }; return overlay; }
      function svg(opts){ return { opts: opts || {}, addTo(map){ this.map = map; this._container = document.createElementNS('http://www.w3.org/2000/svg', 'svg'); const pane = map?.getPane?.(this.opts.pane || 'overlayPane'); if (pane) pane.appendChild(this._container); map && map.addLayer && map.addLayer(this); return this; } }; }
      function polygon(points, opts){ const p = makeMarker(points && points[0] ? points[0] : [0,0], opts); p.points = points || []; p.style = { ...(opts || {}) }; p._path = document.createElementNS('http://www.w3.org/2000/svg', 'path'); p.bindTooltip = function(){ return this; }; p.getLatLngs = function(){ return [this.points.map(pt => Array.isArray(pt) ? { lat: pt[0], lng: pt[1] } : pt)]; }; p.setStyle = function(style){ this.style = { ...this.style, ...(style || {}) }; return this; }; p.bringToFront = function(){ this.front = true; return this; }; p.toGeoJSON = function(){ return { type: 'Feature', geometry: { type: 'Polygon', coordinates: [this.points.map(pt => Array.isArray(pt) ? [pt[1], pt[0]] : [pt.lng, pt.lat])] } }; }; p.editing = { enabled: false, enable(){ this.enabled = true; } }; return p; }
      function circle(latlng, opts){ const c = makeMarker(latlng, opts); c.setRadius = function(radius){ this.radius = radius; return this; }; return c; }
      function divIcon(opts){ return Object.assign({ createIcon(){ return document.createElement('div'); }, createShadow(){ return null; } }, opts || {}); }
      function DrawControl(){ }
      function DrawPolygon(map, opts){ this.map = map; this.opts = opts; }
      DrawPolygon.prototype.enable = function(){ return this; };
      function markerClusterGroup(opts){
        window.__markerClusterGroupCreated = (window.__markerClusterGroupCreated || 0) + 1;
        const group = layerGroup(opts);
        group.__isMarkerClusterGroup = true;
        const baseAddLayers = group.addLayers;
        group.addLayers = function(layers){
          window.__lastClusterAddLayerPositions = (layers || []).map(layer => layer.getLatLng && layer.getLatLng());
          return baseAddLayers.call(this, layers);
        };
        return group;
      }
      window.L = { map: makeMap, tileLayer, imageOverlay, svg, featureGroup: layerGroup, layerGroup, markerClusterGroup, popup: makePopup, marker: makeMarker, circle, polygon, divIcon, Control: { Draw: DrawControl }, Draw: { Polygon: DrawPolygon, Event: { CREATED: 'draw:created', EDITED: 'draw:edited' } }, DomEvent: { disableClickPropagation(){}, disableScrollPropagation(){}, stopPropagation(){} } };
    })();
  `;
}

async function boot(page, apiLog) {
  const savedGps = { latitude: detail.household.latitude, longitude: detail.household.longitude, accuracy: detail.household.location_accuracy };
  await page.addInitScript({ content: leafletStub() });
  await page.addInitScript(() => {
    const user = { id: 1, email: 'admin@example.test', displayName: 'Admin Test', role: 'SUPER_ADMIN', status: 'ACTIVE' };
    localStorage.setItem(tenantStorageKey('token'), 'test-token');
    localStorage.setItem(tenantStorageKey('csrf'), 'test-csrf');
    localStorage.setItem(tenantStorageKey('user'), JSON.stringify(user));
    localStorage.setItem(tenantStorageKey('screen'), 'gis');
  });
  await page.addInitScript(() => {
    Object.defineProperty(navigator, 'geolocation', {
      configurable: true,
      value: {
        watchPosition(success, error, options) {
          window.__gpsWatchOptions = options;
          const samples = [32.6, 18.2, 9.4, 4.8];
          samples.forEach((accuracy, index) => setTimeout(() => success({ coords: { latitude: 20.2551 + index * 0.000001, longitude: 105.9761 + index * 0.000001, accuracy } }), 20 + index * 25));
          return 101;
        },
        getCurrentPosition(success, error, options) {
          window.__gpsCurrentPositionOptions = options;
          window.__gpsCurrentPositionCount = (window.__gpsCurrentPositionCount || 0) + 1;
          setTimeout(() => success({ coords: { latitude: 20.2565, longitude: 105.9775, accuracy: 7.4 } }), 20);
          return 202;
        },
        clearWatch(id) { window.__gpsCleared = id; }
      }
    });
  });
  await page.route('https://cdn.jsdelivr.net/npm/leaflet**', route => route.fulfill({ contentType: route.request().url().endsWith('.css') ? 'text/css' : 'application/javascript', body: '' }));
  await page.route('**/api/**', async (route) => {
    const request = route.request();
    const url = new URL(request.url());
    const method = request.method();
    const payload = (data) => route.fulfill({ contentType: 'application/json', body: JSON.stringify({ ok: true, success: true, data }) });
    if (url.pathname === '/api/public/login-config') return payload(loginConfig.data);
    if (url.pathname === '/api/auth/me') return payload({ id: 1, email: 'admin@example.test', displayName: 'Admin Test', role: 'SUPER_ADMIN', status: 'ACTIVE' });
    if (url.pathname === '/api/dashboard/summary') return payload({ metrics: {}, charts: {} });
    if (url.pathname === '/api/gis/areas' && method === 'GET') { apiLog.push({ method, path: url.pathname }); return payload({ areas: [area], summary: { households: 1, located: 1, unlocated: 0 } }); }
    if (url.pathname === '/api/gis/areas' && method === 'POST') { const body = request.postDataJSON(); apiLog.push({ method, path: url.pathname, body }); return payload({ id: 22, ...body, area_code: body.area_code || 'KV-02', stats: { households: 0, citizens: 0 } }); }
    if (url.pathname.startsWith('/api/gis/areas/') && method === 'PUT') { const body = request.postDataJSON(); apiLog.push({ method, path: url.pathname, body }); return payload({ id: Number(url.pathname.split('/').pop()), ...body, stats: { households: 0, citizens: 0 } }); }
    if (url.pathname === '/api/gis/households' && method === 'GET') { apiLog.push({ method, path: url.pathname, query: Object.fromEntries(url.searchParams.entries()) }); return payload({ items: [marker], summary: { households: 1, located: 1, unlocated: 0 } }); }
    if (url.pathname === '/api/gis/households/7/detail' && method === 'GET') { apiLog.push({ method, path: url.pathname }); return payload({ ...detail, household: { ...detail.household, latitude: savedGps.latitude, longitude: savedGps.longitude, location_accuracy: savedGps.accuracy } }); }
    if (url.pathname === '/api/profiles/household/7' && method === 'GET') { apiLog.push({ method, path: url.pathname }); return payload({ type: 'household', profile: detail.household, members: detail.members, files: [], notes: [], timeline: [], logs: [], sections: {} }); }
    if (url.pathname === '/api/households/7' && method === 'GET') { apiLog.push({ method, path: url.pathname }); return payload(detail.household); }
    if (url.pathname === '/api/persons' && method === 'GET') { apiLog.push({ method, path: url.pathname, query: Object.fromEntries(url.searchParams.entries()) }); return payload({ items: detail.members }); }
    if (url.pathname === '/api/household-business/household/7' && method === 'GET') { apiLog.push({ method, path: url.pathname }); return payload({ items: detail.business }); }
    if (url.pathname === '/api/files/44/preview' && method === 'GET') return route.fulfill({ status: 200, contentType: 'image/png', body: Buffer.from('iVBORw0KGgo=', 'base64') });
    if (url.pathname === '/api/gis/households/7/location' && method === 'PUT') { const body = request.postDataJSON(); savedGps.latitude = body.latitude; savedGps.longitude = body.longitude; savedGps.accuracy = body.accuracy; apiLog.push({ method, path: url.pathname, body }); return payload({ id: 7, latitude: savedGps.latitude, longitude: savedGps.longitude, location_accuracy: savedGps.accuracy }); }
    if (url.pathname === '/api/public-assets/gis' && method === 'GET') { apiLog.push({ method, path: url.pathname }); return payload({ items: [publicAssetFeature] }); }
    if (url.pathname === '/api/houses/gis' && method === 'GET') { apiLog.push({ method, path: url.pathname }); return payload({ items: [] }); }
    if (url.pathname === '/api/agriculture/gis' && method === 'GET') { apiLog.push({ method, path: url.pathname }); return payload({ items: [] }); }
    if (url.pathname === '/api/household-business' && method === 'GET') { apiLog.push({ method, path: url.pathname }); return payload({ items: [] }); }
    if (url.pathname === '/api/livestock' && method === 'GET') { apiLog.push({ method, path: url.pathname }); return payload({ items: [] }); }
    return payload({});
  });
  await page.goto('/', { waitUntil: 'domcontentloaded' });
  await page.waitForFunction(() => typeof window.loadGisMap === 'function');
  await page.evaluate(() => {
    const user = { id: 1, email: 'admin@example.test', displayName: 'Admin Test', role: 'SUPER_ADMIN', status: 'ACTIVE' };
    App.token = 'test-token';
    App.csrfToken = 'test-csrf';
    App.user = user;
    window.App = App;
    window.__TenantAppSessionExpired = false;
    localStorage.setItem(tenantStorageKey('token'), 'test-token');
    localStorage.setItem(tenantStorageKey('csrf'), 'test-csrf');
    localStorage.setItem(tenantStorageKey('user'), JSON.stringify(user));
    window.showApp();
    window.TenantAppNavigationController?.navigate('gis');
    return window.loadGisMap();
  });
  await page.waitForFunction(() => Boolean(window.App?.gis?.markerCache?.get('7')?.marker));
}

test('leaflet GIS keeps drawn polygon visible after draw created', async ({ page }) => {
  const apiLog = [];
  await boot(page, apiLog);
  await page.evaluate(() => window.startGisDraw(false));
  const result = await page.evaluate(() => {
    const drawShapeOptions = window.App.gis.activeDrawHandler?.opts?.shapeOptions || {};
    const layer = window.L.polygon([[20.251, 105.971], [20.252, 105.972], [20.253, 105.971]]);
    window.App.gis.map.fire(window.L.Draw.Event.CREATED, { layer });
    return {
      isDrawn: window.App.gis.drawnLayer === layer,
      inGroup: window.App.gis.layerGroup.hasLayer(layer),
      saveDisabled: document.querySelector('#gisSaveBtn')?.disabled,
      dirty: window.App.gis.areaDirty,
      style: layer.style,
      drawRendererPane: drawShapeOptions.renderer?.opts?.pane || null,
      editingEnabled: Boolean(layer.editing?.enabled)
    };
  });
  expect(result.isDrawn).toBe(true);
  expect(result.inGroup).toBe(true);
  expect(result.saveDisabled).toBe(false);
  expect(result.dirty).toBe(true);
  expect(result.style).toMatchObject({ color: '#0f8a4b', fillColor: '#0f8a4b', weight: 3 });
  expect(result.style.fillOpacity).toBeCloseTo(0.35);
  expect(result.drawRendererPane).toBe('gisAreaPane');
  expect(result.editingEnabled).toBe(true);
});

test('leaflet GIS creates an additional management area instead of overwriting the selected area', async ({ page }) => {
  const apiLog = [];
  await boot(page, apiLog);
  await page.locator('#gisAreaList .gis-area-item').first().click();
  await expect(page.locator('#gisAreaId')).toHaveValue('11');

  await page.locator('#gisDrawBtn').click();
  await expect(page.locator('#gisAreaId')).toHaveValue('');
  await expect(page.locator('#gisAreaCode')).toHaveValue('KV-02');
  await page.locator('#gisAreaName').fill('Khu quản lý 2');
  const result = await page.evaluate(() => {
    const layer = window.L.polygon([[20.251, 105.971], [20.252, 105.972], [20.253, 105.971]]);
    window.App.gis.map.fire(window.L.Draw.Event.CREATED, { layer });
    return {
      isNewArea: !document.querySelector('#gisAreaId')?.value,
      saveDisabled: document.querySelector('#gisSaveBtn')?.disabled
    };
  });
  expect(result.isNewArea).toBe(true);
  expect(result.saveDisabled).toBe(false);

  await page.locator('#gisSaveBtn').click();
  await expect.poll(() => apiLog.filter(entry => entry.path === '/api/gis/areas' && entry.method === 'POST').length).toBe(1);
  expect(apiLog.some(entry => entry.method === 'PUT' && entry.path.startsWith('/api/gis/areas/11'))).toBe(false);
  const createRequest = apiLog.find(entry => entry.path === '/api/gis/areas' && entry.method === 'POST');
  expect(createRequest.body.id).toBeUndefined();
  expect(createRequest.body.area_code).toBe('KV-02');
});

test('leaflet GIS configures Esri World Imagery as a clean tile basemap', async ({ page }) => {
  const apiLog = [];
  await boot(page, apiLog);
  const result = await page.evaluate(() => {
    const select = document.getElementById('gisBaseLayer');
    const map = window.App.gis.map;
    const esri = window.App.gis.tiles.esriWorldImagery;
    const markerCountBefore = window.App.gis.markerCache.size;
    const areaCountBefore = window.App.gis.areaLayerMap.size;
    const zoomBefore = map.getZoom();
    const centerBefore = map.center;
    select.value = 'esriWorldImagery';
    select.dispatchEvent(new Event('change', { bubbles: true }));
    return {
      hasEsriTile: Boolean(esri),
      hasEsriOption: Boolean(select?.querySelector('option[value="esriWorldImagery"]')),
      options: Array.from(select?.options || []).map(option => option.value),
      isActive: window.App.gis.baseLayer === esri,
      baseLayerUrl: window.App.gis.baseLayer?.url || '',
      opts: esri?.opts || esri?.options || {},
      markerCountBefore,
      markerCountAfter: window.App.gis.markerCache.size,
      areaCountBefore,
      areaCountAfter: window.App.gis.areaLayerMap.size,
      zoomBefore,
      zoomAfter: map.getZoom(),
      centerBefore,
      centerAfter: map.center
    };
  });
  expect(result.hasEsriTile).toBe(true);
  expect(result.hasEsriOption).toBe(true);
  expect(result.options).toEqual(['osm', 'hot', 'cartoLight', 'cartoDark', 'esriWorldImagery']);
  expect(result.isActive).toBe(true);
  expect(result.baseLayerUrl === 'data:image/gif;base64,R0lGODlhAQABAAD/ACwAAAAAAQABAAACADs=' || result.baseLayerUrl.includes('services.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}')).toBe(true);
  expect(result.opts.minZoom).toBe(0);
  expect(result.opts.maxZoom).toBe(20);
  expect(result.opts.maxNativeZoom).toBe(19);
  expect(result.opts.detectRetina).toBe(false);
  expect(result.opts.tileSize).toBe(256);
  expect(result.opts.zoomOffset).toBe(0);
  expect(result.opts.updateWhenIdle).toBe(true);
  expect(result.opts.updateWhenZooming).toBe(false);
  expect(result.opts.keepBuffer).toBe(4);
  expect(result.markerCountAfter).toBe(result.markerCountBefore);
  expect(result.areaCountAfter).toBe(result.areaCountBefore);
  expect(result.zoomAfter).toBe(result.zoomBefore);
  expect(result.centerAfter).toEqual(result.centerBefore);
});

test('leaflet GIS renders GeoJSON area polygon and highlights selected area', async ({ page }) => {
  const apiLog = [];
  await boot(page, apiLog);
  const before = await page.evaluate(() => {
    const layer = window.App.gis.areaLayerMap.get('11');
    return { count: window.App.gis.areaLayerMap.size, points: layer?.points?.length || 0, style: layer?.style || null, rendererPane: layer?.style?.renderer?.opts?.pane || null };
  });
  expect(before.count).toBe(1);
  expect(before.points).toBeGreaterThanOrEqual(3);
  expect(before.style.pane).toBe('gisAreaPane');
  expect(before.rendererPane).toBe('gisAreaPane');
  expect(before.style.weight).toBe(3);
  expect(before.style.fillOpacity).toBeCloseTo(0.14);

  await page.evaluate(() => {
    document.querySelector('#gisAreaList .gis-area-item')?.dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true, view: window }));
  });
  const after = await page.evaluate(() => {
    const layer = window.App.gis.areaLayerMap.get('11');
    return { selectedAreaId: window.App.gis.selectedAreaId, front: Boolean(layer?.front), style: layer?.style || null, pathStyle: layer?._path ? { stroke: layer._path.style.stroke, strokeWidth: layer._path.style.strokeWidth, fill: layer._path.style.fill, fillOpacity: layer._path.style.fillOpacity, opacity: layer._path.style.opacity } : null, activeClass: Boolean(layer?._path?.classList.contains('gis-area-polygon-active')) };
  });
  expect(after.selectedAreaId).toBe('11');
  expect(after.front).toBe(true);
  expect(after.style).toMatchObject({ color: '#1976D2', fillColor: '#1976D2', weight: 5, opacity: 1 });
  expect(after.style.fillOpacity).toBeCloseTo(0.34);
  expect(after.style.pane).toBe('gisAreaPane');
});

test('leaflet GIS custom vector panes are not constrained by responsive media CSS', async ({ page }) => {
  const apiLog = [];
  await boot(page, apiLog);
  const result = await page.evaluate(() => {
    const paneSvg = document.querySelector('.gisAreaPane > svg');
    const pane = window.App.gis.map.getPane('gisAreaPane');
    return {
      hasPaneSvg: Boolean(paneSvg),
      paneClass: pane?.className || '',
      maxWidth: paneSvg ? getComputedStyle(paneSvg).maxWidth : null,
      maxHeight: paneSvg ? getComputedStyle(paneSvg).maxHeight : null
    };
  });
  expect(result.hasPaneSvg).toBe(true);
  expect(result.paneClass).toContain('gisAreaPane');
  expect(result.maxWidth).toBe('none');
  expect(result.maxHeight).toBe('none');
});

test('leaflet GIS renders saved area polygons returned as latitude-longitude arrays', async ({ page }) => {
  const apiLog = [];
  await boot(page, apiLog);
  const result = await page.evaluate(() => {
    window.App.gis.polygonManager.render({
      areas: [{
        id: 22,
        name: 'Khu lat lng',
        area_code: 'LL',
        color: '#0f8a4b',
        geometry: [
          [20.250, 105.970],
          [20.252, 105.971],
          [20.251, 105.973],
          [20.250, 105.970]
        ],
        stats: { households: 0, citizens: 0 }
      }]
    }, true);
    const layer = window.App.gis.areaLayerMap.get('22');
    return {
      exists: Boolean(layer),
      inGroup: Boolean(layer && window.App.gis.layerGroup.hasLayer(layer)),
      points: layer?.points || [],
      fitBounds: window.App.gis.map.lastFitBounds
    };
  });
  expect(result.exists).toBe(true);
  expect(result.inGroup).toBe(true);
  expect(result.points.length).toBe(4);
  expect(result.points[0]).toEqual([20.25, 105.97]);
  expect(result.fitBounds.bounds[0]).toEqual([20.25, 105.97]);
});

test('mobile GIS keeps the shared desktop panel controls available', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 });
  const apiLog = [];
  await boot(page, apiLog);
  await expect(page.locator('#gisScreen .gis-panel')).toBeVisible();
  await expect(page.locator('#gisAreaForm')).toBeVisible();
  await expect(page.locator('#gisAreaList')).toBeVisible();
  await expect(page.locator('#gisV2LayerPanel')).toBeVisible();
  await expect(page.locator('#gisSaveBtn')).toBeAttached();
  await expect(page.locator('#gisDeleteAreaBtn')).toBeAttached();
  await expect(page.locator('.app-v2-bottom-sheet', { hasText: /Leaflet|Công cụ bản đồ|Cong cu ban do/ })).toHaveCount(0);
});

test('GIS responsive breakpoints keep controls and popup inside the viewport', async ({ browser, baseURL }) => {
  test.setTimeout(60000);
  for (const width of [320, 360, 390, 414, 768]) {
    const page = await browser.newPage({ baseURL, viewport: { width, height: width === 768 ? 1024 : 844 } });
    const apiLog = [];
    await useDeviceLayout(page, width < 768 ? 'mobile' : 'tablet');
    await boot(page, apiLog);
    await page.evaluate(() => window.App.gis.markerCache.get('7').marker.fire('click'));
    await expect(page.locator('[data-test-popup]')).toContainText('HK001');
    const state = await page.evaluate(() => {
      const marker = window.App.gis.markerCache.get('7')?.marker;
      const popup = marker?.getPopup?.();
      return {
        overflowX: document.documentElement.scrollWidth - window.innerWidth,
        panelVisible: Boolean(document.querySelector('#gisScreen .gis-panel')) && getComputedStyle(document.querySelector('#gisScreen .gis-panel')).display !== 'none',
        toolbarButtons: document.querySelectorAll('#gisScreen .app-v2-map-toolbar button').length,
        popupAutoPan: popup?.options?.autoPan === true,
        popupKeepInView: popup?.options?.keepInView === true,
        popupMaxWidth: Number(popup?.options?.maxWidth || 0)
      };
    });
    expect(state.panelVisible).toBe(true);
    expect(state.toolbarButtons).toBeGreaterThanOrEqual(8);
    expect(state.popupAutoPan).toBe(true);
    expect(state.popupKeepInView).toBe(true);
    expect(state.popupMaxWidth).toBeLessThanOrEqual(width <= 768 ? Math.min(340, Math.max(260, width - 36)) : 420);
    expect(state.overflowX).toBeLessThanOrEqual(2);
    await page.close();
  }
});

test('leaflet GIS loads all markers immediately and lazy popup detail', async ({ page }) => {
  const apiLog = [];
  await boot(page, apiLog);
  await expect(page.locator('#gisScreen')).toHaveClass(/active/);
  await expect(page.locator('#gisMapStatus')).toContainText('1 marker');
  const markerRequests = apiLog.filter(item => item.path === '/api/gis/households');
  expect(markerRequests.some(item => item.query.light === '1' && item.query.located === '1' && !item.query.south && !item.query.west && !item.query.north && !item.query.east)).toBeTruthy();
  const initialFit = await page.evaluate(() => window.App.gis.map.lastFitBounds);
  expect(initialFit.bounds.length).toBe(1);
  expect(initialFit.options.maxZoom).toBe(18);

  await page.evaluate(() => window.App.gis.markerCache.get('7').marker.fire('click'));
  await expect(page.locator('[data-test-popup]')).toContainText('HK001');
  await expect(page.locator('[data-test-popup]')).toContainText('Cua hang vat tu');
  await expect(page.locator('[data-test-popup]')).toContainText('Kinh doanh');
  await expect(page.locator('[data-test-popup]')).toContainText('Tạm trú');
  await expect(page.locator('[data-test-popup]')).toContainText('Tạm vắng');
  await expect(page.locator('[data-test-popup] img[data-auth-preview="44"]')).toHaveCount(1);
  await expect(page.locator('[data-test-popup]')).not.toContainText('Ho?t');
  expect(apiLog.some(item => item.path === '/api/gis/households/7/detail')).toBeTruthy();

  await page.locator('#gisSearch').fill('Nguyen');
  await expect(page.locator('#gisSearchResults')).toContainText('HK001');
});

test('leaflet GIS popup detail action opens household detail once from dynamic popup', async ({ page }) => {
  const apiLog = [];
  await boot(page, apiLog);
  await page.evaluate(() => window.App.gis.markerCache.get('7').marker.fire('click'));
  await page.locator('[data-test-popup] [data-platform-action="households.detail"]').click();
  await expect(page.locator('#detailModal')).toHaveClass(/show/);
  await expect(page.locator('#detailTitle')).toContainText(/hộ gia đình|ho gia dinh/i);
  await expect(page.locator('#detailBody')).toContainText('HK001');
  expect(apiLog.some(item => item.path === '/api/profiles/household/7')).toBeTruthy();
});

test('leaflet GIS routes marker directions through Google Maps', async ({ page }) => {
  const apiLog = [];
  await boot(page, apiLog);

  await page.evaluate(() => window.App.gis.markerCache.get('7').marker.fire('click'));
  const route = page.locator('[data-test-popup] [data-gis-popup-action="route"]');
  await expect(route).toContainText('Chỉ đường bằng Google Maps');
  await expect(route).toHaveAttribute('href', 'https://www.google.com/maps/dir/?api=1&destination=20.255%2C105.976');
  await expect(route).toHaveAttribute('target', '_blank');
  await expect(route).toHaveAttribute('rel', /noopener/);
  const href = await page.evaluate(() => window.TenantAppGisDirectionsUrl({ latitude: 20.255, longitude: 105.976 }));
  expect(href).toBe('https://www.google.com/maps/dir/?api=1&destination=20.255%2C105.976');
  const missing = await page.evaluate(() => window.TenantAppGisDirectionsUrl({ latitude: null, longitude: null }));
  expect(missing).toBe('');
  const missingPopup = await page.evaluate(() => window.gisHouseholdDetailPopup({
    household: { id: 8, household_code: 'HK002', head_citizen_name: 'No GPS', address: 'Thon mau' },
    business: []
  }));
  expect(missingPopup).toContain('Chưa có tọa độ GPS để dẫn đường.');
  expect(missingPopup).not.toContain('data-gis-popup-action="route"');
  expect(apiLog.some(item => item.path === '/api/gis/households/7/detail')).toBeTruthy();
});

test('leaflet GIS requests user location on demand and GPS button pans to it', async ({ page }) => {
  const apiLog = [];
  await boot(page, apiLog);
  expect(await page.evaluate(() => window.__gpsCurrentPositionCount || 0)).toBe(0);
  await page.locator('#gisCurrentLocationBtn').click();
  await expect.poll(() => page.evaluate(() => Boolean(window.App.gis.userLocationMarker && window.App.gis.userLocationCircle))).toBe(true);
  const autoState = await page.evaluate(() => ({
    location: window.App.gis.userLocation,
    markerPane: window.App.gis.userLocationMarker?.options?.pane,
    circlePane: window.App.gis.userLocationCircle?.options?.pane,
    markerInCluster: window.App.gis.markerGroup.hasLayer(window.App.gis.userLocationMarker),
    householdMarkerCount: window.App.gis.markerCache.size,
    getCurrentPositionCount: window.__gpsCurrentPositionCount || 0
  }));
  expect(autoState.location).toMatchObject({ latitude: 20.2565, longitude: 105.9775, accuracy: 7.4 });
  expect(autoState.markerPane).toBe('gisUserPane');
  expect(autoState.circlePane).toBe('gisUserPane');
  expect(autoState.markerInCluster).toBe(false);
  expect(autoState.householdMarkerCount).toBe(1);
  expect(autoState.getCurrentPositionCount).toBeGreaterThanOrEqual(1);


  const buttonState = await page.evaluate(() => ({
    center: window.App.gis.map.center,
    zoom: window.App.gis.map.zoom,
    maxZoom: window.App.gis.map.getMaxZoom(),
    location: window.App.gis.userLocation,
    options: window.__gpsCurrentPositionOptions
  }));
  expect(buttonState.center).toMatchObject({ lat: 20.2565, lng: 105.9775 });
  expect(buttonState.zoom).toBeGreaterThanOrEqual(17);
  expect(buttonState.zoom).toBeLessThanOrEqual(buttonState.maxZoom);
  expect(buttonState.location).toMatchObject({ latitude: 20.2565, longitude: 105.9775, accuracy: 7.4 });
  expect(buttonState.options).toMatchObject({ enableHighAccuracy: true, timeout: 15000, maximumAge: 30000 });
  expect(apiLog.filter(item => item.method === 'PUT' && item.path === '/api/gis/households/7/location')).toEqual([]);
});

test('Super Admin can update household GIS location even when a stale frontend GIS deny rule exists', async ({ page }) => {
  const apiLog = [];
  await boot(page, apiLog);
  await page.evaluate(() => {
    window.TenantAppPlatform.permissions.set('gis', 'update', false);
    window.TenantAppGisRelocateHousehold(7);
  });
  await expect.poll(() => apiLog.filter(item => item.method === 'PUT' && item.path === '/api/gis/households/7/location').length).toBe(1);
  const saveRequest = apiLog.find(item => item.method === 'PUT' && item.path === '/api/gis/households/7/location');
  expect(saveRequest.body.source).toBe('GPS');
  expect(saveRequest.body.accuracy).toBe(9);
});

test('Super Admin can update household GIS location before legacy permission fallback is available', async ({ page }) => {
  const apiLog = [];
  await boot(page, apiLog);
  await page.evaluate(() => {
    window.TenantAppPlatform.permissions.clear();
    window.TenantAppCanAccess = undefined;
    window.tenantAppCanAccess = undefined;
    window.TenantAppGisRelocateHousehold(7);
  });
  await expect.poll(() => apiLog.filter(item => item.method === 'PUT' && item.path === '/api/gis/households/7/location').length).toBe(1);
});

test('Super Admin can pick and save household GIS location from the map before fallback permissions load', async ({ page }) => {
  const apiLog = [];
  await boot(page, apiLog);
  await page.evaluate(() => {
    window.TenantAppPlatform.permissions.clear();
    window.TenantAppCanAccess = undefined;
    window.tenantAppCanAccess = undefined;
    window.TenantAppPlatform.confirmDialog.ask = () => Promise.resolve(true);
    let form = document.getElementById('householdForm');
    if (!form) {
      form = document.createElement('form');
      form.id = 'householdForm';
      const id = document.createElement('input');
      id.name = 'id';
      form.appendChild(id);
      document.body.appendChild(form);
    }
    form.elements.id.value = '7';
    window.TenantAppPlatform.actions.dispatch('householdLocation.pick');
    window.App.gis.map.fire('click', { latlng: { lat: 20.258, lng: 105.981 } });
  });
  await expect.poll(() => apiLog.find(item => item.method === 'PUT' && item.path === '/api/gis/households/7/location')?.body.source).toBe('MANUAL');
  const saveRequest = apiLog.find(item => item.method === 'PUT' && item.path === '/api/gis/households/7/location');
  expect(saveRequest.body.latitude).toBe(20.258);
  expect(saveRequest.body.longitude).toBe(105.981);
});

test('leaflet GIS keeps popup open and switches cluster to flat markers at max zoom', async ({ page }) => {
  const apiLog = [];
  await boot(page, apiLog);
  const clusterState = await page.evaluate(() => ({
    created: window.__markerClusterGroupCreated,
    layerCount: window.App.gis.markerGroup.getLayers().length,
    refreshCount: window.App.gis.markerGroup.refreshCount,
    managerState: window.App.gis.markerClusterManager.debugState(),
    markerIconValid: Boolean(window.App.gis.markerCache.get('7')?.marker?.options?.icon?.createIcon)
  }));
  expect(clusterState.created).toBe(1);
  expect(clusterState.layerCount).toBe(1);
  expect(clusterState.managerState.useCluster).toBe(true);
  expect(clusterState.managerState.visibleMode).toBe('cluster');
  expect(clusterState.managerState.clusterLayerCount).toBe(1);
  expect(clusterState.managerState.flatLayerCount).toBe(0);
  expect(clusterState.managerState.markerCount).toBe(1);
  expect(clusterState.managerState.listenerCount).toBe(2);
  expect(clusterState.markerIconValid).toBe(true);

  const rebuiltState = await page.evaluate(async () => {
    const firstGroup = window.App.gis.markerGroup;
    await window.loadGisMap();
    const a = window.L.marker([20.255, 105.976]); a.__tenantAppGisHouseholdId = 'same-a';
    const b = window.L.marker([20.255, 105.976]); b.__tenantAppGisHouseholdId = 'same-b';
    window.App.gis.markerClusterManager.replace([a, b]);
    return {
      sameGroup: firstGroup === window.App.gis.markerGroup,
      created: window.__markerClusterGroupCreated,
      state: window.App.gis.markerClusterManager.debugState(),
      positions: [a.getLatLng(), b.getLatLng()]
    };
  });
  expect(rebuiltState.sameGroup).toBe(true);
  expect(rebuiltState.created).toBe(1);
  expect(rebuiltState.state.markerCount).toBe(2);
  expect(rebuiltState.state.coordinateBucketCount).toBe(1);
  expect(rebuiltState.state.duplicateCoordinateBuckets).toBe(1);
  expect(rebuiltState.state.listenerCount).toBe(2);
  expect(rebuiltState.positions[0]).not.toEqual(rebuiltState.positions[1]);

  const maxZoomState = await page.evaluate(() => {
    window.App.gis.map.zoom = window.App.gis.map.getMaxZoom();
    window.App.gis.map.fire('zoomend');
    return {
      mapHasClusterLayer: window.App.gis.map.hasLayer(window.App.gis.markerGroup),
      mapHasFlatLayer: window.App.gis.map.hasLayer(window.App.gis.markerClusterManager.getFlatLayer()),
      state: window.App.gis.markerClusterManager.debugState(),
      flatIconValid: Boolean(window.App.gis.markerClusterManager.getDisplayMarker('same-a')?.options?.icon?.createIcon)
    };
  });
  expect(maxZoomState.mapHasClusterLayer).toBe(false);
  expect(maxZoomState.mapHasFlatLayer).toBe(true);
  expect(maxZoomState.state.visibleMode).toBe('flat');
  expect(maxZoomState.state.useCluster).toBe(true);
  expect(maxZoomState.state.clusterLayerCount).toBe(2);
  expect(maxZoomState.state.flatMarkerCount).toBe(2);
  expect(maxZoomState.state.flatLayerCount).toBe(2);
  expect(maxZoomState.flatIconValid).toBe(true);

  const platformToggleState = await page.evaluate(() => {
    const input = document.querySelector('[data-gis-v2-layer="households"]');
    input.checked = false;
    input.dispatchEvent(new Event('change', { bubbles: true }));
    const hidden = window.App.gis.markerClusterManager.debugState();
    input.checked = true;
    input.dispatchEvent(new Event('change', { bubbles: true }));
    return {
      mapHasClusterLayer: window.App.gis.map.hasLayer(window.App.gis.markerGroup),
      mapHasFlatLayer: window.App.gis.map.hasLayer(window.App.gis.markerClusterManager.getFlatLayer()),
      hidden,
      state: window.App.gis.markerClusterManager.debugState()
    };
  });
  expect(platformToggleState.hidden.visibleMode).toBe('hidden');
  expect(platformToggleState.mapHasClusterLayer).toBe(false);
  expect(platformToggleState.mapHasFlatLayer).toBe(true);
  expect(platformToggleState.state.visibleMode).toBe('flat');
  expect(platformToggleState.state.useCluster).toBe(true);
  expect(platformToggleState.state.clusterLayerCount).toBe(2);
  expect(platformToggleState.state.flatMarkerCount).toBe(2);
  expect(platformToggleState.state.flatLayerCount).toBe(2);

  const legacyDelegateState = await page.evaluate(async () => {
    const firstGroup = window.App.gis.markerGroup;
    await window.TenantAppLoadGisHouseholdMarkers?.('', { force: true });
    return {
      sameGroup: firstGroup === window.App.gis.markerGroup,
      created: window.__markerClusterGroupCreated,
      managerState: window.App.gis.markerClusterManager.debugState()
    };
  });
  expect(legacyDelegateState.sameGroup).toBe(true);
  expect(legacyDelegateState.created).toBe(1);
  expect(legacyDelegateState.managerState.listenerCount).toBe(2);

  await page.evaluate(() => window.App.gis.markerCache.get('7').marker.fire('click'));
  await expect(page.locator('[data-test-popup]')).toContainText('HK001');
  await page.waitForTimeout(320);
  const requestCountBeforeMove = apiLog.filter(item => item.path === '/api/gis/households').length;
  await page.evaluate(async () => {
    window.App.gis.map.fire('moveend');
    window.App.gis.map.fire('zoomend');
    await window.App.gis.manager.markers.loadViewport();
  });
  await page.waitForTimeout(260);
  await expect(page.locator('[data-test-popup]')).toContainText('HK001');
  const requestCountAfterMove = apiLog.filter(item => item.path === '/api/gis/households').length;
  expect(requestCountAfterMove).toBe(requestCountBeforeMove);
});

test('GIS platform layer registry toggles module overlays independently', async ({ page }) => {
  const apiLog = [];
  await boot(page, apiLog);

  await expect(page.locator('#gisV2LayerPanel')).toHaveCount(1);
  await expect(page.locator('#gisV2LayerPanel')).toContainText('Hộ gia đình');
  await expect(page.locator('#gisV2LayerPanel')).toContainText('Công trình công cộng');
  await expect(page.locator('#gisV2LayerPanel')).toContainText('Sản xuất nông nghiệp');
  await expect(page.locator('#gisV2LayerPanel')).toContainText('Heatmap');

  await page.evaluate(() => {
    const input = document.querySelector('[data-gis-v2-layer="publicAssets"]');
    if (input) {
      input.checked = true;
      input.dispatchEvent(new Event('change', { bubbles: true }));
    }
  });
  await expect(page.locator('[data-gis-v2-layer-status="publicAssets"]')).toContainText('1 đối tượng');

  const layerState = await page.evaluate(() => {
    const group = window.TenantAppGisPlatform.state.layerGroups.get('publicAssets');
    return {
      definitions: window.TenantAppGisPlatform.definitions.map(item => item.label),
      count: group ? group.getLayers().length : 0,
      visible: window.App.gis.map.hasLayer(group)
    };
  });
  expect(layerState.definitions).toContain('Nhân khẩu');
  expect(layerState.definitions).toContain('Cơ sở tín ngưỡng, tôn giáo');
  expect(layerState.definitions).toContain('Ranh giới hành chính');
  expect(layerState.count).toBe(1);
  expect(layerState.visible).toBe(true);
  expect(apiLog.some(item => item.path === '/api/public-assets/gis')).toBeTruthy();

  await page.evaluate(() => {
    const input = document.querySelector('[data-gis-v2-layer="publicAssets"]');
    if (input) {
      input.checked = false;
      input.dispatchEvent(new Event('change', { bubbles: true }));
    }
  });
  await expect.poll(() => page.evaluate(() => {
    const group = window.TenantAppGisPlatform.state.layerGroups.get('publicAssets');
    return window.App.gis.map.hasLayer(group);
  })).toBe(false);
});

test('GIS v3 dashboard, heatmap, drag marker, measure tools and unified search work', async ({ page }) => {
  const apiLog = [];
  await boot(page, apiLog);

  await page.evaluate(() => {
    document.querySelector('#gisAreaList .gis-area-item')?.dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true, view: window }));
  });
  await expect(page.locator('#gisV2AreaDashboard')).toContainText('Khu A');
  await expect(page.locator('#gisV2AreaDashboard')).toContainText('Tổng hộ');
  await expect(page.locator('#gisV2AreaDashboard')).toContainText('Nhân khẩu');

  await page.evaluate(() => {
    const input = document.querySelector('[data-gis-v2-heat="population"]');
    if (input) {
      input.checked = true;
      input.dispatchEvent(new Event('change', { bubbles: true }));
    }
  });
  await expect.poll(() => page.evaluate(() => window.TenantAppGisPlatform.state.heatLayer?.getLayers().length || 0)).toBeGreaterThan(0);
  const heatState = await page.evaluate(() => window.TenantAppGisPlatform.state.heatLayer.getLayers().map(layer => layer.__gisHeatmap));
  expect(heatState).toContain('population');

  await expect.poll(() => page.evaluate(() => Boolean(window.App.gis.markerCache.get('7')?.marker.__gisDragEnabled))).toBe(true);
  await page.evaluate(() => {
    const marker = window.App.gis.markerCache.get('7').marker;
    marker.setLatLng({ lat: 20.257, lng: 105.979 });
    marker.fire('dragend');
  });
  await expect.poll(() => apiLog.find(item => item.method === 'PUT' && item.path === '/api/gis/households/7/location')?.body.latitude).toBe(20.257);
  await expect.poll(() => apiLog.find(item => item.method === 'PUT' && item.path === '/api/gis/households/7/location')?.body.longitude).toBe(105.979);

  await page.evaluate(() => {
    window.TenantAppGisPlatform.startMeasure('distance');
    window.App.gis.map.fire('click', { latlng: { lat: 20.250, lng: 105.970 } });
    window.App.gis.map.fire('click', { latlng: { lat: 20.251, lng: 105.971 } });
  });
  await expect(page.locator('#gisV2MeasureResult')).toContainText('Đo khoảng cách');
  await expect(page.locator('#gisV2MeasureResult')).toContainText(/m|km/);

  await page.evaluate(() => {
    window.TenantAppGisPlatform.startMeasure('area');
    window.App.gis.map.fire('click', { latlng: { lat: 20.250, lng: 105.970 } });
    window.App.gis.map.fire('click', { latlng: { lat: 20.251, lng: 105.970 } });
    window.App.gis.map.fire('click', { latlng: { lat: 20.251, lng: 105.971 } });
  });
  await expect(page.locator('#gisV2MeasureResult')).toContainText('Đo diện tích');
  await expect(page.locator('#gisV2MeasureResult')).toContainText(/m²|ha/);

  await page.locator('#gisSearch').fill('CT001');
  await expect(page.locator('#gisSearchResults')).toContainText('Nhà văn hóa thôn');
  await expect(page.locator('#gisSearchResults')).toContainText('Công trình công cộng');
  await page.locator('#gisSearchResults [data-gis-v2-result="0"]').click();
  const focused = await page.evaluate(() => window.App.gis.map.center);
  expect(Number(focused.lat)).toBeCloseTo(20.256, 3);
  expect(Number(focused.lng)).toBeCloseTo(105.977, 3);
});
