import assert from 'node:assert/strict'
import test from 'node:test'
import { reconcile } from './reconcile-pos.mjs'

const sale = {
  tenant: 'TEST', docRef: 'pos.sale:0001', version: 1, branch: 'TEST02', warehouse: 'WH02',
  status: 'posted', gross: 1000, discount: 100, tax: 90, total: 990, paid: 500, debt: 490,
  inventory: [{ itemId: 'TEST001', deltaMilliUnits: -1000 }],
}

test('accepts matching records and sums split inventory movements', () => {
  const split = { ...sale, inventory: [
    { itemId: 'TEST001', deltaMilliUnits: -700 },
    { itemId: 'TEST001', deltaMilliUnits: -300 },
  ] }
  assert.deepEqual(reconcile([sale], [split]).issues, [])
})

test('rejects scope mismatch without pairing across tenants', () => {
  const report = reconcile([sale], [{ ...sale, tenant: 'OTHER' }])
  assert.deepEqual(report.issues.map(issue => issue.type), ['missing-document', 'unexpected-document'])
})

test('detects warehouse, invoice amount and inventory drift', () => {
  const report = reconcile([sale], [{ ...sale, warehouse: 'OTHER', tax: 91, inventory: [] }])
  assert.deepEqual(report.issues, [
    { context: 'pos[0]', type: 'mismatch', field: 'warehouse' },
    { context: 'pos[0]', type: 'mismatch', field: 'tax' },
    { context: 'pos[0]', type: 'inventory-mismatch' },
  ])
})

test('rejects duplicate replay observations and malformed or empty inputs', () => {
  assert.throws(() => reconcile([sale], [sale, sale]), /duplicate/)
  assert.throws(() => reconcile([], []), /non-empty/)
  assert.throws(() => reconcile([sale], [{ ...sale, paid: 0.1 }]), /invalid/)
  assert.throws(() => reconcile([sale], [null]), /invalid/)
})

test('accepts an explicitly identified reversal document with signed amounts', () => {
  const reversal = {
    ...sale, docRef: 'pos.return:0002', status: 'reversed',
    gross: -1000, discount: -100, tax: -90, total: -990, paid: -500, debt: -490,
    inventory: [{ itemId: 'TEST001', deltaMilliUnits: 1000 }],
  }
  assert.equal(reconcile([sale, reversal], [reversal, sale]).issues.length, 0)
})
