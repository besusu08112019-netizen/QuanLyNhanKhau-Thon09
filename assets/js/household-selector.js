(() => {
  'use strict';

  const DEFAULT_ENDPOINT = '/api/households/search';
  const DEFAULT_LIMIT = 10;
  const MAX_LIMIT = 20;
  const MIN_QUERY_LENGTH = 2;
  const DEBOUNCE_MS = 280;
  const instances = new Map();
  let nextInstanceId = 1;
  let platformActionRegistered = false;

  const escapeHtml = value => String(value ?? '').replace(/[&<>"']/g, char => ({
    '&': '&amp;',
    '<': '&lt;',
    '>': '&gt;',
    '"': '&quot;',
    "'": '&#039;',
  }[char]));

  const compact = parts => parts.map(part => String(part ?? '').trim()).filter(Boolean);
  const join = (parts, separator = ' · ') => compact(parts).join(separator);
  const areaLabel = value => {
    const area = String(value ?? '').trim();
    return area ? 'Khu vực ' + area : '';
  };
  const memberLabel = value => {
    const count = Number(value || 0);
    return count > 0 ? count.toLocaleString('vi-VN') + ' nhân khẩu' : '';
  };
  const requestJson = async (url, options = {}) => {
    if (typeof window.api === 'function') return window.api(url, options);
    if (typeof window.TenantAppApi === 'function') return window.TenantAppApi(url, options);
    const token = window.App?.token || localStorage.getItem(window.tenantStorageKey?.('token') || 'token') || '';
    const response = await fetch(url, {
      headers: {
        Accept: 'application/json',
        ...(token ? { Authorization: 'Bearer ' + token } : {}),
      },
      signal: options.signal,
    });
    const json = await response.json().catch(() => null);
    if (!response.ok || json?.ok === false) {
      throw new Error(json?.error?.message || json?.message || 'Không tải được danh sách hộ');
    }
    return json?.data ?? json;
  };

  function create(config) {
    const input = typeof config.input === 'string' ? document.querySelector(config.input) : config.input;
    const hiddenInput = typeof config.hiddenInput === 'string' ? document.querySelector(config.hiddenInput) : config.hiddenInput;
    const list = typeof config.list === 'string' ? document.querySelector(config.list) : config.list;
    const selected = typeof config.selected === 'string' ? document.querySelector(config.selected) : config.selected;
    if (!input || !hiddenInput || !list) return null;

    const endpoint = config.endpoint || DEFAULT_ENDPOINT;
    const limit = Math.max(1, Math.min(MAX_LIMIT, Number(config.limit || DEFAULT_LIMIT)));
    let debounceTimer = 0;
    let abortController = null;
    let sequence = 0;
    let lastQuery = '';
    let lastItems = [];
    let hasLastQuery = false;
    let selectedItem = null;
    const instanceId = String(nextInstanceId++);

    const hide = () => list.classList.add('d-none');
    const clear = () => {
      selectedItem = null;
      lastItems = [];
      hiddenInput.value = '';
      if (selected) selected.textContent = '';
      if (typeof config.onClear === 'function') config.onClear();
    };

    const selectedLabel = item => {
      const desktop = join([item.head_citizen_name, item.household_code, areaLabel(item.area_code)], ' — ');
      const mobile = join([item.head_citizen_name, item.household_code], ' — ');
      return window.matchMedia?.('(max-width: 767px)')?.matches ? (mobile || desktop) : (desktop || mobile);
    };

    const renderItem = item => {
      const primary = join([item.household_code, item.head_citizen_name]);
      const secondary = join([areaLabel(item.area_code), item.address]);
      const tertiary = join([memberLabel(item.member_count), item.phone]);
      const badge = typeof config.badge === 'function' ? config.badge(item) : '';
      return '<button type="button" class="list-group-item list-group-item-action household-selector-option" data-household-selector-id="' + Number(item.id || 0) + '">'
        .replace('>', ' data-platform-action="householdSelector.select" data-household-selector-instance="' + escapeHtml(instanceId) + '">')
        + '<div class="d-flex justify-content-between gap-2"><strong>' + escapeHtml(primary) + '</strong>' + (badge ? '<span class="badge text-bg-light">' + escapeHtml(badge) + '</span>' : '') + '</div>'
        + (secondary ? '<div class="small text-muted">' + escapeHtml(secondary) + '</div>' : '')
        + (tertiary ? '<div class="small text-muted">' + escapeHtml(tertiary) + '</div>' : '')
        + '</button>';
    };

    const render = items => {
      list.innerHTML = items.length
        ? items.map(renderItem).join('')
        : '<div class="list-group-item text-muted">Không tìm thấy hộ phù hợp</div>';
      list.classList.remove('d-none');
    };

    const select = item => {
      if (!item) return;
      selectedItem = item;
      hiddenInput.value = item.id || '';
      input.value = selectedLabel(item);
      if (selected) selected.textContent = join([areaLabel(item.area_code), item.address, memberLabel(item.member_count), item.phone]);
      hide();
      if (typeof config.onSelect === 'function') config.onSelect(item);
    };

    const search = async query => {
      query = String(query || '').trim();
      if (hasLastQuery && query === lastQuery) {
        render(lastItems);
        return;
      }
      lastQuery = query;
      hasLastQuery = true;
      if (query.length < MIN_QUERY_LENGTH) {
        lastItems = [];
        hide();
        return;
      }
      if (abortController) abortController.abort();
      abortController = new AbortController();
      const current = ++sequence;
      const params = new URLSearchParams({ q: query, limit: String(limit) });
      if (config.module) params.set('module', config.module);
      const url = endpoint + '?' + params.toString();
      try {
        const data = await requestJson(url, { cacheTtl: 3000, signal: abortController.signal });
        if (current !== sequence) return;
        lastItems = data.items || [];
        render(lastItems);
      } catch (error) {
        if (error.name === 'AbortError') return;
        if (current !== sequence) return;
        list.innerHTML = '<div class="list-group-item text-danger">' + escapeHtml(error.message || 'Không tải được danh sách hộ') + '</div>';
        list.classList.remove('d-none');
      }
    };

    const schedule = () => {
      clearTimeout(debounceTimer);
      clear();
      debounceTimer = setTimeout(() => search(input.value), DEBOUNCE_MS);
    };

    input.addEventListener('input', schedule);
    instances.set(instanceId, { selectById: id => select(lastItems.find(item => String(item.id) === String(id))) });
    registerPlatformAction();
    document.addEventListener('pointerdown', event => {
      if (!list.contains(event.target) && event.target !== input) hide();
    });

    return {
      clear,
      hide,
      getSelected: () => selectedItem,
      preload(item, options = {}) {
        if (!item) return clear();
        selectedItem = item;
        hiddenInput.value = item.id || item.household_id || '';
        input.value = selectedLabel(item);
        input.disabled = !!options.disabled;
        if (selected) selected.textContent = join([areaLabel(item.area_code), item.address, memberLabel(item.member_count), item.phone]);
      },
      setDisabled(disabled) {
        input.disabled = !!disabled;
      },
    };
  }

  function registerPlatformAction() {
    if (platformActionRegistered) return;
    const actions = window.TenantAppPlatform?.actions;
    if (!actions?.register) return;
    actions.register('householdSelector.select', context => {
      const instance = instances.get(String(context.dataset.householdSelectorInstance || ''));
      instance?.selectById?.(context.dataset.householdSelectorId || '');
    });
    actions.bind?.(document);
    platformActionRegistered = true;
  }

  window.HouseholdSelector = { create, formatSelected: item => join([item?.head_citizen_name, item?.household_code, areaLabel(item?.area_code)], ' — ') };
})();
