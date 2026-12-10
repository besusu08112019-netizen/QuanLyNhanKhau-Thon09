const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const fs = require('node:fs');
const vm = require('node:vm');

const relationships = JSON.parse(execFileSync('php', ['-r',
  "require 'app/Policies/HouseholdRelationPolicy.php'; echo json_encode(\\App\\Policies\\HouseholdRelationPolicy::standardRelationships());",
], { encoding: 'utf8' }));
const index = fs.readFileSync('index.php', 'utf8');
assert.ok(index.includes("$tenantSettings['relationshipOptions'] = HouseholdRelationPolicy::standardRelationships();"));
const review = fs.readFileSync('app/Models/Citizen.php', 'utf8');
assert.match(review, /'relationshipOptions' => HouseholdRelationPolicy::standardRelationships\(\)/);

const app = fs.readFileSync('assets/js/app.utf8.min.js', 'utf8');
const dictionary = app.match(/^relationships: (.+),$/m)[1];
const choices = vm.runInNewContext(dictionary, { window: { AppSettings: { relationshipOptions: relationships } } });
assert.deepEqual(choices, relationships);

const select = {
  options: choices.map(value => ({ value })),
  add(option) { this.options.push(option); },
};
const preserve = app.match(/function preserveExistingPersonRelationship\([\s\S]+?\n\}/)[0];
const fill = app.match(/function setForm\([\s\S]+?\n\}\);\n\}/)[0];
const context = {
  select,
  form: { elements: { relationship: select } },
  Option: function Option(label, value) { Object.assign(this, { label, value, dataset: {} }); },
};
vm.runInNewContext(preserve + '\n' + fill + '\npreserveExistingPersonRelationship(select, "Con dâu"); setForm(form, { relationship: "Con dâu" });', context);
assert.equal(select.value, 'Con dâu');
assert.equal(select.options.length, choices.length);
vm.runInNewContext(preserve + '\n' + fill + '\npreserveExistingPersonRelationship(select, "Người ở cùng"); setForm(form, { relationship: "Người ở cùng" });', context);
assert.equal(select.value, 'Người ở cùng');
assert.equal(select.options.at(-1).dataset.existingRelationship, 'true');
