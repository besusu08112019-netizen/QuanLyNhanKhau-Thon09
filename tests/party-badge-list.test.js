const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

const js = fs.readFileSync('assets/js/party-members.min.js', 'utf8');
const model = fs.readFileSync('app/Models/PartyMember.php', 'utf8');
assert.match(model, /\$badgeDue = \$this->badgeDueCondition\(\)/);
assert.match(model, /if \(\$badgeDue\) \$where\[\] = \$this->badgeDueCondition\(\)/);
assert.match(model, /return AgePolicy::yearsSinceSql\('pm\.joined_party_date'\)/);
assert.match(model, /\$this->partyYearsSql\(\) \. ' AS party_years,/);
assert.match(js, /Huy hiệu ' \+ num\(row\.party_years\)/);
assert.match(model, /award\.medal_years=' \. \$this->partyYearsSql\(\)/);
assert.match(model, /SELECT COUNT\(\*\) FROM party_member_medal_awards award\s+WHERE award\.village_id=pm\.village_id AND award\.party_member_id=pm\.id\) AS badge_award_count/);
assert.match(js, /badgeAwardCount\(r\.badge_award_count, id\)/);
assert.match(js, /Number\.isInteger\(r\.party_years\)/);
assert.match(js, /esc\(date\(r\.joined_party_date\)\) \+ partyYears \+ badgeYears/);

const tools = {};
const status = { disabled: false };
const listTitle = { scrollIntoView() {} };
const actions = new Map();
let loads = 0;
const writes = [];
vm.runInNewContext([
  js.match(/^const state = .*$/m)[0],
  js.match(/^function params\(\) \{[\s\S]*?^\}/m)[0],
  js.match(/^function badgeAwardCount\(value, id\) \{[\s\S]*?^\}/m)[0],
  js.match(/^actions\.register\('partyMembers\.badgeDue',[\s\S]*?^\}\);/m)[0],
  js.slice(js.indexOf('async function saveBadgeReceipt('), js.indexOf('function renderPager(')),
  'tools.params = params; tools.saveBadgeReceipt = saveBadgeReceipt; tools.badgeAwardCount = badgeAwardCount;',
].join('\n'), {
  tools,
  URLSearchParams,
  num: String,
  esc: String,
  $: selector => selector === '#partyMemberStatusFilter' ? status : listTitle,
  actions: { register: (key, action) => actions.set(key, action) },
  load: async () => { loads++; },
  API: '/api/party-members',
  window: { confirm: () => true },
  request: async (url, options) => { writes.push([url, options]); return { id: 5 }; },
  toast() {},
});

(async () => {
  const toggle = actions.get('partyMembers.badgeDue');
  const twoMedals = tools.badgeAwardCount(2, 5);
  assert.match(twoMedals, /Đã ghi nhận 2 lần/);
  assert.equal((twoMedals.match(/fa-award text-warning/g) || []).length, 2);
  assert.match(tools.badgeAwardCount(0), /Chưa ghi nhận Huy hiệu/);
  await toggle();
  assert.equal(tools.params().get('badge_due'), '1');
  assert.equal(status.disabled, true);
  await toggle();
  assert.equal(tools.params().has('badge_due'), false);
  assert.equal(status.disabled, false);
  assert.equal(loads, 2);
  const form = {
    dataset: { badgeMember: '5', badgeYears: '40', received: 'false' },
    reportValidity: () => true,
    querySelector: () => ({ disabled: false }),
    elements: { award_date: { value: '2026-11-21' } },
  };
  const event = { target: { closest: () => form }, preventDefault() {} };
  await tools.saveBadgeReceipt(event);
  form.dataset.received = 'true';
  await tools.saveBadgeReceipt(event);
  assert.deepEqual(JSON.parse(JSON.stringify(writes)), [
    ['/api/party-members/5/badge-receipt', { method: 'PUT', body: { medal_years: 40, received: true, award_date: '2026-11-21' } }],
    ['/api/party-members/5/badge-receipt', { method: 'PUT', body: { medal_years: 40, received: false } }],
  ]);
})().catch(error => { console.error(error); process.exitCode = 1; });
