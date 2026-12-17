// [2026-12-10 Võ Hoàng] NGHIEM-THU — NT-BH-109: đơn online — nhãn trạng thái, nút theo trạng thái, Hoàn tất (điền sẵn hoá đơn), mô tả nhật ký / yêu cầu (hàm thuần) (đóng góp)
import type { Bootstrap, Product } from '@/api/types'
import { ONLINE_MANUAL_SOURCE, type CancelKind, type OnlineEvent, type OnlineOrder, type OnlineRequest, type OnlineStatus } from '@/api/hooks/online'
import { toCartProduct, type OnlineFill } from '@/features/cart/cartLogic'

export const ONLINE_STATUS_LABEL: Record<OnlineStatus, string> = { new: 'Mới', confirmed: 'Đã xác nhận', shipping: 'Đang giao', done: 'Hoàn tất', cancelled: 'Đã huỷ' }
export const CANCEL_KIND_LABEL: Record<CancelKind, string> = { customer: 'Khách huỷ', bom: 'Khách bom hàng', shop: 'Shop huỷ' }
export const COMPLAINT_KIND_LABEL: Record<string, string> = { wrong_item: 'Sai hàng', missing: 'Thiếu hàng', damaged: 'Hàng hỏng / móp', late: 'Giao trễ', attitude: 'Thái độ', other: 'Khác' }
export const COMPLAINT_STATUS_LABEL = { new: 'Mới', processing: 'Đang xử lý', resolved: 'Đã xong' } as const
export const SENDER_LABEL: Record<string, string> = { customer: 'Khách', bot: 'Bot', staff: 'Nhân viên' }
const FIELD_LABEL: Record<string, string> = { customerName: 'tên', phone: 'SĐT', address: 'địa chỉ', note: 'ghi chú', shipFee: 'phí ship', lines: 'hàng' }

/** Tạm tính theo giá bot báo (chỉ để xem; bán theo bảng giá cửa hàng). */
export const onlineSubtotal = (o: Pick<OnlineOrder, 'lines'>) => o.lines.reduce((s, l) => s + l.qty * l.price, 0)

export type ShopAction = 'confirm' | 'ship' | 'complete' | 'cancel'
/** Nút shop bấm được theo trạng thái (khách đến lấy thì Hoàn tất thẳng, không cần Đang giao). */
export function shopActions(status: OnlineStatus): ShopAction[] {
  if (status === 'new') return ['confirm', 'ship', 'complete', 'cancel']
  if (status === 'confirmed') return ['ship', 'complete', 'cancel']
  if (status === 'shipping') return ['complete', 'cancel']
  return []
}

// [2026-12-11 02:37 PM Võ Hoàng] NGHIEM-THU — NT-BH-114: Hẹn lại — chỉ đơn Mới / Đã xác nhận (máy chủ chặn 409 trạng thái khác); giờ hẹn phải sau lúc này (đóng góp)
export const canReschedule = (status: OnlineStatus) => status === 'new' || status === 'confirmed'

/** Giá trị ô datetime-local (giờ máy) → ISO có múi giờ để gửi máy chủ; trả lỗi nếu trống / sai / không sau `now`. */
export function appointmentIso(local: string, now: Date = new Date()): { iso: string } | { error: string } {
  if (!local.trim()) return { error: 'Chọn giờ hẹn.' }
  const d = new Date(local)
  if (Number.isNaN(d.getTime())) return { error: 'Giờ hẹn không hợp lệ.' }
  if (d.getTime() <= now.getTime()) return { error: 'Giờ hẹn phải sau lúc này.' }
  return { iso: d.toISOString() }
}

/** Một dòng giờ hẹn: "Hẹn 14:30 12/12 — gọi lại". */
export function appointmentText(at: string | null | undefined, note?: string | null): string {
  if (!at) return ''
  const t = new Date(at).toLocaleString('vi-VN', { hour: '2-digit', minute: '2-digit', day: '2-digit', month: '2-digit' })
  return `Hẹn ${t}${note?.trim() ? ` — ${note.trim()}` : ''}`
}

/**
 * Loại huỷ được chọn (chốt 10/12): khách huỷ trước khi giao không tính bom; đang giao mà khách không nhận = khách bom;
 * đơn còn Mới thì không ghi bom.
 */
export function cancelKinds(status: OnlineStatus): CancelKind[] {
  if (status === 'new') return ['customer', 'shop']
  if (status === 'confirmed') return ['customer', 'bom', 'shop']
  if (status === 'shipping') return ['bom', 'shop']
  return []
}

const patchText = (p: Record<string, unknown>) => Object.entries(p)
  .map(([k, v]) => `${FIELD_LABEL[k] ?? k}: ${k === 'lines' && Array.isArray(v) ? v.map((l: { sku?: string; qty?: number }) => `${l.sku} × ${l.qty}`).join('; ') : String(v)}`)
  .join(' · ')

/** Một dòng mô tả yêu cầu bot gửi lúc đơn đang giao. */
export function requestText(r: Pick<OnlineRequest, 'kind' | 'payload'>): string {
  if (r.kind === 'cancel') return `Huỷ đơn${r.payload.reason ? ` — ${String(r.payload.reason)}` : ''} (duyệt = khách bom)`
  return `Sửa ${patchText((r.payload.patch ?? r.payload) as Record<string, unknown>)}`
}

const EVENT_LABEL: Record<string, string> = {
  created: 'Lập đơn', confirmed: 'Xác nhận', shipping: 'Giao đi', done: 'Hoàn tất', cancelled: 'Huỷ', updated: 'Sửa thông tin', lines_changed: 'Sửa hàng',
  request: 'Gửi yêu cầu (đơn đang giao)', request_resolved: 'Xử lý yêu cầu', note: 'Ghi chú', shop_notice: 'Shop báo khách',
  messages: 'Thêm tin nhắn', payment_notice: 'Báo chuyển khoản', complaint: 'Khiếu nại', complaint_updated: 'Xử lý khiếu nại',
  rescheduled: 'Hẹn lại', /* [2026-12-11 02:37 PM Võ Hoàng] NGHIEM-THU — NT-BH-114: nhật ký hẹn lại (đóng góp) */
}
/** Nhật ký đơn: ai (bot / shop) làm gì. */
export function eventText(e: Pick<OnlineEvent, 'kind' | 'side' | 'data' | 'actorName'>): string {
  const who = e.side === 'bot' ? 'Bot' : (e.actorName ?? 'Shop')
  const d = e.data ?? {}
  const extra = typeof d.reason === 'string' ? d.reason : typeof d.text === 'string' ? d.text : typeof d.note === 'string' ? d.note : ''
  const head = typeof d.kindLabel === 'string' ? `${EVENT_LABEL[e.kind] ?? e.kind} (${d.kindLabel})`
    : e.kind === 'request_resolved' ? (d.accepted ? 'Duyệt yêu cầu' : 'Từ chối yêu cầu') : (EVENT_LABEL[e.kind] ?? e.kind)
  if (e.kind === 'rescheduled' && typeof d.at === 'string') return `${who}: ${appointmentText(d.at, typeof d.note === 'string' ? d.note : '')}`
  return `${who}: ${head}${extra ? ` — ${extra}` : ''}`
}

// [2026-12-17 Võ Hoàng] NGHIEM-THU — đơn online: kênh của hoá đơn khi Hoàn tất. Bot tính khuyến mại theo kênh online; nguồn bot gửi (vd FB) không
//   trùng mã kênh nào mà để trống thì hoá đơn về kênh mặc định Gần shop (tại quầy) → khuyến mại chỉ cho online không áp (đóng góp)
const SOURCE_ALIAS: Record<string, string[]> = { FB: ['FACEBOOK'], FACEBOOK: ['FACEBOOK'], ZL: ['ZALO'], ZALO: ['ZALO'], IG: ['IG', 'INSTAGRAM'], TT: ['TIKTOK', 'TIK TOK'], TIKTOK: ['TIKTOK', 'TIK TOK'], WEB: ['WEBSITE'] }
const fold = (s: string) => s.normalize('NFC').trim().toUpperCase()
/**
 * Mã kênh bán cho hoá đơn từ đơn online: trùng mã → trùng tên → kênh online có mã / tên chứa tên nguồn (FB → Facebook) → kênh online đầu tiên.
 * Đơn nhân viên lập tay (`tay`) giữ kênh mặc định. Không có kênh online nào → undefined (kênh mặc định).
 */
export function onlineSaleSource(source: string, list: readonly { code: string; name: string; kind?: 'online' | 'offline' }[]): string | undefined {
  const src = fold(source)
  if (!src || src === fold(ONLINE_MANUAL_SOURCE)) return undefined
  const exact = list.find((s) => fold(s.code) === src) ?? list.find((s) => fold(s.name) === src)
  if (exact) return exact.code
  const online = list.filter((s) => s.kind === 'online')
  const words = SOURCE_ALIAS[src] ?? [src]
  const near = online.find((s) => words.some((w) => fold(s.code).replace(/_/g, ' ').includes(w) || fold(s.name).includes(w)))
  return (near ?? online[0])?.code
}

export type OnlineFillResult = { fill: OnlineFill; missing: string[] }

/**
 * Hoàn tất: đơn online → phần điền sẵn cho hoá đơn: hàng theo danh mục máy bán (mã không có trong danh mục → `missing`), khách (SĐT + tên),
 * kênh theo nguồn (onlineSaleSource), phí ship → Tiền ship khách trả (công tắc shipCollect). Thanh toán hoá đơn này = Hoàn tất đơn online (lúc này mới ghi sổ).
 */
export function onlineFill(o: OnlineOrder, products: readonly Product[], boot: Bootstrap | undefined): OnlineFillResult {
  const bySku = new Map(products.map((p) => [p.sku, p]))
  const missing: string[] = []
  const lines: OnlineFill['lines'] = []
  for (const l of o.lines) {
    const product = bySku.get(l.sku)
    if (!product) missing.push(l.sku)
    else lines.push({ product: toCartProduct(product), ...(l.unitName ? { unitName: l.unitName } : {}), qty: l.qty })
  }
  const name = o.customerName.trim() || 'Khách online'
  const source = onlineSaleSource(o.source, boot?.saleSources ?? [])
  const shipFee = Math.max(0, Math.round(o.shipFee || 0))
  return {
    fill: {
      onlineOrderId: o.id, lines, customer: { name, phone: o.phone },
      ...(source ? { saleSource: source } : {}),
      ...(shipFee > 0 ? { ship: { payer: 'customer' as const, amount: shipFee } } : {}),
      note: [`Đơn online ${o.code}`, o.address.trim() ? `Giao: ${o.address.trim()}` : '', o.note.trim()].filter(Boolean).join(' · '),
    },
    missing,
  }
}
