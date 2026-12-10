const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

const code = 'citizen.invalid_relationship';
const actions = new Map();
const host = { innerHTML: '' };
const dialog = {
  open: false,
  addEventListener() {},
  showModal() { this.open = true; },
};
const selectors = {
  '#dataQualityScreen': { classList: { contains: () => false } },
  '#dataQualityRecordsDialog': dialog,
  '#dataQualityRecordsBody': host,
};
const registry = { register(name, action) { actions.set(name, action); return registry; } };

async function run() {
  vm.runInNewContext(fs.readFileSync('assets/js/data-quality.min.js', 'utf8'), {
    URLSearchParams,
    document: {
      readyState: 'complete',
      querySelector: selector => selectors[selector] || null,
      addEventListener() {},
    },
    window: {
      TenantAppPlatform: { actions: registry },
      matchMedia: () => ({ matches: false }),
      requestAnimationFrame: callback => callback(),
      api: async url => {
        assert.equal(url, '/api/data-quality/issue?code=' + code + '&pageSize=30');
        assert.ok(dialog.open, 'The dialog should open while the request is loading');
        const items = Array.from({ length: 5 }, (_, i) => ({
          entity_id: i + 1, title: 'Hồ sơ ' + i, date_of_birth: i === 0 ? '1988-10-09' : null,
        }));
        return {
          issue: { code, count: 5, name: 'Quan hệ không hợp lệ' },
          items,
          data: items,
          total: 5,
          page: 1,
          pageSize: 30,
          totalPages: 1,
        };
      },
    },
  });
  await actions.get('dataQuality.issueDetail')({ dataset: { issueCode: code } });
  assert.match(host.innerHTML, /Quan hệ không hợp lệ/);
  assert.match(host.innerHTML, /Ngày sinh: 09\/10\/1988/);
  assert.match(host.innerHTML, /Ngày sinh: Chưa có thông tin/);
  assert.doesNotMatch(host.innerHTML, /1988-10-09/);
  assert.equal((host.innerHTML.match(/data-platform-action="dataQuality.openCitizen"/g) || []).length, 5);
  assert.ok(dialog.open);
}

run().catch(error => {
  console.error(error);
  process.exitCode = 1;
});
