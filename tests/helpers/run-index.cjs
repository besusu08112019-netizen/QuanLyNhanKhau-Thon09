const assert = require('node:assert/strict');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const { spawnSync } = require('node:child_process');

const source = path.resolve(__dirname, '../..');
let site;

function fixtureSite() {
  if (site) return site;
  const temp = fs.mkdtempSync(path.join(os.tmpdir(), 'resident-index-'));
  site = path.join(temp, 'site');
  process.on('exit', () => fs.rmSync(temp, { recursive: true, force: true }));
  fs.mkdirSync(site);
  for (const entry of ['index.php', 'app', 'views', 'config', 'assets', 'api']) {
    fs.cpSync(path.join(source, entry), path.join(site, entry), { recursive: true });
  }
  return site;
}

module.exports = function runIndexPhp(code, overrides = {}) {
  const environment = Object.fromEntries(
    Object.entries(process.env).filter(([name]) => /^(?:path|systemroot|windir|temp|tmp|comspec|pathext|ld_library_path)$/i.test(name))
  );
  const result = spawnSync(process.env.PHP || 'php', ['-r', code], {
    cwd: fixtureSite(),
    env: {
      ...environment,
      APP_KEY: 'resident-route-test-fixture-only',
      PLATFORM_ADMIN_ENABLED: 'true',
      PLATFORM_ROOT_DOMAIN: 'hongphongnb.com',
      PLATFORM_ADMIN_DOMAINS: 'hongphongnb.com,www.hongphongnb.com',
      PLATFORM_TENANT_DOMAIN_PATTERN: '{code}.hongphongnb.com',
      PLATFORM_DEFAULT_PORTAL: 'TENANT',
      ...overrides,
    },
    encoding: 'utf8',
    timeout: 10000,
  });
  assert.ifError(result.error);
  assert.strictEqual(result.status, 0, result.stderr || result.stdout);
  return result.stdout;
};
