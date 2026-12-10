const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

const js = fs.readFileSync('assets/js/party-members.min.js', 'utf8');
const model = fs.readFileSync('app/Models/PartyMember.php', 'utf8');
assert.match(model, /\$badgeDue = \$this->badgeDueCondition\(\)/);
assert.match(model, /if \(\$badgeDue\) \$where\[\] = \$this->badgeDueCondition\(\)/);
assert.match(model, /return AgePolicy::yearsSinceSql\('pm\.joined_party_date'\)/);
assert.match(model, /\$this->partyYearsSql\(\) \. ' AS party_years '/);
assert.match(js, /Huy hiệu ' \+ num\(r\.party_years\)/);

const tools = {};
const status = { disabled: false };
const listTitle = { scrollIntoView() {} };
const actions = new Map();
let loads = 0;
vm.runInNewContext([
  js.match(/^const state = .*$/m)[0],
  js.match(/^function params\(\) \{[\s\S]*?^\}/m)[0],
  js.match(/^actions\.register\('partyMembers\.badgeDue',[\s\S]*?^\}\);/m)[0],
  'tools.params = params;',
].join('\n'), {
  tools,
  URLSearchParams,
  $: selector => selector === '#partyMemberStatusFilter' ? status : listTitle,
  actions: { register: (key, action) => actions.set(key, action) },
  load: async () => { loads++; },
});

(async () => {
  const toggle = actions.get('partyMembers.badgeDue');
  await toggle();
  assert.equal(tools.params().get('badge_due'), '1');
  assert.equal(status.disabled, true);
  await toggle();
  assert.equal(tools.params().has('badge_due'), false);
  assert.equal(status.disabled, false);
  assert.equal(loads, 2);
})().catch(error => { console.error(error); process.exitCode = 1; });
