import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { fileURLToPath } from 'node:url'

const scope = ['tenant', 'docRef', 'version']
const fields = ['branch', 'warehouse', 'status', 'gross', 'discount', 'tax', 'total', 'paid', 'debt']
const money = fields.slice(3)

function index(rows, side) {
  if (!Array.isArray(rows) || !rows.length) throw new Error(side + ' requires a non-empty document array')
  const documents = new Map()
  for (const [offset, row] of rows.entries()) {
    const context = side + '[' + offset + ']'
    const validText = key => typeof row[key] === 'string' && row[key].trim() !== ''
    if (!row || !['tenant', 'branch', 'warehouse', 'status'].every(validText) ||
        !/^pos\.[^:\s]+:[^\s]+$/.test(typeof row.docRef === 'string' ? row.docRef : '') ||
        !Number.isSafeInteger(row.version) || row.version < 1 ||
        !money.every(key => Number.isSafeInteger(row[key])) ||
        !Array.isArray(row.inventory)) {
      throw new Error(context + ' invalid document')
    }
    const key = JSON.stringify(scope.map(field => row[field]))
    if (documents.has(key)) throw new Error(context + ' duplicate document version')
    const inventory = new Map()
    for (const movement of row.inventory) {
      if (!movement || typeof movement.itemId !== 'string' || !movement.itemId.trim() ||
          !Number.isSafeInteger(movement.deltaMilliUnits)) {
        throw new Error(context + ' invalid inventory movement')
      }
      const sum = (inventory.get(movement.itemId) ?? 0n) + BigInt(movement.deltaMilliUnits)
      if (sum === 0n) inventory.delete(movement.itemId)
      else inventory.set(movement.itemId, sum)
    }
    documents.set(key, { context, row, inventory })
  }
  return documents
}

export function reconcile(pos, accounting) {
  const expected = index(pos, 'pos')
  const received = index(accounting, 'accounting')
  const issues = []
  for (const [key, source] of expected) {
    const target = received.get(key)
    if (!target) {
      issues.push({ context: source.context, type: 'missing-document' })
      continue
    }
    for (const field of fields) {
      if (source.row[field] !== target.row[field]) issues.push({ context: source.context, type: 'mismatch', field })
    }
    const itemIds = new Set([...source.inventory.keys(), ...target.inventory.keys()])
    if ([...itemIds].some(id => source.inventory.get(id) !== target.inventory.get(id))) {
      issues.push({ context: source.context, type: 'inventory-mismatch' })
    }
  }
  for (const [key, target] of received) {
    if (!expected.has(key)) issues.push({ context: target.context, type: 'unexpected-document' })
  }
  return { posDocuments: expected.size, accountingDocuments: received.size, issues }
}

if (process.argv[1] && resolve(process.argv[1]) === fileURLToPath(import.meta.url)) {
  try {
    const inputs = process.argv.slice(2)
    if (inputs.length !== 2) throw new Error('Usage: node tools/reconcile-pos.mjs <pos.json> <accounting.json>')
    const exports = inputs.map((path, i) => {
      try {
        return JSON.parse(readFileSync(path, 'utf8').replace(/^\uFEFF/, ''))
      } catch {
        throw new Error('Input ' + (i + 1) + ' is unreadable or invalid JSON')
      }
    })
    const report = reconcile(...exports)
    console.log(JSON.stringify(report, null, 2))
    process.exitCode = report.issues.length ? 1 : 0
  } catch (error) {
    console.error(error.message)
    process.exitCode = 2
  }
}
