const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

const code = 'citizen.invalid_relationship';
const actions = new Map();
const host = { innerHTML: '' };
let scrolled = false;
let focused = false;
const panel = {
  scrollIntoView() { scrolled = true; },
  focus() { focused = true; },
};
const selectors = {
  '#dataQualityScreen': { classList: { contains: () => false } },
  '#dataQualityScreen .data-quality-detail-panel': panel,
  '#dataQualityIssueDetail': host,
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
        return {
          issue: { code, count: 5, name: 'Quan hệ không hợp lệ' },
          items: Array.from({ length: 5 }, (_, i) => ({ entity_id: i + 1, title: 'Hồ sơ ' + i })),
        };
      },
    },
  });
  await actions.get('dataQuality.issueDetail')({ dataset: { issueCode: code } });
  assert.match(host.innerHTML, /Quan hệ không hợp lệ/);
  assert.equal((host.innerHTML.match(/data-platform-action="dataQuality.openCitizen"/g) || []).length, 5);
  assert.ok(scrolled, 'The desktop detail panel should scroll into view');
  assert.ok(focused, 'The desktop detail panel should receive focus');
}

run().catch(error => {
  console.error(error);
  process.exitCode = 1;
});
