// [2027-01-02 Võ Hoàng] G11 — máy ghi GỐC đơn bán tiền mặt: luật pos-core, KM pos-core, tồn, số từ dải WP, sổ + hộp thư đi một giao dịch (đóng góp)
/**
 * ĐƠN BÁN GHI Ở MÁY — bản TS của TGS_POS_Local_Orders (includes/class-tgs-pos-local-orders.php), cùng hợp đồng:
 *
 *   POST /pos/orders   OrderDraft → 201 { order, nextReservedCodes, einvoiceReview }; gửi lại cùng id đơn → 200 + Idempotent-Replayed: true
 *
 * Các bước giữ đúng thứ tự PHP: khuôn thân → gửi trùng → ca → luật kiểm đơn (checkOrderDraft của pos-core, cùng bộ giỏ mẫu TS == PHP)
 * → khuyến mại (promoCheck.ts) → kênh bán → tồn máy → số phiếu (dải WP đã cấp cho máy) → sổ + local_orders + outbox + trừ tồn trong MỘT
 * giao dịch SQLite. Không gọi mạng: mất mạng vẫn bán (P-0). Hộp thư đi đẩy đơn lên WP sau (outbox.ts).
 *
 * Bản thử: tiền mặt / chia tiền mặt + chuyển khoản + thẻ theo danh mục hình thức. Chưa có: QR chờ tiền, ghi nợ thật (theo công tắc
 * sellOnCredit đã kéo về vẫn chạy luật), bill Z, hạn mức KM, nhiều kho, đổi hàng, quyền giảm tay theo vai trò (dùng cờ manualPromo của shop).
 */
import { checkOrderDraft, debtorReady, ruleMessage, type RuleContext, type RuleDraft, type RuleResult } from '@tgs/pos-core'
import { type Db, isoUtc, tx } from './db'
import { type ApiReq, type ApiRes, bodyObject, dateOrEmpty, deviceIdOf, fail, isRecord, ok, sha256 } from './http'
import { cashier, cashMethod, methodsOfKind, productsBySku, promoDefs, ruleItem, shopSettings, stockRows, takeStock, type Product } from './master'
import { checkPromo } from './promoCheck'
import { claim, codeOfOrder, takeNext, unusedCodes } from './sequence'
import { currentShift } from './shift'

export const TOPIC = 'pos.order'

export type OrderEnv = {
  /** WP có trả lời lúc bán không (để đánh dấu đơn bán lúc mất mạng khi đẩy lên). */
  online: () => boolean
  /** Giờ + thứ theo giờ cửa hàng (tính lại KM). */
  clock: () => { time: string; weekday: number }
  now?: () => Date
  /** Sau khi ghi đơn xong (in bill…). Lỗi ở đây không làm hỏng đơn. */
  afterWrite?: (order: Record<string, unknown>) => void
}

type DraftLine = Record<string, unknown> & { lineId: string; sku: string; unitName: string; unitQty: number; clientUnitPrice: number }

/** Số điện thoại chuẩn (TGS_POS_Doc_Lap_Rest::normalize_phone). */
export function normalizePhone(raw: unknown): string {
  const d = String(raw ?? '').replace(/\D/g, '')
  return d.startsWith('84') && d.length === 11 ? `0${d.slice(2)}` : d
}

const clean = (v: unknown, max = 500) => String(v ?? '').replace(/[\u0000-\u001f]/g, ' ').trim().slice(0, max)

/** Khách trên đơn (OrderCustomer) — TGS_POS_Local_Orders::customer. */
export function customerOf(c: Record<string, unknown>): Record<string, string> {
  const extra: Record<string, string> = {}
  for (const k of ['email', 'address', 'companyName', 'taxCode']) {
    const v = c[k]
    if ((typeof v === 'string' || typeof v === 'number') && String(v).trim() !== '') extra[k] = clean(v)
  }
  if (c.phone) {
    const phone = normalizePhone(c.phone)
    return { id: phone, name: clean(c.name), phone, ...extra }
  }
  if (c.partnerId) return { id: clean(c.partnerId), name: '', phone: '', ...extra }
  return { id: '', name: 'Khách lẻ', phone: '' }
}

/** Phần OrderDraft luật đọc (rule_draft). */
export function ruleDraftOf(d: Record<string, unknown>): RuleDraft {
  const out: Record<string, unknown> = {
    lines: (Array.isArray(d.lines) ? d.lines : []).filter(isRecord),
    payment: isRecord(d.payment) ? d.payment : { mode: '' },
    clientTotal: d.clientTotal ?? null,
  }
  for (const k of ['reservedCode', 'shipCollect', 'loyalty', 'giftEntitlements']) if (d[k] !== undefined && d[k] !== null) out[k] = d[k]
  return out as unknown as RuleDraft
}

/** Khuôn payment của đơn (payment_of). */
export function paymentOf(p: Record<string, unknown>, res: RuleResult): Record<string, unknown> {
  const mode = String(p.mode ?? 'cash')
  if (mode === 'split') {
    const parts = (Array.isArray(p.parts) ? p.parts : []).filter(isRecord).map((x) => ({ method: String(x.method), amount: Math.trunc(Number(x.amount)) }))
    return { mode: 'split', parts, change: 0, ...(res.debt ? { debt: res.debt } : {}) }
  }
  if (mode === 'qr') return { mode: 'qr', change: 0 }
  return { mode: 'cash', cashGiven: Math.trunc(Number(p.cashGiven ?? 0)), change: res.change, ...(res.debt ? { debt: res.debt } : {}) }
}

/** Tiền đã thu ngay theo hình thức (received, không có phần QR / đối trừ ở bản thử). */
export function received(order: Record<string, unknown>, cashCode: string): Record<string, number> {
  const p = isRecord(order.payment) ? order.payment : {}
  const out: Record<string, number> = {}
  const mode = String(p.mode ?? 'cash')
  if (mode === 'cash') out[cashCode] = Number(order.total) - Number(isRecord(order.debt) ? order.debt.amount ?? 0 : 0)
  else if (mode === 'split') for (const x of (Array.isArray(p.parts) ? p.parts : []).filter(isRecord)) out[String(x.method)] = (out[String(x.method)] ?? 0) + Number(x.amount)
  return Object.fromEntries(Object.entries(out).filter(([, v]) => v > 0))
}

/** Số lượng theo ĐVT nhỏ nhất của từng mã (base_qty). */
export function baseQty(lines: DraftLine[], ruleLines: RuleResult['lines']): Record<string, number> {
  const ratio = new Map(ruleLines.map((l) => [l.lineId, l.unitRatio]))
  const out: Record<string, number> = {}
  for (const l of lines) out[l.sku] = (out[l.sku] ?? 0) + Number(l.unitQty) * (ratio.get(l.lineId) ?? 1)
  return Object.fromEntries(Object.entries(out).sort(([a], [b]) => (a < b ? -1 : a > b ? 1 : 0)))
}

/** Ghi chú dòng như kế toán lineNote (line_note). */
function lineNote(l: Record<string, unknown>): string | null {
  if ((typeof l.note === 'string' || typeof l.note === 'number') && String(l.note) !== '') return String(l.note)
  const r = typeof l.manualReason === 'string' ? l.manualReason.trim() : ''
  if (r === '') return null
  const gift = l.isGift === true && typeof l.giftKey === 'string' && l.giftKey.startsWith('tay:') && l.policyRef == null && l.promotionId == null
  if (gift) return `Quà ngoài CTKM: ${r}`
  const md = isRecord(l.manualDiscount) ? l.manualDiscount : null
  if (l.isGift !== true && md && Number(md.value) > 0) return `Giảm tay: ${r}`
  return null
}

/** Đơn hoàn tất (khuôn Order) từ nháp + kết quả luật + danh mục — build_order (không tách bill Z ở bản thử). */
export function buildOrder(draft: Record<string, unknown>, res: RuleResult, products: Record<string, Product>, meta: {
  code: string; shiftId: string; createdAt: string; cashier: string; cashierId: string; branch: { code: string; name: string; taxCode: string }; saleSourceName: string
}): Record<string, unknown> {
  const byId = new Map(res.lines.map((l) => [l.lineId, l]))
  const lines = (draft.lines as DraftLine[]).map((d) => {
    const r = byId.get(d.lineId)!
    const p = products[d.sku]
    const promo = d.promoDiscount !== undefined && d.manualDiscount === undefined ? Math.trunc(r.discount) : 0
    const line: Record<string, unknown> = {
      lineId: d.lineId,
      productId: String(d.productId ?? p?.id ?? d.sku),
      sku: d.sku,
      name: String(p?.name ?? d.sku),
      unitName: d.unitName,
      unitQty: Number(d.unitQty),
      unitRatio: r.unitRatio,
      clientUnitPrice: Math.trunc(Number(d.clientUnitPrice)),
      unitPrice: r.unitPrice,
      taxRate: r.taxRate,
      amount: r.net,
      taxAmount: r.tax,
      promoDiscount: promo,
      promotions: promo > 0 && d.promotionId ? [{ promotionId: Math.trunc(Number(d.promotionId)), amount: promo }] : [],
      itemId: p?.itemId ?? null,
      sendTax: p?.sendTax ?? true,
    }
    for (const k of ['isGift', 'giftKey', 'promotionId', 'policyRef', 'manualDiscount', 'manualReason', 'note', 'warehouseCode', 'zBill', 'xuatVat']) if (d[k] !== undefined && d[k] !== null) line[k] = d[k]
    const note = lineNote(d)
    if (note !== null) line.note = note
    return line
  })
  const order: Record<string, unknown> = {
    id: String(draft.id),
    code: meta.code,
    status: 'completed',
    businessDate: String(draft.businessDate),
    createdAt: meta.createdAt,
    customer: customerOf(isRecord(draft.customer) ? draft.customer : {}),
    lines,
    subtotal: res.subtotal,
    taxTotal: res.taxTotal,
    total: res.total,
    payment: paymentOf(draft.payment as Record<string, unknown>, res),
    flags: { oversold: false, promoMismatch: false },
    promotions: [],
    mirror: { status: 'done' },
    shiftId: meta.shiftId,
    cashier: meta.cashier,
    cashierId: meta.cashierId,
    branch: meta.branch,
    saleSourceName: meta.saleSourceName,
  }
  if (res.debt) order.debt = { amount: res.debt }
  if (draft.saleSource) order.saleSource = clean(draft.saleSource)
  if ((typeof draft.note === 'string' || typeof draft.note === 'number') && String(draft.note).trim() !== '') order.note = clean(draft.note, 2000)
  if (Array.isArray(draft.policyRefs) && draft.policyRefs.length) order.policyRefs = draft.policyRefs
  if (isRecord(draft.einvoiceDraft)) order.invoiceBuyer = Object.fromEntries(Object.entries(draft.einvoiceDraft).filter(([, v]) => ['string', 'number', 'boolean'].includes(typeof v)).map(([k, v]) => [k, clean(v)]))
  return order
}

function replay(db: Db, id: string): ApiRes | null {
  const row = db.prepare('SELECT response FROM local_orders WHERE order_id = ?').get(id) as { response: string } | undefined
  if (!row) return null
  return ok(JSON.parse(row.response), 200, { 'Idempotent-Replayed': 'true' })
}

/** Luật đã kiểm chứng TS == PHP: ctx theo cài đặt shop kéo về (cash / CK / thẻ; QR chưa ở bản thử). */
export function ruleContext(db: Db, catalog: RuleContext['catalog']): RuleContext {
  const s = shopSettings(db)
  return {
    catalog,
    allowManual: s.manualPromo,
    cashMethods: [cashMethod(db).code],
    payMethods: methodsOfKind(db, ['transfer', 'card']),
    qrMethods: [],
    minTotal: s.minTotal,
    allowDebt: !!s.features.sellOnCredit,
  }
}

/** POST /pos/orders. */
export function createOrder(db: Db, req: ApiReq, env: OrderEnv): ApiRes {
  const draft = bodyObject(req)
  if (!draft) return fail('VALIDATION_ERROR', 'Thân đơn không phải JSON.', 400)
  const id = String(draft.id ?? '')
  if (!/^[0-9a-f-]{8,64}$/i.test(id)) return fail('VALIDATION_ERROR', 'Thiếu id đơn (UUID).', 400, { field: 'id' })
  const date = dateOrEmpty(draft.businessDate)
  if (date === '') return fail('VALIDATION_ERROR', 'Ngày bán không hợp lệ.', 400, { field: 'businessDate' })
  if (!Array.isArray(draft.lines) || !isRecord(draft.payment)) return fail('VALIDATION_ERROR', 'Thiếu dòng hàng / thanh toán.', 400)
  for (const l of draft.lines) {
    if (!isRecord(l) || typeof l.lineId !== 'string' || typeof l.sku !== 'string' || typeof l.unitName !== 'string') {
      return fail('VALIDATION_ERROR', 'Dòng hàng thiếu lineId / sku / unitName.', 400, { field: 'lines' })
    }
  }
  const device = deviceIdOf(req, draft)
  const key = String(req.headers['idempotency-key'] ?? '').trim().slice(0, 100)

  const again = replay(db, id)
  if (again) return again
  const s = shopSettings(db)
  const shift = currentShift(db)
  if (!shift && s.requireOpenShift) return fail('SHIFT_NOT_OPEN', 'Chưa mở ca — mở ca rồi bán.', 409)
  const shiftId = shift ? shift.shift_id : `ngay-${date}`

  // Luật (pos-core).
  const lines = draft.lines as DraftLine[]
  const products = productsBySku(db, lines.map((l) => l.sku))
  const catalog = Object.fromEntries(Object.values(products).map((p) => [p.sku, ruleItem(p)]))
  const ctx = ruleContext(db, catalog)
  const ruleDraft = ruleDraftOf(draft)
  const cust = isRecord(draft.customer) ? draft.customer : {}
  if (cust.phone ? debtorReady(String(cust.name ?? '').trim(), normalizePhone(cust.phone)) : false) ruleDraft.debtorReady = true
  const res = checkOrderDraft(ruleDraft, ctx)
  if (!res.ok) {
    const first = res.issues[0]!
    const items = res.issues.filter((i) => i.code === first.code && i.sku !== undefined).map((i) => ({ sku: i.sku, lineId: i.lineId ?? '' }))
    return fail(first.code, ruleMessage(first.code, first.sku ?? ''), 422, { reason: `POS_${first.code}`, items, issues: res.issues })
  }

  // Kênh bán (NT-BH-031): mã lạ → 400; không gửi = kênh đầu danh sách.
  const source = typeof draft.saleSource === 'string' ? draft.saleSource : ''
  const src = source === '' ? s.saleSources[0] : s.saleSources.find((x) => x.code === source)
  if (!src && source !== '') return fail('VALIDATION_ERROR', 'Kênh bán không có hoặc đã ngừng dùng.', 400, { reason: 'POS_SALE_SOURCE' })
  const sourceName = src?.name ?? ''

  // Khuyến mại (pos-core evaluateLocalPolicies trên bộ chương trình đã kéo về).
  const ratio = Object.fromEntries(res.lines.map((l) => [l.lineId, l.unitRatio]))
  const channel = source !== '' ? source : (s.saleSources[0]?.code ?? '')
  const promo = checkPromo(draft, ratio, promoDefs(db), { branch: s.branch.code, docDate: date, channel, channelKind: s.saleSources.find((x) => x.code === channel)?.kind ?? '', at: env.clock() })
  if (promo) return fail(promo.code, promo.message, promo.status, promo.details)

  // Tồn máy (POS React chặn bán quá tồn, chốt 25/11).
  const need = baseQty(lines, res.lines)
  const short = stockRows(db, Object.keys(need)).filter((r) => (need[r.sku] ?? 0) > r.available + 1e-7).map((r) => ({ sku: r.sku, need: need[r.sku], have: r.available }))
  if (short.length) return fail('OUT_OF_STOCK', `Không đủ tồn: ${short.map((x) => x.sku).join(', ')}.`, 409, { reason: 'POS_STOCK_SHORT', items: short })

  const now = env.now?.() ?? new Date()
  const createdAt = isoUtc(now)
  const online = env.online()
  const cash = cashMethod(db)
  const u = cashier(db)
  let order: Record<string, unknown> = {}
  let response: Record<string, unknown> = {}
  try {
    tx(db, () => {
      // Số phiếu: số máy gửi (còn trong dải WP đã cấp cho máy) hoặc số kế tiếp của dải; hết số → không ghi.
      let code = codeOfOrder(db, id)
      if (code === null) {
        const sent = typeof draft.reservedCode === 'string' ? draft.reservedCode : ''
        code = claim(db, sent, id, now).ok ? sent.trim().toUpperCase() : takeNext(db, id, now)
      }
      if (code === null) throw new CodePoolEmpty()
      order = buildOrder(draft, res, products, {
        code, shiftId, createdAt, cashier: u.name, cashierId: u.id, branch: { code: s.branch.code, name: s.branch.name, taxCode: s.branch.taxCode }, saleSourceName: sourceName,
      })
      response = { order, nextReservedCodes: unusedCodes(db, now).filter((c) => c !== code), einvoiceReview: { required: false, lines: [], warnings: [] } }
      const got = received(order, cash.code)
      const saleId = writeLedger(db, order, got, cash, date, createdAt)
      db.prepare(`INSERT INTO local_orders (order_id, idem_key, request_hash, code, device_id, user_id, shift_id, business_date, total, cash_in, offset_in, status, payments, ledger_sale_id, response, created_at, offline_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, ?, ?, ?, ?, ?, ?)`)
        .run(id, key, sha256(req.rawBody), code, device, u.id, shiftId, date, Number(order.total), got[cash.code] ?? 0, String(order.status), JSON.stringify(got), saleId, JSON.stringify(response), createdAt, online ? null : createdAt)
      // Hộp thư đi: đúng thân máy bán gửi (id đơn làm khoá gửi trùng ở WP) + số máy đã dùng.
      const outbound = { ...draft, reservedCode: code, branchCode: s.branch.code }
      db.prepare("INSERT INTO outbox (topic, ref_id, ref_code, payload, status, attempts, next_at, created_at) VALUES (?, ?, ?, ?, 'pending', 0, ?, ?)")
        .run(TOPIC, id, code, JSON.stringify({ draft: outbound, order, soldOffline: !online, soldAt: createdAt }), createdAt, createdAt)
      takeStock(db, need)
    })
  } catch (e) {
    if (e instanceof CodePoolEmpty) return fail('POS_CODE_POOL_EMPTY', 'Máy đã dùng hết số phiếu WP cấp — nối mạng để máy xin thêm số rồi bán tiếp.', 409)
    throw e
  }
  try {
    env.afterWrite?.(order)
  } catch {
    // nuot-loi: in bill lỗi không làm hỏng đơn đã ghi
  }
  return ok(response, 201)
}

class CodePoolEmpty extends Error {}

/** Sổ tại máy: phiếu bán (10) + dòng hàng + phiếu thu (7) mỗi hình thức — phần cột chính của TGS_POS_Order_Mapper. */
function writeLedger(db: Db, order: Record<string, unknown>, got: Record<string, number>, cash: { code: string; name: string }, date: string, createdAt: string): number {
  const code = String(order.code)
  const promo = (order.lines as Record<string, unknown>[]).reduce((a, l) => a + Number(l.promoDiscount ?? 0), 0)
  const head = db.prepare(`INSERT INTO local_ledger (local_ledger_type, local_ledger_code, local_ledger_title, local_ledger_note, local_ledger_total_amount, local_ledger_discount,
    local_ledger_source_id, local_ledger_parent_id, local_ledger_person_meta, local_ledger_advance_meta, local_ledger_date, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)`)
  const sale = head.run(10, code, `Phiếu bán hàng ${code}`, String(order.note ?? ''), Number(order.total), Math.floor(promo), `pos:${String(order.id)}`, null,
    JSON.stringify(order.customer), JSON.stringify({ pos_sale_source: order.saleSourceName, shift_id: order.shiftId }), date, createdAt)
  const saleId = Number(sale.lastInsertRowid)
  const item = db.prepare(`INSERT INTO local_ledger_item (local_ledger_id, local_ledger_item_sku, local_ledger_item_name, local_ledger_item_quantity, local_ledger_item_unit_quantity,
    local_ledger_item_unit_ratio, local_ledger_item_unit_name, local_ledger_item_price, local_ledger_item_discount_amount, local_ledger_item_tax_percent, local_ledger_item_tax_amount,
    local_ledger_item_price_after_discount, local_ledger_item_gift_type, local_ledger_item_note, local_ledger_item_meta) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)`)
  for (const l of order.lines as Record<string, unknown>[]) {
    const ratio = Number(l.unitRatio)
    item.run(saleId, String(l.sku), String(l.name), Number(l.unitQty) * ratio, Number(l.unitQty), ratio, String(l.unitName), Number(l.unitPrice), Number(l.promoDiscount ?? 0),
      Number(l.taxRate), Number(l.taxAmount), Number(l.amount) + Number(l.taxAmount), l.isGift ? 1 : 0, String(l.note ?? ''), JSON.stringify({ lineId: l.lineId, policyRef: l.policyRef ?? null }))
  }
  let i = 0
  for (const [method, amount] of Object.entries(got)) {
    i++
    const rc = `${code}-T${i}`
    head.run(7, rc, `Phiếu thu ${rc} (Thu tiền từ ${code})`, method === cash.code ? cash.name : method, amount, 0, `pos:${String(order.id)}:thu:${i}`, saleId, null, JSON.stringify({ method }), date, createdAt)
  }
  return saleId
}
