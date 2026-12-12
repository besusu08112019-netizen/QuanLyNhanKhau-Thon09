const assert = require('assert');
const runIndexPhp = require('./helpers/run-index.cjs');


function runIndex(host, uri, extraEnv = {}) {
  const code = [
    `$_SERVER['HTTP_HOST']=${JSON.stringify(host)};`,
    `$_SERVER['REQUEST_URI']=${JSON.stringify(uri)};`,
    "$_SERVER['REQUEST_METHOD']='GET';",
    "if (getenv('TEST_HTTP_STATUS')) register_shutdown_function(static function () { echo PHP_EOL . http_response_code(); });",
    "include 'index.php';",
  ].join(' ');
  return runIndexPhp(code, extraEnv);
}

function jsonResponse(stdout) {
  const text = stdout.trim();
  assert.ok(text.startsWith('{'), 'Expected JSON response');
  return JSON.parse(text);
}

const status = jsonResponse(runIndex('hongphongnb.com', '/api/control-center/status'));
assert.strictEqual(status.ok, true);
assert.strictEqual(status.data.portal, 'CONTROL_CENTER');
assert.strictEqual(status.data.phase, 'phase2');

for (const area of ['dashboard', 'units', 'accounts', 'monitoring', 'audit']) {
  const [body, statusCode] = runIndex('hongphongnb.com', '/api/control-center/' + area, { TEST_HTTP_STATUS: '1' }).trim().split(/\r?\n/);
  const response = jsonResponse(body);
  assert.strictEqual(response.ok, false, area + ' must require a session');
  assert.strictEqual(statusCode, '401', area);
}

const controlCenterHtml = runIndex('hongphongnb.com', '/');
assert.match(controlCenterHtml, /Community Control Center/);
assert.match(controlCenterHtml, /Tổng quan/);
assert.match(controlCenterHtml, /Đơn vị/);
assert.match(controlCenterHtml, /Người dùng/);
assert.match(controlCenterHtml, /Phân quyền/);
assert.match(controlCenterHtml, /Giám sát/);
assert.doesNotMatch(controlCenterHtml, /id="loginView"/);

const blockedTenantApi = jsonResponse(runIndex('hongphongnb.com', '/api/citizens'));
assert.strictEqual(blockedTenantApi.ok, false);
assert.match(blockedTenantApi.message, /đơn vị không khả dụng/i);

const tenantHtml = runIndex('tenant-a.hongphongnb.com', '/');
assert.match(tenantHtml, /<title>Hệ thống tạm khóa<\/title>/);
assert.doesNotMatch(tenantHtml, /id="loginView"/);
assert.doesNotMatch(tenantHtml, /Community Control Center Platform/);

const rollbackHtml = runIndex('hongphongnb.com', '/', { PLATFORM_ADMIN_ENABLED: 'false' });
assert.match(rollbackHtml, /Chế độ bảo trì/);
assert.doesNotMatch(rollbackHtml, /Production rollback active/);

console.log('Control Center Phase 2 smoke tests passed.');
