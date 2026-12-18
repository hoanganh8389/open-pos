import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { fileURLToPath } from 'node:url'

const text = value => typeof value === 'string' && value.trim() === value && value !== ''
const day = value => typeof value === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(value)
const amount = value => Number.isSafeInteger(value) && value >= 0

function byOrderId(rows, source) {
  if (!Array.isArray(rows)) throw new Error(source + ' must be an array')
  const result = new Map()
  for (const [index, row] of rows.entries()) {
    if (!row || !text(row.orderId) || !text(row.tenant) || !text(row.branch)
        || !day(row.businessDate) || !amount(row.total)
        || (source === 'accounting' && !text(row.status))) {
      throw new Error(source + '[' + index + '] invalid evidence')
    }
    const matches = result.get(row.orderId) ?? []
    matches.push(row)
    result.set(row.orderId, matches)
  }
  return result
}

export function reconcileFallback(queue, pos, accounting) {
  if (!Array.isArray(queue) || queue.length === 0) throw new Error('queue must be a non-empty array')
  const posById = byOrderId(pos, 'pos')
  const accountingById = byOrderId(accounting, 'accounting')
  const ids = new Set()
  const results = queue.map((entry, index) => {
    const { draft, order } = entry ?? {}
    if (!draft || !order || !text(draft.id) || order.id !== draft.id || !day(draft.businessDate)
        || order.businessDate !== draft.businessDate || !amount(order.total) || ids.has(draft.id)) {
      throw new Error('queue[' + index + '] invalid or duplicate order')
    }
    ids.add(draft.id)
    const posRows = posById.get(draft.id) ?? []
    const accountingRows = accountingById.get(draft.id) ?? []
    if (posRows.length > 1 || accountingRows.length > 1) return { index, status: 'ambiguous-evidence' }
    const [receipt] = posRows
    const [ledger] = accountingRows
    if (!receipt) return { index, status: 'missing-pos-evidence' }
    if (receipt.businessDate !== draft.businessDate || receipt.total !== order.total
        || (draft.branchCode && draft.branchCode !== receipt.branch)) {
      return { index, status: 'pos-mismatch' }
    }
    const scope = { tenant: receipt.tenant, branch: receipt.branch }
    if (!ledger) return { index, ...scope, status: 'missing-accounting-evidence' }
    if (ledger.tenant !== receipt.tenant || ledger.branch !== receipt.branch
        || ledger.businessDate !== receipt.businessDate || ledger.total !== receipt.total) {
      return { index, status: 'accounting-mismatch' }
    }
    return { index, ...scope, status: ledger.status === 'posted' ? 'posted' : 'not-posted' }
  })
  return { orders: results.length, posted: results.filter(result => result.status === 'posted').length, results }
}

if (process.argv[1] && resolve(process.argv[1]) === fileURLToPath(import.meta.url)) {
  try {
    const paths = process.argv.slice(2)
    if (paths.length !== 3) throw new Error('Usage: node tools/reconcile-fallback.mjs <queue.json> <pos.json> <accounting.json>')
    const inputs = paths.map((path, index) => {
      try {
        return JSON.parse(readFileSync(path, 'utf8').replace(/^\uFEFF/, ''))
      } catch {
        throw new Error('Input ' + (index + 1) + ' is unreadable or invalid JSON')
      }
    })
    const result = reconcileFallback(...inputs)
    console.log(JSON.stringify(result, null, 2))
    process.exitCode = result.posted === result.orders ? 0 : 1
  } catch (error) {
    console.error(error.message)
    process.exitCode = 2
  }
}
