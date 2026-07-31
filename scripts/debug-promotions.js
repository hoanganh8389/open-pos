import fs from 'fs';

const policies = JSON.parse(fs.readFileSync('src/data/sellingPolicies.json', 'utf8'));

const ruleTypes = new Set();
const rulesSamples = {};

for (const policy of policies) {
  if (policy.rules && Array.isArray(policy.rules)) {
    for (const rule of policy.rules) {
      if (rule.type) {
        ruleTypes.add(rule.type);
        if (!rulesSamples[rule.type]) {
          rulesSamples[rule.type] = [];
        }
        if (rulesSamples[rule.type].length < 2) {
           rulesSamples[rule.type].push(rule);
        }
      }
    }
  }
}

console.log('Distinct Rule Types:');
console.log(Array.from(ruleTypes));

console.log('\nRule Samples:');
for (const type of ruleTypes) {
  console.log(`\n--- ${type} ---`);
  console.log(JSON.stringify(rulesSamples[type], null, 2));
}
