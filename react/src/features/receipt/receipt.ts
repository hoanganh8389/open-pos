import { formatQty, formatVnd, roundQty, toVnd } from '@tgs/pos-core'
import type { Order } from '@/api/types'
import { issuedVoucherLines, type IssuedVoucher, type VoucherUse } from '@/features/voucher/shopVoucher'

// Bill bán hàng (docs 07 §2 features/receipt/receipt.ts): MỘT nguồn dựng nội dung cho cả xem trước lẫn in, nên hai bản
// luôn giống nhau. Bố cục và câu chữ theo bill POS cũ (tgs_pos/assets/js/pos-receipt-template.js), khổ 80mm.

// [2026-12-14 Võ Hoàng] NT-BH-113 (main): logo + website chung khai ở BH17 — trống thì bill như cũ (hotline / website mặc định, QR hoá đơn) (đóng góp)
export type ReceiptStore = { name: string; address?: string; phone?: string; website?: string; hours?: string; logoUrl?: string }

/** Ghi chú hoá đơn thu ngân gõ lúc bán (module trả `note` từ 14/12; đơn không ghi chú → ''). [2026-12-14 10:50 AM Võ Hoàng] (đóng góp) */
export const orderNote = (o: object): string => String((o as { note?: unknown }).note ?? '').trim()

export type ReceiptRow = { label: string; value: string; strong?: boolean }

export type ReceiptModel = {
  store: { name: string; lines: string[]; logoUrl?: string }
  title: string
  meta: ReceiptRow[]
  /** `unit`: ĐVT lúc bán — SL và đơn giá in theo ĐVT này (POS cũ GIA_VA_DON_VI_TINH.md §6b). */
  /**
   * NT-BH-144 (chốt 26/12) nhóm bộ combo giá cố định: `kind: 'head'` = dòng tên bộ (chỉ `name`, một dòng, dài thì "…"), các dòng hàng của bộ
   * `inBundle` (tên + mã · ĐVT, SL thuộc bộ, giá gốc = đơn giá × SL; đơn giá / CK để trống), `kind: 'note'` = dòng cuối nhóm "Giá lẻ … - giảm …" (chỉ `name`).
   */
  items: { name: string; sku: string; unit: string; qty: string; price: string; discount: string; total: string; kind?: 'head' | 'note'; inBundle?: true }[]
  summary: ReceiptRow[]
  payment: ReceiptRow[]
  /** Điểm thành viên của đơn (khách có hồ sơ điểm): tích, dùng, còn lại, voucher phát hành. Rỗng = không in. */
  loyalty: ReceiptRow[]
  footer: string[][]
  /** Có = bản in thử từ dữ liệu giả, in đậm trên đầu và cuối bill. */
  testMark?: string
}

const DEFAULT_HOTLINE = '1900 636605'
const DEFAULT_WEBSITE = 'thegioisua.com'

/** Che SĐT khách như bill cũ: chỉ hiện 4 số cuối. */
export function maskPhone(phone: string): string {
  const p = phone.trim()
  return p.length <= 4 ? p : `${'*'.repeat(p.length - 4)}${p.slice(-4)}`
}

function formatDateTime(iso: string): string {
  const d = new Date(iso)
  const pad = (n: number) => String(n).padStart(2, '0')
  return `${pad(d.getDate())}/${pad(d.getMonth() + 1)}/${d.getFullYear()} ${pad(d.getHours())}:${pad(d.getMinutes())}:${pad(d.getSeconds())}`
}

export type ReceiptCtx = {
  store: ReceiptStore
  cashier: string
  test?: boolean
  /** Tên hình thức thanh toán theo mã (bootstrap.paymentMethods). */
  methodName?: (code: string) => string
  /** [2027-01-02 Võ Hoàng] G9c: đơn bán khi mất mạng ở shop bật hàng chờ hoá đơn → chân bill báo hoá đơn phát hành sau + chỗ tra cứu (đóng góp) */
  einvoiceLater?: { lookupUrl: string }
}

// [2026-12-26 Võ Hoàng] NGHIEM-THU — NT-BH-144 chốt 26/12: bill nhóm hàng theo bộ combo giá cố định — dòng tên bộ (chỉ tên, "× n" khi bộ lặp n > 1 lần),
//   dưới là từng hàng của bộ in như dòng thường (SL, đơn giá, CK = tiền giảm chia vào hàng cho bộ, thành tiền), cuối nhóm "Giá lẻ … - giảm …". Dòng góp
//   vào nhiều bộ in một lần dưới mỗi bộ theo phần của bộ; phần dư ngoài bộ in dòng thường. Chỉ đổi cách in: tiền dòng đơn, tổng, thuế giữ nguyên (LUẬT I-0) (đóng góp)
type ComboLine = Order['lines'][number]

/** Phần của một dòng đơn: SL (ĐVT bán), giá lẻ phần đó, thành tiền phần đó (gồm thuế). */
export type LineShare = { line: number; qty: number; gross: number; total: number }
/** Một bộ đã áp: định vị ở dòng đầu tiên có bộ; `shares` theo thứ tự dòng. */
export type ComboGroup = { at: number; name: string; times: number; shares: LineShare[] }

const r4 = (n: number) => roundQty(n)

/**
 * Chia dòng đơn theo bộ combo (`lines[].combo`, cần `qty` + `amount` — đơn từ 26/12). Phần của bộ: giá lẻ = đơn giá × SL thuộc bộ (làm tròn đồng), giảm =
 * `amount`. Phần cuối của dòng (phần dư ngoài bộ, không dư thì bộ cuối) nhận thành tiền còn lại để cộng các phần = thành tiền dòng. Đơn cũ / thiếu số liệu → null.
 */
export function comboGroups(lines: readonly ComboLine[]): { groups: ComboGroup[]; left: Map<number, LineShare> } | null {
  const groups = new Map<string, ComboGroup>()
  const left = new Map<number, LineShare>()
  for (const [i, l] of lines.entries()) {
    const cs = l.combo ?? []
    if (!cs.length) continue
    if (cs.some((c) => c.qty === undefined || c.amount === undefined || !(c.times >= 1))) return null
    const ratio = l.unitRatio > 0 ? l.unitRatio : 1
    const lineTotal = l.amount + l.taxAmount
    let qty = l.unitQty
    let used = 0
    let last: LineShare | undefined
    for (const c of cs) {
      const id = `${c.key}\u0000${c.code}`
      const g = groups.get(id) ?? { at: i, name: c.name, times: c.times, shares: [] }
      const q = r4(c.qty! / ratio)
      const gross = toVnd(l.unitPrice * q)
      last = { line: i, qty: q, gross, total: gross - c.amount! }
      g.shares.push(last)
      groups.set(id, g)
      qty = r4(qty - q)
      used += last.total
    }
    if (qty > 1e-9) left.set(i, { line: i, qty, gross: toVnd(l.unitPrice * qty), total: lineTotal - used })
    else last!.total += lineTotal - used // làm tròn thuế / giảm khác của dòng dồn vào phần cuối
  }
  return groups.size ? { groups: [...groups.values()], left } : null
}

// [2026-12-26 Võ Hoàng] NGHIEM-THU — chốt 26/12: thuế in TRÊN tổng thanh toán, mỗi thuế suất một dòng "Thuế GTGT 5%" … (tăng dần) — cộng các dòng = tổng
//   thuế của đơn (taxTotal). Thuế suất 0 % / KCT không in. Chỉ đổi cách in (đóng góp)
/** Thuế theo thuế suất: cộng `taxAmount` các dòng theo `taxRate`; lệch với `taxTotal` (nếu có) dồn vào thuế suất có tiền thuế lớn nhất. */
export function taxRows(order: Pick<Order, 'lines' | 'taxTotal'>): ReceiptRow[] {
  const by = new Map<number, number>()
  for (const l of order.lines) if (l.taxRate > 0) by.set(l.taxRate, (by.get(l.taxRate) ?? 0) + l.taxAmount)
  const rates = [...by.keys()].sort((a, b) => a - b)
  const diff = order.taxTotal - rates.reduce((t, r) => t + by.get(r)!, 0)
  if (diff && rates.length) {
    const top = rates.reduce((a, r) => (by.get(r)! > by.get(a)! ? r : a))
    by.set(top, by.get(top)! + diff)
  }
  return rates.filter((r) => by.get(r)).map((r) => ({ label: `Thuế GTGT ${formatQty(r)}%`, value: formatVnd(by.get(r)!) }))
}

export function buildReceipt(order: Order, ctx: ReceiptCtx): ReceiptModel {
  const hotline = ctx.store.phone || DEFAULT_HOTLINE
  const website = ctx.store.website || DEFAULT_WEBSITE
  let totalQty = 0
  let gross = 0
  type Item = ReceiptModel['items'][number]
  const lineRow = (l: Order['lines'][number], qty: number, lineGross: number, total: number): Item =>
    ({ name: l.name, sku: l.sku, unit: l.unitName, qty: formatQty(qty), price: formatVnd(l.unitPrice), discount: formatVnd(lineGross - total), total: formatVnd(total) })
  const label = (name: string) => ({ name, sku: '', unit: '', qty: '', price: '', discount: '', total: '' })
  const combo = comboGroups(order.lines)
  const items: Item[] = []
  for (const [i, l] of order.lines.entries()) {
    // [2026-12-24 Võ Hoàng] NGHIEM-THU — NT-DM-033: số lượng lẻ in đúng (0,3 không còn thành "0"), tiền dòng làm tròn đồng — mọi shop (đóng góp)
    const lineGross = toVnd(l.unitPrice * l.unitQty)
    const lineTotal = l.amount + l.taxAmount
    totalQty += l.unitQty
    gross += lineGross
    if (!combo || !l.combo?.length) { items.push(lineRow(l, l.unitQty, lineGross, lineTotal)); continue }
    for (const g of combo.groups.filter((x) => x.at === i)) {
      items.push({ ...label(g.times > 1 ? `${g.name} × ${formatQty(g.times)}` : g.name), kind: 'head' })
      // Chốt 26/12: hàng trong nhóm bộ chỉ in tên, SL và GIÁ GỐC (đơn giá gồm thuế × SL) — không đơn giá / CK; tiền giảm chỉ ở dòng cuối nhóm.
      for (const sh of g.shares) items.push({ ...lineRow(order.lines[sh.line]!, sh.qty, sh.gross, sh.gross), price: '', discount: '', inBundle: true })
      const retail = g.shares.reduce((t, x) => t + x.gross, 0)
      const saving = retail - g.shares.reduce((t, x) => t + x.total, 0)
      items.push({ ...label(`Giá lẻ ${formatVnd(retail)} - giảm ${formatVnd(saving)}`), kind: 'note' })
    }
    const rest = combo.left.get(i)
    if (rest) items.push(lineRow(l, rest.qty, rest.gross, rest.total))
  }
  const discount = gross - order.total
  const c = order.customer

  const loyalty: ReceiptRow[] = []
  const l = order.loyalty
  if (l) {
    if (l.earned) loyalty.push({ label: 'Điểm tích đơn này', value: `+${formatVnd(l.earned)}` })
    if (l.redeemed) loyalty.push({ label: 'Điểm đã đổi', value: `−${formatVnd(l.redeemed)}` })
    loyalty.push({ label: `Điểm còn (hạng ${l.tierName})`, value: formatVnd(l.balanceAfter) })
    for (const v of l.vouchers) loyalty.push({ label: `Voucher ${v.code}`, value: v.discountType === 'percent' ? `${v.discountValue}%` : formatVnd(v.discountValue) })
  }
  for (const c of order.usedVouchers ?? []) loyalty.push({ label: `Đã dùng voucher ${c}`, value: '✓' })
  // Voucher TGS / hãng (kế toán NT-BH-026): TGS đã nằm ở cột CK; hãng là dòng thanh toán. Voucher lần mua sau tự phát in mã cho khách.
  const v = order as { voucherUses?: VoucherUse[]; issuedVouchers?: IssuedVoucher[] }
  for (const u of v.voucherUses ?? []) if (u.issuer === 'tgs') loyalty.push({ label: `Voucher ${u.code} (${u.campaignName})`, value: `−${formatVnd(u.amount)}` })
  loyalty.push(...issuedVoucherLines(v.issuedVouchers))
  const brand = (v.voucherUses ?? []).filter((u) => u.issuer === 'brand')
  const due = order.total - brand.reduce((t, u) => t + u.amount, 0)

  const payment: ReceiptRow[] = []
  for (const u of brand) payment.push({ label: `Voucher ${u.code} (${u.campaignName})`, value: formatVnd(u.amount) })
  const p = order.payment
  // [2026-12-10 Võ Hoàng] NT-BH-108: đơn ghi nợ — in phần khách đã trả + "Còn nợ", không in tiền thối.
  const debt = (order as { debt?: { amount: number } }).debt?.amount ?? 0
  // [2026-12-11 06:30 PM Võ Hoàng] NGHIEM-THU — NT-BH-111: tiền ship thu hộ in dòng riêng, không nằm trong tổng tiền hàng; phần thu gồm cả ship (đóng góp)
  const ship = order.shipCollect?.amount ?? 0
  if (p.mode === 'cash' && debt > 0) {
    payment.push({ label: 'Tiền mặt', value: formatVnd(due + ship - debt) })
    payment.push({ label: 'Khách thanh toán', value: formatVnd(p.cashGiven) })
    payment.push({ label: 'Còn nợ', value: formatVnd(debt) })
  } else if (p.mode === 'cash') {
    payment.push({ label: 'Tiền mặt', value: formatVnd(due + ship) })
    payment.push({ label: 'Khách thanh toán', value: formatVnd(p.cashGiven) })
    payment.push({ label: 'Tiền trả lại khách', value: formatVnd(p.change ?? p.cashGiven - due - ship) })
  } else if (p.mode === 'credit') {
    payment.push({ label: 'Chưa thanh toán', value: formatVnd(order.total) })
  } else if (p.mode === 'qr') {
    payment.push({ label: 'Chuyển khoản QR', value: formatVnd(due) })
  } else {
    // Chia tiền: mỗi hình thức một dòng, voucher kèm số tờ; không có tiền thối.
    for (const part of p.parts) {
      const name = ctx.methodName?.(part.method) ?? part.method
      payment.push({ label: part.voucherCount ? `${name} (${part.voucherCount} tờ)` : name, value: formatVnd(part.amount) })
    }
    payment.push({ label: 'Khách thanh toán', value: formatVnd(p.parts.reduce((sum, x) => sum + x.amount, 0)) })
    if (debt > 0) payment.push({ label: 'Còn nợ', value: formatVnd(debt) })
  }

  return {
    store: {
      name: ctx.store.name,
      lines: [`${hotline}  |  ${website}`, ...(ctx.store.address ? [ctx.store.address] : []), ...(ctx.store.hours ? [`Giờ mở cửa: ${ctx.store.hours}`] : [])],
      ...(ctx.store.logoUrl ? { logoUrl: ctx.store.logoUrl } : {}),
    },
    title: 'PHIẾU BÁN HÀNG',
    meta: [
      { label: 'Số HĐ', value: order.code },
      { label: 'Ngày', value: formatDateTime(order.createdAt) },
      { label: 'Thu ngân', value: ctx.cashier },
      ...(c.id ? [{ label: 'Khách hàng', value: c.name }] : []),
      ...(c.phone ? [{ label: 'Số điện thoại', value: maskPhone(c.phone) }] : []),
      ...(orderNote(order) ? [{ label: 'Ghi chú', value: orderNote(order) }] : []),
    ],
    items,
    summary: [
      { label: 'Số lượng mặt hàng', value: formatQty(totalQty) },
      { label: 'Tổng tiền hàng', value: formatVnd(gross) },
      ...(discount > 0 ? [{ label: 'Tổng giảm giá', value: `-${formatVnd(discount)}` }] : []),
      ...taxRows(order),
      { label: 'TỔNG THANH TOÁN', value: formatVnd(order.total), strong: true },
      ...(ship > 0 ? [{ label: 'Tiền ship thu hộ', value: formatVnd(ship) }, { label: 'Khách trả (gồm ship)', value: formatVnd(order.total + ship) }] : []),
    ],
    payment,
    loyalty,
    // [2026-12-23 10:55 PM Võ Hoàng] NGHIEM-THU — chốt 23/12 mục 5: bỏ dòng "Hoá đơn: kế toán phát hành sau" và QR tra hoá đơn (NT-BH-078) ở mọi shop (đóng góp)
    footer: [
      ['Giá trên đã bao gồm thuế GTGT', 'Phiếu bán hàng có giá trị xuất hóa đơn trong ngày.'],
      ['Quý khách vui lòng không đổi / trả.', 'Cảm ơn Quý khách và Hẹn gặp lại!'],
      [`Hotline: ${hotline}`, `Đặt hàng trực tuyến: ${website}`],
      ...(ctx.einvoiceLater ? [['Hoá đơn điện tử sẽ được phát hành sau', `Tra cứu hoá đơn tại: ${ctx.einvoiceLater.lookupUrl || website}`]] : []),
    ],
    ...(ctx.test ? { testMark: 'BẢN THỬ — DỮ LIỆU GIẢ, KHÔNG CÓ GIÁ TRỊ' } : {}),
  }
}

/**
 * Bill Z (dòng 0đ của mã không gửi thuế — ô Gửi lên thuế, không đọc chữ cuối mã — và dòng chuyển tay) in ngay sau bill chính trong cùng một lượt in, như POS
 * cũ (docs bill-z-va-hang-tang.md). Không có bill Z thì null.
 */
export function buildZReceipt(order: Order, ctx: ReceiptCtx): ReceiptModel | null {
  const z = order.zBill
  if (!z?.lines.length) return null
  const main = buildReceipt({ ...order, code: z.code, lines: z.lines, subtotal: 0, taxTotal: 0, total: 0, payment: { mode: 'credit' }, usedVouchers: [] }, ctx)
  return {
    ...main,
    loyalty: [],
    title: 'PHIẾU HÀNG TẶNG (BILL Z)',
    meta: [...main.meta.slice(0, 1), { label: 'Kèm phiếu bán', value: order.code }, ...main.meta.slice(1)],
    summary: [{ label: 'Số lượng mặt hàng', value: formatQty(z.lines.reduce((t, l) => t + l.unitQty, 0)) }],
    payment: [{ label: 'Hàng tặng kèm', value: 'Không thu tiền' }],
  }
}

const esc = (s: string) =>
  s.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#39;')

const row = (r: ReceiptRow) =>
  `<div class="r-row${r.strong ? ' r-strong' : ''}"><span>${esc(r.label)}</span><span>${esc(r.value)}</span></div>`

/** CSS của bill, dùng chung cho khung xem trước và trang in (giấy nhiệt 80mm, chữ đen). */
export const RECEIPT_CSS = `
.receipt { width: 72mm; margin: 0 auto; font-family: Arial, Helvetica, sans-serif; font-size: 11px; color: black; line-height: 1.35; }
.receipt .r-center { text-align: center; }
.receipt .r-logo { display: block; max-width: 48mm; max-height: 18mm; margin: 0 auto 3px; object-fit: contain; }
.receipt .r-store { font-weight: 700; font-size: 13px; text-transform: uppercase; }
.receipt .r-title { font-weight: 700; font-size: 14px; margin: 6px 0 4px; }
.receipt .r-test { border: 1.5px dashed black; font-weight: 700; padding: 2px; margin: 4px 0; text-align: center; }
.receipt .r-div { border-top: 1px dashed black; margin: 5px 0; }
.receipt .r-row { display: flex; justify-content: space-between; gap: 8px; }
.receipt .r-row span:last-child { text-align: right; white-space: nowrap; }
.receipt .r-strong { font-weight: 700; font-size: 13px; }
.receipt table { width: 100%; border-collapse: collapse; font-size: inherit; }
.receipt th { font-weight: 700; text-align: right; border-bottom: 1px solid black; padding: 2px 0; }
.receipt th:first-child, .receipt td:first-child { text-align: left; }
.receipt td { text-align: right; vertical-align: top; padding: 2px 0; }
.receipt th + th, .receipt td + td { padding-left: 4px; white-space: nowrap; }
.receipt .r-sub { font-size: 9px; }
.receipt tr.r-head td { font-weight: 700; padding-bottom: 0; }
.receipt .r-clip { max-width: 70mm; overflow: hidden; white-space: nowrap; text-overflow: ellipsis; }
.receipt td.r-in { padding-left: 6px; }
.receipt td.r-combo { text-align: left; font-style: italic; padding-top: 0; }
.receipt .r-foot { text-align: center; font-size: 10px; margin-top: 4px; }
.receipt .r-foot div + div { margin-top: 1px; }
.receipt .r-foot > div { margin-bottom: 4px; }
`

export function renderReceiptHtml(m: ReceiptModel): string {
  const test = m.testMark ? `<div class="r-test">${esc(m.testMark)}</div>` : ''
  const items = m.items
    .map(
      (i) =>
        i.kind === 'head'
          ? `<tr class="r-head"><td colspan="5"><div class="r-clip">${esc(i.name)}</div></td></tr>`
          : i.kind === 'note'
            ? `<tr><td class="r-combo r-in" colspan="5">${esc(i.name)}</td></tr>`
            : `<tr><td${i.inBundle ? ' class="r-in"' : ''}><div>${esc(i.name)}</div><div class="r-sub">${esc(i.sku)} · ${esc(i.unit)}</div></td><td>${i.qty}</td><td>${i.price}</td><td>${i.discount}</td><td>${i.total}</td></tr>`,
    )
    .join('')
  return `<div class="receipt">
${test}
<div class="r-center">${m.store.logoUrl ? `<img class="r-logo" src="${esc(m.store.logoUrl)}" alt="">` : ''}<div class="r-store">${esc(m.store.name)}</div>${m.store.lines.map((l) => `<div>${esc(l)}</div>`).join('')}
<div class="r-title">${esc(m.title)}</div></div>
${m.meta.map(row).join('')}
<div class="r-div"></div>
<table><thead><tr><th>Tên hàng</th><th>SL</th><th>Đơn giá</th><th>CK</th><th>Thành tiền</th></tr></thead><tbody>${items}</tbody></table>
<div class="r-div"></div>
${m.summary.map(row).join('')}
<div class="r-div"></div>
${m.payment.map(row).join('')}
<div class="r-div"></div>
${m.loyalty.length ? `${m.loyalty.map(row).join('')}<div class="r-div"></div>` : ''}
<div class="r-foot">${m.footer.map((g) => `<div>${g.map((l) => `<div>${esc(l)}</div>`).join('')}</div>`).join('')}</div>
${test}
</div>`
}
