// Hoá đơn điện tử tại quầy (NT-BH-034) — luật làm y POS cũ, hàm thuần (không DOM, không gọi mạng):
//  • taxBuyerRequirement — assets/js/pos-tax-lookup.js `taxBuyerRequirement` (ô bắt buộc theo loại mã số thuế)
//  • isPlaceholderBuyerName / buyerDisplayName — assets/js/tgs-retail-buyer.js (nhãn "Khách lẻ" → "Bán cho người tiêu dùng")
//  • classifyReviewItem — assets/js/pos-payment.js `applyItemReviewData` (dòng nào gửi thuế, dòng nào khoá)
// Máy chủ kế toán (module pos, `pos.order.invoice-buyer`) kiểm lại cùng luật người mua.

/** Nhãn trên hoá đơn khi không có tên người mua — trùng TGS_RETAIL_BUYER_LABEL của website. */
export const RETAIL_BUYER_LABEL = 'Bán cho người tiêu dùng'

/** Chỉ còn chữ số của mã (bỏ gạch, khoảng trắng). */
export const taxDigits = (v: string | null | undefined): string => String(v ?? '').replace(/\D/g, '')

/** Mã số thuế: 10 số (doanh nghiệp), 12 số (căn cước công dân), 13 số (chi nhánh). Trống = không lỗi. */
export function taxFormatError(digits: string): string {
  if (!digits) return ''
  if (digits.length !== 10 && digits.length !== 12 && digits.length !== 13) {
    return 'Mã số thuế phải có 10 số, 12 số nếu là căn cước công dân, hoặc 13 số nếu là chi nhánh.'
  }
  return ''
}

/** Tên là nhãn nội bộ ("Khách lẻ", "khach hang le", "Khách vãng lai") hoặc trống. */
export function isPlaceholderBuyerName(name: string | null | undefined): boolean {
  const s = String(name ?? '').trim()
  if (!s) return true
  const f = s.normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/đ/g, 'd').replace(/Đ/g, 'D').toLowerCase().replace(/\s+/g, ' ')
  return ['khach le', 'khach hang le', 'khach vang lai'].includes(f)
}

/** Tên người mua để hiển thị / in: nhãn khách lẻ → "Bán cho người tiêu dùng". */
export const buyerDisplayName = (name: string | null | undefined): string => (isPlaceholderBuyerName(name) ? RETAIL_BUYER_LABEL : String(name).trim())

/** Dòng "Họ tên người mua" ở bản xem trước: có mã mà tên là nhãn → nhắc chưa nhập (như taxPreviewBuyerName cũ). */
export function previewBuyerName(name: string | null | undefined, taxCode: string | null | undefined): string {
  if (taxDigits(taxCode) && isPlaceholderBuyerName(name)) return '⚠ Chưa nhập tên người mua'
  return buyerDisplayName(name)
}

const EMAIL_RE = /^[^\s@]+@[^\s@]+\.[^\s@]+$/
export const validEmail = (v: string | null | undefined): boolean => EMAIL_RE.test(String(v ?? '').trim())

export type BuyerForm = { taxCode?: string; name?: string; companyName?: string; address?: string; phone?: string; email?: string }
export type BuyerField = '' | 'taxCode' | 'name' | 'address' | 'email'
export type BuyerRequirement = { field: BuyerField; message: string }

/**
 * Ô bắt buộc theo loại mã (chạy ngay trước khi gửi thuế; field rỗng = qua được). Thứ tự xét theo thứ tự ô trên form:
 * mã → tên → địa chỉ → email, để thu ngân sửa từng ô từ trên xuống.
 */
export function taxBuyerRequirement(form: BuyerForm): BuyerRequirement {
  const ok: BuyerRequirement = { field: '', message: '' }
  const email = String(form.email ?? '').trim()
  const digits = taxDigits(form.taxCode)
  if (!digits) return email && !validEmail(email) ? { field: 'email', message: 'Email chưa đúng định dạng — sửa lại hoặc xoá trống.' } : ok
  const fmt = taxFormatError(digits)
  if (fmt) return { field: 'taxCode', message: fmt }
  const name = String(form.name ?? '').trim()
  if (!name) return { field: 'name', message: 'Đã nhập mã số thuế — phải nhập Tên khách hàng để ghi vào dòng Họ tên người mua trên hoá đơn.' }
  if (isPlaceholderBuyerName(name)) {
    return {
      field: 'name',
      message: `Đã nhập mã số thuế — không được để "${name}". Nhập TÊN NGƯỜI MUA HÀNG cụ thể, vì hoá đơn bán cho đơn vị không được ghi "${RETAIL_BUYER_LABEL}".`,
    }
  }
  if (!String(form.address ?? '').trim()) return { field: 'address', message: 'Đã nhập mã số thuế — phải nhập Địa chỉ để ghi lên hoá đơn.' }
  if (digits.length === 12) {
    if (!email) return { field: 'email', message: 'Mã căn cước cá nhân — phải nhập Email để hệ thống gửi hoá đơn cho khách.' }
    if (!validEmail(email)) return { field: 'email', message: 'Email chưa đúng định dạng — hoá đơn sẽ không gửi tới được khách.' }
    return ok
  }
  if (email && !validEmail(email)) return { field: 'email', message: 'Email chưa đúng định dạng — sửa lại hoặc xoá trống.' }
  return ok
}

/** Dòng hàng của màn review (trường của AJAX tgs_viettel_pos_get_items_for_review mà luật cần). */
export type ReviewItemInput = {
  price?: number
  price_after_discount?: number
  is_gift?: boolean
  is_no_tax?: boolean
  is_under24_promo_danger?: boolean
  gift_scope?: string
  gift_parent_sku?: string
  gift_parent_product_id?: number
  gift_parent_resolution?: string
}
export type ReviewContext = { hasUnder24Main: boolean; under24MainSkus: readonly string[]; under24MainProductIds?: readonly number[] }
export type LockReason = '' | 'z' | 'under24' | 'under24_order_gift' | 'paid'
export type ItemClass = { excluded: boolean; lockedOff: boolean; lockedOn: boolean; lockReason: LockReason }

/**
 * Dòng có gửi thuế không, có khoá không (như POS cũ):
 * - mã không gửi thuế (Nội bộ / Z) → bỏ, khoá;
 * - quà gắn dòng hàng chính dưới 24 tháng → bỏ, khoá; quà cấp đơn khi đơn có hàng chính dưới 24 tháng → bỏ, khoá;
 * - dòng 0đ khác → bật / tắt được (mặc định theo cờ đã lưu lần trước);
 * - dòng có tiền → luôn gửi, khoá bật.
 */
export function classifyReviewItem(it: ReviewItemInput, ctx: ReviewContext): ItemClass {
  const price = Number(it.price_after_discount ?? it.price ?? 0)
  const isFree = !(price > 0)
  const scope = String(it.gift_scope ?? '').toLowerCase()
  const parentSku = String(it.gift_parent_sku ?? '').trim()
  const parentId = Number(it.gift_parent_product_id ?? 0) || 0
  const resolution = String(it.gift_parent_resolution ?? '').toLowerCase()
  const resolved = ['source_cart_key', 'parent_product_id', 'buy_sku'].includes(resolution)
  const lineUnder24 = !!(it.is_gift && scope === 'line' && resolved && ((parentSku && ctx.under24MainSkus.includes(parentSku)) || (parentId > 0 && (ctx.under24MainProductIds ?? []).includes(parentId))))
  const orderUnder24 = !!(it.is_gift && (scope === 'order' || resolution === 'order') && ctx.hasUnder24Main)
  if (it.is_no_tax) return { excluded: true, lockedOff: true, lockedOn: false, lockReason: 'z' }
  if (lineUnder24) return { excluded: true, lockedOff: true, lockedOn: false, lockReason: 'under24' }
  if (orderUnder24) return { excluded: true, lockedOff: true, lockedOn: false, lockReason: 'under24_order_gift' }
  if (isFree) return { excluded: !!it.is_under24_promo_danger, lockedOff: false, lockedOn: false, lockReason: '' }
  return { excluded: false, lockedOff: false, lockedOn: true, lockReason: 'paid' }
}

/** Câu giải thích khoá dòng. */
export const LOCK_LABEL: Record<LockReason, string> = {
  '': '',
  z: 'mã không gửi thuế (Nội bộ / Z)',
  under24: 'quà kèm sữa dưới 24 tháng — không gửi thuế',
  under24_order_gift: 'quà cấp đơn, đơn có sữa dưới 24 tháng — không gửi thuế',
  paid: 'dòng có tiền — luôn gửi',
}

/** Lỗi phát hành do thông tin người mua (Viettel từ chối MST / người mua) — mở lại form sửa (như isViettelBuyerError cũ). */
export function isBuyerError(message: string | null | undefined): boolean {
  const m = String(message ?? '').toUpperCase()
  return m.includes('BUYER') || m.includes('MÃ SỐ THUẾ') || m.includes('MA SO THUE') || m.includes('TAX_CODE')
}
