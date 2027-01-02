// [2027-01-02 Võ Hoàng] G11 — ca bán ở máy: mở ca, ca đang mở, chốt ca — bản TS của TGS_POS_Local_Shift (đóng góp)
/**
 *   GET  /pos/shifts/current   ShiftSummary; không có ca → 404 SHIFT_NOT_FOUND
 *   POST /pos/shifts/open      { openingCash }                          → 201 ShiftRef; đã có ca mở → 409 SHIFT_ALREADY_OPEN
 *   POST /pos/shifts/close     { shiftId, countedCash, force?, note? }  → ShiftReport
 * Cùng đường dẫn / khuôn với WP. Một ca mở / máy (khoá duy nhất open_slot). Số liệu ca đọc từ đơn ghi ở máy (local_orders).
 */
import { randomUUID } from 'node:crypto'
import { type Db, isoUtc } from './db'
import { type ApiReq, type ApiRes, bodyObject, fail, ok, vnd } from './http'
import { cashier, cashMethod, paymentNames } from './master'

export type ShiftRow = {
  shift_id: string; status: string; open_slot: number | null; user_id: string; cashier: string; business_date: string; opened_at: string
  opening_cash: number; closed_at: string | null; counted_cash: number | null; expected_cash: number | null; forced: number; note: string | null; report: string | null
}

export function currentShift(db: Db): ShiftRow | null {
  return (db.prepare('SELECT * FROM shifts WHERE open_slot = 1 LIMIT 1').get() as ShiftRow | undefined) ?? null
}

export function shiftRef(row: ShiftRow | null): { id: string; openedAt: string } | null {
  return row ? { id: row.shift_id, openedAt: row.opened_at } : null
}

/** ShiftSummary của một ca — như TGS_POS_Local_Shift::summary (máy chưa có hoàn hàng: returnCount / cashRefunds = 0). */
export function summary(db: Db, row: ShiftRow) {
  const orders = db.prepare("SELECT code, status, total, payments, cash_in, offset_in FROM local_orders WHERE shift_id = ? AND status <> 'cancelled'").all(row.shift_id) as
    { code: string; status: string; total: number; payments: string | null; cash_in: number; offset_in: number }[]
  const m = cashMethod(db)
  const by: Record<string, number> = {}
  const blockers: { kind: string; ref: string; message: string }[] = []
  let total = 0
  let cash = 0
  let debt = 0
  let debtN = 0
  for (const r of orders) {
    total += Number(r.total)
    cash += Number(r.cash_in)
    if (r.status === 'awaiting_payment') blockers.push({ kind: 'awaiting_payment', ref: r.code, message: `Đơn ${r.code} còn chờ trả tiền` })
    const pay = r.payments === null ? { [m.code]: Number(r.cash_in) } : (JSON.parse(r.payments) as Record<string, number>)
    for (const [code, amt] of Object.entries(pay)) by[code] = (by[code] ?? 0) + Number(amt)
    const left = r.status === 'completed' ? Number(r.total) - Object.values(pay).reduce((a, b) => a + Number(b), 0) - Number(r.offset_in) : 0
    if (left > 0) {
      debt += left
      debtN++
    }
  }
  const names = paymentNames(db)
  const byPayment = Object.entries(by).filter(([, a]) => a > 0).map(([method, amount]) => ({ method, name: names[method] ?? method, amount }))
  const opening = Number(row.opening_cash)
  return {
    id: row.shift_id,
    openedAt: row.opened_at,
    cashier: row.cashier,
    openingCash: opening,
    orderCount: orders.length,
    total,
    byPayment,
    cashSales: cash,
    returnCount: 0,
    cashRefunds: 0,
    expectedCash: opening + cash,
    debtSales: debt,
    debtOrderCount: debtN,
    debtCollected: [] as unknown[],
    cashDebtCollected: 0,
    shipCollected: 0,
    blockers,
  }
}

export function restCurrent(db: Db): ApiRes {
  const row = currentShift(db)
  if (!row) return fail('SHIFT_NOT_FOUND', 'Chưa mở ca.', 404)
  return ok(summary(db, row))
}

export function restOpen(db: Db, req: ApiReq, today: string, now = new Date()): ApiRes {
  const body = bodyObject(req) ?? {}
  const cash = vnd(body.openingCash)
  if (cash === null) return fail('VALIDATION_ERROR', 'Tiền đầu ca phải là số đồng ≥ 0.', 422, { field: 'openingCash' })
  const u = cashier(db)
  const id = `ca-${randomUUID()}`
  const at = isoUtc(now)
  try {
    db.prepare("INSERT INTO shifts (shift_id, status, open_slot, user_id, cashier, business_date, opened_at, opening_cash) VALUES (?, 'open', 1, ?, ?, ?, ?, ?)")
      .run(id, u.id, u.name, today, at, cash)
  } catch {
    const open = currentShift(db)
    if (open) return fail('SHIFT_ALREADY_OPEN', `Đã có ca đang mở (${open.cashier}).`, 409, { shift: shiftRef(open) })
    return fail('POS_SHIFT_DB', 'Không ghi được ca.', 500)
  }
  return ok({ id, openedAt: at }, 201)
}

export function restClose(db: Db, req: ApiReq, now = new Date()): ApiRes {
  const body = bodyObject(req) ?? {}
  const counted = vnd(body.countedCash)
  if (counted === null) return fail('VALIDATION_ERROR', 'Tiền đếm được phải là số đồng ≥ 0.', 422, { field: 'countedCash' })
  const row = currentShift(db)
  if (!row) return fail('SHIFT_NOT_FOUND', 'Không có ca đang mở.', 404)
  if (String(body.shiftId ?? '') !== row.shift_id) return fail('SHIFT_MISMATCH', 'Ca gửi lên không phải ca đang mở.', 409, { shift: shiftRef(row) })
  const force = !!body.force
  const note = typeof body.note === 'string' ? body.note.trim().slice(0, 2000) : ''
  const sum = summary(db, row)
  if (sum.blockers.length && (!force || note === '')) {
    return fail('SHIFT_BLOCKED', 'Còn việc chưa xong trong ca — chốt bằng force kèm lý do.', 409, { blockers: sum.blockers })
  }
  const at = isoUtc(now)
  const report: Record<string, unknown> = { ...sum, closedAt: at, countedCash: counted, difference: counted - sum.expectedCash, forced: force }
  if (note !== '') report.note = note
  const n = db.prepare("UPDATE shifts SET status = 'closed', open_slot = NULL, closed_at = ?, closed_by = ?, counted_cash = ?, expected_cash = ?, forced = ?, note = ?, report = ? WHERE shift_id = ? AND open_slot = 1")
    .run(at, cashier(db).id, counted, sum.expectedCash, force ? 1 : 0, note, JSON.stringify(report), row.shift_id)
  if (Number(n.changes) !== 1) return fail('SHIFT_NOT_FOUND', 'Ca vừa được chốt ở nơi khác.', 409)
  return ok(report)
}
