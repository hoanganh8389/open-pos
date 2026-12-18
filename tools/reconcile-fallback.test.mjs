import assert from 'node:assert/strict'
import { execFileSync, spawnSync } from 'node:child_process'
import { mkdtempSync, readFileSync, rmdirSync, unlinkSync, writeFileSync } from 'node:fs'
import { tmpdir } from 'node:os'
import { join } from 'node:path'
import test from 'node:test'
import { fileURLToPath } from 'node:url'
import { reconcileFallback } from './reconcile-fallback.mjs'

const date = '2026-12-19'
const queue = [{ key: 'local-key', draft: { id: 'order-1', businessDate: date }, order: {
  id: 'order-1', code: 'DP-1', businessDate: date, total: 40000, customer: { phone: 'private-phone' },
} }]
const receipt = { orderId: 'order-1', tenant: 'tenant-a', branch: 'SHOP-A', businessDate: date, total: 40000 }
const journal = { ...receipt, status: 'posted' }
const status = (pos, accounting) => reconcileFallback(queue, pos, accounting).results[0].status

test('confirms a posted order by identity and scope even if its temporary receipt code changed', () => {
  const before = structuredClone(queue)
  const report = reconcileFallback(queue, [{ ...receipt, code: 'OFFLINE' }], [{ ...journal, code: 'ERP-7' }])
  assert.deepEqual(report, { orders: 1, posted: 1, results: [{ index: 0, tenant: 'tenant-a', branch: 'SHOP-A', status: 'posted' }] })
  assert.deepEqual(queue, before)
  assert.doesNotMatch(JSON.stringify(report), /private-phone|local-key|order-1|ERP-7/)
})

test('reports missing or pending evidence without inferring a safe replay', () => {
  assert.equal(status([], [journal]), 'missing-pos-evidence')
  assert.equal(status([receipt], []), 'missing-accounting-evidence')
  assert.equal(status([receipt], [{ ...journal, status: 'pending' }]), 'not-posted')
})

test('blocks a conflicting tenant, branch, amount or business date', () => {
  for (const change of [{ tenant: 'tenant-b' }, { branch: 'SHOP-B' }, { total: 30000 }, { businessDate: '2026-12-18' }]) {
    assert.equal(status([receipt], [{ ...journal, ...change }]), 'accounting-mismatch')
  }
  assert.equal(status([{ ...receipt, total: 100 }], [journal]), 'pos-mismatch')
  const withBranch = [{ ...queue[0], draft: { ...queue[0].draft, branchCode: 'SHOP-B' } }]
  assert.equal(reconcileFallback(withBranch, [receipt], [journal]).results[0].status, 'pos-mismatch')
})

test('marks duplicate evidence ambiguous and rejects malformed or duplicate queue rows', () => {
  assert.equal(status([receipt, { ...receipt, branch: 'SHOP-B' }], [journal]), 'ambiguous-evidence')
  assert.equal(status([receipt], [journal, journal]), 'ambiguous-evidence')
  assert.throws(() => reconcileFallback([...queue, ...queue], [], []), /duplicate order/)
  assert.throws(() => reconcileFallback(queue, [{ ...receipt, total: 1.2 }], []), /pos\[0\] invalid evidence/)
})

test('CLI only reads inputs and distinguishes posted, unresolved and invalid runs', () => {
  const root = mkdtempSync(join(tmpdir(), 'pos-fallback-test-'))
  const files = ['queue.json', 'pos.json', 'accounting.json'].map(name => join(root, name))
  const script = fileURLToPath(new URL('./reconcile-fallback.mjs', import.meta.url))
  const inputs = [queue, [receipt], [journal]].map(value => JSON.stringify(value))
  try {
    files.forEach((file, index) => writeFileSync(file, inputs[index]))
    const result = JSON.parse(execFileSync(process.execPath, [script, ...files], { encoding: 'utf8' }))
    assert.equal(result.posted, 1)
    assert.deepEqual(files.map(file => readFileSync(file, 'utf8')), inputs)
    writeFileSync(files[2], '[]')
    const missing = spawnSync(process.execPath, [script, ...files], { encoding: 'utf8' })
    assert.equal(missing.status, 1)
    assert.equal(JSON.parse(missing.stdout).results[0].status, 'missing-accounting-evidence')
    writeFileSync(files[2], '{')
    assert.equal(spawnSync(process.execPath, [script, ...files]).status, 2)
  } finally {
    for (const file of files) unlinkSync(file)
    rmdirSync(root)
  }
})
