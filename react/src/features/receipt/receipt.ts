import { formatVnd } from '@tgs/pos-core'
import type { Order } from '@/api/types'
import { issuedVoucherLines, type IssuedVoucher, type VoucherUse } from '@/features/voucher/shopVoucher'
import { einvoiceLookupLink, qrSvg } from './receiptQr'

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
  items: { name: string; sku: string; unit: string; qty: string; price: string; discount: string; total: string }[]
  summary: ReceiptRow[]
  payment: ReceiptRow[]
  /** Điểm thành viên của đơn (khách có hồ sơ điểm): tích, dùng, còn lại, voucher phát hành. Rỗng = không in. */
  loyalty: ReceiptRow[]
  footer: string[][]
  /** Có = bản in thử từ dữ liệu giả, in đậm trên đầu và cuối bill. */
  testMark?: string
  /** NT-BH-078: QR xem / tải hoá đơn điện tử (chỉ bill chính có dòng gửi thuế). Không có = không in. */
  einvoiceQr?: { url: string; svg: string }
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
  /** NT-BH-078: trang xem hoá đơn của website shop (boot `einvoiceLookupUrl`, plugin Viettel). Không có = không in QR. */
  einvoiceLookupUrl?: string
}

/**
 * NT-BH-078: bill chính có in QR xem hoá đơn không. Không in: bill thử (dữ liệu giả), shop chưa có trang xem hoá đơn, đơn chưa hoàn
 * tất, đơn không có dòng nào lên thuế (mọi dòng ô Gửi lên thuế = không). Bill Z không bao giờ in (buildZReceipt bỏ QR).
 */
export function einvoiceQrFor(order: Order, ctx: ReceiptCtx): ReceiptModel['einvoiceQr'] {
  if (ctx.test || !ctx.einvoiceLookupUrl) return undefined
  if (order.status && order.status !== 'completed') return undefined
  if (!order.lines.some((l) => l.sendTax !== false)) return undefined
  const url = einvoiceLookupLink(ctx.einvoiceLookupUrl, order.id)
  return url ? { url, svg: qrSvg(url) } : undefined
}

export function buildReceipt(order: Order, ctx: ReceiptCtx): ReceiptModel {
  const hotline = ctx.store.phone || DEFAULT_HOTLINE
  const website = ctx.store.website || DEFAULT_WEBSITE
  let totalQty = 0
  let gross = 0
  const items = order.lines.map((l) => {
    const lineGross = l.unitPrice * l.unitQty
    const lineTotal = l.amount + l.taxAmount
    totalQty += l.unitQty
    gross += lineGross
    return {
      name: l.name,
      sku: l.sku,
      unit: l.unitName,
      qty: formatVnd(l.unitQty),
      price: formatVnd(l.unitPrice),
      discount: formatVnd(lineGross - lineTotal),
      total: formatVnd(lineTotal),
    }
  })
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

  const einvoiceQr = einvoiceQrFor(order, ctx)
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
      { label: 'Số lượng mặt hàng', value: formatVnd(totalQty) },
      { label: 'Tổng tiền hàng', value: formatVnd(gross) },
      ...(discount > 0 ? [{ label: 'Tổng giảm giá', value: `-${formatVnd(discount)}` }] : []),
      { label: 'TỔNG THANH TOÁN', value: formatVnd(order.total), strong: true },
      { label: 'Trong đó thuế GTGT', value: formatVnd(order.taxTotal) },
      ...(ship > 0 ? [{ label: 'Tiền ship thu hộ', value: formatVnd(ship) }, { label: 'Khách trả (gồm ship)', value: formatVnd(order.total + ship) }] : []),
    ],
    payment,
    loyalty,
    footer: [
      ['Giá trên đã bao gồm thuế GTGT', 'Phiếu bán hàng có giá trị xuất hóa đơn trong ngày.'],
      ['Quý khách vui lòng không đổi / trả.', 'Cảm ơn Quý khách và Hẹn gặp lại!'],
      [`Hotline: ${hotline}`, `Đặt hàng trực tuyến: ${website}`],
      // [2026-12-11 06:30 PM Võ Hoàng] NGHIEM-THU — NT-BH-110: đơn chờ kế toán phát hành hoá đơn — bill báo, không có mã tra hoá đơn (đóng góp)
      ...(order.einvoiceHold ? [['Hoá đơn: kế toán phát hành sau']] : []),
    ],
    ...(ctx.test ? { testMark: 'BẢN THỬ — DỮ LIỆU GIẢ, KHÔNG CÓ GIÁ TRỊ' } : {}),
    ...(einvoiceQr ? { einvoiceQr } : {}),
  }
}

/**
 * Bill Z (dòng 0đ của mã không gửi thuế — ô Gửi lên thuế, không đọc chữ cuối mã — và dòng chuyển tay) in ngay sau bill chính trong cùng một lượt in, như POS
 * cũ (docs bill-z-va-hang-tang.md). Không có bill Z thì null.
 */
export function buildZReceipt(order: Order, ctx: ReceiptCtx): ReceiptModel | null {
  const z = order.zBill
  if (!z?.lines.length) return null
  const main = buildReceipt({ ...order, code: z.code, lines: z.lines, subtotal: 0, taxTotal: 0, total: 0, payment: { mode: 'credit' }, usedVouchers: [] }, { ...ctx, einvoiceLookupUrl: undefined })
  return {
    ...main,
    loyalty: [],
    title: 'PHIẾU HÀNG TẶNG (BILL Z)',
    meta: [...main.meta.slice(0, 1), { label: 'Kèm phiếu bán', value: order.code }, ...main.meta.slice(1)],
    summary: [{ label: 'Số lượng mặt hàng', value: formatVnd(z.lines.reduce((t, l) => t + l.unitQty, 0)) }],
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
.receipt .r-foot { text-align: center; font-size: 10px; margin-top: 4px; }
.receipt .r-foot div + div { margin-top: 1px; }
.receipt .r-foot > div { margin-bottom: 4px; }
.receipt .r-qr { text-align: center; margin: 6px 0 2px; font-size: 10px; }
.receipt .r-qr svg { width: 30mm; height: 30mm; display: block; margin: 0 auto 2px; }
`

export function renderReceiptHtml(m: ReceiptModel): string {
  const test = m.testMark ? `<div class="r-test">${esc(m.testMark)}</div>` : ''
  const items = m.items
    .map(
      (i) =>
        `<tr><td><div>${esc(i.name)}</div><div class="r-sub">${esc(i.sku)} · ${esc(i.unit)}</div></td><td>${i.qty}</td><td>${i.price}</td><td>${i.discount}</td><td>${i.total}</td></tr>`,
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
${m.einvoiceQr ? `<div class="r-qr">${m.einvoiceQr.svg}<div><b>Quét mã để xem / tải hoá đơn điện tử</b></div><div>Nhập TỔNG THANH TOÁN của bill để mở</div></div>` : ''}
${test}
</div>`
}
