const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

const read = path => fs.readFileSync(path, 'utf8');
const schema = read('database/migrations/20260821_160000_create_association_memberships.sql');
const model = read('app/Models/AssociationMembership.php');
const controller = read('app/Controllers/AssociationController.php');
const routes = read('index.php');
const ui = read('assets/js/community-organizations.js');

assert.match(schema, /CREATE TABLE IF NOT EXISTS association_organizations/);
assert.match(schema, /CREATE TABLE IF NOT EXISTS association_memberships/);
assert.match(schema, /citizen_id BIGINT UNSIGNED NOT NULL/);
assert.match(schema, /FOREIGN KEY \(citizen_id\) REFERENCES citizens\(id\)/);
assert.match(schema, /UNIQUE KEY uq_association_membership \(village_id, citizen_id, organization_id\)/);
for (const [alias, table] of [['am', 'association_memberships'], ['ao', 'association_organizations'], ['c', 'citizens'], ['h', 'households']]) {
  assert.ok(model.includes(`tenantWhere('${alias}', '${table}')`));
}
assert.match(model, /am\.citizen_id=:citizen_id/);
assert.match(model, /fetchOne\(\$duplicateSql, \$duplicateParams\)/);
assert.match(model, /UPDATE association_memberships SET status="LEFT"/);

for (const [method, path, action] of [
  ['get', '', 'index'], ['post', '', 'store'], ['get', '/dashboard', 'dashboard'],
  ['get', '/catalogs', 'catalogs'], ['get', '/citizen-search', 'citizenSearch'],
  ['get', '/citizen/{citizenId}', 'citizenMemberships'], ['get', '/report', 'report'],
  ['get', '/{id}', 'show'], ['put', '/{id}', 'update'], ['delete', '/{id}', 'destroy'],
]) {
  assert.ok(routes.includes(`->${method}('/api/associations${path}', [AssociationController::class, '${action}'])`));
}
for (const action of ['read', 'create', 'update', 'delete', 'export']) {
  assert.match(controller, new RegExp(`requirePermission\\('associations',\\s*'${action}'\\)`));
}
assert.match(controller, /function citizenMemberships[\s\S]*?requirePermission\('associations', 'read'\)[\s\S]*?requirePermission\('citizen', 'read'\)[\s\S]*?forCitizen\(/);
assert.match(ui, /const API = '\/api\/associations'/);
assert.match(ui, /communityOrganizations\.selectCitizen/);
assert.match(ui, /Authorization/);
assert.match(ui, /X-CSRF-Token/);
assert.match(ui, /window\.loadCommunityOrganizations = load/);

assert.match(model, /'headers' => \[/);
assert.match(model, /'rows' => array_map/);
const render = ui.match(/  function reportTable\(data\) \{[\s\S]+?\n  \}/)[0];
const escape = ui.match(/  function esc\(v\).*$/m)[0];
const html = vm.runInNewContext(render + '\n' + escape + '\nreportTable(data)', {
  data: { headers: ['Họ và tên', 'Số lượng'], rows: [['A < B', 0]] },
});
assert.match(html, /<th>Họ và tên<\/th><th>Số lượng<\/th>/);
assert.match(html, /<td>A &lt; B<\/td><td>0<\/td>/);
assert.match(ui, /download\('bao-cao-doan-the-chi-hoi.xls', reportTable\(data\)\)/);
assert.match(ui, /w\.document\.write\([^\n]+reportTable\(data\)\)/);

console.log('community organizations checks passed');
